<?php
require __DIR__ . '/../src/web.php';

$ev = buscarEvento((int) texto($_GET, 'id'));
if (!$ev || $ev['estado'] === 'Borrador') {
    mostrarError(404, 'Ese evento no existe o todavía no se publica.');
}
cabecera($ev['titulo'], 'index.php');
?>
<p><a href="index.php">Volver al calendario</a></p>
<article class="caja">
  <p><?= etiqueta($ev['etiqueta']) ?> <?php if ($ev['estado'] === 'Cancelado'): ?><span class="estado cancelado">Cancelado</span><?php endif ?></p>
  <h1><?= e($ev['titulo']) ?></h1>
  <dl>
    <dt>Fecha</dt><dd><?= e(rangoFechas($ev['fecha_inicio'], $ev['fecha_fin'])) ?></dd>
    <?php if (in_array($ev['etiqueta'], SOLO_FECHA, true)): ?>
    <dt>Asistencia</dt><dd><?= $ev['etiqueta'] === 'FER' ? 'Feriado, sin actividades ni lista' : 'Conmemoración, no es feriado ni lleva lista' ?></dd>
    <?php else: ?>
    <dt>Hora</dt><dd><?= e("{$ev['hora_inicio']} a {$ev['hora_fin']}") ?></dd>
    <dt>Lugar del evento</dt><dd><?= e($ev['lugar']) ?></dd>
    <?php if ($ev['punto_encuentro'] !== ''): ?><dt>Punto de encuentro</dt><dd><?= e($ev['punto_encuentro']) ?></dd><?php endif ?>
    <dt>Participan</dt><dd><?= e(implode(', ', array_map(fn($c) => nombreGradoEnFecha($c, $ev['fecha_inicio']), $ev['cohortes']))) ?></dd>
    <dt>Asistencia</dt><dd><?= e($ev['asistencia']) ?></dd>
    <?php endif ?>
    <?php if ($ev['indicaciones'] !== ''): ?><dt>Indicaciones</dt><dd><?= nl2br(e($ev['indicaciones'])) ?></dd><?php endif ?>
  </dl>
  <?php foreach (avisosDeEvento((int) $ev['id']) as $a): ?>
  <p class="aviso"><strong>Aviso</strong> <?= e($a['mensaje']) ?> Motivo: <?= e($a['motivo']) ?></p>
  <?php endforeach ?>
</article>
<?php pie();
