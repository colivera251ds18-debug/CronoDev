<?php
require __DIR__ . '/../src/web.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificarCsrf();
    $_SESSION = [];
    session_regenerate_id(true);
}
ir('index.php');
