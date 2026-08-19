<?php
require '../includes/auth.php';
require '../config.php';

function badge(string $status): string {
    $classe = match ($status) {
        'Conforme'     => 'badge-ok',
        'Atenção'      => 'badge-atencao',
        'Não Conforme' => 'badge-nc',
        default        => 'badge-neutro',
    };
    return '<span class="badge ' . $classe . '">' . htmlspecialchars($status ?: '—') . '</span>';
}

$placa = strtoupper(trim($_GET['placa'] ?? ''));
if ($placa === '') {
    header('Location: dashboard.php');
    exit;
}

$stmt = $pdo->prepare("SELECT c.* FROM checklists c
                        LEFT JOIN veiculos v ON v.id = c.veiculo_id
                        WHERE v.placa = ?
                        ORDER BY c.data_checklist DESC, c.id DESC");
$stmt->execute([$placa]);
$historico = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Histórico — <?= htmlspecialchars($placa) ?></title>
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="../css/admin-mobile.css">
</head>
<body>
<div class="sheet">
  <div class="titlebar">
    <h1>Histórico do veículo <?= htmlspecialchars($placa) ?></h1>
    <a class="logout" href="../logout.php">Sair</a>
  </div>

  <section class="block" style="padding-top:20px;">
    <table>
      <thead>
        <tr>
          <th>Data</th>
          <th class="item-col">Motorista</th>
          <th class="item-col">Rota</th>
          <th>Status</th>
          <th>%</th>
          <th>Pallets</th>
          <th>NFs</th>
          <th>Ocorrência</th>
          <th>Detalhe</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($historico)): ?>
          <tr><td colspan="9" style="text-align:center;color:#8b979d;">Nenhum checklist registrado para esta placa.</td></tr>
        <?php endif; ?>
        <?php foreach ($historico as $c): ?>
          <tr>
            <td class="check"><?= date('d/m/Y', strtotime($c['data_checklist'])) ?></td>
            <td class="item"><?= htmlspecialchars($c['motorista_texto']) ?></td>
            <td class="item"><?= htmlspecialchars($c['rota']) ?></td>
            <td class="check"><?= badge($c['status_geral']) ?></td>
            <td class="check"><?= $c['percentual_conformidade'] ?>%</td>
            <td class="check"><?= (int) $c['quantidade_pallets'] ?></td>
            <td class="check"><?= (int) $c['quantidade_nfs'] ?></td>
            <td class="check"><?= $c['ocorrencia_cliente'] === 'Sim' ? '⚠️ Sim' : 'Não' ?></td>
            <td class="check"><a class="link-plain" href="checklist_detalhe.php?id=<?= $c['id'] ?>">Ver</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <div class="nav-row">
    <a href="dashboard.php" class="btn btn-secondary">← Voltar ao painel</a>
  </div>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
