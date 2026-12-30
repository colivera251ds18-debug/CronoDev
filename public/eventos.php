<?php
require __DIR__ . '/../src/web.php';

$u = exigirSesion('junta_carrera');
$sem = semestreVigente();
$anio = anioElegido($u, (int) $sem['anio']);
if (isset($_GET['id']) && ($pedido = buscarEvento((int) texto($_GET, 'id')))) {
    $anio = (int) substr($pedido['fecha_inicio'], 0, 4);
}
$numero = $anio === (int) $sem['anio'] ? (int) $sem['numero'] : ($anio < $sem['anio'] ? 2 : 1); // para nombrar los grados
$todosLosSemestres = semestres();
$faltaSemestre = end($todosLosSemestres)['id'] === $sem['id'] && $sem['fecha_fin'] < date('Y-m-d', strtotime('+60 days'));
$volver = "eventos.php?anio=$anio";
$errores = [];
$general = '';
$abierto = null; // valores del formulario; null = cerrado

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $id = (int) texto($_POST, 'id') ?: null;
    $accion = texto($_POST, 'accion');
    try {
        switch ($accion) {
            case 'borrador':
            case 'publicar':
                guardarEvento($id, $_POST, $accion === 'publicar', (int) $u['id'], $anio);
                mensaje($accion === 'publicar' ? 'Evento guardado. Los alumnos ya lo ven en el calendario.' : 'Borrador guardado. Los alumnos todavía no lo ven.');
                break;
            case 'cancelar':
                cancelarEvento((int) $id, $_POST, (int) $u['id']);
                mensaje('Evento cancelado y aviso publicado.');
                break;
            case 'eliminar':
                eliminarBorrador((int) $id, (int) $u['id']);
                mensaje('Borrador eliminado.');
                break;
        }
        ir($volver);
    } catch (ErrorValidacion $ex) {
        $errores = $ex->campos;
        $general = $ex->getMessage();
        $guardado = $id ? buscarEvento($id) : null;
        $abierto = ['id' => $id, 'estado' => $guardado['estado'] ?? 'Borrador', 'cohortes' => array_map('intval', array_filter((array) ($_POST['cohortes'] ?? []), 'is_scalar'))];
        foreach (['titulo', 'etiqueta', 'fecha_inicio', 'fecha_fin', 'hora_inicio', 'hora_fin', 'lugar', 'punto_encuentro', 'indicaciones', 'asistencia'] as $c) {
            $abierto[$c] = $accion === 'cancelar' && $guardado ? $guardado[$c] : texto($_POST, $c);
        }
        if ($accion === 'cancelar' && $guardado) {
            $abierto['cohortes'] = $guardado['cohortes'];
        }
    }
} elseif (isset($_GET['nuevo'])) {
    $abierto = ['id' => null, 'estado' => 'Borrador', 'titulo' => '', 'etiqueta' => 'PASACALLE', 'fecha_inicio' => '', 'fecha_fin' => '',
        'hora_inicio' => '', 'hora_fin' => '', 'lugar' => '', 'punto_encuentro' => '', 'indicaciones' => '', 'asistencia' => 'Obligatoria', 'cohortes' => cohortes($anio)];
} elseif (isset($_GET['id'])) {
    $abierto = buscarEvento((int) texto($_GET, 'id'));
    if (!$abierto) {
        mostrarError(404, 'Ese evento no existe.');
    }
}
$todos = buscarEventos("$anio-01-01", "$anio-12-31", true);
$estados = ['Publicado' => 'Publicados', 'Borrador' => 'Borradores', 'Cancelado' => 'Cancelados'];
$filtro = isset($estados[texto($_GET, 'estado')]) ? texto($_GET, 'estado') : '';
$contar = fn(string $e) => count(array_filter($todos, fn($x) => $x['estado'] === $e));

cabecera('Eventos', 'eventos.php');
?>
<div class="titulo">
  <div><h1>Gestión de eventos</h1><p class="suave">Año <?= $anio ?>. Lo que publiques aparece en el calendario de los alumnos.</p></div>
  <div class="grupo"><a class="boton" href="semestres.php">Semestres</a><a class="boton principal" href="<?= $volver ?>&amp;nuevo=1">Nuevo evento</a></div>
</div>
<?php if ($faltaSemestre): $sig = semestreSiguiente() ?><p class="aviso"><strong>Falta registrar el semestre <?= e("{$sig['anio']} " . ROMANOS[$sig['numero']]) ?>.</strong> Sin él, los alumnos no pasan de ciclo. <a href="semestres.php">Registrarlo</a></p><?php endif ?>
<?php selectorAnio($u, $anio, 'eventos.php') ?>
<div class="<?= $abierto ? 'columnas con-panel' : '' ?>">
  <section class="listado" aria-label="Lista de eventos">
    <div class="grupo">
      <a class="opcion" href="<?= $volver ?>"<?= $filtro === '' ? ' aria-current="true"' : '' ?>>Todos (<?= count($todos) ?>)</a>
      <?php foreach ($estados as $k => $n): ?>
      <a class="opcion" href="<?= $volver ?>&amp;estado=<?= $k ?>"<?= $filtro === $k ? ' aria-current="true"' : '' ?>><?= $n ?> (<?= $contar($k) ?>)</a>
      <?php endforeach ?>
    </div>
    <ul class="lista">
      <?php $hay = false; foreach ($todos as $ev): if ($filtro !== '' && $ev['estado'] !== $filtro) { continue; } $hay = true ?>
      <li><a class="fila<?= $abierto && $abierto['id'] == $ev['id'] ? ' elegida' : '' ?>" href="eventos.php?id=<?= $ev['id'] ?>">
        <span class="cuando"><strong><?= e(rangoFechas($ev['fecha_inicio'], $ev['fecha_fin'])) ?></strong><?= etiqueta($ev['etiqueta']) ?></span>
        <span><strong class="nombre<?= $ev['estado'] === 'Cancelado' ? ' tachado' : '' ?>"><?= e($ev['titulo']) ?></strong>
          <?php if (!in_array($ev['etiqueta'], SOLO_FECHA, true)): ?>
          <span class="suave"><?= e(implode(', ', array_filter([$ev['hora_inicio'] ? trim("{$ev['hora_inicio']} a {$ev['hora_fin']}", ' a') : '', $ev['lugar']])) ?: 'Falta la hora y el lugar') ?></span>
          <span class="suave"><?= e(count($ev['cohortes']) === 3 ? 'Todos los grados' : (implode(' y ', array_map(fn($c) => nombreGradoEnFecha($c, $ev['fecha_inicio']), $ev['cohortes'])) ?: 'Falta elegir los grados')) ?></span>
          <?php endif ?></span>
        <span class="estado <?= strtolower($ev['estado']) ?>"><?= e($ev['estado']) ?></span>
      </a></li>
      <?php endforeach ?>
      <?php if (!$hay): ?><li class="vacia">No hay eventos aquí todavía.</li><?php endif ?>
    </ul>
  </section>

  <?php if ($abierto): $a = $abierto; $cancelado = $a['estado'] === 'Cancelado'; $publicado = $a['estado'] === 'Publicado' ?>
  <section class="caja panel">
    <div class="titulo"><h2><?= $cancelado ? 'Evento cancelado' : ($a['id'] ? 'Editar evento' : 'Nuevo evento') ?></h2><a class="boton" href="<?= $volver ?>">Cerrar</a></div>
    <?php if ($general): ?><p class="error" role="alert"><?= e($general) ?></p><?php endif ?>
    <?php if ($cancelado): ?>
    <p><strong><?= e($a['titulo']) ?></strong>, <?= e(rangoFechas($a['fecha_inicio'], $a['fecha_fin'])) ?>.</p>
    <?php foreach (avisosDeEvento((int) $a['id']) as $av): ?><p class="aviso"><?= e($av['mensaje']) ?> Motivo: <?= e($av['motivo']) ?></p><?php endforeach ?>
    <p class="suave">Se conserva como registro y ya no se edita.</p>
    <?php else: ?>
    <form method="post" action="eventos.php" id="form-evento" novalidate<?= $publicado ? ' data-publicado' : '' ?>>
      <?= csrf() ?><input type="hidden" name="anio" value="<?= $anio ?>"><input type="hidden" name="id" value="<?= e($a['id']) ?>">
      <fieldset><legend>Tipo de evento</legend><div class="grupo">
        <?php foreach (ETIQUETAS as $k => $n): ?><label class="opcion"><input type="radio" name="etiqueta" value="<?= $k ?>"<?= $a['etiqueta'] === $k ? ' checked' : '' ?>> <?= e($n) ?></label><?php endforeach ?>
      </div><?= errorCampo($errores, 'etiqueta') ?></fieldset>
      <label>Nombre del evento <input name="titulo" maxlength="120" value="<?= e($a['titulo']) ?>"<?= invalido($errores, 'titulo') ?>><?= errorCampo($errores, 'titulo') ?></label>
      <div class="par">
        <label>Fecha <input type="date" name="fecha_inicio" data-avisa min="<?= $anio ?>-01-01" max="<?= $anio ?>-12-31" value="<?= e($a['fecha_inicio']) ?>"<?= invalido($errores, 'fecha_inicio') ?>><?= errorCampo($errores, 'fecha_inicio') ?></label>
        <label>Hasta (opcional) <input type="date" name="fecha_fin" data-avisa min="<?= $anio ?>-01-01" max="<?= $anio ?>-12-31" value="<?= e($a['fecha_fin'] === $a['fecha_inicio'] ? '' : $a['fecha_fin']) ?>"<?= invalido($errores, 'fecha_fin') ?>><?= errorCampo($errores, 'fecha_fin') ?></label>
      </div>
      <div data-con-lista>
        <div class="par">
          <label>Hora de inicio <input type="time" name="hora_inicio" data-avisa value="<?= e($a['hora_inicio']) ?>"<?= invalido($errores, 'hora_inicio') ?>><?= errorCampo($errores, 'hora_inicio') ?></label>
          <label>Hora de fin <input type="time" name="hora_fin" data-avisa value="<?= e($a['hora_fin']) ?>"<?= invalido($errores, 'hora_fin') ?>><?= errorCampo($errores, 'hora_fin') ?></label>
        </div>
        <label>Lugar del evento <input name="lugar" maxlength="160" data-avisa value="<?= e($a['lugar']) ?>"<?= invalido($errores, 'lugar') ?>><?= errorCampo($errores, 'lugar') ?></label>
        <label>Punto de encuentro <input name="punto_encuentro" maxlength="160" data-avisa value="<?= e($a['punto_encuentro']) ?>"<?= invalido($errores, 'punto_encuentro') ?>><?= errorCampo($errores, 'punto_encuentro') ?></label>
        <fieldset><legend>Grados que participan</legend><div class="grupo">
          <?php foreach (cohortes($anio) as $c): ?><label class="opcion"><input type="checkbox" name="cohortes[]" value="<?= $c ?>"<?= in_array($c, $a['cohortes'], true) ? ' checked' : '' ?>> <?= e(nombreGrado($c, $anio, $numero)) ?></label><?php endforeach ?>
        </div><?= errorCampo($errores, 'cohortes') ?></fieldset>
        <fieldset><legend>Asistencia</legend><div class="grupo">
          <?php foreach (ASISTENCIAS as $n): ?><label class="opcion"><input type="radio" name="asistencia" value="<?= e($n) ?>"<?= $a['asistencia'] === $n ? ' checked' : '' ?>> <?= e($n) ?></label><?php endforeach ?>
        </div><?= errorCampo($errores, 'asistencia') ?>
        <p class="suave ayuda">En las obligatorias y participativas se llama lista. Solo las obligatorias cuentan en el porcentaje.</p></fieldset>
      </div>
      <p class="suave" data-solo-fecha>Los feriados y las conmemoraciones valen para todos los grados y no llevan lista.</p>
      <label>Indicaciones para los alumnos (opcional) <textarea name="indicaciones" rows="2" maxlength="400"<?= invalido($errores, 'indicaciones') ?>><?= e($a['indicaciones']) ?></textarea><?= errorCampo($errores, 'indicaciones') ?></label>
      <?php if ($publicado): ?>
      <div class="aviso" id="cambio">
        <label>Motivo del cambio o de la cancelación <input name="motivo" maxlength="120" value="<?= e(texto($_POST, 'motivo')) ?>"<?= invalido($errores, 'motivo') ?>><?= errorCampo($errores, 'motivo') ?></label>
        <p>Si cambias la fecha, la hora, el lugar o el punto de encuentro, o si cancelas, se publica un aviso con este motivo.</p>
      </div>
      <?php endif ?>
      <div class="grupo acciones">
        <button class="principal" name="accion" value="publicar"><?= $publicado ? 'Guardar cambios' : 'Publicar' ?></button>
        <?php if ($publicado): ?><button class="peligro" name="accion" value="cancelar" data-confirmar="¿Cancelar este evento? No se puede deshacer.">Cancelar evento</button>
        <?php else: ?><button name="accion" value="borrador">Guardar borrador</button>
        <?php if ($a['id']): ?><button class="peligro" name="accion" value="eliminar" data-confirmar="¿Eliminar este borrador? No se puede deshacer.">Eliminar borrador</button><?php endif; endif ?>
      </div>
    </form>
    <?php endif ?>
  </section>
  <?php endif ?>
</div>
<script src="js/eventos.js"></script>
<?php pie();
