# CronoDev 2027

Portal de la carrera de Desarrollo de Sistemas de Información del ISTTA. Informa los eventos del año a los alumnos y permite que las juntas directivas llamen lista en ellos.

## Qué incluye por ahora

- Calendario público por mes y como cronograma, con filtros y avisos de cambios.
- Gestión de eventos para la junta de carrera: borrador, publicar, reprogramar y cancelar.
- Cuentas para la junta de carrera y las juntas de semestre.
- Nómina por grado: agregar, editar, importar desde CSV con revisión previa y exportar.
- Semestres: la junta de carrera registra el siguiente o uno pasado y ajusta sus fechas. El día que empieza un semestre, cada grado pasa solo al ciclo siguiente con su nómina; quien terminó el ciclo VI ya no pasa.
- Cada integrante de una junta está en la nómina y en la lista de su grado: su cuenta se enlaza con su código de alumno. Una cuenta técnica queda fuera de las listas.
- Pase de lista desde el celular: una lista por evento, día y grado. Solo hay Asistió o Falta, y al cerrar la lista los pendientes pasan a Falta. Sin conexión, las marcas esperan en el celular y se envían al recuperarla.

## CSV de la nómina

Debe tener las columnas `código`, `apellidos` y `nombres`. La columna `estado` es opcional (Activo, Retirado o Reserva). Sirve el CSV que guarda Excel, con coma o punto y coma.

## Instalar en Laragon

Necesitas PHP 8.1 o superior y MySQL.

1. Copia o clona el proyecto en `C:\laragon\www\CronoDev` y enciende Laragon.
2. Si tu MySQL no usa el usuario `root` sin clave, copia `config/local.ejemplo.php` como `config/local.php` y cambia los datos.
3. Abre la terminal de Laragon en la carpeta del proyecto y ejecuta:

   ```
   php bin/instalar.php
   ```

   Crea la base `cronodev` y muestra el usuario y la contraseña temporal de la junta de carrera. Repítelo cada vez que actualices el proyecto: conserva los datos y pone al día las tablas.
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
| `src/` | Reglas de eventos, listas, nómina, cuentas y semestres |
| `database/` | Tablas |
| `bin/` | Instalador |
| `tests/` | Pruebas de las reglas |
