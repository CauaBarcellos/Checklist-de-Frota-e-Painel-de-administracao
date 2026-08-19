<?php
session_start();
if (isset($_SESSION['admin_id'])) {
    header('Location: admin/dashboard.php');
    exit;
}
$erro = isset($_GET['erro']) ? (int) $_GET['erro'] : 0;
$minutosBloqueio = isset($_GET['min']) ? (int) $_GET['min'] : 0;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login administrativo</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <div class="titlebar">
      <h1>Painel administrativo</h1>
    </div>
    <?php if ($erro === 1): ?>
      <div class="alert alert-error">Usuário ou senha inválidos.</div>
    <?php elseif ($erro === 2): ?>
      <div class="alert alert-error">Muitas tentativas incorretas. Tente novamente em <?= $minutosBloqueio ?> minuto<?= $minutosBloqueio > 1 ? 's' : '' ?>.</div>
    <?php endif; ?>
    <form method="post" action="autenticar.php">
      <div class="field" style="margin-bottom:16px;">
        <label>Usuário</label>
        <input type="text" name="usuario" required autofocus>
      </div>
      <div class="field" style="margin-bottom:22px;">
        <label>Senha</label>
        <input type="password" name="senha" required>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;" <?= $erro === 2 ? 'disabled' : '' ?>>Entrar</button>
    </form>
  </div>
</div>
</body>
</html>
