<?php
declare(strict_types=1);

const ETIQUETAS = ['PASACALLE' => 'Pasacalle', 'ANIV' => 'Aniversario', 'ACAD' => 'Académico', 'FER' => 'Feriado', 'CONM' => 'Conmemoración'];
/** Solo marcan una fecha: valen para todos los grados y no llevan hora, lugar ni lista. */
const SOLO_FECHA = ['FER', 'CONM'];
/** Obligatoria y Participativa llevan lista; solo Obligatoria cuenta en el porcentaje de asistencia. */
const ASISTENCIAS = ['Obligatoria', 'Participativa', 'Sin observación'];

function prepararEvento(array $e): array
{
    $e['hora_inicio'] = substr((string) $e['hora_inicio'], 0, 5);
    $e['hora_fin'] = substr((string) $e['hora_fin'], 0, 5);
    $e['cohortes'] = array_map('intval', array_filter(explode(',', (string) $e['cohortes'])));
    return $e;
}

function buscarEventos(string $desde, string $hasta, bool $conBorradores): array
{
    $filtro = $conBorradores ? '' : "AND e.estado <> 'Borrador'";
    $filas = consulta(
        "SELECT e.*, (SELECT GROUP_CONCAT(cohorte ORDER BY cohorte DESC) FROM evento_grados g WHERE g.evento_id = e.id) AS cohortes
         FROM eventos e WHERE e.fecha_inicio <= ? AND e.fecha_fin >= ? $filtro
         ORDER BY e.fecha_inicio, e.hora_inicio, e.id",
        [$hasta, $desde]
    )->fetchAll();
    return array_map('prepararEvento', $filas);
}

function buscarEvento(int $id, bool $bloquear = false): ?array
{
    if ($bloquear) {
        consulta('SELECT id FROM eventos WHERE id = ? FOR UPDATE', [$id])->fetch();
    }
    $e = consulta(
        'SELECT e.*, (SELECT GROUP_CONCAT(cohorte ORDER BY cohorte DESC) FROM evento_grados g WHERE g.evento_id = e.id) AS cohortes
         FROM eventos e WHERE e.id = ?',
        [$id]
    )->fetch();
    return $e ? prepararEvento($e) : null;
}

/** El último aviso vigente de cada evento. */
function avisosVigentes(?string $hoy = null): array
{
    return consulta(
        "SELECT a.*, e.titulo, e.estado FROM avisos a JOIN eventos e ON e.id = a.evento_id
         WHERE a.vigente_hasta >= ? AND a.id = (SELECT MAX(b.id) FROM avisos b WHERE b.evento_id = a.evento_id)
         ORDER BY a.id DESC",
        [$hoy ?? date('Y-m-d')]
    )->fetchAll();
}

function avisosDeEvento(int $id): array
{
    return consulta('SELECT * FROM avisos WHERE evento_id = ? ORDER BY id DESC', [$id])->fetchAll();
}

/** Valida lo enviado por el formulario y devuelve los valores listos para guardar. */
function validarEvento(array $datos, bool $publicar, int $anio): array
{
    $error = [];
    $v = [
        'titulo' => texto($datos, 'titulo'),
        'etiqueta' => texto($datos, 'etiqueta'),
        'fecha_inicio' => texto($datos, 'fecha_inicio'),
        'fecha_fin' => texto($datos, 'fecha_fin') ?: texto($datos, 'fecha_inicio'),
        'hora_inicio' => texto($datos, 'hora_inicio'),
        'hora_fin' => texto($datos, 'hora_fin'),
        'lugar' => texto($datos, 'lugar'),
        'punto_encuentro' => texto($datos, 'punto_encuentro'),
        'indicaciones' => str_replace("\r\n", "\n", texto($datos, 'indicaciones')),
        'asistencia' => texto($datos, 'asistencia'),
    ];
    $enviadas = array_map('intval', array_filter((array) ($datos['cohortes'] ?? []), 'is_scalar'));
    $cohortes = array_values(array_intersect(cohortes($anio), $enviadas));

    if (!isset(ETIQUETAS[$v['etiqueta']])) {
        $error['etiqueta'] = 'Elige el tipo de evento.';
    }
    if ($v['titulo'] === '') {
        $error['titulo'] = 'Escribe el nombre.';
    }
    foreach (['titulo' => 120, 'lugar' => 160, 'punto_encuentro' => 160, 'indicaciones' => 400] as $campo => $max) {
        if (mb_strlen($v[$campo]) > $max) {
            $error[$campo] = "Usa $max caracteres como máximo.";
        }
    }
    if (!esFecha($v['fecha_inicio'])) {
        $error['fecha_inicio'] = 'Elige la fecha.';
    } elseif ((int) substr($v['fecha_inicio'], 0, 4) !== $anio) {
        $error['fecha_inicio'] = "La fecha debe ser de $anio.";
    } elseif (!esFecha($v['fecha_fin'])) {
        $error['fecha_fin'] = 'La fecha no es válida.';
    } elseif ($v['fecha_fin'] < $v['fecha_inicio']) {
        $error['fecha_fin'] = 'No puede ser anterior a la fecha de inicio.';
    } elseif ((int) substr($v['fecha_fin'], 0, 4) !== $anio) {
        $error['fecha_fin'] = "La fecha debe ser de $anio.";
    }

    if (in_array($v['etiqueta'], SOLO_FECHA, true)) {
        $v = array_merge($v, ['hora_inicio' => '', 'hora_fin' => '', 'lugar' => '', 'punto_encuentro' => '', 'asistencia' => 'Sin observación']);
        unset($error['lugar'], $error['punto_encuentro']);
        $cohortes = cohortes($anio);
    } else {
        foreach (['hora_inicio', 'hora_fin'] as $campo) {
            if ($v[$campo] !== '' && !esHora($v[$campo])) {
                $error[$campo] = 'La hora no es válida.';
            } elseif ($publicar && $v[$campo] === '') {
                $error[$campo] = 'Falta la hora.';
            }
        }
        if (!isset($error['hora_inicio']) && !isset($error['hora_fin'])
            && $v['hora_inicio'] !== '' && $v['hora_fin'] !== '' && $v['hora_fin'] <= $v['hora_inicio']) {
            $error['hora_fin'] = 'Debe ser después del inicio.';
        }
        if ($publicar && $v['lugar'] === '') {
            $error['lugar'] = 'Indica el lugar del evento.';
        }
        if ($publicar && $v['punto_encuentro'] === '') {
            $error['punto_encuentro'] = 'Indica el punto de encuentro.';
        }
        if ($publicar && !$cohortes) {
            $error['cohortes'] = 'Elige al menos un grado.';
        }
        if (!in_array($v['asistencia'], ASISTENCIAS, true)) {
            $error['asistencia'] = 'Elige una opción.';
        }
    }
    if ($error) {
        throw new ErrorValidacion($error);
    }
    $v['cohortes'] = $cohortes;
    return $v;
}

/** Describe los cambios de fecha, hora, lugar o punto de encuentro que los alumnos deben conocer. */
function describirCambios(array $antes, array $despues): string
{
    $partes = [];
    if ($antes['fecha_inicio'] !== $despues['fecha_inicio'] || $antes['fecha_fin'] !== $despues['fecha_fin']) {
        $partes[] = 'nueva fecha, ' . rangoFechas($despues['fecha_inicio'], $despues['fecha_fin']);
    }
    if ($despues['hora_inicio'] !== '' && ($antes['hora_inicio'] !== $despues['hora_inicio'] || $antes['hora_fin'] !== $despues['hora_fin'])) {
        $partes[] = "nuevo horario, {$despues['hora_inicio']} a {$despues['hora_fin']}";
    }
    if ($despues['lugar'] !== '' && $antes['lugar'] !== $despues['lugar']) {
        $partes[] = 'nuevo lugar, ' . $despues['lugar'];
    }
    if ($despues['punto_encuentro'] !== '' && $antes['punto_encuentro'] !== $despues['punto_encuentro']) {
        $partes[] = 'nuevo punto de encuentro, ' . $despues['punto_encuentro'];
    }
    return implode('; ', $partes);
}

function exigirMotivo(array $datos): string
{
    $motivo = texto($datos, 'motivo');
    if ($motivo === '' || mb_strlen($motivo) > 120) {
        throw new ErrorValidacion(['motivo' => $motivo === '' ? 'Explica el motivo.' : 'Usa 120 caracteres como máximo.']);
    }
    return $motivo;
}

function publicarAviso(int $eventoId, string $mensaje, string $motivo, string $vigenteHasta): void
{
    consulta('INSERT INTO avisos (evento_id, mensaje, motivo, vigente_hasta) VALUES (?,?,?,?)', [$eventoId, $mensaje, $motivo, $vigenteHasta]);
}

/** Crea o edita un evento. Devuelve su id. */
function guardarEvento(?int $id, array $datos, bool $publicar, int $usuarioId, int $anio): int
{
    return transaccion(function () use ($id, $datos, $publicar, $usuarioId, $anio) {
        $antes = $id === null ? null : buscarEvento($id, true);
        if ($id !== null && $antes === null) {
            throw new ErrorValidacion([], 'El evento ya no existe.');
        }
        if ($antes && $antes['estado'] === 'Cancelado') {
            throw new ErrorValidacion([], 'Un evento cancelado ya no se edita.');
        }
        $yaPublicado = $antes && $antes['estado'] === 'Publicado';
        $publicar = $publicar || $yaPublicado;
        $v = validarEvento($datos, $publicar, $anio);
        $v['estado'] = $publicar ? 'Publicado' : 'Borrador';

        $fijos = ['fecha_inicio', 'fecha_fin', 'cohortes', 'etiqueta', 'asistencia'];
        if ($antes && array_filter($fijos, fn($c) => $antes[$c] != $v[$c])) {
            if (consulta(
                "SELECT 1 FROM listas l WHERE l.evento_id = ? AND (l.estado = 'Cerrada'
                 OR EXISTS (SELECT 1 FROM asistencias a WHERE a.lista_id = l.id AND a.estado IS NOT NULL)) LIMIT 1",
                [$id]
            )->fetch()) {
                throw new ErrorValidacion([], 'Ya se llamó lista en este evento: no se pueden cambiar la fecha, los grados, el tipo ni la asistencia.');
            }
            // Las listas abiertas sin ninguna marca se vuelven a crear con los datos nuevos.
            consulta('DELETE a FROM asistencias a JOIN listas l ON l.id = a.lista_id WHERE l.evento_id = ?', [$id]);
            consulta('DELETE FROM listas WHERE evento_id = ?', [$id]);
        }
        $cambios = $yaPublicado ? describirCambios($antes, $v) : '';
        $motivo = $cambios !== '' ? exigirMotivo($datos) : '';

        $campos = ['titulo', 'etiqueta', 'fecha_inicio', 'fecha_fin', 'hora_inicio', 'hora_fin', 'lugar', 'punto_encuentro', 'indicaciones', 'asistencia', 'estado'];
        $valores = array_map(fn($c) => in_array($c, ['hora_inicio', 'hora_fin'], true) && $v[$c] === '' ? null : $v[$c], $campos);
        if ($id === null) {
            consulta('INSERT INTO eventos (' . implode(',', $campos) . ',creado_por) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [...$valores, $usuarioId]);
            $id = (int) db()->lastInsertId();
        } else {
            consulta('UPDATE eventos SET ' . implode('=?,', $campos) . '=? WHERE id = ?', [...$valores, $id]);
            consulta('DELETE FROM evento_grados WHERE evento_id = ?', [$id]);
        }
        foreach ($v['cohortes'] as $c) {
            consulta('INSERT INTO evento_grados (evento_id, cohorte) VALUES (?,?)', [$id, $c]);
        }
        if ($cambios !== '') {
            publicarAviso($id, "{$v['titulo']}: $cambios.", $motivo, max($antes['fecha_fin'], $v['fecha_fin']));
        }
        registrar($usuarioId, $antes ? 'editar' : 'crear', 'eventos', $id, $antes, $v);
        return $id;
    });
}

function cancelarEvento(int $id, array $datos, int $usuarioId): void
{
    transaccion(function () use ($id, $datos, $usuarioId) {
        $e = buscarEvento($id, true);
        if (!$e || $e['estado'] !== 'Publicado') {
            throw new ErrorValidacion([], 'Solo se cancela un evento publicado.');
        }
        if (consulta("SELECT 1 FROM listas WHERE evento_id = ? AND estado = 'Cerrada' LIMIT 1", [$id])->fetch()) {
            throw new ErrorValidacion([], 'Este evento ya tiene una lista cerrada y no se puede cancelar.');
        }
        $motivo = exigirMotivo($datos);
        consulta("UPDATE eventos SET estado = 'Cancelado' WHERE id = ?", [$id]);
        publicarAviso($id, "{$e['titulo']}: evento cancelado.", $motivo, $e['fecha_fin']);
        registrar($usuarioId, 'cancelar', 'eventos', $id, ['estado' => 'Publicado'], ['estado' => 'Cancelado', 'motivo' => $motivo]);
    });
}

function eliminarBorrador(int $id, int $usuarioId): void
{
    transaccion(function () use ($id, $usuarioId) {
        $e = buscarEvento($id, true);
        if (!$e || $e['estado'] !== 'Borrador') {
            throw new ErrorValidacion([], 'Solo se eliminan borradores. Un evento publicado se cancela.');
        }
        consulta('DELETE FROM eventos WHERE id = ?', [$id]);
        registrar($usuarioId, 'eliminar', 'eventos', $id, $e, null);
    });
}
