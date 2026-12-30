<?php
declare(strict_types=1);

date_default_timezone_set('America/Lima');
mb_internal_encoding('UTF-8');

/** Error que se le puede mostrar a la persona. $campos: nombre del campo => mensaje. */
class ErrorValidacion extends RuntimeException
{
    public function __construct(public array $campos, string $mensaje = 'Revisa los datos marcados.')
    {
        parent::__construct($mensaje);
    }
}

function config(): array
{
    static $config = null;
    if ($config === null) {
        $local = __DIR__ . '/../config/local.php';
        $config = array_merge(require __DIR__ . '/../config/local.ejemplo.php', is_file($local) ? require $local : []);
        foreach (['db_host', 'db_puerto', 'db_nombre', 'db_usuario', 'db_clave'] as $clave) {
            $valor = getenv('CRONODEV_' . strtoupper($clave));
            if ($valor !== false) {
                $config[$clave] = $valor;
            }
        }
    }
    return $config;
}

function conectar(bool $conBase = true): PDO
{
    $c = config();
    $dsn = "mysql:host={$c['db_host']};port={$c['db_puerto']};charset=utf8mb4" . ($conBase ? ";dbname={$c['db_nombre']}" : '');
    $pdo = new PDO($dsn, $c['db_usuario'], $c['db_clave'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '-05:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE'");
    return $pdo;
}

function db(): PDO
{
    static $pdo = null;
    return $pdo ??= conectar();
}

function consulta(string $sql, array $datos = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($datos);
    return $st;
}

function transaccion(callable $f): mixed
{
    if (db()->inTransaction()) {
        return $f(); // ya hay una abierta: forma parte de ella
    }
    db()->beginTransaction();
    try {
        $r = $f();
        db()->commit();
        return $r;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

function registrar(?int $usuarioId, string $accion, string $tabla, int $id, ?array $antes, ?array $despues): void
{
    $json = fn(?array $v) => $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    consulta(
        'INSERT INTO historial (usuario_id, accion, tabla, registro_id, valor_anterior, valor_nuevo) VALUES (?,?,?,?,?,?)',
        [$usuarioId, $accion, $tabla, $id, $json($antes), $json($despues)]
    );
}

/** Lee un texto de un formulario. Un arreglo o un valor ausente cuenta como vacío. */
function texto(array $datos, string $campo): string
{
    $v = $datos[$campo] ?? '';
    return is_string($v) ? trim($v) : '';
}
