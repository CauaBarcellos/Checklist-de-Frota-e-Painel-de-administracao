<?php
session_start();
require '../config.php';
require '../log_auditoria.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$erroDuplicado = false;

// ---------- Criar novo usuário de auditoria ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['criar'])) {
    $nome    = trim($_POST['nome'] ?? '');
    $usuario = trim($_POST['usuario'] ?? '');
    $senha   = $_POST['senha'] ?? '';

    if ($nome !== '' && $usuario !== '' && $senha !== '') {
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        try {
            $stmt = $pdo->prepare('INSERT INTO usuarios_auditoria (nome, usuario, senha_hash) VALUES (?,?,?)');
            $stmt->execute([$nome, $usuario, $hash]);
            registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Criou usuário de auditoria', 'Usuário: ' . $usuario . ' (' . $nome . ')');
            header('Location: usuarios_auditoria.php?sucesso=1');
            exit;
        } catch (PDOException $e) {
            $erroDuplicado = true;
        }
    }
}

// ---------- Ativar / inativar ----------
if (isset($_GET['inativar'])) {
    $pdo->prepare('UPDATE usuarios_auditoria SET ativo = 0 WHERE id = ?')->execute([(int) $_GET['inativar']]);
    registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Inativou usuário de auditoria', 'ID ' . (int) $_GET['inativar']);
    header('Location: usuarios_auditoria.php');
    exit;
}
if (isset($_GET['ativar'])) {
    $pdo->prepare('UPDATE usuarios_auditoria SET ativo = 1 WHERE id = ?')->execute([(int) $_GET['ativar']]);
    registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Reativou usuário de auditoria', 'ID ' . (int) $_GET['ativar']);
    header('Location: usuarios_auditoria.php');
    exit;
}

$usuarios = $pdo->query('SELECT id, nome, usuario, ativo, criado_em FROM usuarios_auditoria ORDER BY nome')->fetchAll();
$sucesso = isset($_GET['sucesso']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Usuários do log de auditoria</title>
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="../css/admin-mobile.css">
<style>
  .admin-wrap{max-width:900px;margin:30px auto;padding:0 16px;}
  .top-bar{
    display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;
    background:#fff;padding:16px 22px;border-radius:10px;margin-bottom:26px;
    box-shadow:0 1px 4px rgba(0,0,0,0.08);
  }
  .top-bar h1{margin:0;font-size:1.35rem;color:#1f2d31;}
  .top-bar nav a{padding:9px 16px;border-radius:7px;font-size:0.9rem;font-weight:600;color:#2f6f76;text-decoration:none;}
  .top-bar nav a:hover{background:#eaf3f4;}
  .card{background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.08);padding:18px;border-radius:8px;margin-bottom:22px;}
  .card h2{margin-top:0;font-size:1rem;}
  .card p{font-size:0.8rem;color:#5c6a70;margin:2px 2px 12px;}
  .form-grid{display:grid;grid-template-columns:repeat(3,1fr) auto;gap:12px;align-items:end;}
  .form-grid .field label{display:block;font-size:0.78rem;color:#5c6a70;margin-bottom:4px;}
  .form-grid .field input{width:100%;padding:7px;border:1px solid var(--line-strong,#8fa0a8);border-radius:3px;box-sizing:border-box;}
  table.admin-table{width:100%;border-collapse:collapse;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.08);border-radius:8px;overflow:hidden;}
  table.admin-table th, table.admin-table td{padding:9px 12px;border-bottom:1px solid #e2e8ea;text-align:left;font-size:0.85rem;}
  table.admin-table th{background:#f3f6f7;}
  .badge{display:inline-block;padding:2px 10px;border-radius:12px;font-size:0.75rem;font-weight:600;}
  .badge-ativo{background:#e1f3e6;color:#1e7a3b;}
  .badge-inativo{background:#f0f0f0;color:#767676;}
  .acao-link{font-size:0.8rem;text-decoration:none;color:#2f6f76;}
  .acao-link:hover{text-decoration:underline;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Usuários do log de auditoria</h1>
    <nav>
      <a href="dashboard.php">← Checklists</a>
    </nav>
  </div>

  <?php if ($sucesso): ?>
    <div class="alert alert-success">Usuário criado com sucesso.</div>
  <?php endif; ?>
  <?php if ($erroDuplicado): ?>
    <div class="alert alert-error">Já existe um usuário com esse nome de login.</div>
  <?php endif; ?>

  <div class="card">
    <h2>Conceder acesso ao log</h2>
    <p>Essa senha é usada em uma tela separada (<code>auditoria_login.php</code>), independente do login do painel administrativo. O admin não acessa o log com a própria conta — só quem tiver um usuário criado aqui.</p>
    <form method="post" action="usuarios_auditoria.php">
      <input type="hidden" name="criar" value="1">
      <div class="form-grid">
        <div class="field"><label>Nome completo</label><input type="text" name="nome" required></div>
        <div class="field"><label>Usuário (login)</label><input type="text" name="usuario" required></div>
        <div class="field"><label>Senha</label><input type="text" name="senha" required></div>
        <div class="field"><button type="submit" class="btn btn-primary">Criar</button></div>
      </div>
    </form>
  </div>

  <table class="admin-table">
    <thead>
      <tr>
        <th>Nome</th>
        <th>Usuário</th>
        <th>Status</th>
        <th>Criado em</th>
        <th>Ação</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($usuarios as $u): ?>
        <tr>
          <td><?= htmlspecialchars($u['nome']) ?></td>
          <td><?= htmlspecialchars($u['usuario']) ?></td>
          <td>
            <?php if ($u['ativo']): ?>
              <span class="badge badge-ativo">Ativo</span>
            <?php else: ?>
              <span class="badge badge-inativo">Inativo</span>
            <?php endif; ?>
          </td>
          <td><?= htmlspecialchars($u['criado_em']) ?></td>
          <td>
            <?php if ($u['ativo']): ?>
              <a class="acao-link" href="usuarios_auditoria.php?inativar=<?= (int) $u['id'] ?>" onclick="return confirm('Inativar este usuário?');">Inativar</a>
            <?php else: ?>
              <a class="acao-link" href="usuarios_auditoria.php?ativar=<?= (int) $u['id'] ?>">Reativar</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$usuarios): ?>
        <tr><td colspan="5">Nenhum usuário cadastrado ainda.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
