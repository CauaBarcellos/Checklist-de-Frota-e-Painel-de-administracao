<?php
session_start();
require '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$tipoFiltro = $_GET['tipo'] ?? '';

$sql = 'SELECT * FROM log_auditoria';
$params = [];
if (in_array($tipoFiltro, ['admin', 'checklist', 'auditoria'], true)) {
    $sql .= ' WHERE tipo_usuario = ?';
    $params[] = $tipoFiltro;
}
$sql .= ' ORDER BY criado_em DESC LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Log de auditoria</title>
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="../css/admin-mobile.css">
<style>
  .admin-wrap{max-width:1100px;margin:30px auto;padding:0 16px;}
  .top-bar{
    display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;
    background:#fff;padding:16px 22px;border-radius:10px;margin-bottom:26px;
    box-shadow:0 1px 4px rgba(0,0,0,0.08);
  }
  .top-bar h1{margin:0;font-size:1.35rem;color:#1f2d31;}
  .top-bar nav a{padding:9px 16px;border-radius:7px;font-size:0.9rem;font-weight:600;color:#2f6f76;text-decoration:none;}
  .top-bar nav a:hover{background:#eaf3f4;}
  .filtros{margin-bottom:16px;}
  .filtros a{margin-right:14px;font-size:0.85rem;color:#2f6f76;text-decoration:none;padding:4px 10px;border-radius:14px;}
  .filtros a.ativo{background:#2f6f76;color:#fff;}
  table.admin-table{width:100%;border-collapse:collapse;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.08);border-radius:8px;overflow:hidden;}
  table.admin-table th, table.admin-table td{padding:8px 12px;border-bottom:1px solid #e2e8ea;text-align:left;font-size:0.8rem;}
  table.admin-table th{background:#f3f6f7;}
  .tipo-tag{display:inline-block;padding:2px 8px;border-radius:10px;font-size:0.72rem;font-weight:600;}
  .tipo-admin{background:#e6ecfd;color:#2b4bb0;}
  .tipo-checklist{background:#e1f3e6;color:#1e7a3b;}
  .tipo-auditoria{background:#f3e6fd;color:#6b2ba1;}
  .acao-falha{color:#a12727;font-weight:600;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Log de auditoria</h1>
    <nav>
      <a href="dashboard.php">🏠 Painel</a>
    </nav>
  </div>

  <div class="filtros">
    <a href="log.php" class="<?= $tipoFiltro === '' ? 'ativo' : '' ?>">Todos</a>
    <a href="log.php?tipo=admin" class="<?= $tipoFiltro === 'admin' ? 'ativo' : '' ?>">Admin</a>
    <a href="log.php?tipo=checklist" class="<?= $tipoFiltro === 'checklist' ? 'ativo' : '' ?>">Checklist</a>
  </div>

  <table class="admin-table">
    <thead>
      <tr>
        <th>Data/hora</th>
        <th>Tipo</th>
        <th>Usuário</th>
        <th>Ação</th>
        <th>Detalhe</th>
        <th>IP</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($logs as $l): ?>
        <tr>
          <td><?= htmlspecialchars($l['criado_em']) ?></td>
          <td><span class="tipo-tag tipo-<?= htmlspecialchars($l['tipo_usuario']) ?>"><?= htmlspecialchars($l['tipo_usuario']) ?></span></td>
          <td><?= htmlspecialchars($l['usuario_nome'] ?? '—') ?></td>
          <td class="<?= str_contains($l['acao'], 'Falha') ? 'acao-falha' : '' ?>"><?= htmlspecialchars($l['acao']) ?></td>
          <td><?= htmlspecialchars($l['detalhe'] ?? '—') ?></td>
          <td><?= htmlspecialchars($l['ip'] ?? '—') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$logs): ?>
        <tr><td colspan="6">Nenhum registro encontrado ainda.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
  <p style="font-size:0.78rem;color:#8a9aa0;margin-top:12px;">Mostrando os 300 registros mais recentes.</p>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
