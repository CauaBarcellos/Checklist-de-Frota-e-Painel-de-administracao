<?php
session_start();
require '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// Placas que já têm pelo menos um checklist finalizado
$placas = $pdo->query("SELECT DISTINCT placa_texto FROM checklists WHERE status_preenchimento = 'finalizado' ORDER BY placa_texto")->fetchAll(PDO::FETCH_COLUMN);

// Para cada placa, busca o checklist finalizado mais recente e os itens da CHEGADA
$ultimoChecklist = [];   // placa => linha da tabela checklists
$itensChegada    = [];   // placa => [secao][item] => classificacao

foreach ($placas as $placa) {
    $stmt = $pdo->prepare("SELECT * FROM checklists WHERE placa_texto = ? AND status_preenchimento = 'finalizado' ORDER BY criado_em DESC LIMIT 1");
    $stmt->execute([$placa]);
    $c = $stmt->fetch();
    $ultimoChecklist[$placa] = $c;

    $stmtItens = $pdo->prepare("SELECT secao, item, classificacao FROM checklist_itens WHERE checklist_id = ? AND etapa = 'Chegando'");
    $stmtItens->execute([$c['id']]);
    foreach ($stmtItens->fetchAll() as $row) {
        $itensChegada[$placa][$row['secao']][$row['item']] = $row['classificacao'];
    }
}

// Mesma estrutura de seções do checklist, pra montar as linhas da comparação
$secoes_veiculo = [
    'Condições gerais' => ['Lataria', 'Cabine', 'Baú — adesivo', 'Baú — furo', 'Baú — trava'],
    'Condições gerais internas' => ['Bancada', 'Tapete', 'Forros', 'Painéis', 'Limpeza', 'Volante', 'Cinto de segurança', 'Extintor de incêndio', 'Marcadores do painel'],
    'Condições de rodagem' => ['Pneus dianteiros', 'Pneus traseiros', 'Rodas', 'Pressão de ar', 'Estepe', 'Triângulo', 'Macaco', 'Carrinho', 'Chave de roda (conforme?)'],
    'Sistema de suspensão' => ['Amortecedores', 'Molas', 'Buchas', 'Articulações'],
    'Freios' => ['Freio de mão', 'Freio de estacionamento'],
    'Fluidos e lubrificantes' => ['Óleo do motor', 'Água do radiador', 'Fluido de freio'],
];

// Documentação vem direto das colunas da tabela checklists (Sim/Não), não do checklist_itens
$documentos = [
    'Licenciamento anual' => 'doc_licenciamento',
    'CRLV'                => 'doc_crlv',
    'Livro de bordo'      => 'doc_livro_bordo',
    'Manual do veículo'   => 'doc_manual',
];

function badge(?string $valor): string {
    if ($valor === null || $valor === '') return '<span class="cell-badge cell-vazio">—</span>';
    $classe = match ($valor) {
        'OK', 'Sim' => 'cell-ok',
        'Atenção'   => 'cell-atencao',
        default     => 'cell-nc', // 'Não Conforme' ou 'Não'
    };
    return '<span class="cell-badge ' . $classe . '">' . htmlspecialchars($valor) . '</span>';
}

$prioridades = require '../prioridade_itens.php';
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
<title>Comparativo entre caminhões</title>
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="../css/admin-mobile.css">
<style>
  .admin-wrap{max-width:1400px;margin:30px auto;padding:0 16px;}
  .top-bar{
    display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:14px;
    background:#fff;padding:16px 22px;border-radius:10px;margin-bottom:26px;
    box-shadow:0 1px 4px rgba(0,0,0,0.08);
  }
  .top-bar h1{margin:0;font-size:1.35rem;color:#1f2d31;}
  .top-bar nav a{padding:9px 16px;border-radius:7px;font-size:0.9rem;font-weight:600;color:#2f6f76;text-decoration:none;}
  .top-bar nav a:hover{background:#eaf3f4;}

  .aviso{font-size:0.8rem;color:#5c6a70;margin-bottom:16px;}

  .tabela-wrap{overflow-x:auto;background:#fff;border-radius:10px;box-shadow:0 1px 4px rgba(0,0,0,0.08);}
  table.comp-table{border-collapse:collapse;width:100%;min-width:600px;}
  table.comp-table th, table.comp-table td{padding:9px 14px;border-bottom:1px solid #eef2f3;font-size:0.82rem;text-align:center;white-space:nowrap;}
  table.comp-table thead th{background:#2f6f56;color:#fff;font-size:0.85rem;position:sticky;top:0;z-index:2;}
  table.comp-table td.item-nome, table.comp-table th.item-nome{text-align:left;font-weight:600;color:#2c3a3e;background:#f7f9f9;position:sticky;left:0;z-index:1;}
  table.comp-table th.item-nome{z-index:3;}
  tr.secao-header td{background:#e9eef0;font-weight:700;text-align:left;color:#1f2d31;text-transform:uppercase;font-size:0.75rem;letter-spacing:0.5px;position:sticky;left:0;z-index:1;}

  .cell-badge{display:inline-block;padding:3px 10px;border-radius:6px;font-size:0.75rem;font-weight:700;}
  .cell-ok{background:#e1f3e6;color:#1e7a3b;}
  .cell-atencao{background:#fdf1d6;color:#8a6100;}
  .cell-nc{background:#fbe1e1;color:#a12727;}
  .cell-vazio{background:#f0f0f0;color:#8a9aa0;}
  .prio-tag{display:inline-block;padding:1px 8px;border-radius:8px;font-size:0.68rem;font-weight:700;margin-left:6px;}
  .prio-critico{background:#fbe1e1;color:#a12727;}
  .prio-moderado{background:#fdf1d6;color:#8a6100;}
  .prio-baixo{background:#eef2f3;color:#5c6a70;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Comparativo entre caminhões</h1>
    <nav>
      <a href="dashboard.php">🏠 Painel</a>
    </nav>
  </div>

  <p class="aviso">Cada coluna mostra o resultado da <strong>chegada</strong> do checklist finalizado mais recente daquela placa.</p>

  <?php if (!$placas): ?>
    <p>Nenhum checklist finalizado encontrado ainda.</p>
  <?php else: ?>
    <div class="tabela-wrap">
      <table class="comp-table">
        <thead>
          <tr>
            <th class="item-nome">Item</th>
            <?php foreach ($placas as $placa): ?>
              <th><?= htmlspecialchars($placa) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <tr class="secao-header">
            <td colspan="<?= count($placas) + 1 ?>">Documentação</td>
          </tr>
          <?php foreach ($documentos as $label => $campo): ?>
            <tr>
              <td class="item-nome"><?= htmlspecialchars($label) ?></td>
              <?php foreach ($placas as $placa): ?>
                <td><?= badge($ultimoChecklist[$placa][$campo] ?? null) ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>

          <?php foreach ($secoes_veiculo as $secao => $itens): ?>
            <tr class="secao-header">
              <td colspan="<?= count($placas) + 1 ?>"><?= htmlspecialchars($secao) ?></td>
            </tr>
            <?php foreach ($itens as $item): ?>
              <tr>
                <td class="item-nome"><?= htmlspecialchars($item) ?><?= badgePrioridade($secao, $item, $prioridades) ?></td>
                <?php foreach ($placas as $placa): ?>
                  <td><?= badge($itensChegada[$placa][$secao][$item] ?? null) ?></td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
