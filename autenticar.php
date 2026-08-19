<?php
session_start();
require 'config.php';
require 'seguranca.php';
require 'log_auditoria.php';

// Bloqueia se esse IP já errou demais recentemente
$bloqueioRestante = verificarBloqueio($pdo, 'admin');
if ($bloqueioRestante !== null) {
    header('Location: login.php?erro=2&min=' . $bloqueioRestante);
    exit;
}

$usuario = trim($_POST['usuario'] ?? '');
$senha   = $_POST['senha'] ?? '';

$stmt = $pdo->prepare('SELECT id, nome, senha_hash FROM usuarios_admin WHERE usuario = ?');
$stmt->execute([$usuario]);
$admin = $stmt->fetch();

if ($admin && password_verify($senha, $admin['senha_hash'])) {
    limparTentativas($pdo, 'admin');

    // Evita fixação de sessão
    session_regenerate_id(true);
    $_SESSION['admin_id']   = $admin['id'];
    $_SESSION['admin_nome'] = $admin['nome'];
    registrarLog($pdo, 'admin', $admin['id'], $admin['nome'], 'Login');
    header('Location: admin/dashboard.php');
    exit;
}

registrarLog($pdo, 'admin', null, $usuario !== '' ? $usuario : null, 'Falha de login', 'Usuário: ' . $usuario);
registrarFalha($pdo, 'admin');
header('Location: login.php?erro=1');
exit;
