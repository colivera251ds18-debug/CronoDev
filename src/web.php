<?php
declare(strict_types=1);

require_once __DIR__ . '/base.php';
require_once __DIR__ . '/fechas.php';
require_once __DIR__ . '/semestres.php';
require_once __DIR__ . '/eventos.php';
require_once __DIR__ . '/usuarios.php';
require_once __DIR__ . '/nomina.php';
require_once __DIR__ . '/listas.php';

set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!DOCTYPE html><html lang="es"><meta charset="utf-8"><title>Error</title><p>No se pudo completar la operación. '
        . 'Si acabas de instalar el portal, revisa que MySQL esté encendido y que hayas ejecutado <code>php bin/instalar.php</code>.</p></html>';
});

$conHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('cronodev');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $conHttps]);
ini_set('session.use_strict_mode', '1');     // ignora un identificador de sesión que el servidor no haya emitido
ini_set('session.use_only_cookies', '1');    // el identificador no puede viajar en la URL
ini_set('session.sid_length', '48');         // identificador de sesión más largo y difícil de adivinar
ini_set('session.sid_bits_per_character', '6');
ini_set('session.gc_maxlifetime', '28800');  // 8 horas: un evento largo no debe cerrar la sesión de quien llama lista
session_start();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cross-Origin-Opener-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; object-src 'none'; form-action 'self'; frame-src 'none'; frame-ancestors 'none'; base-uri 'none'");
if ($conHttps) {
    header('Strict-Transport-Security: max-age=31536000'); // exige HTTPS en las siguientes visitas
}

function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ir(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

/** Cierra las demás sesiones cuando cambia la contraseña. */
function huellaClave(array $u): string
{
    return hash('sha256', $u['clave_hash']);
}

function iniciarSesion(array $u): void
{
    session_regenerate_id(true);
    $_SESSION = ['usuario_id' => (int) $u['id'], 'huella' => huellaClave($u)];
}

function usuarioActual(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = isset($_SESSION['usuario_id']) ? buscarUsuario($_SESSION['usuario_id']) : null;
        if ($u && (!$u['activo'] || !hash_equals(huellaClave($u), $_SESSION['huella']))) {
            $u = null;
            $_SESSION = [];
        }
    }
    return $u;
}

function exigirSesion(?string $rol = null): array
{
    $u = usuarioActual();
    if (!$u) {
        ir('login.php');
    }
    if ($u['debe_cambiar_clave'] && basename($_SERVER['SCRIPT_NAME']) !== 'clave.php') {
        ir('clave.php');
    }
    if ($rol !== null && $u['rol'] !== $rol) {
        mostrarError(403, 'Tu cuenta no tiene permiso para esta página.');
    }
    return $u;
}

function csrf(): string
{
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function verificarCsrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', texto($_POST, 'csrf')) || empty($_SESSION['csrf'])) {
        mostrarError(403, 'La página venció. Vuelve atrás, recárgala e inténtalo otra vez.');
    }
}

function mensaje(string $texto): void
{
    $_SESSION['mensaje'] = $texto;
}

function mostrarError(int $codigo, string $texto): never
{
    http_response_code($codigo);
    cabecera('Aviso');
    echo '<h1>Aviso</h1><p>' . e($texto) . '</p><p><a href="index.php">Ir al calendario</a></p>';
    pie();
    exit;
}

/** Mensaje de error de un campo, si lo hay. */
function errorCampo(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? '<span class="error" id="error-' . e($campo) . '">' . e($errores[$campo]) . '</span>' : '';
}

function invalido(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? ' aria-invalid="true" aria-describedby="error-' . e($campo) . '"' : '';
}

function etiqueta(string $tipo): string
{
    return '<span class="etiqueta ' . strtolower($tipo) . '">[' . e($tipo) . ']</span>';
}

function cabecera(string $titulo, string $actual = ''): void
{
    $u = usuarioActual();
    $menu = ['index.php' => 'Calendario'];
    if ($u && !$u['debe_cambiar_clave']) {
        $menu = $u['rol'] === 'junta_carrera'
            ? $menu + ['eventos.php' => 'Eventos', 'listas.php' => 'Listas', 'nomina.php' => 'Nómina', 'cuentas.php' => 'Cuentas']
            : $menu + ['listas.php' => 'Listas', 'nomina.php' => 'Nómina'];
    }
    ?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> | CronoDev 2027</title>
<link href="https://fonts.googleapis.com/css2?family=Archivo:wght@700&amp;family=Lato:wght@400;700&amp;family=Source+Code+Pro:wght@600&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="css/estilos.css">
</head>
<body<?= count($menu) > 1 ? ' class="con-menu"' : '' ?>>
<header>
  <div class="franja"><div class="ancho">ISTTA · PORTAL DE CARRERA<span class="solo-ancho"> · DESARROLLO DE SISTEMAS DE INFORMACIÓN</span></div></div>
  <div class="ancho barra">
    <a class="marca" href="index.php">CRONODEV 2027</a>
    <nav aria-label="Navegación principal">
      <?php foreach ($menu as $url => $nombre): ?>
      <a href="<?= e($url) ?>"<?= $url === $actual ? ' aria-current="page"' : '' ?>><?= e($nombre) ?></a>
      <?php endforeach ?>
    </nav>
    <div class="sesion">
      <?php if ($u): ?>
      <a href="clave.php" title="Cambiar mi contraseña"><?= e($u['nombre']) ?></a>
      <form method="post" action="salir.php"><?= csrf() ?><button class="chico">Salir</button></form>
      <?php else: ?>
      <a href="login.php">Ingresar</a>
      <?php endif ?>
    </div>
  </div>
</header>
<main class="ancho">
<?php
    if (isset($_SESSION['mensaje'])) {
        echo '<p class="mensaje" role="status">' . e($_SESSION['mensaje']) . '</p>';
        unset($_SESSION['mensaje']);
    }
}

/** El año pedido en la página, si tiene semestres registrados; si no, el vigente. Solo la junta de carrera elige otro. */
function anioElegido(array $u, int $vigente): int
{
    $pedido = (int) (texto($_POST, 'anio') ?: texto($_GET, 'anio'));
    return $u['rol'] === 'junta_carrera' && in_array($pedido, aniosRegistrados(), true) ? $pedido : $vigente;
}

/** Botones para cambiar de año, si hay más de uno registrado. */
function selectorAnio(array $u, int $anio, string $pagina): void
{
    if ($u['rol'] !== 'junta_carrera' || count(aniosRegistrados()) < 2) {
        return;
    }
    echo '<div class="grupo" role="group" aria-label="Año">';
    foreach (aniosRegistrados() as $a) {
        echo '<a class="opcion" href="' . e("$pagina?anio=$a") . '"' . ($a === $anio ? ' aria-current="true"' : '') . '>' . $a . '</a>';
    }
    echo '</div>';
}

/** Los grados que la cuenta puede gestionar en el año. */
function gradosPermitidos(array $u, int $anio): array
{
    $todos = cohortes($anio);
    $suyos = $u['rol'] === 'junta_carrera' ? $todos : array_values(array_intersect($todos, [(int) $u['cohorte']]));
    if (!$suyos) {
        mostrarError(403, 'El grado de tu cuenta ya no está activo este año. Comunícate con la junta de carrera.');
    }
    return $suyos;
}

function pie(): void
{
    echo "</main>\n</body>\n</html>\n";
}
