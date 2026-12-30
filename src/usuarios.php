<?php
declare(strict_types=1);

const ROLES = ['junta_carrera' => 'Junta de carrera', 'junta_semestre' => 'Junta de semestre'];
const MAX_INTENTOS = 5;
const MINUTOS_BLOQUEO = 5;
const CLAVE_MINIMA = 8;

function buscarUsuario(int $id): ?array
{
    return consulta('SELECT * FROM usuarios WHERE id = ?', [$id])->fetch() ?: null;
}

/** Devuelve el usuario si la clave es correcta. Tras 5 fallos seguidos, la cuenta espera 5 minutos. */
function autenticar(string $usuario, string $clave): ?array
{
    $u = consulta('SELECT *, (bloqueado_hasta IS NOT NULL AND bloqueado_hasta > NOW()) AS bloqueado FROM usuarios WHERE usuario = ?', [$usuario])->fetch();
    // Se verifica siempre una clave para no revelar por el tiempo de respuesta si la cuenta existe.
    $valida = password_verify($clave, $u ? $u['clave_hash'] : '$2y$10$uE1.wod6aaJxahdPAGfB6OSyBSVF1wVZ8AYHAjQoHxNoJX4oKVniy');
    if (!$u || $u['bloqueado'] || !$u['activo']) {
        return null;
    }
    if (!$valida) {
        consulta(
            'UPDATE usuarios SET bloqueado_hasta = IF(intentos_fallidos + 1 >= ?, NOW() + INTERVAL ? MINUTE, NULL),
             intentos_fallidos = IF(intentos_fallidos + 1 >= ?, 0, intentos_fallidos + 1) WHERE id = ?',
            [MAX_INTENTOS, MINUTOS_BLOQUEO, MAX_INTENTOS, $u['id']]
        );
        return null;
    }
    consulta('UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?', [$u['id']]);
    return $u;
}

function claveTemporal(): string
{
    $letras = 'abcdefghjkmnpqrstuvwxyz23456789';
    $r = '';
    for ($i = 0; $i < 12; $i++) {
        $r .= $letras[random_int(0, strlen($letras) - 1)];
    }
    return $r;
}

/** Crea la cuenta y devuelve su clave temporal, que se muestra una sola vez. */
function crearUsuario(array $datos, ?int $porId, int $anio): string
{
    $usuario = mb_strtolower(texto($datos, 'usuario'));
    $nombre = texto($datos, 'nombre');
    $cargo = texto($datos, 'cargo');
    $rol = texto($datos, 'rol');
    $cohorte = (int) texto($datos, 'cohorte');
    $error = [];
    if (!preg_match('/^[a-z0-9._-]{3,40}$/', $usuario)) {
        $error['usuario'] = 'Usa de 3 a 40 letras sin tilde, números, puntos o guiones.';
    } elseif (consulta('SELECT 1 FROM usuarios WHERE usuario = ?', [$usuario])->fetch()) {
        $error['usuario'] = 'Ese usuario ya existe.';
    }
    if ($nombre === '' || mb_strlen($nombre) > 120) {
        $error['nombre'] = 'Escribe el nombre, hasta 120 caracteres.';
    }
    if (mb_strlen($cargo) > 60) {
        $error['cargo'] = 'Usa 60 caracteres como máximo.';
    }
    if (!isset(ROLES[$rol])) {
        $error['rol'] = 'Elige el tipo de cuenta.';
    }
    if ($rol === 'junta_semestre' && !in_array($cohorte, cohortes($anio), true)) {
        $error['cohorte'] = 'Elige el grado.';
    }
    if ($error) {
        throw new ErrorValidacion($error);
    }
    $clave = claveTemporal();
    transaccion(function () use ($usuario, $nombre, $cargo, $rol, $cohorte, $clave, $porId) {
        $c = $rol === 'junta_semestre' ? $cohorte : null;
        consulta(
            'INSERT INTO usuarios (usuario, clave_hash, nombre, cargo, rol, cohorte) VALUES (?,?,?,?,?,?)',
            [$usuario, password_hash($clave, PASSWORD_DEFAULT), $nombre, $cargo, $rol, $c]
        );
        registrar($porId, 'crear', 'usuarios', (int) db()->lastInsertId(), null, compact('usuario', 'nombre', 'cargo', 'rol') + ['cohorte' => $c]);
    });
    return $clave;
}

/**
 * Enlaza la cuenta con su alumno para que esa persona esté en las listas de su grado. Si el código no existe, lo agrega a la nómina.
 * Con 'sin_lista', la cuenta queda como técnica: no es de un alumno y no va en ninguna lista.
 */
function vincularAlumno(int $usuarioId, array $datos, array $semestre, int $porId): void
{
    transaccion(function () use ($usuarioId, $datos, $semestre, $porId) {
        $u = buscarUsuario($usuarioId);
        if (!$u) {
            throw new ErrorValidacion([], 'La cuenta no existe.');
        }
        $antes = ['alumno_id' => $u['alumno_id'], 'sin_lista' => $u['sin_lista']];
        if (texto($datos, 'sin_lista') === '1') {
            consulta('UPDATE usuarios SET alumno_id = NULL, sin_lista = 1 WHERE id = ?', [$usuarioId]);
            registrar($porId, 'vincular', 'usuarios', $usuarioId, $antes, ['alumno_id' => null, 'sin_lista' => 1]);
            return;
        }
        $cohorte = $u['rol'] === 'junta_semestre' ? (int) $u['cohorte'] : (int) texto($datos, 'cohorte');
        if (!in_array($cohorte, cohortes((int) $semestre['anio']), true)) {
            throw new ErrorValidacion(['cohorte' => 'Elige el grado en el que estudia.']);
        }
        $v = array_merge(limpiarAlumno($datos), ['estado' => 'Activo']);
        $ya = alumnoPorCodigo($v['codigo'], (int) $semestre['id']);
        if ($ya && (int) $ya['cohorte'] !== $cohorte) {
            throw new ErrorValidacion(['codigo' => 'Ese código es de un alumno de otro grado.']);
        }
        if ($ya && consulta('SELECT 1 FROM usuarios WHERE alumno_id = ? AND id <> ?', [$ya['id'], $usuarioId])->fetch()) {
            throw new ErrorValidacion(['codigo' => 'Ese alumno ya tiene otra cuenta.']);
        }
        if ($ya && $ya['estado'] !== null && $ya['estado'] !== 'Activo') {
            throw new ErrorValidacion(['codigo' => "Ese alumno está en {$ya['estado']} y no sale en las listas. Primero cámbialo a Activo en Nómina."]);
        }
        if ($ya) {
            $v = array_merge($v, ['apellidos' => $ya['apellidos'], 'nombres' => $ya['nombres']]);
        } elseif ($error = erroresAlumno($v)) {
            throw new ErrorValidacion($error, 'Ese código no está en la nómina. Completa los datos para agregarlo.');
        }
        $alumno = $ya && $ya['estado'] !== null ? (int) $ya['id'] : insertarAlumno($v, $cohorte, $semestre, $porId);
        consulta('UPDATE usuarios SET alumno_id = ?, sin_lista = 0 WHERE id = ?', [$alumno, $usuarioId]);
        registrar($porId, 'vincular', 'usuarios', $usuarioId, $antes, ['alumno_id' => $alumno, 'sin_lista' => 0]);
    });
}

/** Crea la cuenta de una persona de la junta y la incluye en la nómina de su grado. Devuelve la clave temporal. */
function crearCuenta(array $datos, int $porId, array $semestre): string
{
    return transaccion(function () use ($datos, $porId, $semestre) {
        $ya = texto($datos, 'sin_lista') === '1' ? null : alumnoPorCodigo(limpiarAlumno($datos)['codigo'], (int) $semestre['id']);
        $datos['nombre'] = $ya ? "{$ya['nombres']} {$ya['apellidos']}" : trim(texto($datos, 'nombres') . ' ' . texto($datos, 'apellidos'));
        $clave = crearUsuario($datos, $porId, (int) $semestre['anio']);
        $id = (int) consulta('SELECT id FROM usuarios WHERE usuario = ?', [mb_strtolower(texto($datos, 'usuario'))])->fetchColumn();
        vincularAlumno($id, $datos, $semestre, $porId);
        return $clave;
    });
}

function cambiarActivo(int $id, bool $activo, int $porId): void
{
    if ($id === $porId) {
        throw new ErrorValidacion([], 'No puedes desactivar tu propia cuenta.');
    }
    if (!buscarUsuario($id)) {
        throw new ErrorValidacion([], 'La cuenta no existe.');
    }
    transaccion(function () use ($id, $activo, $porId) {
        consulta('UPDATE usuarios SET activo = ? WHERE id = ?', [(int) $activo, $id]);
        registrar($porId, $activo ? 'activar' : 'desactivar', 'usuarios', $id, null, null);
    });
}

function restablecerClave(int $id, int $porId): string
{
    if (!buscarUsuario($id)) {
        throw new ErrorValidacion([], 'La cuenta no existe.');
    }
    $clave = claveTemporal();
    transaccion(function () use ($id, $porId, $clave) {
        consulta(
            'UPDATE usuarios SET clave_hash = ?, debe_cambiar_clave = 1, intentos_fallidos = 0, bloqueado_hasta = NULL WHERE id = ?',
            [password_hash($clave, PASSWORD_DEFAULT), $id]
        );
        registrar($porId, 'restablecer clave', 'usuarios', $id, null, null);
    });
    return $clave;
}

function cambiarClave(array $usuario, string $actual, string $nueva, string $repetida): void
{
    $error = [];
    if (!password_verify($actual, $usuario['clave_hash'])) {
        $error['actual'] = 'La contraseña actual no es correcta.';
    }
    if (mb_strlen($nueva) < CLAVE_MINIMA || strlen($nueva) > 72) {
        $error['nueva'] = 'Usa entre ' . CLAVE_MINIMA . ' y 72 caracteres.';
    } elseif ($nueva === $actual) {
        $error['nueva'] = 'Elige una contraseña distinta de la actual.';
    } elseif ($nueva !== $repetida) {
        $error['repetida'] = 'Las contraseñas no coinciden.';
    }
    if ($error) {
        throw new ErrorValidacion($error);
    }
    transaccion(function () use ($usuario, $nueva) {
        consulta('UPDATE usuarios SET clave_hash = ?, debe_cambiar_clave = 0 WHERE id = ?', [password_hash($nueva, PASSWORD_DEFAULT), $usuario['id']]);
        registrar((int) $usuario['id'], 'cambiar clave', 'usuarios', (int) $usuario['id'], null, null);
    });
}
