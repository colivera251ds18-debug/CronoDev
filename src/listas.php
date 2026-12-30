<?php
declare(strict_types=1);

const MARCAS = ['Asistió', 'Falta'];

function llevaLista(array $evento): bool
{
    return $evento['estado'] === 'Publicado' && $evento['asistencia'] !== 'Sin observación';
}

/** Cada lista que corresponde hasta hoy (una por evento, día y grado), se haya abierto o no. La más reciente va primero. */
function listasHasta(string $hoy, array $grados, array $eventos): array
{
    $guardadas = [];
    foreach (consulta(
        "SELECT l.*, SUM(a.estado = 'Asistió') AS asistieron, SUM(a.estado = 'Falta') AS faltas, SUM(a.id IS NOT NULL AND a.estado IS NULL) AS pendientes
         FROM listas l LEFT JOIN asistencias a ON a.lista_id = l.id GROUP BY l.id"
    ) as $l) {
        $guardadas["{$l['evento_id']}|{$l['cohorte']}|{$l['fecha']}"] = $l;
    }
    $r = [];
    foreach (array_filter($eventos, 'llevaLista') as $e) {
        for ($d = new DateTimeImmutable($e['fecha_inicio']); ($f = $d->format('Y-m-d')) <= min($e['fecha_fin'], $hoy); $d = $d->modify('+1 day')) {
            foreach (array_intersect($e['cohortes'], $grados) as $c) {
                $r[] = ['evento' => $e, 'cohorte' => $c, 'fecha' => $f, 'lista' => $guardadas["{$e['id']}|$c|$f"] ?? null];
            }
        }
    }
    usort($r, fn($a, $b) => [$b['fecha'], $a['evento']['hora_inicio'], $a['evento']['id'], $b['cohorte']]
        <=> [$a['fecha'], $b['evento']['hora_inicio'], $b['evento']['id'], $a['cohorte']]);
    return $r;
}

/** Pone en una lista abierta a los alumnos activos del grado y quita a los que dejaron de estarlo sin haber sido marcados. */
function sincronizarLista(array $lista): void
{
    $semestre = semestreDeFecha($lista['fecha']);
    $id = $semestre ? (int) $semestre['id'] : 0;
    if ($semestre) {
        pasarDeCiclo($semestre);
    }
    consulta(
        "INSERT IGNORE INTO asistencias (lista_id, alumno_id)
         SELECT ?, a.id FROM alumnos a JOIN matriculas m ON m.alumno_id = a.id AND m.semestre_id = ? AND m.estado = 'Activo' WHERE a.cohorte = ?",
        [$lista['id'], $id, $lista['cohorte']]
    );
    consulta(
        "DELETE s FROM asistencias s LEFT JOIN matriculas m ON m.alumno_id = s.alumno_id AND m.semestre_id = ? AND m.estado = 'Activo'
         WHERE s.lista_id = ? AND s.estado IS NULL AND m.id IS NULL",
        [$id, $lista['id']]
    );
}

/** Abre la lista del día, o devuelve la que ya existe. */
function abrirLista(int $eventoId, int $cohorte, string $fecha, int $usuarioId, array $grados, ?string $hoy = null): int
{
    exigirGrado($cohorte, $grados);
    return transaccion(function () use ($eventoId, $cohorte, $fecha, $usuarioId, $hoy) {
        $e = buscarEvento($eventoId, true);
        if (!$e || !llevaLista($e) || !in_array($cohorte, $e['cohortes'], true) || !esFecha($fecha) || $fecha < $e['fecha_inicio'] || $fecha > $e['fecha_fin']) {
            throw new ErrorValidacion([], 'Ese evento no lleva lista para ese grado y día.');
        }
        if ($fecha > ($hoy ?? date('Y-m-d'))) {
            throw new ErrorValidacion([], 'La lista se abre el mismo día del evento.');
        }
        $buscar = fn() => consulta('SELECT * FROM listas WHERE evento_id = ? AND cohorte = ? AND fecha = ?', [$eventoId, $cohorte, $fecha])->fetch();
        if ($l = $buscar()) {
            return (int) $l['id'];
        }
        consulta('INSERT INTO listas (evento_id, cohorte, fecha) VALUES (?,?,?)', [$eventoId, $cohorte, $fecha]);
        $l = $buscar();
        sincronizarLista($l);
        if (!consulta('SELECT 1 FROM asistencias WHERE lista_id = ? LIMIT 1', [$l['id']])->fetch()) {
            throw new ErrorValidacion([], 'Este grado todavía no tiene alumnos activos en la nómina.');
        }
        registrar($usuarioId, 'abrir', 'listas', (int) $l['id'], null, ['evento_id' => $eventoId, 'cohorte' => $cohorte, 'fecha' => $fecha]);
        return (int) $l['id'];
    });
}

/** La lista con los datos de su evento, o null si no existe o el evento se canceló. */
function buscarLista(int $id, bool $bloquear = false): ?array
{
    return consulta(
        "SELECT l.*, e.titulo, e.asistencia, u.nombre AS cerro FROM listas l JOIN eventos e ON e.id = l.evento_id
         LEFT JOIN usuarios u ON u.id = l.cerrada_por WHERE l.id = ? AND e.estado = 'Publicado'" . ($bloquear ? ' FOR UPDATE' : ''),
        [$id]
    )->fetch() ?: null;
}

function alumnosDeLista(int $listaId): array
{
    return consulta(
        'SELECT a.id, a.codigo, a.apellidos, a.nombres, s.estado, s.marcado_en, u.nombre AS marco
         FROM asistencias s JOIN alumnos a ON a.id = s.alumno_id LEFT JOIN usuarios u ON u.id = s.marcado_por
         WHERE s.lista_id = ? ORDER BY a.apellidos, a.nombres, a.codigo',
        [$listaId]
    )->fetchAll();
}

/** Bloquea la lista y comprueba que siga abierta y que la cuenta gestione su grado. */
function exigirListaAbierta(int $id, array $grados): array
{
    $l = buscarLista($id, true);
    if (!$l) {
        throw new ErrorValidacion([], 'La lista no existe.');
    }
    exigirGrado((int) $l['cohorte'], $grados);
    if ($l['estado'] !== 'Abierta') {
        throw new ErrorValidacion([], 'La lista ya está cerrada. Solo la junta de carrera puede reabrirla.');
    }
    return $l;
}

/**
 * Guarda marcas de asistencia.
 * $marcas: alumno => 'Asistió' o 'Falta'. $hace: alumno => segundos desde que se marcó en el celular.
 * Una marca que esperó sin conexión no reemplaza a otra más reciente.
 */
function marcarAsistencias(int $listaId, array $marcas, array $hace, int $usuarioId, array $grados): void
{
    transaccion(function () use ($listaId, $marcas, $hace, $usuarioId, $grados) {
        exigirListaAbierta($listaId, $grados);
        foreach ($marcas as $alumno => $estado) {
            if (!in_array($estado, MARCAS, true)) {
                throw new ErrorValidacion([], 'La marca no es válida.');
            }
            $espera = $hace[$alumno] ?? 0;
            $espera = is_numeric($espera) ? max(0, min((int) $espera, 30 * 86400)) : 0;
            $antes = consulta(
                'SELECT id, estado, NOW() - INTERVAL ? SECOND AS cuando, (marcado_en IS NULL OR marcado_en <= NOW() - INTERVAL ? SECOND) AS vale
                 FROM asistencias WHERE lista_id = ? AND alumno_id = ?',
                [$espera, $espera, $listaId, (int) $alumno]
            )->fetch();
            if (!$antes || !$antes['vale'] || $antes['estado'] === $estado) {
                continue;
            }
            consulta('UPDATE asistencias SET estado = ?, marcado_por = ?, marcado_en = ? WHERE id = ?', [$estado, $usuarioId, $antes['cuando'], $antes['id']]);
            if ($antes['estado'] !== null) {
                registrar($usuarioId, 'corregir', 'asistencias', (int) $antes['id'], ['estado' => $antes['estado']], ['estado' => $estado]);
            }
        }
    });
}

function marcarPendientes(int $listaId, int $usuarioId, array $grados): void
{
    transaccion(function () use ($listaId, $usuarioId, $grados) {
        exigirListaAbierta($listaId, $grados);
        consulta("UPDATE asistencias SET estado = 'Asistió', marcado_por = ?, marcado_en = NOW() WHERE lista_id = ? AND estado IS NULL", [$usuarioId, $listaId]);
    });
}

/**
 * Cierra la lista: los pendientes pasan a Falta, sin autor, para distinguirlos de las faltas marcadas.
 * $confirmados es la cantidad de pendientes que vio la persona al confirmar.
 */
function cerrarLista(int $id, int $confirmados, int $usuarioId, array $grados): void
{
    transaccion(function () use ($id, $confirmados, $usuarioId, $grados) {
        $l = exigirListaAbierta($id, $grados);
        sincronizarLista($l);
        $pendientes = (int) consulta('SELECT COUNT(*) FROM asistencias WHERE lista_id = ? AND estado IS NULL', [$id])->fetchColumn();
        if ($pendientes !== $confirmados) {
            throw new ErrorValidacion([], 'La lista cambió mientras confirmabas. Revisa los pendientes y confirma otra vez.');
        }
        consulta("UPDATE asistencias SET estado = 'Falta' WHERE lista_id = ? AND estado IS NULL", [$id]);
        consulta("UPDATE listas SET estado = 'Cerrada', cerrada_por = ?, cerrada_en = NOW() WHERE id = ?", [$usuarioId, $id]);
        registrar($usuarioId, 'cerrar', 'listas', $id, ['estado' => 'Abierta'], ['estado' => 'Cerrada', 'pendientes_a_falta' => $pendientes]);
    });
}

/** Solo para la junta de carrera. Las faltas puestas por el cierre vuelven a pendiente. */
function reabrirLista(int $id, array $usuario): void
{
    if ($usuario['rol'] !== 'junta_carrera') {
        throw new ErrorValidacion([], 'Solo la junta de carrera puede reabrir una lista.');
    }
    transaccion(function () use ($id, $usuario) {
        $l = buscarLista($id, true);
        if (!$l || $l['estado'] !== 'Cerrada') {
            throw new ErrorValidacion([], 'La lista no está cerrada.');
        }
        consulta("UPDATE listas SET estado = 'Abierta', cerrada_por = NULL, cerrada_en = NULL WHERE id = ?", [$id]);
        consulta('UPDATE asistencias SET estado = NULL WHERE lista_id = ? AND marcado_por IS NULL', [$id]);
        registrar((int) $usuario['id'], 'reabrir', 'listas', $id, ['estado' => 'Cerrada', 'cerrada_en' => $l['cerrada_en']], ['estado' => 'Abierta']);
    });
}
