<?php
session_start();
require '../config.php';
require '../log_auditoria.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// ------------------------------------------------------------
// Cálculo automático da próxima revisão recomendada.
// Baseado em uso típico de caminhão de entrega diária (frete de
// medicamentos): média de 120 km/dia, revisão preventiva geral
// recomendada a cada 10.000 km (padrão de mercado para veículos
// de médio/grande porte). 10.000 ÷ 120 ≈ 83 dias.
// Limitado a no máximo 180 dias (6 meses), que é o teto comum
// usado pelos fabricantes quando o veículo roda pouco.
// ------------------------------------------------------------
define('KM_MEDIO_DIARIO', 120);
define('KM_RECOMENDADO_REVISAO', 10000);
define('DIAS_RECOMENDADOS_REVISAO', min((int) round(KM_RECOMENDADO_REVISAO / KM_MEDIO_DIARIO), 180));

// ---------- Adicionar nova revisão ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $placa        = strtoupper(trim($_POST['placa'] ?? ''));
    $data_revisao = $_POST['data_revisao'] ?? '';
    $km_revisao   = ($_POST['km_revisao'] ?? '') !== '' ? (int) $_POST['km_revisao'] : null;
    $tipo_servico = trim($_POST['tipo_servico'] ?? '');
    $observacoes  = trim($_POST['observacoes'] ?? '');

    // Se o campo foi deixado em branco, calcula automaticamente
    $proxima_revisao_recomendada = trim($_POST['proxima_revisao_recomendada'] ?? '');
    if ($proxima_revisao_recomendada === '' && $data_revisao !== '') {
        $proxima_revisao_recomendada = date('Y-m-d', strtotime($data_revisao . ' +' . DIAS_RECOMENDADOS_REVISAO . ' days'));
    }
    $proxima_revisao_recomendada = $proxima_revisao_recomendada ?: null;

    if ($placa !== '' && $data_revisao !== '') {
        $stmt = $pdo->prepare('SELECT id FROM veiculos WHERE placa = ?');
        $stmt->execute([$placa]);
        $veiculo_id = $stmt->fetchColumn();
        if (!$veiculo_id) {
            $stmt = $pdo->prepare('INSERT INTO veiculos (placa) VALUES (?)');
            $stmt->execute([$placa]);
            $veiculo_id = $pdo->lastInsertId();
        }
        $stmt = $pdo->prepare('INSERT INTO revisoes_veiculo (veiculo_id, data_revisao, proxima_revisao_recomendada, km_revisao, tipo_servico, observacoes) VALUES (?,?,?,?,?,?)');
        $stmt->execute([$veiculo_id, $data_revisao, $proxima_revisao_recomendada, $km_revisao, $tipo_servico, $observacoes]);
        registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Adicionou revisão', 'Placa ' . $placa . ' · ' . $data_revisao . ' · Próxima recomendada: ' . $proxima_revisao_recomendada);
    }
    header('Location: revisoes.php?sucesso=1&placa=' . urlencode($placa));
    exit;
}

// ---------- Excluir revisão ----------
if (isset($_GET['excluir'])) {
    $pdo->prepare('DELETE FROM revisoes_veiculo WHERE id = ?')->execute([(int) $_GET['excluir']]);
    $voltarPlaca = $_GET['placa'] ?? '';
    registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Excluiu revisão', 'ID ' . (int) $_GET['excluir'] . ($voltarPlaca !== '' ? ' · Placa ' . $voltarPlaca : ''));
    header('Location: revisoes.php' . ($voltarPlaca !== '' ? '?placa=' . urlencode($voltarPlaca) : ''));
    exit;
}

$veiculos = $pdo->query('SELECT id, placa FROM veiculos ORDER BY placa')->fetchAll();

$placaFiltro = strtoupper(trim($_GET['placa'] ?? ''));
$revisoes = [];
if ($placaFiltro !== '') {
    $stmt = $pdo->prepare('SELECT r.id, r.data_revisao, r.proxima_revisao_recomendada, r.km_revisao, r.tipo_servico, r.observacoes
                            FROM revisoes_veiculo r
                            JOIN veiculos v ON v.id = r.veiculo_id
                            WHERE v.placa = ?
                            ORDER BY r.data_revisao DESC, r.id DESC');
    $stmt->execute([$placaFiltro]);
    $revisoes = $stmt->fetchAll();
}

$sucesso = isset($_GET['sucesso']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Revisões dos veículos</title>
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
  .card{background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.08);padding:18px;border-radius:6px;margin-bottom:22px;}
  .card h2{margin-top:0;font-size:1rem;}
  .form-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;align-items:end;}
  .form-grid .field label{display:block;font-size:0.78rem;color:#5c6a70;margin-bottom:4px;}
  .form-grid .field input,.form-grid .field select{width:100%;padding:7px;border:1px solid var(--line-strong,#8fa0a8);border-radius:3px;box-sizing:border-box;}
  .form-grid .field.full{grid-column:1 / -1;}
  table.admin-table{width:100%;border-collapse:collapse;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.08);}
  table.admin-table th, table.admin-table td{padding:9px 12px;border-bottom:1px solid #e2e8ea;text-align:left;font-size:0.85rem;}
  table.admin-table th{background:#f3f6f7;}
  .del-link{color:#a12727;text-decoration:none;font-size:0.8rem;}
  .del-link:hover{text-decoration:underline;}
  select.placa-select{padding:7px;border-radius:3px;border:1px solid var(--line-strong,#8fa0a8);}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Revisões dos veículos</h1>
    <nav>
      <a href="dashboard.php">🏠 Painel</a>
    </nav>
  </div>

  <?php if ($sucesso): ?>
    <div class="alert alert-success">Revisão salva com sucesso.</div>
  <?php endif; ?>

  <div class="card">
    <h2>Adicionar revisão</h2>
    <p style="font-size:0.78rem;color:#5c6a70;margin:2px 2px 12px;">
      A "Próxima revisão recomendada" é calculada automaticamente (10.000 km ÷ 120 km/dia médio ≈ 83 dias) se você deixar o campo em branco. Pode sobrescrever digitando uma data específica.
    </p>
    <form method="post" action="revisoes.php">
      <div class="form-grid">
        <div class="field">
          <label>Placa</label>
          <input type="text" name="placa" list="listaPlacas" value="<?= htmlspecialchars($placaFiltro) ?>" required style="text-transform:uppercase;">
          <datalist id="listaPlacas">
            <?php foreach ($veiculos as $v): ?>
              <option value="<?= htmlspecialchars($v['placa']) ?>">
            <?php endforeach; ?>
          </datalist>
        </div>
        <div class="field"><label>Data da revisão</label><input type="date" name="data_revisao" required></div>
        <div class="field">
          <label>Próxima revisão recomendada</label>
          <input type="date" name="proxima_revisao_recomendada">
          <small style="font-size:0.7rem;color:#8a9aa0;">Vazio = calcula automático (~<?= DIAS_RECOMENDADOS_REVISAO ?> dias)</small>
        </div>
        <div class="field"><label>KM na revisão</label><input type="number" min="0" name="km_revisao"></div>
        <div class="field"><label>Tipo de serviço</label><input type="text" name="tipo_servico" placeholder="Ex.: Troca de óleo"></div>
        <div class="field full"><label>Observações</label><input type="text" name="observacoes" placeholder="Detalhes adicionais (opcional)"></div>
        <div class="field"><button type="submit" class="btn btn-primary" style="width:100%;">Salvar revisão</button></div>
      </div>
    </form>
  </div>

  <div class="card">
    <h2>Consultar histórico por placa</h2>
    <form method="get" action="revisoes.php" style="display:flex;gap:10px;align-items:center;">
      <select name="placa" class="placa-select" onchange="this.form.submit()">
        <option value="">Selecione uma placa...</option>
        <?php foreach ($veiculos as $v): ?>
          <option value="<?= htmlspecialchars($v['placa']) ?>" <?= $v['placa'] === $placaFiltro ? 'selected' : '' ?>><?= htmlspecialchars($v['placa']) ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button type="submit" class="btn btn-secondary">Buscar</button></noscript>
    </form>
  </div>

  <?php if ($placaFiltro !== ''): ?>
    <table class="admin-table">
      <thead>
        <tr>
          <th>Data</th>
          <th>Próxima recomendada</th>
          <th>KM</th>
          <th>Serviço</th>
          <th>Observações</th>
          <th>Ação</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($revisoes as $r): ?>
          <tr>
            <td><?= htmlspecialchars($r['data_revisao']) ?></td>
            <td><?= htmlspecialchars($r['proxima_revisao_recomendada'] ?: '—') ?></td>
            <td><?= $r['km_revisao'] !== null ? (int) $r['km_revisao'] : '—' ?></td>
            <td><?= htmlspecialchars($r['tipo_servico'] ?: '—') ?></td>
            <td><?= htmlspecialchars($r['observacoes'] ?: '—') ?></td>
            <td><a class="del-link" href="revisoes.php?excluir=<?= (int) $r['id'] ?>&placa=<?= urlencode($placaFiltro) ?>" onclick="return confirm('Excluir esta revisão?');">Excluir</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$revisoes): ?>
          <tr><td colspan="6">Nenhuma revisão cadastrada para esta placa.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
