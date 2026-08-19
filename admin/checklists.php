<?php
session_start();
require '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$placaFiltro = trim($_GET['placa'] ?? '');

if ($placaFiltro !== '') {
    $stmt = $pdo->prepare('SELECT id, motorista_texto, placa_texto, data_checklist, status_geral, percentual_conformidade, status_preenchimento, criado_em
                            FROM checklists WHERE placa_texto = ? ORDER BY criado_em DESC');
    $stmt->execute([$placaFiltro]);
} else {
    $stmt = $pdo->query('SELECT id, motorista_texto, placa_texto, data_checklist, status_geral, percentual_conformidade, status_preenchimento, criado_em
                          FROM checklists ORDER BY criado_em DESC');
}
$checklists = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checklists — Painel administrativo</title>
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
  .top-bar nav{display:flex;align-items:center;gap:6px;flex-wrap:wrap;}
  .top-bar nav a{
    padding:9px 16px;border-radius:7px;font-size:0.9rem;font-weight:600;
    color:#2f6f76;text-decoration:none;transition:background .15s;
  }
  .top-bar nav a:hover{background:#eaf3f4;}
  .top-bar .user-info{font-size:0.9rem;color:#5c6a70;margin-left:6px;padding-left:14px;border-left:1px solid #e2e8ea;}
  .top-bar nav a.sair-link{color:#a12727;}
  .top-bar nav a.sair-link:hover{background:#fbe9e9;}

  table.admin-table{width:100%;border-collapse:collapse;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.08);border-radius:8px;overflow:hidden;}
  table.admin-table th, table.admin-table td{padding:10px 12px;border-bottom:1px solid #e2e8ea;text-align:left;font-size:0.85rem;}
  table.admin-table th{background:#f3f6f7;}
  table.admin-table tr:hover{background:#fafcfc;}
  .badge{display:inline-block;padding:2px 10px;border-radius:12px;font-size:0.75rem;font-weight:600;}
  .badge-conforme{background:#e1f3e6;color:#1e7a3b;}
  .badge-atencao{background:#fdf1d6;color:#8a6100;}
  .badge-nc{background:#fbe1e1;color:#a12727;}
  .badge-andamento{background:#e6ecfd;color:#2b4bb0;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Checklists</h1>
    <nav>
      <a href="dashboard.php">🏠 Painel</a>
      <a href="situacao_frota.php">Situação da frota</a>
      <a href="comparativo.php">Comparativo</a>
      <a href="usuarios_checklist.php">Usuários do checklist</a>
      <a href="revisoes.php">Revisões dos veículos</a>
      <a href="documentos.php">Documentos dos veículos</a>
      <span class="user-info">Olá, <?= htmlspecialchars($_SESSION['admin_nome']) ?></span>
      <a href="../logout.php" class="sair-link">Sair</a>
    </nav>
  </div>

  <?php if ($placaFiltro !== ''): ?>
    <p style="margin:0 0 14px;font-size:0.85rem;color:#5c6a70;">
      Mostrando apenas a placa <strong><?= htmlspecialchars($placaFiltro) ?></strong> ·
      <a href="checklists.php" style="color:#2f6f76;text-decoration:none;font-weight:600;">Ver todos</a>
    </p>
  <?php endif; ?>

  <table class="admin-table">
    <thead>
      <tr>
        <th>Data</th>
        <th>Motorista</th>
        <th>Placa</th>
        <th>Status</th>
        <th>Conformidade</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($checklists as $c): ?>
        <?php
          $badgeClass = $c['status_geral'] === 'Conforme'
              ? 'badge-conforme'
              : ($c['status_geral'] === 'Atenção' ? 'badge-atencao' : 'badge-nc');
        ?>
        <tr>
          <td><?= htmlspecialchars($c['data_checklist']) ?></td>
          <td><?= htmlspecialchars($c['motorista_texto']) ?></td>
          <td><?= htmlspecialchars($c['placa_texto']) ?></td>
          <td>
            <?php if ($c['status_preenchimento'] === 'aberto'): ?>
              <span class="badge badge-andamento">Em andamento (saída)</span>
            <?php else: ?>
              <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($c['status_geral']) ?></span>
            <?php endif; ?>
          </td>
          <td><?= $c['status_preenchimento'] === 'aberto' ? '—' : htmlspecialchars($c['percentual_conformidade']) . '%' ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$checklists): ?>
        <tr><td colspan="5">Nenhum checklist encontrado.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
