<?php
require __DIR__ . '/../src/web.php';

$u = exigirSesion('junta_carrera');
$vigente = semestreVigente();
$errores = [];
$general = '';
$id = (int) (texto($_POST, 'id') ?: texto($_GET, 'id')) ?: null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    try {
        guardarSemestre($id, $_POST, (int) $u['id']);
        mensaje($id ? 'Fechas actualizadas.' : 'Semestre registrado.');
        ir('semestres.php');
    } catch (ErrorValidacion $ex) {
        $errores = $ex->campos;
        $general = $ex->getMessage();
    }
}
$elegido = null;
foreach (semestres() as $s) {
    if ((int) $s['id'] === $id) {
        $elegido = $s;
    }
}
if ($id && !$elegido) {
    mostrarError(404, 'Ese semestre no existe.');
}
$sig = semestreSiguiente();
$v = $elegido ?? $sig + ($sig['numero'] === 1
    ? ['fecha_inicio' => "{$sig['anio']}-03-01", 'fecha_fin' => "{$sig['anio']}-07-31"]
    : ['fecha_inicio' => "{$sig['anio']}-08-01", 'fecha_fin' => "{$sig['anio']}-12-31"]);
if ($general !== '') {
    foreach (['anio', 'numero', 'fecha_inicio', 'fecha_fin'] as $k) {
        $v[$k] = texto($_POST, $k);
    }
}
$nombre = fn(array $s) => "{$s['anio']} " . ROMANOS[(int) $s['numero']];

cabecera('Semestres', 'eventos.php');
?>
<div class="titulo"><div><h1>Semestres</h1><p class="suave">Cuando empieza un semestre, cada grado pasa solo al ciclo siguiente.</p></div></div>
<div class="columnas">
  <ul class="lista">
    <?php foreach (array_reverse(semestres()) as $s): ?>
    <li class="cuenta<?= (int) $s['id'] === $id ? ' elegida' : '' ?>">
      <div><strong class="nombre"><?= e($nombre($s)) ?></strong>
        <span class="suave"><?= e(rangoFechas($s['fecha_inicio'], $s['fecha_fin'])) ?></span>
        <span class="suave"><?= e(implode(', ', array_map(fn($c) => nombreGrado($c, (int) $s['anio'], (int) $s['numero']), cohortes((int) $s['anio'])))) ?></span></div>
      <div class="grupo"><?php if ($s['id'] === $vigente['id']): ?><span class="estado publicado">Vigente</span><?php endif ?>
        <a class="boton" href="nomina.php?semestre=<?= e("{$s['anio']}-{$s['numero']}") ?>">Nómina</a>
        <a class="boton" href="semestres.php?id=<?= $s['id'] ?>">Cambiar fechas</a></div>
    </li>
    <?php endforeach ?>
  </ul>
  <form class="caja" method="post" action="semestres.php" novalidate>
    <h2><?= $elegido ? e('Fechas de ' . $nombre($elegido)) : 'Registrar semestre' ?></h2>
    <?php if ($general): ?><p class="error" role="alert"><?= e($general) ?></p><?php endif ?>
    <?= csrf() ?>
    <?php if ($elegido): ?><input type="hidden" name="id" value="<?= $id ?>">
    <?php else: ?>
    <p class="suave">El nuevo que toca es <?= e($nombre($sig)) ?>. Para registrar uno pasado, cambia el año y las fechas.</p>
    <div class="par">
      <label>Año <input type="number" name="anio" min="2000" max="<?= $sig['anio'] ?>" value="<?= e($v['anio']) ?>"<?= invalido($errores, 'anio') ?>><?= errorCampo($errores, 'anio') ?></label>
      <label>Semestre <select name="numero"<?= invalido($errores, 'numero') ?>><?php foreach ([1, 2] as $n): ?><option value="<?= $n ?>"<?= (int) $v['numero'] === $n ? ' selected' : '' ?>><?= ROMANOS[$n] ?></option><?php endforeach ?></select><?= errorCampo($errores, 'numero') ?></label>
    </div>
    <?php endif ?>
    <div class="par">
      <?php foreach (['fecha_inicio' => 'Empieza', 'fecha_fin' => 'Termina'] as $k => $n): ?>
      <label><?= $n ?> <input type="date" name="<?= $k ?>" value="<?= e($v[$k]) ?>"<?= invalido($errores, $k) ?>><?= errorCampo($errores, $k) ?></label>
      <?php endforeach ?>
    </div>
    <button class="principal"><?= $elegido ? 'Guardar fechas' : 'Registrar' ?></button>
    <?php if ($elegido): ?><a class="boton" href="semestres.php">Cancelar</a><?php endif ?>
  </form>
</div>
<?php pie();
