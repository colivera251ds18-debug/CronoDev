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
        ir($u['debe_cambiar_clave'] ? 'clave.php' : ($u['rol'] === 'junta_carrera' ? 'eventos.php' : 'index.php'));
    }
    $fallo = true;
}
cabecera('Ingresar');
?>
<form class="caja angosta" method="post">
  <h1>Ingresar</h1>
  <p class="suave">Solo para la junta de carrera y las juntas de semestre. Para ver los eventos no necesitas cuenta.</p>
  <?php if ($fallo): ?><p class="error" role="alert">Usuario o clave incorrectos. Tras <?= MAX_INTENTOS ?> intentos fallidos hay que esperar <?= MINUTOS_BLOQUEO ?> minutos.</p><?php endif ?>
  <?= csrf() ?>
  <label>Usuario <input name="usuario" autocomplete="username" required autocapitalize="none" value="<?= e(texto($_POST, 'usuario')) ?>"></label>
  <label>Clave <input name="clave" type="password" autocomplete="current-password" required></label>
  <button class="principal">Ingresar</button>
</form>
<?php pie();
