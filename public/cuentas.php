<?php
require __DIR__ . '/../src/web.php';

$u = exigirSesion('junta_carrera');
$sem = semestreVigente();
pasarDeCiclo($sem);
$anio = (int) $sem['anio'];
$errores = [];
$general = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $id = (int) texto($_POST, 'id');
    try {
        switch (texto($_POST, 'accion')) {
            case 'crear':
                $clave = crearCuenta($_POST, (int) $u['id'], $sem);
                $_SESSION['clave_temporal'] = [mb_strtolower(texto($_POST, 'usuario')), $clave];
                break;
            case 'vincular':
                vincularAlumno($id, $_POST, $sem, (int) $u['id']);
                mensaje('Cuenta actualizada.');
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
$vinculo = texto($_POST, 'accion') === 'vincular' ? (int) texto($_POST, 'id') : 0; // cuenta cuyo enlace tuvo un error
$nueva = $vinculo ? [] : $_POST;
$erroresNueva = $vinculo ? [] : $errores;
$opcionesGrado = function (int $elegido) use ($anio, $sem): void {
    foreach (cohortes($anio) as $c) {
        echo '<option value="' . $c . '"' . ($elegido === $c ? ' selected' : '') . '>' . e(nombreGrado($c, $anio, (int) $sem['numero'])) . '</option>';
    }
};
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
    <?php foreach (consulta(
        'SELECT u.*, a.codigo, a.cohorte AS grado, m.estado FROM usuarios u LEFT JOIN alumnos a ON a.id = u.alumno_id
         LEFT JOIN matriculas m ON m.alumno_id = a.id AND m.semestre_id = ? ORDER BY u.activo DESC, u.rol, u.cohorte DESC, u.nombre',
        [$sem['id']]
    ) as $c): ?>
    <li class="cuenta">
      <div><strong class="nombre"><?= e($c['nombre']) ?></strong>
        <span class="suave"><?= e($c['usuario'] . ($c['cargo'] !== '' ? ', ' . $c['cargo'] : '')) ?></span>
        <span class="suave"><?= e(ROLES[$c['rol']] . ($c['cohorte'] ? ', ' . nombreGrado((int) $c['cohorte'], $anio, (int) $sem['numero']) : '') . ($c['activo'] ? '' : '. Desactivada')) ?></span>
        <span class="suave"><?php if ($c['codigo'] !== null): ?><?= e($c['estado'] === 'Activo' ? "En la lista de {$c['grado']}, código {$c['codigo']}" : "Código {$c['codigo']}, fuera de la lista: " . ($c['estado'] ?? 'no está en este semestre')) ?><?php elseif ($c['sin_lista']): ?>Cuenta técnica, no va en las listas<?php else: ?><strong class="error">Falta indicar su alumno para que esté en la lista</strong><?php endif ?></span></div>
      <?php if ((int) $c['id'] !== (int) $u['id']): ?>
      <form method="post" class="grupo"><?= csrf() ?><input type="hidden" name="id" value="<?= $c['id'] ?>">
        <button name="accion" value="restablecer">Nueva contraseña</button>
        <button name="accion" value="<?= $c['activo'] ? 'desactivar">Desactivar' : 'activar">Activar' ?></button></form>
      <?php endif ?>
      <?php $con = $vinculo === (int) $c['id']; $err = $con ? $errores : [] ?>
      <details<?= $con ? ' open' : '' ?>><summary><?= $c['codigo'] === null && !$c['sin_lista'] ? 'Indicar su alumno' : 'Cambiar su alumno' ?></summary>
        <form method="post"><?= csrf() ?><input type="hidden" name="id" value="<?= $c['id'] ?>">
          <label>Código de alumno <input name="codigo" maxlength="20" autocomplete="off" value="<?= e($con ? texto($_POST, 'codigo') : $c['codigo']) ?>"<?= invalido($err, 'codigo') ?>><?= errorCampo($err, 'codigo') ?></label>
          <?php if ($c['rol'] === 'junta_carrera'): ?>
          <label>Grado en el que estudia <select name="cohorte"<?= invalido($err, 'cohorte') ?>><?php $opcionesGrado((int) ($con ? texto($_POST, 'cohorte') : $c['grado'])) ?></select><?= errorCampo($err, 'cohorte') ?></label>
          <?php endif ?>
          <?php if ($con && (isset($err['apellidos']) || isset($err['nombres']) || texto($_POST, 'apellidos') . texto($_POST, 'nombres') !== '')): ?>
          <label>Nombres <input name="nombres" maxlength="80" value="<?= e(texto($_POST, 'nombres')) ?>"<?= invalido($err, 'nombres') ?>><?= errorCampo($err, 'nombres') ?></label>
          <label>Apellidos <input name="apellidos" maxlength="80" value="<?= e(texto($_POST, 'apellidos')) ?>"<?= invalido($err, 'apellidos') ?>><?= errorCampo($err, 'apellidos') ?></label>
          <?php endif ?>
          <div class="grupo"><button class="principal" name="accion" value="vincular">Guardar</button></div>
        </form>
        <?php if (!$c['sin_lista']): ?><form method="post"><?= csrf() ?><input type="hidden" name="id" value="<?= $c['id'] ?>"><input type="hidden" name="sin_lista" value="1"><div class="grupo"><button name="accion" value="vincular">No es un alumno: dejar fuera de las listas</button></div></form><?php endif ?>
      </details>
    </li>
    <?php endforeach ?>
  </ul>
  <form class="caja" method="post">
    <h2>Nueva cuenta</h2>
    <?= csrf() ?>
    <label>Usuario <input name="usuario" required maxlength="40" autocapitalize="none" value="<?= e(texto($nueva, 'usuario')) ?>"<?= invalido($erroresNueva, 'usuario') ?>><?= errorCampo($erroresNueva, 'usuario') ?></label>
    <label>Tipo de cuenta <select name="rol"<?= invalido($erroresNueva, 'rol') ?>><?php foreach (array_reverse(ROLES) as $k => $n): ?>
      <option value="<?= $k ?>"<?= texto($nueva, 'rol') === $k ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach ?></select><?= errorCampo($erroresNueva, 'rol') ?></label>
    <label>Grado en el que estudia <select name="cohorte"<?= invalido($erroresNueva, 'cohorte') ?>><?php $opcionesGrado((int) texto($nueva, 'cohorte')) ?></select><?= errorCampo($erroresNueva, 'cohorte') ?></label>
    <label>Cargo (opcional) <input name="cargo" maxlength="60" placeholder="Delegado, subdelegado, secretaría" value="<?= e(texto($nueva, 'cargo')) ?>"<?= invalido($erroresNueva, 'cargo') ?>><?= errorCampo($erroresNueva, 'cargo') ?></label>
    <label data-es-alumno>Código de alumno <input name="codigo" maxlength="20" autocomplete="off" value="<?= e(texto($nueva, 'codigo')) ?>"<?= invalido($erroresNueva, 'codigo') ?>><?= errorCampo($erroresNueva, 'codigo') ?></label>
    <label>Nombres <input name="nombres" maxlength="80" value="<?= e(texto($nueva, 'nombres')) ?>"<?= invalido($erroresNueva, 'nombres') ?>><?= errorCampo($erroresNueva, 'nombres') ?: errorCampo($erroresNueva, 'nombre') ?></label>
    <label>Apellidos <input name="apellidos" maxlength="80" value="<?= e(texto($nueva, 'apellidos')) ?>"<?= invalido($erroresNueva, 'apellidos') ?>><?= errorCampo($erroresNueva, 'apellidos') ?></label>
    <p class="suave" data-es-alumno>La persona quedará en la lista de su grado. Si su código ya está en la nómina, se usan los nombres de ahí.</p>
    <label class="opcion"><input type="checkbox" name="sin_lista" value="1"<?= texto($nueva, 'sin_lista') === '1' ? ' checked' : '' ?>> Cuenta técnica: no es un alumno</label>
    <button class="principal" name="accion" value="crear">Crear cuenta</button>
  </form>
</div>
<?php pie();
