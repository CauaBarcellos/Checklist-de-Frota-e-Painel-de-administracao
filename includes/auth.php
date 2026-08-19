<?php
// Inclua este arquivo no topo de qualquer página que só o admin pode ver.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['admin_id'])) {
    // Está dentro da pasta /admin/, então o login está um nível acima
    header('Location: ../login.php');
    exit;
}
