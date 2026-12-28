<?php
// Este proyecto se sirve desde public/. Si alguien abre la raíz del proyecto,
// lo enviamos ahí. La ruta es relativa, así funciona aunque el sitio esté en una
// subcarpeta (http://localhost/CronoDev/). En un hosting, apunta el dominio
// directamente a public/ (ver README) y este archivo no se usa.
header('Location: public/', true, 302);
