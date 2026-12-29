<?php
require __DIR__ . '/../src/web.php';

$sem = semestreVigente();
foreach (semestres() as $s) {
    if ("{$s['anio']}-{$s['numero']}" === texto($_GET, 'semestre')) {
        $sem = $s;
    }
}
$anio = (int) $sem['anio'];
$clave = "$anio-{$sem['numero']}";
$vista = texto($_GET, 'vista') === 'cronograma' ? 'cronograma' : 'mes';
$tipo = isset(ETIQUETAS[texto($_GET, 'tipo')]) ? texto($_GET, 'tipo') : '';
$grado = in_array((int) texto($_GET, 'grado'), cohortes($anio), true) ? (int) texto($_GET, 'grado') : 0;

$eventos = array_filter(
    buscarEventos($sem['fecha_inicio'], $sem['fecha_fin'], false),
    fn($e) => ($tipo === '' || $e['etiqueta'] === $tipo) && ($grado === 0 || in_array($grado, $e['cohortes'], true))
);
$porMes = [];
for ($m = new DateTimeImmutable(substr($sem['fecha_inicio'], 0, 7) . '-01'); $m->format('Y-m-d') <= $sem['fecha_fin']; $m = $m->modify('+1 month')) {
    $ini = $m->format('Y-m-d');
    $fin = $m->format('Y-m-t');
    $porMes[$ini] = array_filter($eventos, fn($e) => $e['fecha_inicio'] <= $fin && $e['fecha_fin'] >= $ini);
}
$enlace = fn(array $cambio) => 'index.php?' . http_build_query(array_filter(array_merge(
    ['semestre' => $clave, 'vista' => $vista, 'tipo' => $tipo, 'grado' => $grado],
    $cambio
)));

cabecera('Calendario', 'index.php');
?>
<div class="titulo">
  <div>
    <h1>Calendario de la carrera</h1>
    <p class="suave">Semestre <?= ROMANOS[(int) $sem['numero']] ?> de <?= $anio ?></p>
  </div>
  <div class="grupo">
    <a class="opcion" href="<?= e($enlace(['vista' => 'mes'])) ?>"<?= $vista === 'mes' ? ' aria-current="true"' : '' ?>>Por mes</a>
    <a class="opcion" href="<?= e($enlace(['vista' => 'cronograma'])) ?>"<?= $vista === 'cronograma' ? ' aria-current="true"' : '' ?>>Cronograma</a>
  </div>
</div>

<?php foreach (avisosVigentes() as $a): ?>
<p class="aviso"><strong><?= $a['estado'] === 'Cancelado' ? 'Evento cancelado' : 'Cambio en un evento' ?></strong>
  <a href="evento.php?id=<?= (int) $a['evento_id'] ?>"><?= e($a['mensaje']) ?></a> Motivo: <?= e($a['motivo']) ?></p>
<?php endforeach ?>

<form class="filtros" method="get" action="index.php">
  <input type="hidden" name="vista" value="<?= e($vista) ?>">
  <label>Semestre <select name="semestre"><?php foreach (semestres() as $s): $k = "{$s['anio']}-{$s['numero']}" ?>
    <option value="<?= e($k) ?>"<?= $k === $clave ? ' selected' : '' ?>><?= e($s['anio'] . ' ' . ROMANOS[(int) $s['numero']]) ?></option><?php endforeach ?></select></label>
  <label>Tipo <select name="tipo"><option value="">Todos</option><?php foreach (ETIQUETAS as $k => $n): ?>
    <option value="<?= e($k) ?>"<?= $k === $tipo ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach ?></select></label>
  <label>Grado <select name="grado"><option value="">Todos</option><?php foreach (cohortes($anio) as $c): ?>
    <option value="<?= $c ?>"<?= $c === $grado ? ' selected' : '' ?>><?= e(nombreGrado($c, $anio, (int) $sem['numero'])) ?></option><?php endforeach ?></select></label>
  <button>Filtrar</button>
</form>

<?php if ($vista === 'mes'): ?>
<div class="meses">
  <?php foreach ($porMes as $ini => $delMes): $m = new DateTimeImmutable($ini); $vacios = ((int) $m->format('N')) - 1 ?>
  <section class="mes">
    <h2><?= ucfirst(MESES[(int) $m->format('n')]) ?></h2>
    <div class="dias">
      <?php foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $d): ?><span class="nombre-dia"><?= $d ?></span><?php endforeach ?>
      <?= str_repeat('<span class="dia vacio"></span>', $vacios) ?>
      <?php for ($d = 1; $d <= (int) $m->format('t'); $d++): $f = $m->format('Y-m-') . sprintf('%02d', $d) ?>
      <div class="dia<?= $f === date('Y-m-d') ? ' hoy' : '' ?>"><span><?= $d ?></span>
        <?php foreach ($delMes as $ev): if ($ev['fecha_inicio'] <= $f && $ev['fecha_fin'] >= $f): ?>
        <a class="marca-dia <?= strtolower($ev['etiqueta']) ?><?= $ev['estado'] === 'Cancelado' ? ' tachado' : '' ?>" href="evento.php?id=<?= $ev['id'] ?>" title="<?= e($ev['titulo']) ?>"><span><?= e($ev['titulo']) ?></span></a>
        <?php endif; endforeach ?>
      </div>
      <?php endfor ?>
    </div>
  </section>
  <?php endforeach ?>
</div>
<?php elseif (!$eventos): ?>
<p class="caja">No hay eventos con estos filtros.</p>
<?php else: foreach ($porMes as $ini => $delMes): if (!$delMes) { continue; } ?>
<h2><?= ucfirst(MESES[(int) substr($ini, 5, 2)]) ?></h2>
<ul class="lista">
  <?php foreach ($delMes as $ev): ?>
  <li><a class="fila" href="evento.php?id=<?= $ev['id'] ?>">
    <span class="cuando"><strong><?= e(rangoFechas($ev['fecha_inicio'], $ev['fecha_fin'])) ?></strong><?= etiqueta($ev['etiqueta']) ?></span>
    <span><strong class="nombre<?= $ev['estado'] === 'Cancelado' ? ' tachado' : '' ?>"><?= e($ev['titulo']) ?></strong>
      <?php if (!in_array($ev['etiqueta'], SOLO_FECHA, true)): ?><span class="suave"><?= e("{$ev['hora_inicio']} a {$ev['hora_fin']}, {$ev['lugar']}") ?></span><?php endif ?></span>
    <?php if ($ev['estado'] === 'Cancelado'): ?><span class="estado cancelado">Cancelado</span><?php endif ?>
  </a></li>
  <?php endforeach ?>
</ul>
<?php endforeach; endif;
pie();
