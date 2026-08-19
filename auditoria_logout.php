<?php
session_start();
require 'config.php';
require 'log_auditoria.php';

if (isset($_SESSION['auditoria_ok'])) {
    registrarLog($pdo, 'auditoria', null, null, 'Logout');
}

unset($_SESSION['auditoria_ok']);
header('Location: auditoria_login.php');
exit;
