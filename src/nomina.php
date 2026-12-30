<?php
declare(strict_types=1);

const ESTADOS_ALUMNO = ['Activo', 'Retirado', 'Reserva'];
const MAX_FILAS_CSV = 500;

function alumnosDeGrado(int $cohorte, int $semestreId): array
{
    return consulta(
        'SELECT a.*, m.estado, m.ciclo, u.id AS usuario_id, u.rol, u.cargo FROM alumnos a JOIN matriculas m ON m.alumno_id = a.id AND m.semestre_id = ?
         LEFT JOIN usuarios u ON u.alumno_id = a.id WHERE a.cohorte = ? ORDER BY a.apellidos, a.nombres, a.codigo',
        [$semestreId, $cohorte]
    )->fetchAll();
}

function buscarAlumno(int $id, int $semestreId, bool $bloquear = false): ?array
{
    return consulta(
        'SELECT a.*, m.estado, m.ciclo FROM alumnos a JOIN matriculas m ON m.alumno_id = a.id AND m.semestre_id = ? WHERE a.id = ?'
            . ($bloquear ? ' FOR UPDATE' : ''),
        [$semestreId, $id]
    )->fetch() ?: null;
}

/** Quita espacios de más y deja el código en mayúsculas. */
function limpiarAlumno(array $datos): array
{
    $v = [];
    foreach (['codigo', 'apellidos', 'nombres', 'estado'] as $campo) {
        $v[$campo] = trim((string) preg_replace('/\s+/u', ' ', texto($datos, $campo)));
    }
    $v['codigo'] = mb_strtoupper($v['codigo']);
    $v['estado'] = $v['estado'] === '' ? 'Activo' : mb_convert_case($v['estado'], MB_CASE_TITLE);
    return $v;
}

/** Errores de los datos de un alumno, sin mirar si el código ya existe. */
function erroresAlumno(array $v): array
{
    $error = [];
    if (!preg_match('/^[A-Z0-9][A-Z0-9._\/-]{2,19}$/D', $v['codigo'])) {
        $error['codigo'] = 'Usa de 3 a 20 letras sin tilde, números, puntos o guiones.';
    }
    foreach (['apellidos', 'nombres'] as $campo) {
        if (!preg_match("/^\p{L}[\p{L}\p{M}'’ .-]{0,79}$/uD", $v[$campo])) {
            $error[$campo] = $v[$campo] === '' ? 'Completa este dato.' : 'Usa solo letras, hasta 80.';
        }
    }
    if (!in_array($v['estado'], ESTADOS_ALUMNO, true)) {
        $error['estado'] = 'El estado debe ser Activo, Retirado o Reserva.';
    }
    return $error;
}

/** @param int[] $grados grados que la cuenta puede gestionar */
function exigirGrado(int $cohorte, array $grados): void
{
    if (!in_array($cohorte, $grados, true)) {
        throw new ErrorValidacion([], 'Tu cuenta no gestiona ese grado.');
    }
}

/** El alumno que ya tiene ese código, con su estado en el semestre (null si no está en él). */
function alumnoPorCodigo(string $codigo, int $semestreId): ?array
{
    return consulta(
        'SELECT a.*, m.estado FROM alumnos a LEFT JOIN matriculas m ON m.alumno_id = a.id AND m.semestre_id = ? WHERE a.codigo = ?',
        [$semestreId, $codigo]
    )->fetch() ?: null;
}

/** Agrega al grado a un alumno nuevo, o a uno que ya estudió en otro semestre y todavía no está en este. */
function insertarAlumno(array $v, int $cohorte, array $semestre, int $usuarioId): int
{
    if ($ya = alumnoPorCodigo($v['codigo'], (int) $semestre['id'])) {
        $id = (int) $ya['id'];
        consulta('UPDATE alumnos SET apellidos = ?, nombres = ? WHERE id = ?', [$v['apellidos'], $v['nombres'], $id]);
        consulta('INSERT INTO matriculas (alumno_id, semestre_id, ciclo, estado) VALUES (?,?,?,?)', [$id, $semestre['id'], cicloDe($cohorte, $semestre), $v['estado']]);
        registrar($usuarioId, 'matricular', 'alumnos', $id, array_intersect_key($ya, $v), $v + ['semestre_id' => (int) $semestre['id']]);
        return $id;
    }
    consulta('INSERT INTO alumnos (codigo, apellidos, nombres, cohorte) VALUES (?,?,?,?)', [$v['codigo'], $v['apellidos'], $v['nombres'], $cohorte]);
    $id = (int) db()->lastInsertId();
    consulta('INSERT INTO matriculas (alumno_id, semestre_id, ciclo, estado) VALUES (?,?,?,?)', [$id, $semestre['id'], cicloDe($cohorte, $semestre), $v['estado']]);
    registrar($usuarioId, 'crear', 'alumnos', $id, null, $v + ['cohorte' => $cohorte]);
    return $id;
}

/** Agrega o edita un alumno del grado. Devuelve su id. */
function guardarAlumno(?int $id, array $datos, int $cohorte, array $semestre, int $usuarioId, array $grados): int
{
    exigirGrado($cohorte, $grados);
    $v = limpiarAlumno($datos);
    $error = erroresAlumno($v);
    $ya = isset($error['codigo']) ? null : alumnoPorCodigo($v['codigo'], (int) $semestre['id']);
    if ($ya && (int) $ya['id'] !== $id && ($id !== null || $ya['estado'] !== null || (int) $ya['cohorte'] !== $cohorte)) {
        $error['codigo'] = 'Ese código ya está registrado.';
    }
    if ($error) {
        throw new ErrorValidacion($error);
    }
    return transaccion(function () use ($id, $v, $cohorte, $semestre, $usuarioId) {
        if ($id === null) {
            return insertarAlumno($v, $cohorte, $semestre, $usuarioId);
        }
        $antes = buscarAlumno($id, (int) $semestre['id'], true);
        if (!$antes || (int) $antes['cohorte'] !== $cohorte) {
            throw new ErrorValidacion([], 'Ese alumno no está en este grado.');
        }
        consulta('UPDATE alumnos SET codigo = ?, apellidos = ?, nombres = ? WHERE id = ?', [$v['codigo'], $v['apellidos'], $v['nombres'], $id]);
        consulta('UPDATE matriculas SET estado = ? WHERE alumno_id = ? AND semestre_id = ?', [$v['estado'], $id, $semestre['id']]);
        registrar($usuarioId, 'editar', 'alumnos', $id, array_intersect_key($antes, $v), $v);
        return $id;
    });
}

/** Solo para corregir un registro equivocado: con asistencias, el alumno pasa a Retirado. */
function eliminarAlumno(int $id, int $cohorte, array $semestre, int $usuarioId, array $grados): void
{
    exigirGrado($cohorte, $grados);
    transaccion(function () use ($id, $cohorte, $semestre, $usuarioId) {
        $a = buscarAlumno($id, (int) $semestre['id'], true);
        if (!$a || (int) $a['cohorte'] !== $cohorte) {
            throw new ErrorValidacion([], 'Ese alumno no está en este grado.');
        }
        if (consulta('SELECT 1 FROM asistencias WHERE alumno_id = ? AND estado IS NOT NULL LIMIT 1', [$id])->fetch()) {
            throw new ErrorValidacion([], 'Este alumno ya tiene asistencias. Cambia su estado a Retirado.');
        }
        if (consulta('SELECT 1 FROM usuarios WHERE alumno_id = ?', [$id])->fetch()) {
            throw new ErrorValidacion([], 'Este alumno integra una junta. Primero cambia el alumno de su cuenta en Cuentas.');
        }
        consulta('DELETE FROM asistencias WHERE alumno_id = ?', [$id]);
        consulta('DELETE FROM matriculas WHERE alumno_id = ?', [$id]);
        consulta('DELETE FROM alumnos WHERE id = ?', [$id]);
        registrar($usuarioId, 'eliminar', 'alumnos', $id, $a, null);
    });
}

/**
 * Lee un CSV con las columnas código, apellidos, nombres y, si se quiere, estado.
 * Acepta coma, punto y coma o tabulación, y los archivos que Excel guarda en UTF-8 o Windows-1252.
 */
function leerCsv(string $contenido): array
{
    $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
    if (!mb_check_encoding($contenido, 'UTF-8')) {
        $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
    }
    $primera = strtok($contenido, "\r\n") ?: '';
    $separador = ',';
    foreach ([';', "\t"] as $s) {
        if (substr_count($primera, $s) > substr_count($primera, $separador)) {
            $separador = $s;
        }
    }
    $f = fopen('php://temp', 'r+');
    fwrite($f, str_replace(["\r\n", "\r"], "\n", $contenido));
    rewind($f);
    $columnas = ['codigo', 'apellidos', 'nombres', 'estado'];
    $filas = [];
    for ($n = 1; ($celdas = fgetcsv($f, null, $separador, '"', '')) !== false; $n++) {
        $celdas = array_map(fn($c) => trim((string) $c), $celdas);
        if (implode('', $celdas) === '') {
            continue;
        }
        if ($n === 1) {
            $cab = array_map(fn($c) => strtr(mb_strtolower($c), ['ó' => 'o']), $celdas);
            if (in_array('codigo', $cab, true)) {
                if (array_diff(['codigo', 'apellidos', 'nombres'], $cab)) {
                    throw new ErrorValidacion(['archivo' => 'Faltan columnas. El archivo debe tener código, apellidos y nombres.']);
                }
                $columnas = $cab;
                continue;
            }
        }
        $fila = ['fila' => $n];
        foreach ($columnas as $i => $c) {
            $fila[$c] = $celdas[$i] ?? '';
        }
        $filas[] = $fila;
        if (count($filas) > MAX_FILAS_CSV) {
            throw new ErrorValidacion(['archivo' => 'El archivo tiene más de ' . MAX_FILAS_CSV . ' alumnos.']);
        }
    }
    if (!$filas) {
        throw new ErrorValidacion(['archivo' => 'El archivo no tiene alumnos.']);
    }
    return $filas;
}

/** Separa las filas que se pueden importar de las que no, con el motivo. */
function revisarImportacion(array $filas, int $cohorte, array $semestre): array
{
    // Un código conocido solo se acepta si es del mismo grado y aún no está en el semestre.
    $registrados = array_flip(array_map('strval', array_column(consulta(
        'SELECT a.codigo FROM alumnos a LEFT JOIN matriculas m ON m.alumno_id = a.id AND m.semestre_id = ? WHERE a.cohorte <> ? OR m.id IS NOT NULL',
        [$semestre['id'], $cohorte]
    )->fetchAll(), 'codigo')));
    $validos = $rechazados = $vistos = [];
    foreach ($filas as $f) {
        $v = limpiarAlumno($f);
        $error = erroresAlumno($v);
        $motivo = match (true) {
            (bool) $error => ($error['codigo'] ?? null) ? 'Código: ' . $error['codigo'] : ucfirst((string) array_key_first($error)) . ': ' . reset($error),
            isset($registrados[$v['codigo']]) => 'El código ya está registrado.',
            isset($vistos[$v['codigo']]) => 'El código se repite en el archivo.',
            default => null,
        };
        $vistos[$v['codigo']] = true;
        if ($motivo === null) {
            $validos[] = $v;
        } else {
            $rechazados[] = ['fila' => $f['fila'], 'codigo' => $v['codigo'], 'motivo' => $motivo];
        }
    }
    return ['validos' => $validos, 'rechazados' => $rechazados];
}

/** Importa las filas válidas y devuelve cuántas fueron. Vuelve a revisarlas por si algo cambió. */
function importarAlumnos(array $filas, int $cohorte, array $semestre, int $usuarioId, array $grados): int
{
    exigirGrado($cohorte, $grados);
    return transaccion(function () use ($filas, $cohorte, $semestre, $usuarioId) {
        $validos = revisarImportacion($filas, $cohorte, $semestre)['validos'];
        foreach ($validos as $v) {
            insertarAlumno($v, $cohorte, $semestre, $usuarioId);
        }
        return count($validos);
    });
}

/** CSV con punto y coma y marca UTF-8, para que Excel en español lo abra con sus columnas y tildes. */
function csvNomina(array $alumnos): string
{
    $f = fopen('php://temp', 'r+');
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, ['Código', 'Apellidos', 'Nombres', 'Estado'], ';', '"', '');
    foreach ($alumnos as $a) {
        fputcsv($f, [$a['codigo'], $a['apellidos'], $a['nombres'], $a['estado']], ';', '"', '');
    }
    rewind($f);
    return (string) stream_get_contents($f);
}
