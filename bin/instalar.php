<?php
// Crea la base de datos, las tablas y la primera cuenta de la junta de carrera.
// Uso: php bin/instalar.php [usuario]
// Se puede repetir: no borra datos ni crea otra cuenta si ya hay una.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
foreach (['base', 'fechas', 'semestres', 'usuarios'] as $f) {
    require __DIR__ . "/../src/$f.php";
}

try {
    $nombre = config()['db_nombre'];
    if (!preg_match('/^\w+$/', $nombre)) {
        throw new RuntimeException('El nombre de la base solo puede tener letras, números y guion bajo.');
    }
    conectar(false)->exec("CREATE DATABASE IF NOT EXISTS `$nombre` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $sql = preg_replace('/^--.*$/m', '', file_get_contents(__DIR__ . '/../database/esquema.sql'));
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $orden) {
        db()->exec($orden);
    }
    // Pone al día una base instalada antes de separar el lugar del punto de encuentro.
    if (!consulta("SHOW COLUMNS FROM eventos LIKE 'punto_encuentro'")->fetch()) {
        db()->exec("ALTER TABLE eventos ADD punto_encuentro VARCHAR(160) NOT NULL DEFAULT '' AFTER lugar,
            MODIFY asistencia ENUM('Obligatoria','Opcional','Sin lista','Participativa','Sin observación') NOT NULL");
        db()->exec("UPDATE eventos SET asistencia = CASE asistencia WHEN 'Opcional' THEN 'Participativa' WHEN 'Sin lista' THEN 'Sin observación' ELSE asistencia END");
        db()->exec("ALTER TABLE eventos MODIFY asistencia ENUM('Obligatoria','Participativa','Sin observación') NOT NULL");
    }
    // Agrega el tipo Conmemoración a una base instalada antes de que existiera.
    if (!str_contains((string) consulta("SHOW COLUMNS FROM eventos LIKE 'etiqueta'")->fetch()['Type'], "'CONM'")) {
        db()->exec("ALTER TABLE eventos MODIFY etiqueta ENUM('PASACALLE','ANIV','ACAD','FER','CONM') NOT NULL");
    }
    // Enlaza cada cuenta con su alumno en una base instalada antes de que las juntas estuvieran en las listas.
    if (!consulta("SHOW COLUMNS FROM usuarios LIKE 'alumno_id'")->fetch()) {
        db()->exec('ALTER TABLE usuarios ADD alumno_id INT UNSIGNED NULL AFTER cohorte, ADD sin_lista TINYINT(1) NOT NULL DEFAULT 0 AFTER alumno_id,
            ADD UNIQUE KEY uq_usuario_alumno (alumno_id), ADD FOREIGN KEY (alumno_id) REFERENCES alumnos(id)');
    }
    echo "Base de datos «{$nombre}» lista.\n";

    if (consulta('SELECT 1 FROM usuarios LIMIT 1')->fetch()) {
        echo "Ya hay cuentas registradas; no se creó ninguna.\n";
        exit(0);
    }
    $usuario = $argv[1] ?? 'junta.carrera';
    $clave = crearUsuario(
        ['usuario' => $usuario, 'nombre' => 'Junta de carrera', 'rol' => 'junta_carrera'],
        null,
        (int) semestreVigente()['anio']
    );
    echo "Primera cuenta creada.\n  Usuario: $usuario\n  Contraseña temporal: $clave\nEl portal pedirá cambiarla al ingresar.\n";
} catch (ErrorValidacion $e) {
    fwrite(STDERR, implode("\n", $e->campos ?: [$e->getMessage()]) . "\n");
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, 'No se pudo instalar: ' . $e->getMessage() . "\nRevisa que MySQL esté encendido y los datos de config/local.php.\n");
    exit(1);
}
