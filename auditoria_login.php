<?php
session_start();
require 'config.php';
require 'seguranca.php';
require 'log_auditoria.php';

$erro = false;
$bloqueioMin = verificarBloqueio($pdo, 'auditoria');

if ($bloqueioMin === null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $senha = $_POST['senha'] ?? '';

    if ($senha !== '' && hash_equals(SENHA_AUDITORIA, $senha)) {
        limparTentativas($pdo, 'auditoria');
        session_regenerate_id(true);
        $_SESSION['auditoria_ok'] = true;
        registrarLog($pdo, 'auditoria', null, null, 'Login');
        header('Location: auditoria.php');
        exit;
    }

    registrarLog($pdo, 'auditoria', null, null, 'Falha de login');
    registrarFalha($pdo, 'auditoria');
    $bloqueioMin = verificarBloqueio($pdo, 'auditoria');
    if ($bloqueioMin === null) {
        $erro = true;
    }
}

if (isset($_SESSION['auditoria_ok'])) {
    header('Location: auditoria.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Acesso ao Log de Auditoria</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <div class="titlebar">
      <h1>Log de Auditoria</h1>
      <div class="tag">Acesso restrito</div>
    </div>
    <?php if ($bloqueioMin !== null): ?>
      <div class="alert alert-error">Muitas tentativas incorretas. Tente novamente em <?= $bloqueioMin ?> minuto<?= $bloqueioMin > 1 ? 's' : '' ?>.</div>
    <?php elseif ($erro): ?>
      <div class="alert alert-error">Senha incorreta.</div>
    <?php endif; ?>
    <form method="post" action="auditoria_login.php">
      <div class="field" style="margin-bottom:22px;">
        <label>Senha de acesso</label>
        <input type="password" name="senha" required autofocus <?= $bloqueioMin !== null ? 'disabled' : '' ?>>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;" <?= $bloqueioMin !== null ? 'disabled' : '' ?>>Entrar</button>
    </form>
  </div>
</div>
</body>
</html>
