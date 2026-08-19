<?php
session_start();
require '../config.php';
require '../log_auditoria.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$erroDuplicado = false;

// ---------- Criar novo usuário ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['criar'])) {
    $nome    = trim($_POST['nome'] ?? '');
    $usuario = trim($_POST['usuario'] ?? '');
    $senha   = $_POST['senha'] ?? '';

    if ($nome !== '' && $usuario !== '' && $senha !== '') {
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        try {
            $stmt = $pdo->prepare('INSERT INTO usuarios_checklist (nome, usuario, senha_hash) VALUES (?,?,?)');
            $stmt->execute([$nome, $usuario, $hash]);
            registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Criou usuário do checklist', 'Usuário: ' . $usuario . ' (' . $nome . ')');
            header('Location: usuarios_checklist.php?sucesso=1');
            exit;
        } catch (PDOException $e) {
            $erroDuplicado = true;
        }
    }
}

// ---------- Editar (nome, usuário e, opcionalmente, a senha) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['editar_id'])) {
    $id      = (int) $_POST['editar_id'];
    $nome    = trim($_POST['nome'] ?? '');
    $usuario = trim($_POST['usuario'] ?? '');
    $senha   = $_POST['senha'] ?? '';

    if ($nome !== '' && $usuario !== '') {
        try {
            if ($senha !== '') {
                $hash = password_hash($senha, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE usuarios_checklist SET nome = ?, usuario = ?, senha_hash = ? WHERE id = ?');
                $stmt->execute([$nome, $usuario, $hash, $id]);
                $detalheLog = 'Nome, usuário e senha atualizados';
            } else {
                $stmt = $pdo->prepare('UPDATE usuarios_checklist SET nome = ?, usuario = ? WHERE id = ?');
                $stmt->execute([$nome, $usuario, $id]);
                $detalheLog = 'Nome e usuário atualizados (senha mantida)';
            }
            registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Editou usuário do checklist', 'ID ' . $id . ' · ' . $detalheLog);
            header('Location: usuarios_checklist.php?sucesso=2');
            exit;
        } catch (PDOException $e) {
            $erroDuplicado = true;
            $editandoId = $id; // mantém o formulário de edição aberto pra corrigir
        }
    }
}

// ---------- Ativar / inativar ----------
if (isset($_GET['inativar'])) {
    $pdo->prepare('UPDATE usuarios_checklist SET ativo = 0 WHERE id = ?')->execute([(int) $_GET['inativar']]);
    registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Inativou usuário do checklist', 'ID ' . (int) $_GET['inativar']);
    header('Location: usuarios_checklist.php');
    exit;
}
if (isset($_GET['ativar'])) {
    $pdo->prepare('UPDATE usuarios_checklist SET ativo = 1 WHERE id = ?')->execute([(int) $_GET['ativar']]);
    registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Reativou usuário do checklist', 'ID ' . (int) $_GET['ativar']);
    header('Location: usuarios_checklist.php');
    exit;
}

// Usuário sendo editado no momento (via link "Editar")
if (!isset($editandoId)) {
    $editandoId = isset($_GET['editar']) ? (int) $_GET['editar'] : null;
}
$usuarioEditando = null;
if ($editandoId) {
    $stmt = $pdo->prepare('SELECT id, nome, usuario FROM usuarios_checklist WHERE id = ?');
    $stmt->execute([$editandoId]);
    $usuarioEditando = $stmt->fetch();
}

$usuarios = $pdo->query('SELECT id, nome, usuario, ativo, criado_em FROM usuarios_checklist ORDER BY nome')->fetchAll();
$sucesso = isset($_GET['sucesso']) ? (int) $_GET['sucesso'] : 0;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Usuários do checklist</title>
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
  .top-bar nav{display:flex;align-items:center;gap:6px;flex-wrap:wrap;}
  .top-bar nav a{
    padding:9px 16px;border-radius:7px;font-size:0.9rem;font-weight:600;
    color:#2f6f76;text-decoration:none;transition:background .15s;
  }
  .top-bar nav a:hover{background:#eaf3f4;}
  .card{background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.08);padding:18px;border-radius:8px;margin-bottom:22px;}
  .card h2{margin-top:0;font-size:1rem;}
  .card.edicao{border:2px solid #2f6f76;}
  .form-grid{display:grid;grid-template-columns:repeat(3,1fr) auto;gap:12px;align-items:end;}
  .form-grid .field label{display:block;font-size:0.78rem;color:#5c6a70;margin-bottom:4px;}
  .form-grid .field input{width:100%;padding:7px;border:1px solid var(--line-strong,#8fa0a8);border-radius:3px;box-sizing:border-box;}
  .form-grid .field small{display:block;font-size:0.68rem;color:#8a9aa0;margin-top:3px;}
  table.admin-table{width:100%;border-collapse:collapse;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.08);border-radius:8px;overflow:hidden;}
  table.admin-table th, table.admin-table td{padding:9px 12px;border-bottom:1px solid #e2e8ea;text-align:left;font-size:0.85rem;}
  table.admin-table th{background:#f3f6f7;}
  .badge{display:inline-block;padding:2px 10px;border-radius:12px;font-size:0.75rem;font-weight:600;}
  .badge-ativo{background:#e1f3e6;color:#1e7a3b;}
  .badge-inativo{background:#f0f0f0;color:#767676;}
  .acao-link{font-size:0.8rem;text-decoration:none;color:#2f6f76;margin-right:10px;}
  .acao-link:hover{text-decoration:underline;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Usuários do checklist</h1>
    <nav>
      <a href="dashboard.php">🏠 Painel</a>
    </nav>
  </div>

  <?php if ($sucesso === 1): ?>
    <div class="alert alert-success">Usuário criado com sucesso.</div>
  <?php elseif ($sucesso === 2): ?>
    <div class="alert alert-success">Usuário atualizado com sucesso.</div>
  <?php endif; ?>
  <?php if ($erroDuplicado): ?>
    <div class="alert alert-error">Já existe um usuário com esse nome de login.</div>
  <?php endif; ?>

  <?php if ($usuarioEditando): ?>
    <div class="card edicao">
      <h2>Editando: <?= htmlspecialchars($usuarioEditando['nome']) ?></h2>
      <form method="post" action="usuarios_checklist.php">
        <input type="hidden" name="editar_id" value="<?= (int) $usuarioEditando['id'] ?>">
        <div class="form-grid">
          <div class="field"><label>Nome completo</label><input type="text" name="nome" value="<?= htmlspecialchars($usuarioEditando['nome']) ?>" required></div>
          <div class="field"><label>Usuário (login)</label><input type="text" name="usuario" value="<?= htmlspecialchars($usuarioEditando['usuario']) ?>" required></div>
          <div class="field">
            <label>Nova senha</label>
            <input type="text" name="senha" placeholder="Deixe em branco para manter">
            <small>Só preencha se quiser trocar a senha atual.</small>
          </div>
          <div class="field">
            <button type="submit" class="btn btn-primary">Salvar</button>
          </div>
        </div>
      </form>
      <p style="margin:12px 2px 0;"><a href="usuarios_checklist.php" style="font-size:0.8rem;color:#5c6a70;">Cancelar edição</a></p>
    </div>
  <?php else: ?>
    <div class="card">
      <h2>Adicionar funcionário</h2>
      <form method="post" action="usuarios_checklist.php">
        <input type="hidden" name="criar" value="1">
        <div class="form-grid">
          <div class="field"><label>Nome completo</label><input type="text" name="nome" required></div>
          <div class="field"><label>Usuário (login)</label><input type="text" name="usuario" required></div>
          <div class="field"><label>Senha</label><input type="text" name="senha" required></div>
          <div class="field"><button type="submit" class="btn btn-primary">Criar</button></div>
        </div>
      </form>
    </div>
  <?php endif; ?>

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
            <a class="acao-link" href="usuarios_checklist.php?editar=<?= (int) $u['id'] ?>">Editar</a>
            <?php if ($u['ativo']): ?>
              <a class="acao-link" href="usuarios_checklist.php?inativar=<?= (int) $u['id'] ?>" onclick="return confirm('Inativar este usuário? Ele não conseguirá mais logar no checklist.');">Inativar</a>
            <?php else: ?>
              <a class="acao-link" href="usuarios_checklist.php?ativar=<?= (int) $u['id'] ?>">Reativar</a>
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
