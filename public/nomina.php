<?php
require __DIR__ . '/../src/web.php';

$u = exigirSesion();
$sem = semestreVigente();
pasarDeCiclo($sem);
if ($u['rol'] === 'junta_carrera') {
    foreach (semestres() as $s) {
        if ("{$s['anio']}-{$s['numero']}" === (texto($_POST, 'semestre') ?: texto($_GET, 'semestre'))) {
            $sem = $s;
        }
    }
}
$clave = "{$sem['anio']}-{$sem['numero']}";
$anio = (int) $sem['anio'];
$grados = gradosPermitidos($u, $anio);
$pedido = (int) (texto($_POST, 'grado') ?: texto($_GET, 'grado'));
if ($pedido && !in_array($pedido, $grados, true)) {
    mostrarError(403, 'Tu cuenta no gestiona ese grado.');
}
$grado = $pedido ?: $grados[0];
$nombre = nombreGrado($grado, $anio, (int) $sem['numero']);
$volver = "nomina.php?semestre=$clave&grado=$grado";
$errores = [];
$general = '';
$ficha = null; // alumno del formulario; null = formulario vacío
$panel = '';   // en el celular, el panel que se abre en lugar de la lista

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST) {
        mostrarError(413, 'El archivo es demasiado grande. Usa un CSV de hasta 1 MB.');
    }
    verificarCsrf();
    $id = (int) texto($_POST, 'id') ?: null;
    $accion = texto($_POST, 'accion');
    try {
        switch ($accion) {
            case 'guardar':
                guardarAlumno($id, $_POST, $grado, $sem, (int) $u['id'], $grados);
                mensaje($id ? 'Alumno actualizado.' : "Alumno agregado a $nombre.");
                ir($volver . ($id ? '' : '&nuevo=1'));
            case 'eliminar':
                eliminarAlumno((int) $id, $grado, $sem, (int) $u['id'], $grados);
                mensaje('Alumno eliminado de la nómina.');
                ir($volver);
            case 'revisar':
                $archivo = $_FILES['archivo'] ?? null;
                if (!is_array($archivo) || $archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
                    throw new ErrorValidacion(['archivo' => 'Elige un archivo CSV de hasta 1 MB.']);
                }
                if ($archivo['size'] > 1048576) {
                    throw new ErrorValidacion(['archivo' => 'El archivo pesa más de 1 MB.']);
                }
                $_SESSION['importacion'] = ['grado' => $grado, 'semestre' => $clave, 'filas' => leerCsv(file_get_contents($archivo['tmp_name']))];
                ir("$volver&importar=1");
            case 'importar':
                $imp = $_SESSION['importacion'] ?? null;
                if (!$imp || $imp['grado'] !== $grado || $imp['semestre'] !== $clave) {
                    throw new ErrorValidacion(['archivo' => 'Vuelve a elegir el archivo.']);
                }
                $n = importarAlumnos($imp['filas'], $grado, $sem, (int) $u['id'], $grados);
                unset($_SESSION['importacion']);
                mensaje($n === 1 ? "Se importó 1 alumno a $nombre." : "Se importaron $n alumnos a $nombre.");
                ir($volver);
            case 'descartar':
                unset($_SESSION['importacion']);
                ir("$volver&importar=1");
        }
        ir($volver);
    } catch (ErrorValidacion $ex) {
        $errores = $ex->campos;
        $general = $ex->getMessage();
        $panel = in_array($accion, ['guardar', 'eliminar'], true) ? 'ficha' : 'importar';
        if ($panel === 'ficha') {
            $guardado = $id ? buscarAlumno($id, (int) $sem['id']) : null;
            $ficha = $accion === 'eliminar' && $guardado ? $guardado : ['id' => $id] + limpiarAlumno($_POST);
        }
    }
} elseif (isset($_GET['id'])) {
    $ficha = buscarAlumno((int) texto($_GET, 'id'), (int) $sem['id']);
    if (!$ficha || (int) $ficha['cohorte'] !== $grado) {
        mostrarError(404, 'Ese alumno no está en este grado.');
    }
    $panel = 'ficha';
} elseif (isset($_GET['nuevo'])) {
    $panel = 'ficha';
} elseif (isset($_GET['importar'])) {
    $panel = 'importar';
}

$alumnos = alumnosDeGrado($grado, (int) $sem['id']);
if (isset($_GET['exportar'])) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="nomina-' . $grado . '-semestre-' . $anio . '-' . $sem['numero'] . '.csv"');
    header('Cache-Control: no-store');
    echo csvNomina($alumnos);
    exit;
}
$ficha ??= ['id' => null, 'codigo' => '', 'apellidos' => '', 'nombres' => '', 'estado' => 'Activo'];
$imp = $_SESSION['importacion'] ?? null;
$revision = $imp && $imp['grado'] === $grado && $imp['semestre'] === $clave ? revisarImportacion($imp['filas'], $grado, $sem) : null;
$activos = count(array_filter($alumnos, fn($a) => $a['estado'] === 'Activo'));
$cuantos = fn(int $n, string $uno, string $varios) => $n . ' ' . ($n === 1 ? $uno : $varios);

header('Cache-Control: no-store');
cabecera('Nómina', 'nomina.php');
?>
<div class="titulo">
  <div><h1>Nómina</h1><p class="suave"><?= e($cuantos(count($alumnos), 'alumno', 'alumnos') . " en $nombre, " . $cuantos($activos, 'activo', 'activos')) ?></p></div>
  <div class="grupo">
    <?php if ($alumnos): ?><a class="boton" href="<?= e($volver) ?>&amp;exportar=1">Exportar</a><?php endif ?>
    <a class="boton solo-celular" href="<?= e($volver) ?>&amp;importar=1">Importar CSV</a>
    <a class="boton principal" href="<?= e($volver) ?>&amp;nuevo=1">Agregar alumno</a>
  </div>
</div>
<?php if ($u['rol'] === 'junta_carrera'): ?>
<form class="filtros" method="get" action="nomina.php">
  <label>Semestre <select name="semestre"><?php foreach (array_reverse(semestres()) as $s): $k = "{$s['anio']}-{$s['numero']}" ?>
    <option value="<?= e($k) ?>"<?= $k === $clave ? ' selected' : '' ?>><?= e($s['anio'] . ' ' . ROMANOS[(int) $s['numero']]) ?></option><?php endforeach ?></select></label>
  <button>Ver</button> <a class="boton" href="semestres.php">Semestres</a>
</form>
<?php endif ?>
<?php if (count($grados) > 1): ?>
<div class="grupo" aria-label="Grado">
  <?php foreach ($grados as $c): ?><a class="opcion" href="nomina.php?semestre=<?= $clave ?>&amp;grado=<?= $c ?>"<?= $c === $grado ? ' aria-current="true"' : '' ?>><?= e(nombreGrado($c, $anio, (int) $sem['numero'])) ?></a><?php endforeach ?>
</div>
<?php endif ?>
<div class="columnas <?= $panel ? 'con-panel' : 'sin-panel' ?>">
  <section class="listado" aria-label="Alumnos">
    <?php if ($alumnos): ?><label>Buscar por código o nombre <input type="search" data-buscar="#alumnos" autocomplete="off"></label><?php endif ?>
    <ul class="lista" id="alumnos">
      <?php foreach ($alumnos as $a): ?>
      <li class="alumno<?= $ficha['id'] == $a['id'] ? ' elegida' : '' ?>" data-texto="<?= e("{$a['codigo']} {$a['apellidos']} {$a['nombres']}") ?>">
        <span class="codigo"><?= e($a['codigo'] . ($a['usuario_id'] ? ', ' . ($a['cargo'] !== '' ? $a['cargo'] : 'junta') : '')) ?></span>
        <strong class="nombre"><?= e("{$a['apellidos']}, {$a['nombres']}") ?></strong>
        <span class="estado <?= strtolower($a['estado']) ?>"><?= e($a['estado']) ?></span>
        <a class="boton" href="<?= e($volver) ?>&amp;id=<?= $a['id'] ?>" aria-label="Editar a <?= e("{$a['nombres']} {$a['apellidos']}") ?>">Editar</a>
      </li>
      <?php endforeach ?>
      <?php if (!$alumnos): ?><li class="vacia">Este grado todavía no tiene alumnos. Agrégalos uno por uno o impórtalos desde un CSV.</li><?php endif ?>
      <li class="vacia" data-sin-resultados hidden>Ningún alumno coincide.</li>
    </ul>
  </section>

  <div class="paneles">
    <section class="caja panel<?= $panel === 'importar' ? ' solo-pc' : '' ?>">
      <div class="titulo"><h2><?= $ficha['id'] ? 'Editar alumno' : 'Agregar alumno' ?></h2><?php if ($panel === 'ficha'): ?><a class="boton" href="<?= e($volver) ?>">Cerrar</a><?php endif ?></div>
      <?php if ($general && $panel === 'ficha'): ?><p class="error" role="alert"><?= e($general) ?></p><?php endif ?>
      <form method="post" action="nomina.php" data-confirma novalidate>
        <?= csrf() ?><input type="hidden" name="semestre" value="<?= $clave ?>"><input type="hidden" name="grado" value="<?= $grado ?>"><input type="hidden" name="id" value="<?= e($ficha['id']) ?>">
        <?php foreach (['codigo' => 'Código', 'apellidos' => 'Apellidos', 'nombres' => 'Nombres'] as $k => $n): ?>
        <label><?= $n ?> <input name="<?= $k ?>" maxlength="<?= $k === 'codigo' ? 20 : 80 ?>" autocomplete="off" value="<?= e($ficha[$k]) ?>"<?= invalido($errores, $k) ?>><?= errorCampo($errores, $k) ?></label>
        <?php endforeach ?>
        <label>Estado <select name="estado"<?= invalido($errores, 'estado') ?>><?php foreach (ESTADOS_ALUMNO as $s): ?><option<?= $ficha['estado'] === $s ? ' selected' : '' ?>><?= $s ?></option><?php endforeach ?></select><?= errorCampo($errores, 'estado') ?></label>
        <p class="suave">Solo los alumnos activos aparecen al llamar lista.</p>
        <div class="grupo acciones">
          <button class="principal" name="accion" value="guardar">Guardar</button>
          <?php if ($ficha['id']): ?><button class="peligro" name="accion" value="eliminar" data-confirmar="¿Eliminar a este alumno de la nómina? Úsalo solo si se registró por error.">Eliminar</button><?php endif ?>
        </div>
      </form>
    </section>

    <section class="caja panel<?= $panel === 'ficha' ? ' solo-pc' : '' ?>">
      <div class="titulo"><h2>Importar CSV</h2><?php if ($panel === 'importar'): ?><a class="boton solo-celular" href="<?= e($volver) ?>">Cerrar</a><?php endif ?></div>
      <?php if ($revision): $v = count($revision['validos']) ?>
      <p><strong><?= e($cuantos($v, 'alumno listo', 'alumnos listos')) ?></strong> para importar a <?= e($nombre) ?>.</p>
      <?php if ($v): ?><details><summary>Ver los alumnos</summary><ul class="lista"><?php foreach ($revision['validos'] as $a): ?><li class="vacia"><?= e("{$a['codigo']} · {$a['apellidos']}, {$a['nombres']}" . ($a['estado'] !== 'Activo' ? " ({$a['estado']})" : '')) ?></li><?php endforeach ?></ul></details><?php endif ?>
      <?php if ($revision['rechazados']): ?>
      <div class="aviso"><strong><?= e($cuantos(count($revision['rechazados']), 'fila no se importará', 'filas no se importarán')) ?></strong>
        <ul><?php foreach ($revision['rechazados'] as $r): ?><li>Fila <?= (int) $r['fila'] ?><?= $r['codigo'] !== '' ? ', ' . e($r['codigo']) : '' ?>. <?= e($r['motivo']) ?></li><?php endforeach ?></ul></div>
      <?php endif ?>
      <form method="post" action="nomina.php" class="grupo"><?= csrf() ?><input type="hidden" name="semestre" value="<?= $clave ?>"><input type="hidden" name="grado" value="<?= $grado ?>">
        <?php if ($v): ?><button class="principal" name="accion" value="importar">Importar <?= e($cuantos($v, 'alumno', 'alumnos')) ?></button><?php endif ?>
        <button name="accion" value="descartar">Elegir otro archivo</button></form>
      <?php else: ?>
      <form method="post" action="nomina.php" enctype="multipart/form-data">
        <?= csrf() ?><input type="hidden" name="semestre" value="<?= $clave ?>"><input type="hidden" name="grado" value="<?= $grado ?>">
        <label>Archivo con código, apellidos y nombres <input type="file" name="archivo" accept=".csv,text/csv"<?= invalido($errores, 'archivo') ?>><?= errorCampo($errores, 'archivo') ?></label>
        <p class="suave">En Excel: Guardar como, CSV. Verás los alumnos antes de importarlos.</p>
        <button name="accion" value="revisar">Revisar archivo</button>
      </form>
      <?php endif ?>
    </section>
  </div>
</div>
<script src="js/comun.js"></script>
<?php pie();
