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
        mensaje('Contraseña actualizada.');
        ir($u['rol'] === 'junta_carrera' ? 'eventos.php' : 'listas.php');
    } catch (ErrorValidacion $ex) {
        $errores = $ex->campos;
    }
}
cabecera('Cambiar contraseña');
?>
<form class="caja angosta" method="post">
  <h1>Cambiar contraseña</h1>
  <?php if ($u['debe_cambiar_clave']): ?><p>Tu contraseña es temporal. Elige una propia para continuar.</p><?php endif ?>
  <?= csrf() ?>
  <?php foreach (['actual' => 'Contraseña actual', 'nueva' => 'Contraseña nueva (8 caracteres o más)', 'repetida' => 'Repite la contraseña nueva'] as $k => $n): ?>
  <label><?= e($n) ?> <input name="<?= $k ?>" type="password" required autocomplete="<?= $k === 'actual' ? 'current' : 'new' ?>-password"<?= invalido($errores, $k) ?>><?= errorCampo($errores, $k) ?></label>
  <?php endforeach ?>
  <button class="principal">Guardar contraseña</button>
</form>
<?php pie();
