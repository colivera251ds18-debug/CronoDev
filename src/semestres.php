<?php
declare(strict_types=1);

const ROMANOS = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];

/** Todos los semestres registrados, del más antiguo al más reciente. */
function semestres(bool $recargar = false): array
{
    static $todos = null;
    if ($todos === null || $recargar) {
        $todos = consulta('SELECT * FROM semestres ORDER BY anio, numero')->fetchAll();
    }
    return $todos;
}

/**
 * El último semestre que ya empezó: el ciclo cambia el día en que inicia el siguiente.
 * Al terminar el año rige el primero del año nuevo, si está registrado, para preparar su nómina.
 */
function semestreVigente(?string $hoy = null): array
{
    $hoy ??= date('Y-m-d');
    $todos = semestres();
    if (!$todos) {
        throw new RuntimeException('No hay semestres registrados.');
    }
    $i = 0;
    foreach ($todos as $k => $s) {
        if ($s['fecha_inicio'] <= $hoy) {
            $i = $k;
        }
    }
    $sigue = $todos[$i + 1] ?? null;
    return $sigue && $todos[$i]['fecha_fin'] < $hoy && $sigue['anio'] > $todos[$i]['anio'] ? $sigue : $todos[$i];
}

/** El semestre de su año al que pertenece una fecha. Antes de que empiece el primero, cuenta el primero. */
function semestreDeFecha(string $fecha): ?array
{
    $delAnio = array_values(array_filter(semestres(), fn($s) => (int) $s['anio'] === (int) substr($fecha, 0, 4)));
    $r = $delAnio[0] ?? null;
    foreach ($delAnio as $s) {
        if ($s['fecha_inicio'] <= $fecha) {
            $r = $s;
        }
    }
    return $r;
}

/** Los años que tienen algún semestre registrado, del más reciente al más antiguo. */
function aniosRegistrados(): array
{
    return array_reverse(array_values(array_unique(array_map(fn($s) => (int) $s['anio'], semestres()))));
}

/** El único semestre nuevo que se puede registrar: el que sigue al último. */
function semestreSiguiente(): array
{
    $todos = semestres();
    $u = end($todos);
    if (!$u) {
        return ['anio' => (int) date('Y'), 'numero' => 1];
    }
    return $u['numero'] == 1 ? ['anio' => (int) $u['anio'], 'numero' => 2] : ['anio' => $u['anio'] + 1, 'numero' => 1];
}

/** Registra un semestre pasado o el siguiente al último, o corrige las fechas de uno ya registrado. */
function guardarSemestre(?int $id, array $datos, int $usuarioId): int
{
    return transaccion(function () use ($id, $datos, $usuarioId) {
        $antes = $id === null ? null : consulta('SELECT * FROM semestres WHERE id = ? FOR UPDATE', [$id])->fetch();
        if ($id !== null && !$antes) {
            throw new ErrorValidacion([], 'Ese semestre no existe.');
        }
        $anio = $antes ? (int) $antes['anio'] : (int) texto($datos, 'anio');
        $numero = $antes ? (int) $antes['numero'] : (int) texto($datos, 'numero');
        $ini = texto($datos, 'fecha_inicio');
        $fin = texto($datos, 'fecha_fin');
        $todos = semestres(true);
        $sigue = semestreSiguiente();
        $error = [];
        if ($anio < 2000 || $anio > 2100) {
            $error['anio'] = 'Escribe un año válido.';
        } elseif (!in_array($numero, [1, 2], true)) {
            $error['numero'] = 'Elige I o II.';
        } elseif (!$antes && array_filter($todos, fn($s) => $s['anio'] == $anio && $s['numero'] == $numero)) {
            $error['anio'] = 'Ese semestre ya está registrado.';
        } elseif (!$antes && [$anio, $numero] > [$sigue['anio'], $sigue['numero']]) {
            $error['anio'] = "Primero registra {$sigue['anio']} " . ROMANOS[$sigue['numero']] . '.';
        }
        foreach (['fecha_inicio' => $ini, 'fecha_fin' => $fin] as $campo => $f) {
            if (!esFecha($f)) {
                $error[$campo] = 'Elige la fecha.';
            } elseif ((int) substr($f, 0, 4) !== $anio) {
                $error[$campo] = "La fecha debe ser de $anio.";
            }
        }
        if (!isset($error['fecha_inicio']) && !isset($error['fecha_fin'])) {
            if ($fin <= $ini) {
                $error['fecha_fin'] = 'Debe ser después del inicio.';
            }
            foreach ($todos as $s) {
                if ($s['anio'] == $anio && $s['numero'] < $numero && $s['fecha_fin'] >= $ini) {
                    $error['fecha_inicio'] = 'Debe empezar después de que termine el semestre I.';
                } elseif ($s['anio'] == $anio && $s['numero'] > $numero && $s['fecha_inicio'] <= $fin) {
                    $error['fecha_fin'] = 'Debe terminar antes de que empiece el semestre II.';
                }
            }
        }
        if ($error) {
            throw new ErrorValidacion($error);
        }
        $v = ['anio' => $anio, 'numero' => $numero, 'fecha_inicio' => $ini, 'fecha_fin' => $fin];
        if ($antes) {
            consulta('UPDATE semestres SET fecha_inicio = ?, fecha_fin = ? WHERE id = ?', [$ini, $fin, $id]);
        } else {
            consulta('INSERT INTO semestres (anio, numero, fecha_inicio, fecha_fin) VALUES (?,?,?,?)', array_values($v));
            $id = (int) db()->lastInsertId();
        }
        semestres(true);
        registrar($usuarioId, $antes ? 'editar' : 'crear', 'semestres', $id, $antes ?: null, $v);
        return $id;
    });
}

/** El ciclo, de 1 a 6, que cursa una cohorte en un semestre. */
function cicloDe(int $cohorte, array $semestre): int
{
    return ((int) $semestre['anio'] - $cohorte) * 2 + (int) $semestre['numero'];
}

/**
 * Pasa a los alumnos al ciclo que les toca en el semestre, con el estado que tenían en el anterior.
 * Se puede repetir: no cambia a quien ya está en el semestre. Quien terminó el ciclo VI ya no pasa.
 */
function pasarDeCiclo(array $semestre): int
{
    $n = consulta(
        "INSERT IGNORE INTO matriculas (alumno_id, semestre_id, ciclo, estado)
         SELECT a.id, s.id, (s.anio - a.cohorte) * 2 + s.numero, m.estado
         FROM semestres s JOIN alumnos a ON a.cohorte BETWEEN s.anio - 2 AND s.anio
         JOIN matriculas m ON m.alumno_id = a.id
         JOIN semestres p ON p.id = m.semestre_id AND p.anio * 2 + p.numero < s.anio * 2 + s.numero
         WHERE s.id = ?
           AND NOT EXISTS (SELECT 1 FROM matriculas x WHERE x.alumno_id = a.id AND x.semestre_id = s.id)
           AND NOT EXISTS (SELECT 1 FROM matriculas y JOIN semestres q ON q.id = y.semestre_id WHERE y.alumno_id = a.id
               AND q.anio * 2 + q.numero > p.anio * 2 + p.numero AND q.anio * 2 + q.numero < s.anio * 2 + s.numero)",
        [$semestre['id']]
    )->rowCount();
    if ($n) {
        registrar(null, 'pasar de ciclo', 'semestres', (int) $semestre['id'], null, ['alumnos' => $n]);
    }
    return $n;
}

/** Los tres grados que estudian en un año: el de ingreso y los dos anteriores. */
function cohortes(int $anio): array
{
    return [$anio, $anio - 1, $anio - 2];
}

function nombreGrado(int $cohorte, int $anio, int $numeroSemestre): string
{
    $ciclo = ($anio - $cohorte) * 2 + $numeroSemestre;
    return $cohorte . '-ciclo ' . (ROMANOS[$ciclo] ?? '?');
}

/** Nombre del grado en la fecha dada, según los semestres registrados. */
function nombreGradoEnFecha(int $cohorte, string $fecha): string
{
    $s = semestreDeFecha($fecha);
    return nombreGrado($cohorte, (int) substr($fecha, 0, 4), $s ? (int) $s['numero'] : ((int) substr($fecha, 5, 2) <= 7 ? 1 : 2));
}
