<?php
session_start();
require 'config.php';
require 'log_auditoria.php';

if (isset($_SESSION['checklist_user_id'])) {
    registrarLog($pdo, 'checklist', $_SESSION['checklist_user_id'], $_SESSION['checklist_user_nome'] ?? null, 'Logout');
}

unset($_SESSION['checklist_user_id'], $_SESSION['checklist_user_nome'], $_SESSION['checklist_ok']);
header('Location: checklist_login.php');
exit;
