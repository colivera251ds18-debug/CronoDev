<?php
require __DIR__ . '/../src/web.php';

$u = exigirSesion();
$sem = semestreVigente();
$anio = anioElegido($u, (int) $sem['anio']);
$grados = gradosPermitidos($u, $anio);
$general = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    try {
        ir('lista.php?id=' . abrirLista((int) texto($_POST, 'evento'), (int) texto($_POST, 'grado'), texto($_POST, 'fecha'), (int) $u['id'], $grados));
    } catch (ErrorValidacion $ex) {
        $general = $ex->getMessage();
    }
}
$hoy = date('Y-m-d');
$eventos = buscarEventos("$anio-01-01", "$anio-12-31", false);
$listas = listasHasta($hoy, $grados, $eventos);
$secciones = [
    'Hoy' => array_filter($listas, fn($l) => $l['fecha'] === $hoy),
    'Anteriores' => array_filter($listas, fn($l) => $l['fecha'] < $hoy),
];
$proximos = array_filter($eventos, fn($ev) => llevaLista($ev) && $ev['fecha_inicio'] > $hoy && array_intersect($ev['cohortes'], $grados));
$proximo = reset($proximos);

header('Cache-Control: no-store');
cabecera('Listas', 'listas.php');
?>
<div class="titulo"><div><h1>Listas de asistencia</h1><p class="suave">Una lista por evento, por día y por grado.</p></div></div>
<?php if ($general): ?><p class="error" role="alert"><?= e($general) ?></p><?php endif ?>
<?php selectorAnio($u, $anio, 'listas.php') ?>
<p class="aviso" id="cola" role="status" hidden></p>
<?php foreach ($secciones as $nombre => $filas): ?>
<h2><?= $nombre ?></h2>
<ul class="lista">
  <?php foreach ($filas as $f): $l = $f['lista']; $cerrada = $l && $l['estado'] === 'Cerrada' ?>
  <li class="cuenta">
    <div><strong class="nombre"><?= e($f['evento']['titulo']) ?></strong>
      <span class="suave"><?= e(fechaLarga($f['fecha']) . ', ' . nombreGradoEnFecha($f['cohorte'], $f['fecha'])) ?></span>
      <span class="suave"><?= !$l ? 'Sin empezar' : ($cerrada ? "Cerrada: {$l['asistieron']} asistieron, {$l['faltas']} faltaron" : 'Abierta, ' . ($l['pendientes'] == 1 ? 'falta 1 por marcar' : "faltan {$l['pendientes']} por marcar")) ?></span></div>
    <?php if ($l): ?><a class="boton<?= $cerrada ? '' : ' principal' ?>" href="lista.php?id=<?= $l['id'] ?>"><?= $cerrada ? 'Ver' : 'Continuar' ?></a>
    <?php else: ?><form method="post"><?= csrf() ?><input type="hidden" name="anio" value="<?= $anio ?>"><input type="hidden" name="evento" value="<?= $f['evento']['id'] ?>"><input type="hidden" name="grado" value="<?= $f['cohorte'] ?>"><input type="hidden" name="fecha" value="<?= $f['fecha'] ?>"><button<?= $nombre === 'Hoy' ? ' class="principal"' : '' ?>>Llamar lista</button></form><?php endif ?>
  </li>
  <?php endforeach ?>
  <?php if (!$filas): ?><li class="vacia"><?= $nombre === 'Hoy' ? 'Hoy no hay eventos con lista.' . ($proximo ? ' El próximo es ' . e("{$proximo['titulo']}, " . rangoFechas($proximo['fecha_inicio'], $proximo['fecha_fin'])) . '.' : '') : 'Todavía no hay listas anteriores.' ?></li><?php endif ?>
</ul>
<?php endforeach ?>
<div data-marcas data-usuario="<?= (int) $u['id'] ?>" data-csrf="<?= e($_SESSION['csrf'] ?? '') ?>"></div>
<script src="js/lista.js"></script>
<?php pie();
