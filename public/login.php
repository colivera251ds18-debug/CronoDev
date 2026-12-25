<?php
require __DIR__ . '/../src/web.php';

if (usuarioActual()) {
    ir('index.php');
}
$fallo = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $u = autenticar(mb_strtolower(texto($_POST, 'usuario')), is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '');
    if ($u) {
        iniciarSesion($u);
        ir($u['debe_cambiar_clave'] ? 'clave.php' : ($u['rol'] === 'junta_carrera' ? 'eventos.php' : 'listas.php'));
    }
    $fallo = true;
}
cabecera('Ingresar');
?>
<form class="caja angosta" method="post">
  <h1>Ingresar</h1>
  <?php if ($fallo): ?><p class="error" role="alert">Usuario o contraseña incorrectos. Tras <?= MAX_INTENTOS ?> intentos fallidos hay que esperar <?= MINUTOS_BLOQUEO ?> minutos.</p><?php endif ?>
  <?= csrf() ?>
  <label>Usuario <input name="usuario" autocomplete="username" required autocapitalize="none" value="<?= e(texto($_POST, 'usuario')) ?>"></label>
  <label>Contraseña <input name="clave" type="password" autocomplete="current-password" required></label>
  <button class="principal">Ingresar</button>
  <button type="button" class="enlace" popovertarget="olvido">¿Olvidaste tu contraseña?</button>
</form>
<div id="olvido" class="ventana" popover role="dialog" aria-labelledby="olvido-titulo">
  <h2 id="olvido-titulo">¿Olvidaste tu contraseña?</h2>
  <p>Comunícate con el administrador.</p>
  <button type="button" class="principal" popovertarget="olvido" popovertargetaction="hide">Entendido</button>
</div>
<?php pie();
