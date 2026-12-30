<?php
// Pruebas de las reglas. Usa una base aparte que se borra y se vuelve a crear.
// Uso: php tests/ejecutar.php
declare(strict_types=1);

putenv('CRONODEV_DB_NOMBRE=cronodev_pruebas');
foreach (['base', 'fechas', 'semestres', 'eventos', 'usuarios', 'nomina', 'listas'] as $f) {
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
    'hora_fin' => '11:30', 'lugar' => 'Puerta principal', 'punto_encuentro' => 'Patio central', 'indicaciones' => '', 'asistencia' => 'Obligatoria', 'cohortes' => ['2027', '2026']];
$guardar = fn(?int $id, array $cambio, bool $pub = true) => guardarEvento($id, array_merge($base, $cambio), $pub, $uid, 2027);
comprobar('publicar exige los datos completos', errores(fn() => $guardar(null, ['titulo' => '', 'hora_inicio' => '', 'lugar' => '', 'punto_encuentro' => '', 'cohortes' => []])) === 'titulo,hora_inicio,lugar,punto_encuentro,cohortes');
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
$guardar($id, ['fecha_inicio' => '2027-03-22', 'fecha_fin' => '', 'punto_encuentro' => 'Biblioteca', 'motivo' => 'Obras']);
comprobar('cambiar el punto de encuentro también avisa', str_contains(avisosDeEvento($id)[0]['mensaje'], 'nuevo punto de encuentro, Biblioteca'));
comprobar('asistencia solo admite las tres opciones', errores(fn() => $guardar(null, ['asistencia' => 'Opcional'])) === 'asistencia');
comprobar('un publicado no vuelve a borrador', buscarEvento($id)['estado'] === 'Publicado');

$fer = $guardar(null, ['etiqueta' => 'FER', 'cohortes' => [], 'lugar' => '', 'hora_inicio' => '', 'hora_fin' => '', 'asistencia' => 'Obligatoria']);
$e = buscarEvento($fer);
comprobar('un feriado vale para todos y no lleva lista', $e['cohortes'] === [2027, 2026, 2025] && $e['asistencia'] === 'Sin observación' && $e['punto_encuentro'] === '');
$conm = $guardar(null, ['etiqueta' => 'CONM', 'cohortes' => [], 'lugar' => '', 'hora_inicio' => '', 'hora_fin' => '', 'asistencia' => 'Obligatoria']);
$e = buscarEvento($conm);
comprobar('una conmemoración vale para todos y no lleva lista', $e['etiqueta'] === 'CONM' && $e['estado'] === 'Publicado' && $e['cohortes'] === [2027, 2026, 2025] && $e['asistencia'] === 'Sin observación' && $e['hora_inicio'] === '');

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

// Nómina
$sem = semestreVigente('2027-03-01');
$todos = cohortes(2027);
$al = ['codigo' => ' a-01 ', 'apellidos' => 'Quispe  Ñahui', 'nombres' => "D'Angelo José", 'estado' => ''];
$agregar = fn(array $c, int $grado = 2027, ?int $id = null, array $g = [2027]) => guardarAlumno($id, array_merge($al, $c), $grado, $sem, $uid, $g);
$a1 = $agregar([]);
$x = buscarAlumno($a1, (int) $sem['id']);
comprobar('se limpian los datos y queda activo en su ciclo', [$x['codigo'], $x['apellidos'], $x['estado'], (int) $x['ciclo']] === ['A-01', 'Quispe Ñahui', 'Activo', 1]);
comprobar('el código no se repite, ni en otro grado', errores(fn() => $agregar(['codigo' => 'A-01'], 2026, null, $todos)) === 'codigo');
comprobar('datos incompletos', errores(fn() => $agregar(['codigo' => '', 'apellidos' => '', 'nombres' => '=1+1', 'estado' => 'Otro'])) === 'codigo,apellidos,nombres,estado');
comprobar('una junta de semestre no toca otro grado', errores(fn() => $agregar(['codigo' => 'B-01'], 2026)) === '');
$otro = $agregar(['codigo' => 'B-01'], 2026, null, $todos);
comprobar('ni edita a un alumno de otro grado', errores(fn() => $agregar(['codigo' => 'B-02'], 2027, $otro)) === '');
comprobar('ni lo elimina', errores(fn() => eliminarAlumno($otro, 2027, $sem, $uid, [2027])) === '');

$filas = leerCsv(mb_convert_encoding("Código;Nombres;Apellidos\r\nA-02;Ana;Ñaupari\r\n\r\nA-02;Eva;Díaz\r\nA-01;Leo;Paz\r\nA-03;;Paz\r\n", 'Windows-1252', 'UTF-8'));
$rev = revisarImportacion($filas, 2027, $sem);
comprobar('lee un CSV de Excel con sus columnas y tildes', count($rev['validos']) === 1 && $rev['validos'][0]['apellidos'] === 'Ñaupari');
comprobar('explica cada fila rechazada', array_column($rev['rechazados'], 'fila') === [4, 5, 6] && str_contains($rev['rechazados'][0]['motivo'], 'se repite') && str_contains($rev['rechazados'][1]['motivo'], 'registrado'));
comprobar('importa solo las válidas', importarAlumnos($filas, 2027, $sem, $uid, [2027]) === 1 && importarAlumnos($filas, 2027, $sem, $uid, [2027]) === 0);
comprobar('acepta comas y archivo sin cabecera', leerCsv("X-1,Paz,Ana\n")[0]['nombres'] === 'Ana');
comprobar('rechaza un CSV sin las columnas', errores(fn() => leerCsv("codigo,nombre\n1,Ana\n")) === 'archivo');
comprobar('rechaza un CSV vacío', errores(fn() => leerCsv("\n")) === 'archivo');
comprobar('códigos numéricos repetidos', count(revisarImportacion(leerCsv("20270001,Paz,Ana\n20270001,Paz,Eva\n"), 2027, $sem)['validos']) === 1);
comprobar('lo exportado se puede volver a leer', leerCsv(csvNomina(alumnosDeGrado(2027, (int) $sem['id'])))[0]['codigo'] === 'A-02');
$a3 = $agregar(['codigo' => 'A-03']);
$ret = $agregar(['codigo' => 'A-04', 'estado' => 'Retirado']);

// Pase de lista
$evl = $guardar(null, ['titulo' => 'Con lista']);
$abrir = fn(int $grado = 2027, string $dia = '2027-03-18', array $g = [2027], string $hoy = '2027-03-18') => abrirLista($evl, $grado, $dia, $uid, $g, $hoy);
comprobar('no se abre antes del día', errores(fn() => $abrir(2027, '2027-03-19')) === '');
comprobar('no se abre fuera del evento', errores(fn() => $abrir(2027, '2027-03-17')) === '');
comprobar('no se abre para un grado que no participa', errores(fn() => $abrir(2025, '2027-03-18', $todos)) === '');
comprobar('no se abre la lista de otro grado', errores(fn() => $abrir(2026)) === '');
$sin = $guardar(null, ['asistencia' => 'Sin observación']);
comprobar('sin observación no lleva lista', errores(fn() => abrirLista($sin, 2027, '2027-03-18', $uid, [2027], '2027-03-18')) === '');
$li = $abrir();
comprobar('abrir dos veces da la misma lista', $abrir() === $li);
$est = fn() => array_column(alumnosDeLista($li), 'estado', 'codigo');
comprobar('solo entran los activos, pendientes', $est() == ['A-01' => null, 'A-02' => null, 'A-03' => null]);
$a2 = (int) consulta("SELECT id FROM alumnos WHERE codigo = 'A-02'")->fetchColumn();
$marcar = fn(array $m, array $h = [], array $g = [2027]) => marcarAsistencias($li, $m, $h, $uid, $g);
$guardar($evl, ['titulo' => 'Con lista', 'hora_fin' => '12:00', 'motivo' => 'x']);
comprobar('cambiar la hora conserva la lista abierta', buscarLista($li) !== null);
$marcar([$a1 => 'Asistió', $otro => 'Asistió']);
comprobar('marca y pasa por alto a quien no está en la lista', $est()['A-01'] === 'Asistió' && count($est()) === 3);
comprobar('una marca inventada no se guarda', errores(fn() => $marcar([$a1 => 'Justificado'])) === '' && $est()['A-01'] === 'Asistió');
comprobar('no marca la lista de otro grado', errores(fn() => $marcar([$a1 => 'Falta'], [], [2026])) === '');
$marcar([$a1 => 'Falta'], [$a1 => 600]);
comprobar('una marca vieja sin conexión no pisa a la reciente', $est()['A-01'] === 'Asistió');
$marcar([$a1 => 'Falta']);
$marcar([$a1 => 'Asistió']);
comprobar('se corrige y queda en el historial', $est()['A-01'] === 'Asistió' && count(consulta("SELECT 1 FROM historial WHERE accion = 'corregir'")->fetchAll()) === 2);
comprobar('con marcas no cambia la fecha del evento', errores(fn() => $guardar($evl, ['titulo' => 'Con lista', 'hora_fin' => '12:00', 'fecha_fin' => '', 'motivo' => 'x'])) === '');
comprobar('un alumno con asistencias no se elimina', errores(fn() => eliminarAlumno($a1, 2027, $sem, $uid, [2027])) === '');
eliminarAlumno($a3, 2027, $sem, $uid, [2027]);
comprobar('uno sin asistencias sí, y sale de la lista', array_keys($est()) === ['A-02', 'A-01']);
$agregar(['codigo' => 'A-05']);
comprobar('si la lista cambió, el cierre se vuelve a confirmar', errores(fn() => cerrarLista($li, 1, $uid, [2027])) === '' && buscarLista($li)['estado'] === 'Abierta');
cerrarLista($li, 2, $uid, [2027]);
comprobar('al cerrar, los pendientes pasan a Falta', $est() == ['A-01' => 'Asistió', 'A-02' => 'Falta', 'A-05' => 'Falta']);
comprobar('cerrada ya no se marca', errores(fn() => $marcar([$a2 => 'Asistió'])) === '');
comprobar('la junta de semestre no reabre', errores(fn() => reabrirLista($li, ['id' => $uid, 'rol' => 'junta_semestre'])) === '');
$fila = listasHasta('2027-03-18', [2027], [buscarEvento($evl)]);
comprobar('el listado muestra solo hasta hoy, con sus totales', count($fila) === 1 && (int) $fila[0]['lista']['faltas'] === 2);
reabrirLista($li, ['id' => $uid, 'rol' => 'junta_carrera']);
$marcar([$a2 => 'Asistió'], [$a2 => 600]);
comprobar('al reabrir, las faltas automáticas vuelven a pendiente', $est() == ['A-01' => 'Asistió', 'A-02' => 'Asistió', 'A-05' => null]);
marcarPendientes($li, $uid, [2027]);
comprobar('marcar a los pendientes', !array_diff($est(), ['Asistió']));
$li2 = $abrir(2026, '2027-03-18', $todos);
$evs = $guardar(null, ['titulo' => 'Sin marcas']);
$li3 = abrirLista($evs, 2027, '2027-03-18', $uid, [2027], '2027-03-18');
$guardar($evs, ['titulo' => 'Sin marcas', 'fecha_inicio' => '2027-04-01', 'fecha_fin' => '', 'motivo' => 'x']);
comprobar('una lista sin marcas no impide cambiar la fecha', buscarLista($li3) === null && buscarEvento($evs)['fecha_inicio'] === '2027-04-01');
cancelarEvento($evl, ['motivo' => 'x'], $uid);
comprobar('la lista de un evento cancelado ya no se usa', buscarLista($li) === null);

// Semestres y paso de ciclo
$reg = fn(int $a, int $n, string $i, string $f, ?int $id = null) => guardarSemestre($id, ['anio' => (string) $a, 'numero' => (string) $n, 'fecha_inicio' => $i, 'fecha_fin' => $f], $uid);
comprobar('solo se registra el semestre que sigue', errores(fn() => $reg(2028, 2, '2028-08-01', '2028-12-31')) === 'anio');
comprobar('un semestre no se repite', errores(fn() => $reg(2027, 1, '2027-03-01', '2027-07-31')) === 'anio');
comprobar('las fechas son de su año y en orden', errores(fn() => $reg(2028, 1, '2027-03-01', '2028-07-31')) === 'fecha_inicio' && errores(fn() => $reg(2028, 1, '2028-07-31', '2028-03-01')) === 'fecha_fin');
$s2 = semestreVigente('2027-08-01');
comprobar('los semestres de un año no se cruzan', errores(fn() => $reg(2027, 2, '2027-07-15', '2027-12-31', (int) $s2['id'])) === 'fecha_inicio');
$s28 = $reg(2028, 1, '2028-03-01', '2028-07-31');
$reg(2026, 2, '2026-08-01', '2026-12-31');
comprobar('se registran el siguiente y uno pasado', aniosRegistrados() === [2028, 2027, 2026]);
comprobar('el ciclo cambia el día que empieza el semestre', semestreVigente('2027-07-31')['numero'] == 1 && semestreVigente('2027-08-01')['numero'] == 2);
comprobar('al terminar el año rige el primero del siguiente', (int) semestreVigente('2028-01-05')['id'] === $s28 && semestreVigente('2027-12-31')['anio'] == 2027);
$reg(2027, 2, '2027-08-09', '2027-12-31', (int) $s2['id']);
comprobar('en las vacaciones de medio año sigue el ciclo anterior', semestreVigente('2027-08-05')['numero'] == 1 && nombreGradoEnFecha(2027, '2027-08-05') === '2027-ciclo I' && nombreGradoEnFecha(2027, '2027-08-09') === '2027-ciclo II');
$n1 = count(consulta('SELECT 1 FROM matriculas WHERE semestre_id = ?', [$sem['id']])->fetchAll());
comprobar('todos pasan de ciclo una sola vez', $n1 > 0 && pasarDeCiclo($s2) === $n1 && pasarDeCiclo($s2) === 0);
$x = buscarAlumno($a1, (int) $s2['id']);
comprobar('del ciclo I al II, con su historial', (int) $x['ciclo'] === 2 && (int) buscarAlumno($a1, (int) $sem['id'])['ciclo'] === 1);
comprobar('se conserva el estado', buscarAlumno($ret, (int) $s2['id'])['estado'] === 'Retirado');
$quinto = guardarAlumno(null, ['codigo' => 'E-01', 'apellidos' => 'Paz', 'nombres' => 'Eva'], 2025, $s2, $uid, $todos);
$enero = semestreVigente('2028-03-01');
pasarDeCiclo($enero);
comprobar('del ciclo II al III, y quien terminó el VI ya no pasa', (int) buscarAlumno($a1, $s28)['ciclo'] === 3 && buscarAlumno($quinto, $s28) === null);
$ag = $guardar(null, ['titulo' => 'De agosto', 'fecha_inicio' => '2027-08-10', 'fecha_fin' => '']);
comprobar('en agosto se puede llamar lista', errores(fn() => abrirLista($ag, 2027, '2027-08-10', $uid, [2027], '2027-08-10')) === null);
$pas = semestreDeFecha('2026-09-01');
$otra = guardarAlumno(null, ['codigo' => 'B-01', 'apellidos' => 'Quispe', 'nombres' => 'José'], 2026, $pas, $uid, cohortes(2026));
comprobar('un alumno conocido se suma a un semestre pasado con su mismo registro', $otra === $otro && (int) buscarAlumno($otro, (int) $pas['id'])['ciclo'] === 2);
comprobar('pero no dos veces', errores(fn() => guardarAlumno(null, ['codigo' => 'B-01', 'apellidos' => 'Quispe', 'nombres' => 'José'], 2026, $pas, $uid, cohortes(2026))) === 'codigo');

// Las juntas en las listas
$cuenta = fn(array $c) => crearCuenta($c + ['usuario' => 'sub.1', 'nombres' => 'Rosa', 'apellidos' => 'Luna', 'codigo' => 'J-01', 'rol' => 'junta_semestre', 'cohorte' => '2027'], $uid, $sem);
comprobar('la cuenta de una junta pide su código de alumno', errores(fn() => $cuenta(['codigo' => ''])) === 'codigo' && !consulta("SELECT 1 FROM usuarios WHERE usuario = 'sub.1'")->fetch());
$cuenta([]);
$rosa = alumnoPorCodigo('J-01', (int) $sem['id']);
comprobar('al crearla, la persona entra a la nómina de su grado', $rosa['estado'] === 'Activo' && (int) $rosa['cohorte'] === 2027);
$evj = $guardar(null, ['titulo' => 'Con junta']);
$lj = abrirLista($evj, 2027, '2027-03-18', $uid, [2027], '2027-03-18');
comprobar('y aparece en la lista', in_array('J-01', array_column(alumnosDeLista($lj), 'codigo'), true));
$cuenta(['usuario' => 'pres.1', 'codigo' => 'B-01', 'nombres' => '', 'apellidos' => '', 'rol' => 'junta_carrera', 'cohorte' => '2026']);
$pres = consulta("SELECT * FROM usuarios WHERE usuario = 'pres.1'")->fetch();
comprobar('la junta de carrera se enlaza con un alumno existente', (int) $pres['alumno_id'] === $otro && $pres['nombre'] !== '');
comprobar('un alumno no tiene dos cuentas', errores(fn() => $cuenta(['usuario' => 'sub.2'])) === 'codigo');
comprobar('ni una cuenta apunta a otro grado', errores(fn() => $cuenta(['usuario' => 'sub.2', 'codigo' => 'B-01'])) === 'codigo');
comprobar('quien integra una junta no se elimina de la nómina', errores(fn() => eliminarAlumno((int) $rosa['id'], 2027, $sem, $uid, [2027])) === '');
comprobar('un alumno retirado no se enlaza a una junta', errores(fn() => $cuenta(['usuario' => 'sub.2', 'codigo' => 'A-04'])) === 'codigo');
$antes = count(consulta('SELECT 1 FROM alumnos')->fetchAll());
$cuenta(['usuario' => 'tecnica', 'codigo' => '', 'apellidos' => '', 'rol' => 'junta_carrera', 'sin_lista' => '1']);
comprobar('una cuenta técnica no va en las listas', count(consulta('SELECT 1 FROM alumnos')->fetchAll()) === $antes && consulta("SELECT sin_lista FROM usuarios WHERE usuario = 'tecnica'")->fetchColumn() == 1);
vincularAlumno($uid, ['codigo' => 'P-01', 'nombres' => 'Luis', 'apellidos' => 'Rey', 'cohorte' => '2025'], $sem, $uid);
comprobar('una cuenta anterior se enlaza después', alumnoPorCodigo('P-01', (int) $sem['id'])['estado'] === 'Activo');

conectar(false)->exec('DROP DATABASE cronodev_pruebas');
echo $fallas ? "$fallas de $total comprobaciones fallaron.\n" : "Las $total comprobaciones pasaron.\n";
exit($fallas ? 1 : 0);
