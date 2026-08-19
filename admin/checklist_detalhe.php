<?php
session_start();
require '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$id = (int) ($_GET['id'] ?? 0);
if (!$id) {
    header('Location: situacao_frota.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM checklists WHERE id = ?');
$stmt->execute([$id]);
$c = $stmt->fetch();
if (!$c) {
    die('Checklist não encontrado. <a href="situacao_frota.php">Voltar</a>');
}

// Itens marcados (Saindo e Chegando), organizados por seção
$stmtItens = $pdo->prepare('SELECT secao, item, etapa, classificacao FROM checklist_itens WHERE checklist_id = ?');
$stmtItens->execute([$id]);
$itens = [];
foreach ($stmtItens->fetchAll() as $row) {
    $etapaKey = $row['etapa'] ?? '_';
    $itens[$row['secao']][$row['item']][$etapaKey] = $row['classificacao'];
}

// Notas fiscais
$stmtNf = $pdo->prepare('SELECT numero_nf, conferido FROM notas_fiscais WHERE checklist_id = ?');
$stmtNf->execute([$id]);
$nfs = $stmtNf->fetchAll();

$prioridades = require '../prioridade_itens.php';

function badgeClass(?string $valor): string {
    if ($valor === null || $valor === '') return 'cell-vazio';
    return match ($valor) {
        'OK', 'Sim' => 'cell-ok',
        'Atenção'   => 'cell-atencao',
        default     => 'cell-nc',
    };
}
function badgePrioridade(string $secao, string $item, array $prioridades): string {
    $p = $prioridades[$secao][$item] ?? 'moderado';
    $textos = ['critico' => 'Crítico', 'moderado' => 'Moderado', 'baixo' => 'Baixo'];
    $classes = ['critico' => 'prio-critico', 'moderado' => 'prio-moderado', 'baixo' => 'prio-baixo'];
    return '<span class="prio-tag ' . $classes[$p] . '">' . $textos[$p] . '</span>';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checklist #<?= (int) $c['id'] ?> — Detalhe</title>
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="../css/admin-mobile.css">
<style>
  body{background:#f4f6f7;}
  .admin-wrap{max-width:1000px;margin:30px auto;padding:0 16px;}
  .top-bar{
    display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;
    background:#fff;padding:16px 22px;border-radius:10px;margin-bottom:26px;
    box-shadow:0 1px 4px rgba(0,0,0,0.08);
  }
  .top-bar h1{margin:0;font-size:1.25rem;color:#1f2d31;}
  .top-bar nav a{padding:9px 16px;border-radius:7px;font-size:0.9rem;font-weight:600;color:#2f6f76;text-decoration:none;}
  .top-bar nav a:hover{background:#eaf3f4;}

  .card{background:#fff;border-radius:12px;box-shadow:0 1px 4px rgba(0,0,0,0.07);margin-bottom:22px;overflow:hidden;}
  .card-header{padding:14px 20px;font-weight:700;font-size:0.95rem;color:#1f2d31;border-bottom:1px solid #eef2f3;background:#fafcfc;}
  .card-body{padding:18px 20px;}

  .info-grid{display:grid;grid-template-columns:repeat(3, 1fr);gap:14px 20px;font-size:0.85rem;}
  .info-grid div span{display:block;font-size:0.72rem;color:#8a9aa0;margin-bottom:2px;}
  .info-grid div strong{color:#1f2d31;}

  table{width:100%;border-collapse:collapse;}
  table th, table td{padding:9px 14px;border-bottom:1px solid #eef2f3;text-align:left;font-size:0.82rem;}
  table th{background:#f7f9f9;color:#5c6a70;font-weight:600;}
  table tr:last-child td{border-bottom:none;}
  .subhead{font-weight:700;font-size:0.78rem;color:#5c6a70;text-transform:uppercase;letter-spacing:0.4px;padding:10px 20px 4px;}

  .cell-badge{display:inline-block;padding:3px 11px;border-radius:6px;font-size:0.75rem;font-weight:700;}
  .cell-ok{background:#e1f3e6;color:#1e7a3b;}
  .cell-atencao{background:#fdf1d6;color:#8a6100;}
  .cell-nc{background:#fbe1e1;color:#a12727;}
  .cell-vazio{background:#f0f0f0;color:#8a9aa0;}
  .prio-tag{display:inline-block;padding:1px 8px;border-radius:8px;font-size:0.68rem;font-weight:700;margin-left:6px;}
  .prio-critico{background:#fbe1e1;color:#a12727;}
  .prio-moderado{background:#fdf1d6;color:#8a6100;}
  .prio-baixo{background:#eef2f3;color:#5c6a70;}

  .badge-geral{display:inline-block;padding:5px 14px;border-radius:6px;font-size:0.85rem;font-weight:700;}
  .badge-conforme{background:#e1f3e6;color:#1e7a3b;}
  .badge-atencao{background:#fdf1d6;color:#8a6100;}
  .badge-nc{background:#fbe1e1;color:#a12727;}
  .badge-andamento{background:#e6ecfd;color:#2b4bb0;}

  .obs-box{background:#f7f9f9;border-radius:8px;padding:12px 16px;font-size:0.85rem;color:#3a4a4f;white-space:pre-wrap;}
  .vazio{color:#8a9aa0;font-size:0.85rem;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Checklist #<?= (int) $c['id'] ?> — <?= htmlspecialchars($c['placa_texto']) ?></h1>
    <nav>
      <a href="checklist_editar.php?id=<?= (int) $c['id'] ?>">✏️ Editar</a>
      <a href="veiculo_detalhe.php?placa=<?= urlencode($c['placa_texto']) ?>">← Voltar à placa</a>
      <a href="dashboard.php">🏠 Painel</a>
    </nav>
  </div>

  <?php if (isset($_GET['editado'])): ?>
    <div style="background:#e1f3e6;color:#1e7a3b;padding:12px 18px;border-radius:8px;margin-bottom:20px;font-size:0.85rem;font-weight:600;">
      ✓ Checklist atualizado com sucesso.
    </div>
  <?php endif; ?>

  <!-- DADOS GERAIS -->
  <div class="card">
    <div class="card-header">Dados gerais</div>
    <div class="card-body">
      <div class="info-grid">
        <div><span>Motorista</span><strong><?= htmlspecialchars($c['motorista_texto']) ?></strong></div>
        <div><span>Data</span><strong><?= htmlspecialchars($c['data_checklist']) ?></strong></div>
        <div><span>Placa</span><strong><?= htmlspecialchars($c['placa_texto']) ?></strong></div>
        <div><span>Rota</span><strong><?= htmlspecialchars($c['rota'] ?: '—') ?></strong></div>
        <div><span>Roteiro N°</span><strong><?= htmlspecialchars($c['roteiro_num'] ?: '—') ?></strong></div>
        <div><span>KM (inicial → final)</span><strong><?= ($c['km_inicial'] !== null ? (int) $c['km_inicial'] : '—') . ' → ' . ($c['km_final'] !== null ? (int) $c['km_final'] : '—') ?></strong></div>
        <div><span>Horário (saída → chegada)</span><strong><?= htmlspecialchars($c['horario_saida'] ?: '—') . ' → ' . htmlspecialchars($c['horario_chegada'] ?: '—') ?></strong></div>
        <div>
          <span>Status geral</span>
          <?php if ($c['status_preenchimento'] === 'aberto'): ?>
            <span class="badge-geral badge-andamento">Em andamento</span>
          <?php else: ?>
            <?php $bc = $c['status_geral'] === 'Conforme' ? 'badge-conforme' : ($c['status_geral'] === 'Atenção' ? 'badge-atencao' : 'badge-nc'); ?>
            <span class="badge-geral <?= $bc ?>"><?= htmlspecialchars($c['status_geral']) ?></span>
          <?php endif; ?>
        </div>
        <div><span>% Conformidade</span><strong><?= $c['status_preenchimento'] === 'finalizado' ? htmlspecialchars($c['percentual_conformidade']) . '%' : '—' ?></strong></div>
      </div>
    </div>
  </div>

  <!-- DOCUMENTAÇÃO -->
  <div class="card">
    <div class="card-header">Documentação (registrada na saída)</div>
    <table>
      <tbody>
        <?php
        $docs = [
            'doc_licenciamento' => 'Licenciamento anual',
            'doc_crlv'          => 'CRLV',
            'doc_livro_bordo'   => 'Livro de bordo',
            'doc_manual'        => 'Manual do veículo',
        ];
        foreach ($docs as $campo => $label): ?>
          <tr>
            <td><?= $label ?></td>
            <td><span class="cell-badge <?= badgeClass($c[$campo]) ?>"><?= htmlspecialchars($c[$campo] ?? '—') ?></span></td>
          </tr>
        <?php endforeach; ?>
        <tr>
          <td>Falta algum documento?</td>
          <td><span class="cell-badge <?= $c['doc_falta_algo'] ? 'cell-nc' : 'cell-ok' ?>"><?= $c['doc_falta_algo'] ? 'Sim' : 'Não' ?></span></td>
        </tr>
      </tbody>
    </table>
  </div>

  <!-- ITENS DO VEÍCULO -->
  <div class="card">
    <div class="card-header">Quanto ao veículo — o que o motorista marcou</div>
    <?php foreach ($itens as $secao => $itensSecao): ?>
      <div class="subhead"><?= htmlspecialchars($secao) ?></div>
      <table>
        <thead><tr><th>Item</th><th>Saindo</th><th>Chegando</th></tr></thead>
        <tbody>
          <?php foreach ($itensSecao as $item => $etapas): ?>
            <tr>
              <td><?= htmlspecialchars($item) ?><?= badgePrioridade($secao, $item, $prioridades) ?></td>
              <td><span class="cell-badge <?= badgeClass($etapas['Saindo'] ?? null) ?>"><?= htmlspecialchars($etapas['Saindo'] ?? '—') ?></span></td>
              <td><span class="cell-badge <?= badgeClass($etapas['Chegando'] ?? null) ?>"><?= htmlspecialchars($etapas['Chegando'] ?? '—') ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endforeach; ?>
    <?php if (!$itens): ?><div class="card-body"><span class="vazio">Nenhum item registrado ainda.</span></div><?php endif; ?>
  </div>

  <!-- OBSERVAÇÕES -->
  <?php if (!empty($c['observacoes'])): ?>
    <div class="card">
      <div class="card-header">Observações</div>
      <div class="card-body"><div class="obs-box"><?= htmlspecialchars($c['observacoes']) ?></div></div>
    </div>
  <?php endif; ?>

  <!-- PALLETS / NFS -->
  <div class="card">
    <div class="card-header">Pallets e notas fiscais</div>
    <div class="card-body">
      <div class="info-grid" style="margin-bottom:14px;">
        <div><span>Pallets</span><strong><?= (int) $c['quantidade_pallets'] ?></strong></div>
        <div><span>NFs saindo</span><strong><?= (int) $c['quantidade_nfs'] ?></strong></div>
        <div><span>Canhotos retornados</span><strong><?= (int) $c['canhotos_retornados'] ?></strong></div>
        <div><span>Ocorrência com cliente</span><strong><?= htmlspecialchars($c['ocorrencia_cliente'] ?? '—') ?></strong></div>
      </div>
      <?php if (!empty($c['ocorrencia_descricao'])): ?>
        <div class="obs-box" style="margin-bottom:14px;"><?= htmlspecialchars($c['ocorrencia_descricao']) ?></div>
      <?php endif; ?>
    </div>
    <table>
      <thead><tr><th>NF N°</th><th>Conferido?</th></tr></thead>
      <tbody>
        <?php foreach ($nfs as $nf): ?>
          <tr>
            <td><?= htmlspecialchars($nf['numero_nf']) ?></td>
            <td><span class="cell-badge <?= badgeClass($nf['conferido']) ?>"><?= htmlspecialchars($nf['conferido'] ?? '—') ?></span></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$nfs): ?><tr><td colspan="2" class="vazio">Nenhuma NF registrada.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
