# CronoDev 2027

Portal de la carrera de Desarrollo de Sistemas de Información del ISTTA. Informa los eventos del año a los alumnos y permitirá que las juntas directivas llamen lista en ellos.

## Qué incluye por ahora

- Calendario público por mes y como cronograma, con filtros y avisos de cambios.
- Gestión de eventos para la junta de carrera: borrador, publicar, reprogramar y cancelar.
- Cuentas para la junta de carrera y las juntas de semestre.
- Las tablas de nómina y asistencia, todavía sin pantallas.

## Instalar en Laragon

Necesitas PHP 8.1 o superior y MySQL.

1. Copia o clona el proyecto en `C:\laragon\www\CronoDev` y enciende Laragon.
2. Si tu MySQL no usa el usuario `root` sin clave, copia `config/local.ejemplo.php` como `config/local.php` y cambia los datos.
3. Abre la terminal de Laragon en la carpeta del proyecto y ejecuta:

   ```
   php bin/instalar.php
   ```

   Crea la base `cronodev` y muestra el usuario y la clave temporal de la junta de carrera.
4. Entra a `http://localhost/CronoDev/public/`.

## Pruebas

```
php tests/ejecutar.php
```

Usa una base aparte, `cronodev_pruebas`, que crea y borra en cada ejecución.

## Antes de publicarlo en un hosting

- La carpeta pública del sitio debe ser `public/`. Así, `config/`, `src/` y `database/` no quedan accesibles desde internet.
- Usa HTTPS y un usuario de MySQL propio, con clave.
- No subas nóminas ni claves a este repositorio.

## Carpetas

| Carpeta | Contenido |
| --- | --- |
| `public/` | Páginas, estilos y JavaScript |
| `src/` | Reglas de eventos, cuentas y semestres |
| `database/` | Tablas |
| `bin/` | Instalador |
| `tests/` | Pruebas de las reglas |
