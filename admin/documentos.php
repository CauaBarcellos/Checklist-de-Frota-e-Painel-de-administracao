<?php
session_start();
require '../config.php';
require '../log_auditoria.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// ---------- Adicionar novo documento/validade ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $placa          = strtoupper(trim($_POST['placa'] ?? ''));
    $tipo_documento = trim($_POST['tipo_documento'] ?? '');
    $data_validade  = $_POST['data_validade'] ?? '';
    $observacoes    = trim($_POST['observacoes'] ?? '');

    if ($placa !== '' && $tipo_documento !== '' && $data_validade !== '') {
        $stmt = $pdo->prepare('SELECT id FROM veiculos WHERE placa = ?');
        $stmt->execute([$placa]);
        $veiculo_id = $stmt->fetchColumn();
        if (!$veiculo_id) {
            $stmt = $pdo->prepare('INSERT INTO veiculos (placa) VALUES (?)');
            $stmt->execute([$placa]);
            $veiculo_id = $pdo->lastInsertId();
        }
        $stmt = $pdo->prepare('INSERT INTO documentos_veiculo (veiculo_id, tipo_documento, data_validade, observacoes) VALUES (?,?,?,?)');
        $stmt->execute([$veiculo_id, $tipo_documento, $data_validade, $observacoes]);
        registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Cadastrou validade de documento', 'Placa ' . $placa . ' · ' . $tipo_documento . ' · vence em ' . $data_validade);
    }
    header('Location: documentos.php?sucesso=1&placa=' . urlencode($placa));
    exit;
}

// ---------- Excluir ----------
if (isset($_GET['excluir'])) {
    $pdo->prepare('DELETE FROM documentos_veiculo WHERE id = ?')->execute([(int) $_GET['excluir']]);
    $voltarPlaca = $_GET['placa'] ?? '';
    registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Excluiu validade de documento', 'ID ' . (int) $_GET['excluir']);
    header('Location: documentos.php' . ($voltarPlaca !== '' ? '?placa=' . urlencode($voltarPlaca) : ''));
    exit;
}

// Calcula o status de vencimento de uma data
function statusValidade(string $dataValidade): array {
    $hoje = new DateTime('today');
    $venc = new DateTime($dataValidade);
    $dias = (int) $hoje->diff($venc)->format('%r%a');

    if ($dias < 0) {
        return ['texto' => 'Vencido há ' . abs($dias) . ' dia' . (abs($dias) != 1 ? 's' : ''), 'classe' => 'venc-vencido', 'dias' => $dias];
    } elseif ($dias <= 30) {
        return ['texto' => 'Vence em ' . $dias . ' dia' . ($dias != 1 ? 's' : ''), 'classe' => 'venc-critico', 'dias' => $dias];
    } elseif ($dias <= 60) {
        return ['texto' => 'Vence em ' . $dias . ' dias', 'classe' => 'venc-atencao', 'dias' => $dias];
    } elseif ($dias <= 90) {
        return ['texto' => 'Vence em ' . $dias . ' dias', 'classe' => 'venc-aviso', 'dias' => $dias];
    }
    return ['texto' => 'Em dia (' . $dias . ' dias)', 'classe' => 'venc-ok', 'dias' => $dias];
}

// ---------- Lista de alerta: tudo que vence em até 90 dias (ou já venceu), de qualquer veículo ----------
$stmtAlertas = $pdo->query("SELECT d.id, d.tipo_documento, d.data_validade, v.placa
                             FROM documentos_veiculo d
                             JOIN veiculos v ON v.id = d.veiculo_id
                             WHERE d.data_validade <= DATE_ADD(CURDATE(), INTERVAL 90 DAY)
                             ORDER BY d.data_validade ASC");
$alertas = $stmtAlertas->fetchAll();

// ---------- Veículos cadastrados, pro autocomplete/filtro ----------
$veiculos = $pdo->query('SELECT id, placa FROM veiculos ORDER BY placa')->fetchAll();

// ---------- Filtro por placa ----------
$placaFiltro = strtoupper(trim($_GET['placa'] ?? ''));
$documentos = [];
if ($placaFiltro !== '') {
    $stmt = $pdo->prepare('SELECT d.id, d.tipo_documento, d.data_validade, d.observacoes
                            FROM documentos_veiculo d
                            JOIN veiculos v ON v.id = d.veiculo_id
                            WHERE v.placa = ?
                            ORDER BY d.data_validade ASC');
    $stmt->execute([$placaFiltro]);
    $documentos = $stmt->fetchAll();
}

$sucesso = isset($_GET['sucesso']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Documentos dos veículos</title>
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

  .card{background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.08);padding:18px;border-radius:8px;margin-bottom:22px;}
  .card h2{margin-top:0;font-size:1rem;}
  .form-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;align-items:end;}
  .form-grid .field.full{grid-column:1 / -1;}
  .form-grid .field label{display:block;font-size:0.78rem;color:#5c6a70;margin-bottom:4px;}
  .form-grid .field input{width:100%;padding:7px;border:1px solid var(--line-strong,#8fa0a8);border-radius:3px;box-sizing:border-box;}

  table.admin-table{width:100%;border-collapse:collapse;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,0.08);border-radius:8px;overflow:hidden;}
  table.admin-table th, table.admin-table td{padding:9px 12px;border-bottom:1px solid #e2e8ea;text-align:left;font-size:0.85rem;}
  table.admin-table th{background:#f3f6f7;}
  table.admin-table tr:last-child td{border-bottom:none;}

  .status-tag{display:inline-block;padding:3px 10px;border-radius:12px;font-size:0.75rem;font-weight:600;}
  .venc-vencido{background:#fbe1e1;color:#a12727;}
  .venc-critico{background:#fbe1e1;color:#a12727;}
  .venc-atencao{background:#fdf1d6;color:#8a6100;}
  .venc-aviso{background:#fdf6d6;color:#8a7600;}
  .venc-ok{background:#e1f3e6;color:#1e7a3b;}

  .del-link{color:#a12727;text-decoration:none;font-size:0.8rem;}
  .del-link:hover{text-decoration:underline;}
  select.placa-select{padding:7px;border-radius:3px;border:1px solid var(--line-strong,#8fa0a8);}
  .vazio{color:#8a9aa0;font-size:0.85rem;padding:14px;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Documentos dos veículos</h1>
    <nav>
      <a href="dashboard.php">🏠 Painel</a>
    </nav>
  </div>

  <?php if ($sucesso): ?>
    <div class="alert alert-success">Documento salvo com sucesso.</div>
  <?php endif; ?>

  <!-- ALERTA GERAL: tudo que vence em até 90 dias, de qualquer veículo -->
  <div class="card">
    <h2>⚠ Vencendo em breve (todos os veículos)</h2>
    <table class="admin-table">
      <thead>
        <tr><th>Placa</th><th>Documento</th><th>Vencimento</th><th>Status</th></tr>
      </thead>
      <tbody>
        <?php foreach ($alertas as $a): ?>
          <?php $st = statusValidade($a['data_validade']); ?>
          <tr>
            <td><?= htmlspecialchars($a['placa']) ?></td>
            <td><?= htmlspecialchars($a['tipo_documento']) ?></td>
            <td><?= htmlspecialchars($a['data_validade']) ?></td>
            <td><span class="status-tag <?= $st['classe'] ?>"><?= $st['texto'] ?></span></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$alertas): ?>
          <tr><td colspan="4" class="vazio">Nenhum documento vencendo nos próximos 90 dias.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <h2>Adicionar validade de documento</h2>
    <form method="post" action="documentos.php">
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
        <div class="field">
          <label>Tipo de documento</label>
          <input type="text" name="tipo_documento" list="listaTipos" placeholder="Ex.: CRLV" required>
          <datalist id="listaTipos">
            <option value="Licenciamento anual">
            <option value="CRLV">
            <option value="Livro de bordo">
            <option value="Manual do veículo">
            <option value="Seguro">
            <option value="Tacógrafo">
          </datalist>
        </div>
        <div class="field"><label>Data de vencimento</label><input type="date" name="data_validade" required></div>
        <div class="field"><button type="submit" class="btn btn-primary" style="width:100%;">Salvar</button></div>
        <div class="field full"><label>Observações (opcional)</label><input type="text" name="observacoes" placeholder="Detalhes adicionais"></div>
      </div>
    </form>
  </div>

  <div class="card">
    <h2>Consultar por placa</h2>
    <form method="get" action="documentos.php" style="display:flex;gap:10px;align-items:center;">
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
          <th>Documento</th>
          <th>Vencimento</th>
          <th>Status</th>
          <th>Observações</th>
          <th>Ação</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($documentos as $d): ?>
          <?php $st = statusValidade($d['data_validade']); ?>
          <tr>
            <td><?= htmlspecialchars($d['tipo_documento']) ?></td>
            <td><?= htmlspecialchars($d['data_validade']) ?></td>
            <td><span class="status-tag <?= $st['classe'] ?>"><?= $st['texto'] ?></span></td>
            <td><?= htmlspecialchars($d['observacoes'] ?: '—') ?></td>
            <td><a class="del-link" href="documentos.php?excluir=<?= (int) $d['id'] ?>&placa=<?= urlencode($placaFiltro) ?>" onclick="return confirm('Excluir este documento?');">Excluir</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$documentos): ?>
          <tr><td colspan="5">Nenhum documento cadastrado para esta placa.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
