<?php
declare(strict_types=1);

const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'setiembre', 'octubre', 'noviembre', 'diciembre'];
const DIAS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];

function esFecha(string $v): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
    return $d !== false && $d->format('Y-m-d') === $v;
}

function esHora(string $v): bool
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) === 1;
}

function fechaLarga(string $f): string
{
    $d = new DateTimeImmutable($f);
    return DIAS[(int) $d->format('w')] . ' ' . $d->format('j') . ' de ' . MESES[(int) $d->format('n')];
}

function rangoFechas(string $inicio, string $fin): string
{
    return $inicio === $fin ? fechaLarga($inicio) : fechaLarga($inicio) . ' al ' . fechaLarga($fin);
}
