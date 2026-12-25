<?php
declare(strict_types=1);

const ROMANOS = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI'];

function semestres(): array
{
    return consulta('SELECT * FROM semestres ORDER BY fecha_inicio')->fetchAll();
}

/** El semestre en curso; si no hay clases hoy, el siguiente; si no hay siguiente, el último. */
function semestreVigente(?string $hoy = null): array
{
    $hoy ??= date('Y-m-d');
    $todos = semestres();
    foreach ($todos as $s) {
        if ($s['fecha_fin'] >= $hoy) {
            return $s;
        }
    }
    if (!$todos) {
        throw new RuntimeException('No hay semestres registrados.');
    }
    return end($todos);
}

/** El semestre al que pertenece una fecha: enero a julio es el primero del año. */
function semestreDeFecha(string $fecha): ?array
{
    return consulta(
        'SELECT * FROM semestres WHERE anio = ? AND numero = ?',
        [(int) substr($fecha, 0, 4), (int) substr($fecha, 5, 2) <= 7 ? 1 : 2]
    )->fetch() ?: null;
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

/** Nombre del grado en la fecha dada: hasta julio es el primer semestre del año. */
function nombreGradoEnFecha(int $cohorte, string $fecha): string
{
    return nombreGrado($cohorte, (int) substr($fecha, 0, 4), (int) substr($fecha, 5, 2) <= 7 ? 1 : 2);
}
