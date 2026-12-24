<?php
require __DIR__ . '/../src/web.php';

$u = exigirSesion();
$errores = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $c = fn(string $k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    try {
        cambiarClave($u, $c('actual'), $c('nueva'), $c('repetida'));
        iniciarSesion(buscarUsuario((int) $u['id']));
        mensaje('Clave actualizada.');
        ir($u['rol'] === 'junta_carrera' ? 'eventos.php' : 'index.php');
    } catch (ErrorValidacion $ex) {
        $errores = $ex->campos;
    }
}
cabecera('Cambiar clave');
?>
<form class="caja angosta" method="post">
  <h1>Cambiar clave</h1>
  <?php if ($u['debe_cambiar_clave']): ?><p>Tu clave es temporal. Elige una propia para continuar.</p><?php endif ?>
  <?= csrf() ?>
  <?php foreach (['actual' => 'Clave actual', 'nueva' => 'Clave nueva (8 caracteres o más)', 'repetida' => 'Repite la clave nueva'] as $k => $n): ?>
  <label><?= e($n) ?> <input name="<?= $k ?>" type="password" required autocomplete="<?= $k === 'actual' ? 'current' : 'new' ?>-password"<?= invalido($errores, $k) ?>><?= errorCampo($errores, $k) ?></label>
  <?php endforeach ?>
  <button class="principal">Guardar clave</button>
</form>
<?php pie();
