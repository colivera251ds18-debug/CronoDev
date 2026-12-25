<?php
require __DIR__ . '/../src/web.php';

$u = exigirSesion();
$grados = gradosPermitidos($u, (int) semestreVigente()['anio']);
$id = (int) texto($_GET, 'id');
$json = isset($_POST['json']); // lo envía js/lista.js; sin JavaScript, los mismos botones recargan la página
$l = buscarLista($id);
if (!$l) {
    mostrarError(404, 'Esa lista no existe o su evento se canceló.');
}
if (!in_array((int) $l['cohorte'], $grados, true)) {
    mostrarError(403, 'Tu cuenta no gestiona ese grado.');
}
$general = '';
$confirmar = isset($_GET['cerrar']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $uid = (int) $u['id'];
    try {
        switch (texto($_POST, 'accion')) {
            case 'todos':
                marcarPendientes($id, $uid, $grados);
                break;
            case 'cerrar':
                cerrarLista($id, (int) texto($_POST, 'pendientes'), $uid, $grados);
                mensaje('Lista cerrada.');
                ir('listas.php');
            case 'reabrir':
                reabrirLista($id, $u);
                mensaje('Lista reabierta.');
                break;
            default:
                marcarAsistencias($id, (array) ($_POST['marcas'] ?? []), (array) ($_POST['hace'] ?? []), $uid, $grados);
        }
        if (!$json) {
            ir("lista.php?id=$id");
        }
    } catch (ErrorValidacion $ex) {
        $general = $ex->getMessage();
    }
    $l = buscarLista($id);
}
if ($l['estado'] === 'Abierta' && !$json) {
    sincronizarLista($l);
}
$alumnos = alumnosDeLista($id);
$cuenta = fn(?string $estado) => count(array_filter($alumnos, fn($a) => $a['estado'] === $estado));
$ultima = null;
foreach ($alumnos as $a) {
    if ($a['marco'] !== null && ($ultima === null || $a['marcado_en'] > $ultima['marcado_en'])) {
        $ultima = $a;
    }
}
$ultimaMarca = $ultima ? 'Última marca: ' . substr($ultima['marcado_en'], 11, 5) . ', ' . $ultima['marco'] . '.' : '';
if ($json) {
    http_response_code($general === '' ? 200 : 409);
    header('Content-Type: application/json');
    echo json_encode(['error' => $general, 'estados' => (object) array_column($alumnos, 'estado', 'id'), 'ultima' => $ultimaMarca], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}
$abierta = $l['estado'] === 'Abierta';
$confirmar = $confirmar && $abierta;
$pendientes = array_filter($alumnos, fn($a) => $a['estado'] === null);
$np = count($pendientes);

header('Cache-Control: no-store');
cabecera($l['titulo'], 'listas.php');
?>
<p><a href="listas.php">Volver a las listas</a></p>
<div class="titulo">
  <div><h1><?= e($l['titulo']) ?></h1><p class="suave"><?= e(fechaLarga($l['fecha']) . ', ' . nombreGradoEnFecha((int) $l['cohorte'], $l['fecha']) . '. Asistencia ' . mb_strtolower($l['asistencia']) . '.') ?></p></div>
  <div class="grupo contadores">
    <span class="estado asistio">Asistieron <b data-cuenta="Asistió"><?= $cuenta('Asistió') ?></b></span>
    <span class="estado falta">Faltas <b data-cuenta="Falta"><?= $cuenta('Falta') ?></b></span>
    <?php if ($abierta): ?><span class="estado">Pendientes <b data-cuenta=""><?= $np ?></b></span><?php endif ?>
  </div>
</div>
<?php if ($general): ?><p class="error" role="alert"><?= e($general) ?></p><?php endif ?>

<?php if ($confirmar): ?>
<section class="caja panel angosta">
  <h2>¿Cerrar la lista?</h2>
  <?php if ($np): ?>
  <p><?= $np === 1 ? 'Hay 1 alumno sin marcar. Al cerrar pasará a Falta.' : "Hay $np alumnos sin marcar. Al cerrar pasarán a Falta." ?></p>
  <ul class="lista"><?php foreach ($pendientes as $a): ?><li class="vacia"><?= e("{$a['apellidos']}, {$a['nombres']}") ?></li><?php endforeach ?></ul>
  <?php else: ?><p>Todos los alumnos están marcados.</p><?php endif ?>
  <p class="suave">Solo la junta de carrera puede reabrirla.</p>
  <form method="post" action="lista.php?id=<?= $id ?>&amp;cerrar=1"><?= csrf() ?><input type="hidden" name="pendientes" value="<?= $np ?>">
    <button class="principal" name="accion" value="cerrar"><?= $np ? 'Cerrar y marcar ' . ($np === 1 ? '1 falta' : "$np faltas") : 'Cerrar lista' ?></button></form>
  <a class="boton" href="lista.php?id=<?= $id ?>">Volver a la lista</a>
</section>
<?php else: ?>
<p class="aviso" id="cola" role="status" hidden></p>
<label class="buscar">Buscar alumno <input type="search" data-buscar="#alumnos" autocomplete="off"></label>
<form method="post" action="lista.php?id=<?= $id ?>" id="lista"<?php if ($abierta): ?> data-marcas data-lista="<?= $id ?>" data-usuario="<?= (int) $u['id'] ?>" data-csrf="<?= e($_SESSION['csrf'] ?? '') ?>"<?php endif ?>>
  <?= csrf() ?>
  <?php if ($abierta): ?><button name="accion" value="todos" id="todos">Marcar pendientes: Asistió</button><?php endif ?>
  <ul class="lista" id="alumnos">
    <?php foreach ($alumnos as $a): ?>
    <li class="alumno marcar" data-alumno="<?= $a['id'] ?>" data-texto="<?= e("{$a['codigo']} {$a['apellidos']} {$a['nombres']}") ?>">
      <strong class="nombre"><?= e("{$a['apellidos']}, {$a['nombres']}") ?></strong>
      <span class="codigo"><?= e($a['codigo']) ?></span>
      <?php if ($abierta): ?>
      <span class="grupo" role="group" aria-label="Asistencia de <?= e("{$a['nombres']} {$a['apellidos']}") ?>">
        <?php foreach (MARCAS as $m): ?><button name="marcas[<?= $a['id'] ?>]" value="<?= $m ?>" class="opcion-marca <?= $m === 'Falta' ? 'falta' : 'asistio' ?>" aria-pressed="<?= $a['estado'] === $m ? 'true' : 'false' ?>"><?= $m ?></button><?php endforeach ?>
      </span>
      <?php else: ?><span class="estado <?= $a['estado'] === 'Falta' ? 'falta' : 'asistio' ?>"><?= e($a['estado']) ?></span><?php endif ?>
    </li>
    <?php endforeach ?>
    <li class="vacia" data-sin-resultados hidden>Ningún alumno coincide.</li>
  </ul>
  <?php if ($abierta): ?>
  <div class="cierre"><p class="suave">Se guarda solo. <span id="ultima"><?= e($ultimaMarca) ?></span></p>
    <a class="boton principal" id="cerrar" href="lista.php?id=<?= $id ?>&amp;cerrar=1">Cerrar lista</a></div>
  <?php else: ?>
  <div class="cierre"><p class="suave">Cerrada por <?= e($l['cerro']) ?>, <?= e(fechaLarga(substr($l['cerrada_en'], 0, 10)) . ' a las ' . substr($l['cerrada_en'], 11, 5)) ?>.<?= $u['rol'] !== 'junta_carrera' ? ' Solo la junta de carrera puede reabrirla.' : '' ?></p>
    <?php if ($u['rol'] === 'junta_carrera'): ?><button name="accion" value="reabrir">Reabrir lista</button><?php endif ?></div>
  <?php endif ?>
</form>
<?php endif ?>
<script src="js/comun.js"></script>
<script src="js/lista.js"></script>
<?php pie();
