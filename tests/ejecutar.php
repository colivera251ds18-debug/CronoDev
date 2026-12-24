<?php
// Pruebas de las reglas. Usa una base aparte que se borra y se vuelve a crear.
// Uso: php tests/ejecutar.php
declare(strict_types=1);

putenv('CRONODEV_DB_NOMBRE=cronodev_pruebas');
foreach (['base', 'fechas', 'semestres', 'eventos', 'usuarios'] as $f) {
    require __DIR__ . "/../src/$f.php";
}
conectar(false)->exec('DROP DATABASE IF EXISTS cronodev_pruebas');
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../bin/instalar.php') . ' prueba', $salida, $codigo);

$fallas = $total = 0;
function comprobar(string $que, bool $ok): void
{
    global $fallas, $total;
    $total++;
    if (!$ok) {
        $fallas++;
        echo "FALLA: $que\n";
    }
}
/** Campos con error, '' si el error es general, null si no hubo error. */
function errores(callable $f): ?string
{
    try {
        $f();
        return null;
    } catch (ErrorValidacion $e) {
        return implode(',', array_keys($e->campos));
    }
}

comprobar('la instalación termina bien', $codigo === 0);
comprobar('se crean las diez tablas', count(consulta('SHOW TABLES')->fetchAll()) === 10);
$u = consulta('SELECT * FROM usuarios')->fetch();
$uid = (int) $u['id'];

// Grados y semestres
comprobar('grados del primer semestre', array_map(fn($c) => nombreGrado($c, 2027, 1), cohortes(2027)) === ['2027-ciclo I', '2026-ciclo III', '2025-ciclo V']);
comprobar('en agosto el grado avanza y conserva su cohorte', nombreGradoEnFecha(2025, '2027-08-10') === '2025-ciclo VI');
comprobar('antes de marzo rige el semestre I', semestreVigente('2026-12-24')['numero'] == 1);
comprobar('en agosto rige el semestre II', semestreVigente('2027-08-01')['numero'] == 2);

// Eventos
$base = ['titulo' => 'Pasacalle', 'etiqueta' => 'PASACALLE', 'fecha_inicio' => '2027-03-18', 'fecha_fin' => '2027-03-19', 'hora_inicio' => '08:30',
    'hora_fin' => '11:30', 'lugar' => 'Puerta principal', 'indicaciones' => '', 'asistencia' => 'Obligatoria', 'cohortes' => ['2027', '2026']];
$guardar = fn(?int $id, array $cambio, bool $pub = true) => guardarEvento($id, array_merge($base, $cambio), $pub, $uid, 2027);
comprobar('publicar exige los datos completos', errores(fn() => $guardar(null, ['titulo' => '', 'hora_inicio' => '', 'lugar' => '', 'cohortes' => []])) === 'titulo,hora_inicio,lugar,cohortes');
comprobar('un borrador puede estar incompleto', errores(fn() => $guardar(null, ['hora_inicio' => '', 'hora_fin' => '', 'lugar' => '', 'cohortes' => []], false)) === null);
comprobar('fecha inexistente', errores(fn() => $guardar(null, ['fecha_inicio' => '2027-02-30'])) === 'fecha_inicio');
comprobar('fecha de otro año', errores(fn() => $guardar(null, ['fecha_inicio' => '2026-03-18'])) === 'fecha_inicio');
comprobar('el fin no puede ser antes del inicio', errores(fn() => $guardar(null, ['fecha_fin' => '2027-03-01'])) === 'fecha_fin');
comprobar('la hora de fin va después', errores(fn() => $guardar(null, ['hora_fin' => '08:30'])) === 'hora_fin');
comprobar('un grado ajeno no cuenta', errores(fn() => $guardar(null, ['cohortes' => ['2020']])) === 'cohortes');

$id = $guardar(null, []);
$e = buscarEvento($id);
comprobar('se guarda publicado y con sus grados', $e['estado'] === 'Publicado' && $e['cohortes'] === [2027, 2026]);
comprobar('publicar por primera vez no genera aviso', avisosDeEvento($id) === []);
$guardar($id, ['titulo' => 'Pasacalle de integración']);
comprobar('cambiar el nombre no pide motivo ni avisa', avisosDeEvento($id) === []);
comprobar('cambiar la fecha pide motivo', errores(fn() => $guardar($id, ['fecha_inicio' => '2027-03-22', 'fecha_fin' => ''])) === 'motivo');
comprobar('y sin motivo no cambia nada', buscarEvento($id)['fecha_inicio'] === '2027-03-18');
$guardar($id, ['fecha_inicio' => '2027-03-22', 'fecha_fin' => '', 'motivo' => 'Lluvia'], false);
$av = avisosDeEvento($id);
comprobar('con motivo publica el aviso', count($av) === 1 && str_contains($av[0]['mensaje'], 'lun 22 de marzo') && $av[0]['vigente_hasta'] === '2027-03-22');
comprobar('un publicado no vuelve a borrador', buscarEvento($id)['estado'] === 'Publicado');

$fer = $guardar(null, ['etiqueta' => 'FER', 'cohortes' => [], 'lugar' => '', 'hora_inicio' => '', 'hora_fin' => '', 'asistencia' => 'Obligatoria']);
$e = buscarEvento($fer);
comprobar('un feriado vale para todos y no lleva lista', $e['cohortes'] === [2027, 2026, 2025] && $e['asistencia'] === 'Sin lista');

$b = $guardar(null, [], false);
comprobar('el público no recibe borradores', !in_array($b, array_column(buscarEventos('2027-01-01', '2027-12-31', false), 'id')));
comprobar('un borrador no se cancela', errores(fn() => cancelarEvento($b, ['motivo' => 'x'], $uid)) === '');
eliminarBorrador($b, $uid);
comprobar('un borrador se elimina', buscarEvento($b) === null);
comprobar('un publicado no se elimina', errores(fn() => eliminarBorrador($id, $uid)) === '');

$conLista = $guardar(null, []);
consulta("INSERT INTO listas (evento_id, cohorte, fecha, estado) VALUES (?, 2027, '2027-03-18', 'Cerrada')", [$conLista]);
comprobar('con lista cerrada no cambia la fecha', errores(fn() => $guardar($conLista, ['fecha_fin' => '', 'motivo' => 'x'])) === '');
comprobar('con lista cerrada sí cambia el nombre', errores(fn() => $guardar($conLista, ['titulo' => 'Otro'])) === null);
comprobar('con lista cerrada no se cancela', errores(fn() => cancelarEvento($conLista, ['motivo' => 'x'], $uid)) === '');

comprobar('cancelar pide motivo', errores(fn() => cancelarEvento($id, [], $uid)) === 'motivo');
cancelarEvento($id, ['motivo' => 'Paro'], $uid);
comprobar('cancelado ya no se edita', errores(fn() => $guardar($id, [])) === '');
$vig = avisosVigentes('2027-03-01');
comprobar('se muestra solo el último aviso del evento', count($vig) === 1 && $vig[0]['motivo'] === 'Paro');
comprobar('el aviso vence', avisosVigentes('2027-03-23') === []);

// Cuentas
comprobar('la junta de semestre necesita un grado', errores(fn() => crearUsuario(['usuario' => 'abc', 'nombre' => 'A', 'rol' => 'junta_semestre'], $uid, 2027)) === 'cohorte');
$clave = crearUsuario(['usuario' => 'Delegado.1', 'nombre' => 'D', 'rol' => 'junta_semestre', 'cohorte' => '2027'], $uid, 2027);
comprobar('usuario repetido', errores(fn() => crearUsuario(['usuario' => 'delegado.1', 'nombre' => 'D', 'rol' => 'junta_carrera'], $uid, 2027)) === 'usuario');
$d = autenticar('delegado.1', $clave);
comprobar('ingresa con la clave temporal', $d !== null && (int) $d['debe_cambiar_clave'] === 1);
for ($i = 0; $i < MAX_INTENTOS; $i++) {
    autenticar('delegado.1', 'mala');
}
comprobar('tras 5 fallos espera, aun con la clave correcta', autenticar('delegado.1', $clave) === null);
consulta('UPDATE usuarios SET bloqueado_hasta = NOW() - INTERVAL 1 SECOND WHERE id = ?', [$d['id']]);
comprobar('al vencer el bloqueo vuelve a ingresar', autenticar('delegado.1', $clave) !== null);
comprobar('clave nueva corta', errores(fn() => cambiarClave($d, $clave, 'corta', 'corta')) === 'nueva');
cambiarClave($d, $clave, 'una-clave-larga', 'una-clave-larga');
comprobar('ingresa con la clave nueva', autenticar('delegado.1', 'una-clave-larga') !== null && autenticar('delegado.1', $clave) === null);
cambiarActivo((int) $d['id'], false, $uid);
comprobar('una cuenta desactivada no ingresa', autenticar('delegado.1', 'una-clave-larga') === null);
comprobar('nadie se desactiva a sí mismo', errores(fn() => cambiarActivo($uid, false, $uid)) === '');
comprobar('el historial no guarda claves', !consulta("SELECT 1 FROM historial WHERE CONCAT(IFNULL(valor_nuevo,''), IFNULL(valor_anterior,'')) LIKE '%clave%'")->fetch());

conectar(false)->exec('DROP DATABASE cronodev_pruebas');
echo $fallas ? "$fallas de $total comprobaciones fallaron.\n" : "Las $total comprobaciones pasaron.\n";
exit($fallas ? 1 : 0);
