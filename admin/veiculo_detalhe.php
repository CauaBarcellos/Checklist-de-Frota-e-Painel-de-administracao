<?php
session_start();
require '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$placa = strtoupper(trim($_GET['placa'] ?? ''));
if ($placa === '') {
    header('Location: situacao_frota.php');
    exit;
}

// ---------- Histórico completo de checklists dessa placa ----------
$stmt = $pdo->prepare('SELECT id, motorista_texto, data_checklist, rota, roteiro_num, km_inicial, km_final,
                               horario_saida, horario_chegada, status_geral, percentual_conformidade,
                               status_preenchimento, total_ok, total_atencao, total_nao_conforme, total_itens
                        FROM checklists
                        WHERE placa_texto = ?
                        ORDER BY data_checklist DESC, horario_saida DESC');
$stmt->execute([$placa]);
$checklists = $stmt->fetchAll();

// ---------- Histórico de revisões ----------
$stmt = $pdo->prepare('SELECT r.data_revisao, r.proxima_revisao_recomendada, r.km_revisao, r.tipo_servico, r.observacoes
                        FROM revisoes_veiculo r
                        JOIN veiculos v ON v.id = r.veiculo_id
                        WHERE v.placa = ?
                        ORDER BY r.data_revisao DESC');
$stmt->execute([$placa]);
$revisoes = $stmt->fetchAll();

// ---------- Documentos e validade ----------
function statusValidade(string $dataValidade): array {
    $hoje = new DateTime('today');
    $venc = new DateTime($dataValidade);
    $dias = (int) $hoje->diff($venc)->format('%r%a');
    if ($dias < 0)  return ['texto' => 'Vencido há ' . abs($dias) . ' dia' . (abs($dias) != 1 ? 's' : ''), 'classe' => 'venc-vencido'];
    if ($dias <= 30) return ['texto' => 'Vence em ' . $dias . ' dia' . ($dias != 1 ? 's' : ''), 'classe' => 'venc-critico'];
    if ($dias <= 60) return ['texto' => 'Vence em ' . $dias . ' dias', 'classe' => 'venc-atencao'];
    if ($dias <= 90) return ['texto' => 'Vence em ' . $dias . ' dias', 'classe' => 'venc-aviso'];
    return ['texto' => 'Em dia (' . $dias . ' dias)', 'classe' => 'venc-ok'];
}
$stmt = $pdo->prepare('SELECT d.tipo_documento, d.data_validade, d.observacoes
                        FROM documentos_veiculo d
                        JOIN veiculos v ON v.id = d.veiculo_id
                        WHERE v.placa = ?
                        ORDER BY d.data_validade ASC');
$stmt->execute([$placa]);
$documentos = $stmt->fetchAll();

// Resumo geral
$totalChecklists = count($checklists);
$finalizados = array_filter($checklists, fn($c) => $c['status_preenchimento'] === 'finalizado');
$mediaConformidade = $finalizados ? round(array_sum(array_column($finalizados, 'percentual_conformidade')) / count($finalizados), 1) : null;
$naoConformes = count(array_filter($finalizados, fn($c) => $c['status_geral'] === 'Não Conforme'));
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Placa <?= htmlspecialchars($placa) ?> — Detalhe completo</title>
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="../css/admin-mobile.css">
<style>
  body{background:#f4f6f7;}
  .admin-wrap{max-width:1200px;margin:30px auto;padding:0 16px;}
  .top-bar{
    display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;
    background:#fff;padding:16px 22px;border-radius:10px;margin-bottom:26px;
    box-shadow:0 1px 4px rgba(0,0,0,0.08);
  }
  .top-bar h1{margin:0;font-size:1.35rem;color:#1f2d31;}
  .top-bar nav a{padding:9px 16px;border-radius:7px;font-size:0.9rem;font-weight:600;color:#2f6f76;text-decoration:none;}
  .top-bar nav a:hover{background:#eaf3f4;}

  .stats-grid{display:grid;grid-template-columns:repeat(auto-fit, minmax(160px, 1fr));gap:14px;margin-bottom:28px;}
  .stat-card{background:#fff;border-radius:12px;padding:16px 18px;box-shadow:0 1px 4px rgba(0,0,0,0.07);border-left:5px solid var(--cor);}
  .stat-card .stat-num{font-size:1.6rem;font-weight:800;color:#1f2d31;line-height:1;}
  .stat-card .stat-lbl{font-size:0.78rem;color:#5c6a70;margin-top:6px;}

  .card{background:#fff;border-radius:12px;box-shadow:0 1px 4px rgba(0,0,0,0.07);margin-bottom:26px;overflow:hidden;}
  .card-header{padding:14px 20px;font-weight:700;font-size:0.95rem;color:#1f2d31;border-bottom:1px solid #eef2f3;background:#fafcfc;}
  table{width:100%;border-collapse:collapse;}
  table th, table td{padding:10px 16px;border-bottom:1px solid #eef2f3;text-align:left;font-size:0.83rem;}
  table th{background:#f7f9f9;color:#5c6a70;font-weight:600;}
  table tr:last-child td{border-bottom:none;}

  .badge{display:inline-block;padding:3px 11px;border-radius:12px;font-size:0.74rem;font-weight:700;}
  .badge-conforme{background:#e1f3e6;color:#1e7a3b;}
  .badge-atencao{background:#fdf1d6;color:#8a6100;}
  .badge-nc{background:#fbe1e1;color:#a12727;}
  .badge-andamento{background:#e6ecfd;color:#2b4bb0;}

  .status-tag{display:inline-block;padding:3px 10px;border-radius:12px;font-size:0.75rem;font-weight:600;}
  .venc-vencido{background:#fbe1e1;color:#a12727;}
  .venc-critico{background:#fbe1e1;color:#a12727;}
  .venc-atencao{background:#fdf1d6;color:#8a6100;}
  .venc-aviso{background:#fdf6d6;color:#8a7600;}
  .venc-ok{background:#e1f3e6;color:#1e7a3b;}

  .vazio{padding:18px 20px;color:#8a9aa0;font-size:0.85rem;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Placa: <?= htmlspecialchars($placa) ?></h1>
    <nav>
      <a href="situacao_frota.php">← Situação da frota</a>
      <a href="dashboard.php">🏠 Painel</a>
    </nav>
  </div>

  <div class="stats-grid">
    <div class="stat-card" style="--cor:#2f6f76;">
      <div class="stat-num"><?= $totalChecklists ?></div>
      <div class="stat-lbl">Checklists registrados</div>
    </div>
    <div class="stat-card" style="--cor:<?= $naoConformes > 0 ? '#a12727' : '#2f6f76' ?>;">
      <div class="stat-num"><?= $naoConformes ?></div>
      <div class="stat-lbl">Não conformes</div>
    </div>
    <div class="stat-card" style="--cor:#8a6100;">
      <div class="stat-num"><?= $mediaConformidade !== null ? $mediaConformidade . '%' : '—' ?></div>
      <div class="stat-lbl">Conformidade média</div>
    </div>
    <div class="stat-card" style="--cor:#6b2ba1;">
      <div class="stat-num"><?= count($revisoes) ?></div>
      <div class="stat-lbl">Revisões registradas</div>
    </div>
    <div class="stat-card" style="--cor:#2b4bb0;">
      <div class="stat-num"><?= count($documentos) ?></div>
      <div class="stat-lbl">Documentos cadastrados</div>
    </div>
  </div>

  <!-- HISTÓRICO DE CHECKLISTS -->
  <div class="card">
    <div class="card-header">Histórico de checklists</div>
    <table>
      <thead>
        <tr>
          <th>Data</th><th>Motorista</th><th>Rota</th><th>KM (ini→fim)</th><th>Horário (saída→chegada)</th><th>Status</th><th>Conformidade</th><th>Ação</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($checklists as $c): ?>
          <?php
            if ($c['status_preenchimento'] === 'aberto') {
                $badgeClasse = 'badge-andamento'; $badgeTexto = 'Em andamento';
            } else {
                $badgeClasse = $c['status_geral'] === 'Conforme' ? 'badge-conforme' : ($c['status_geral'] === 'Atenção' ? 'badge-atencao' : 'badge-nc');
                $badgeTexto = $c['status_geral'];
            }
          ?>
          <tr>
            <td><?= htmlspecialchars(date('d/m/Y', strtotime($c['data_checklist']))) ?></td>
            <td><?= htmlspecialchars($c['motorista_texto']) ?></td>
            <td><?= htmlspecialchars($c['rota'] ?: '—') ?></td>
            <td><?= ($c['km_inicial'] !== null ? (int) $c['km_inicial'] : '—') . ' → ' . ($c['km_final'] !== null ? (int) $c['km_final'] : '—') ?></td>
            <td><?= htmlspecialchars($c['horario_saida'] ?: '—') . ' → ' . htmlspecialchars($c['horario_chegada'] ?: '—') ?></td>
            <td><span class="badge <?= $badgeClasse ?>"><?= htmlspecialchars($badgeTexto) ?></span></td>
            <td><?= $c['status_preenchimento'] === 'finalizado' ? htmlspecialchars($c['percentual_conformidade']) . '%' : '—' ?></td>
            <td><a href="checklist_detalhe.php?id=<?= (int) $c['id'] ?>" style="color:#2f6f76;font-weight:600;text-decoration:none;">Ver →</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php if (!$checklists): ?><div class="vazio">Nenhum checklist registrado para esta placa ainda.</div><?php endif; ?>
  </div>

  <!-- REVISÕES -->
  <div class="card">
    <div class="card-header">Histórico de revisões</div>
    <table>
      <thead><tr><th>Data</th><th>Próxima recomendada</th><th>KM</th><th>Serviço</th><th>Observações</th></tr></thead>
      <tbody>
        <?php foreach ($revisoes as $r): ?>
          <tr>
            <td><?= htmlspecialchars($r['data_revisao']) ?></td>
            <td><?= htmlspecialchars($r['proxima_revisao_recomendada'] ?: '—') ?></td>
            <td><?= $r['km_revisao'] !== null ? (int) $r['km_revisao'] : '—' ?></td>
            <td><?= htmlspecialchars($r['tipo_servico'] ?: '—') ?></td>
            <td><?= htmlspecialchars($r['observacoes'] ?: '—') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php if (!$revisoes): ?><div class="vazio">Nenhuma revisão cadastrada para esta placa ainda.</div><?php endif; ?>
  </div>

  <!-- DOCUMENTOS -->
  <div class="card">
    <div class="card-header">Documentos e validade</div>
    <table>
      <thead><tr><th>Documento</th><th>Vencimento</th><th>Status</th><th>Observações</th></tr></thead>
      <tbody>
        <?php foreach ($documentos as $d): ?>
          <?php $st = statusValidade($d['data_validade']); ?>
          <tr>
            <td><?= htmlspecialchars($d['tipo_documento']) ?></td>
            <td><?= htmlspecialchars($d['data_validade']) ?></td>
            <td><span class="status-tag <?= $st['classe'] ?>"><?= $st['texto'] ?></span></td>
            <td><?= htmlspecialchars($d['observacoes'] ?: '—') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php if (!$documentos): ?><div class="vazio">Nenhum documento cadastrado para esta placa ainda.</div><?php endif; ?>
  </div>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
