<?php
require __DIR__ . '/../src/web.php';

$u = exigirSesion('junta_carrera');
$sem = semestreVigente();
$anio = (int) $sem['anio'];
$errores = [];
$general = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $id = (int) texto($_POST, 'id');
    try {
        switch (texto($_POST, 'accion')) {
            case 'crear':
                $clave = crearUsuario($_POST, (int) $u['id'], $anio);
                $_SESSION['clave_temporal'] = [mb_strtolower(texto($_POST, 'usuario')), $clave];
                break;
            case 'restablecer':
                if ($id === (int) $u['id']) {
                    ir('clave.php');
                }
                $clave = restablecerClave($id, (int) $u['id']);
                $_SESSION['clave_temporal'] = [buscarUsuario($id)['usuario'], $clave];
                break;
            case 'activar':
            case 'desactivar':
                cambiarActivo($id, $_POST['accion'] === 'activar', (int) $u['id']);
                mensaje('Cuenta actualizada.');
                break;
        }
        ir('cuentas.php');
    } catch (ErrorValidacion $ex) {
        $errores = $ex->campos;
        $general = $ex->getMessage();
    }
}
$temporal = $_SESSION['clave_temporal'] ?? null;
unset($_SESSION['clave_temporal']);
header('Cache-Control: no-store');
cabecera('Cuentas', 'cuentas.php');
?>
<h1>Cuentas de las juntas</h1>
<?php if ($temporal): ?>
<p class="aviso" role="status"><strong>Anota esta contraseña: no se volverá a mostrar.</strong> Usuario <code><?= e($temporal[0]) ?></code>, contraseña temporal <code><?= e($temporal[1]) ?></code></p>
<?php endif ?>
<?php if ($general): ?><p class="error" role="alert"><?= e($general) ?></p><?php endif ?>
<div class="columnas">
  <ul class="lista">
    <?php foreach (consulta('SELECT * FROM usuarios ORDER BY activo DESC, rol, cohorte DESC, nombre') as $c): ?>
    <li class="cuenta">
      <div><strong class="nombre"><?= e($c['nombre']) ?></strong>
        <span class="suave"><?= e($c['usuario'] . ($c['cargo'] !== '' ? ', ' . $c['cargo'] : '')) ?></span>
        <span class="suave"><?= e(ROLES[$c['rol']] . ($c['cohorte'] ? ', ' . nombreGrado((int) $c['cohorte'], $anio, (int) $sem['numero']) : '') . ($c['activo'] ? '' : '. Desactivada')) ?></span></div>
      <?php if ((int) $c['id'] !== (int) $u['id']): ?>
      <form method="post" class="grupo"><?= csrf() ?><input type="hidden" name="id" value="<?= $c['id'] ?>">
        <button name="accion" value="restablecer">Nueva contraseña</button>
        <button name="accion" value="<?= $c['activo'] ? 'desactivar">Desactivar' : 'activar">Activar' ?></button></form>
      <?php endif ?>
    </li>
    <?php endforeach ?>
  </ul>
  <form class="caja" method="post">
    <h2>Nueva cuenta</h2>
    <?= csrf() ?>
    <label>Usuario <input name="usuario" required maxlength="40" autocapitalize="none" value="<?= e(texto($_POST, 'usuario')) ?>"<?= invalido($errores, 'usuario') ?>><?= errorCampo($errores, 'usuario') ?></label>
    <label>Nombre <input name="nombre" required maxlength="120" value="<?= e(texto($_POST, 'nombre')) ?>"<?= invalido($errores, 'nombre') ?>><?= errorCampo($errores, 'nombre') ?></label>
    <label>Cargo (opcional) <input name="cargo" maxlength="60" placeholder="Delegado, subdelegado, secretaría" value="<?= e(texto($_POST, 'cargo')) ?>"<?= invalido($errores, 'cargo') ?>><?= errorCampo($errores, 'cargo') ?></label>
    <label>Tipo de cuenta <select name="rol"<?= invalido($errores, 'rol') ?>><?php foreach (array_reverse(ROLES) as $k => $n): ?>
      <option value="<?= $k ?>"<?= texto($_POST, 'rol') === $k ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach ?></select><?= errorCampo($errores, 'rol') ?></label>
    <label>Grado (solo para junta de semestre) <select name="cohorte"<?= invalido($errores, 'cohorte') ?>><?php foreach (cohortes($anio) as $c): ?>
      <option value="<?= $c ?>"<?= (int) texto($_POST, 'cohorte') === $c ? ' selected' : '' ?>><?= e(nombreGrado($c, $anio, (int) $sem['numero'])) ?></option><?php endforeach ?></select><?= errorCampo($errores, 'cohorte') ?></label>
    <button class="principal" name="accion" value="crear">Crear cuenta</button>
  </form>
</div>
<?php pie();
