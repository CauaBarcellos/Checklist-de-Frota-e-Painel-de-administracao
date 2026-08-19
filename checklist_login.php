<?php
session_start();
require 'config.php';
require 'seguranca.php';
require 'log_auditoria.php';

$erro = false;
$bloqueioMin = verificarBloqueio($pdo, 'checklist');

if ($bloqueioMin === null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = trim($_POST['usuario'] ?? '');
    $senha   = $_POST['senha'] ?? '';

    $stmt = $pdo->prepare('SELECT id, nome, senha_hash FROM usuarios_checklist WHERE usuario = ? AND ativo = 1');
    $stmt->execute([$usuario]);
    $u = $stmt->fetch();

    if ($u && password_verify($senha, $u['senha_hash'])) {
        limparTentativas($pdo, 'checklist');
        session_regenerate_id(true);
        $_SESSION['checklist_user_id']   = $u['id'];
        $_SESSION['checklist_user_nome'] = $u['nome'];
        registrarLog($pdo, 'checklist', $u['id'], $u['nome'], 'Login');
        header('Location: checklist.php');
        exit;
    }

    registrarLog($pdo, 'checklist', null, $usuario !== '' ? $usuario : null, 'Falha de login', 'Usuário: ' . $usuario);
    registrarFalha($pdo, 'checklist');
    $bloqueioMin = verificarBloqueio($pdo, 'checklist');
    if ($bloqueioMin === null) {
        $erro = true;
    }
}

if (isset($_SESSION['checklist_user_id'])) {
    header('Location: checklist.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Acesso ao Checklist</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <div class="titlebar">
      <h1>Checklist de Transporte</h1>
      <div class="tag">Acesso restrito</div>
    </div>
    <?php if ($bloqueioMin !== null): ?>
      <div class="alert alert-error">Muitas tentativas incorretas. Tente novamente em <?= $bloqueioMin ?> minuto<?= $bloqueioMin > 1 ? 's' : '' ?>.</div>
    <?php elseif ($erro): ?>
      <div class="alert alert-error">Usuário ou senha inválidos.</div>
    <?php endif; ?>
    <form method="post" action="checklist_login.php">
      <div class="field" style="margin-bottom:16px;">
        <label>Usuário</label>
        <input type="text" name="usuario" required autofocus <?= $bloqueioMin !== null ? 'disabled' : '' ?>>
      </div>
      <div class="field" style="margin-bottom:22px;">
        <label>Senha</label>
        <input type="password" name="senha" required <?= $bloqueioMin !== null ? 'disabled' : '' ?>>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;" <?= $bloqueioMin !== null ? 'disabled' : '' ?>>Entrar</button>
    </form>
  </div>
</div>
</body>
</html>
