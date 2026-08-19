<?php
session_start();
require '../config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

// Para cada veículo cadastrado, busca o checklist finalizado mais recente
$sql = "SELECT v.id AS veiculo_id, v.placa,
               c.motorista_texto, c.rota, c.data_checklist, c.status_geral, c.percentual_conformidade
        FROM veiculos v
        LEFT JOIN checklists c ON c.id = (
            SELECT c2.id FROM checklists c2
            WHERE c2.veiculo_id = v.id AND c2.status_preenchimento = 'finalizado'
            ORDER BY c2.data_checklist DESC, c2.horario_saida DESC
            LIMIT 1
        )
        ORDER BY v.placa ASC";
$frota = $pdo->query($sql)->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Situação da frota</title>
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

  .frota-card{background:#fff;border-radius:10px;box-shadow:0 1px 4px rgba(0,0,0,0.08);overflow:hidden;}
  .frota-header{background:#2f6f56;color:#fff;padding:14px 20px;font-weight:700;letter-spacing:0.5px;font-size:0.95rem;}
  table.frota-table{width:100%;border-collapse:collapse;}
  table.frota-table th{background:#f3f6f7;color:#4a5a5f;font-size:0.78rem;text-transform:uppercase;letter-spacing:0.4px;padding:12px 16px;text-align:left;}
  table.frota-table td{padding:14px 16px;border-top:1px solid #eef2f3;font-size:0.9rem;}
  table.frota-table tr:hover td{background:#fafcfc;}
  .placa-cell{font-weight:700;color:#1f2d31;display:flex;align-items:center;gap:8px;}
  .placa-editar-btn, .placa-excluir-btn{background:none;border:none;cursor:pointer;font-size:0.85rem;opacity:0.55;padding:2px;}
  .placa-editar-btn:hover, .placa-excluir-btn:hover{opacity:1;}

  .modal-overlay{display:none;position:fixed;inset:0;background:rgba(20,25,27,0.55);align-items:center;justify-content:center;z-index:100;}
  .modal-overlay.aberto{display:flex;}
  .modal-box{background:#fff;border-radius:12px;padding:26px 28px;max-width:400px;width:90%;box-shadow:0 12px 32px rgba(0,0,0,0.25);}
  .modal-box h3{margin:0 0 10px;font-size:1.05rem;color:#a12727;}
  .modal-box p{margin:0 0 6px;font-size:0.87rem;color:#3a4a4f;line-height:1.5;}
  .modal-box .placa-destaque{font-weight:800;color:#1f2d31;}
  .modal-box .modal-aviso{font-size:0.8rem;color:#a12727;background:#fbe1e1;padding:8px 12px;border-radius:6px;margin:12px 0;}
  .modal-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:18px;}
  .modal-actions button{padding:9px 18px;border-radius:6px;border:none;font-size:0.85rem;font-weight:700;cursor:pointer;}
  .modal-cancelar{background:#eef2f3;color:#5c6a70;}
  .modal-confirmar{background:#a12727;color:#fff;}
  .modal-confirmar:disabled{opacity:0.6;cursor:default;}
  .placa-edit-input{font-weight:700;font-size:0.9rem;padding:4px 6px;border:1px solid #2f6f76;border-radius:4px;width:100px;text-transform:uppercase;}
  .placa-edit-actions{display:flex;gap:4px;}
  .placa-edit-actions button{border:none;border-radius:4px;padding:4px 8px;font-size:0.75rem;font-weight:700;cursor:pointer;}
  .placa-salvar-btn{background:#2f6f76;color:#fff;}
  .placa-cancelar-btn{background:#eef2f3;color:#5c6a70;}
  .status-tag{display:inline-block;padding:5px 14px;border-radius:6px;font-size:0.78rem;font-weight:700;}
  .status-conforme{background:#e1f3e6;color:#1e7a3b;}
  .status-atencao{background:#fdf1d6;color:#8a6100;}
  .status-nc{background:#fbe1e1;color:#a12727;}
  .status-vazio{background:#f0f0f0;color:#8a9aa0;}
  .ver-tudo{color:#2f6f76;font-weight:600;text-decoration:none;font-size:0.85rem;}
  .ver-tudo:hover{text-decoration:underline;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Situação da frota</h1>
    <nav>
      <a href="dashboard.php">🏠 Painel</a>
    </nav>
  </div>

  <div class="frota-card">
    <div class="frota-header">SITUAÇÃO ATUAL DE CADA CAMINHÃO</div>
    <table class="frota-table">
      <thead>
        <tr>
          <th>Placa</th>
          <th>Último motorista</th>
          <th>Última rota</th>
          <th>Data</th>
          <th>Status</th>
          <th>% Conformidade</th>
          <th>Ação</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($frota as $v): ?>
          <?php
            $temChecklist = $v['status_geral'] !== null;
            $statusClasse = 'status-vazio';
            $statusTexto  = 'Sem checklist finalizado';
            if ($temChecklist) {
                $statusClasse = $v['status_geral'] === 'Conforme'
                    ? 'status-conforme'
                    : ($v['status_geral'] === 'Atenção' ? 'status-atencao' : 'status-nc');
                $statusTexto = mb_strtoupper($v['status_geral']);
            }
          ?>
          <tr data-veiculo-id="<?= (int) $v['veiculo_id'] ?>">
            <td class="placa-cell">
              <span class="placa-texto"><?= htmlspecialchars($v['placa']) ?></span>
              <button type="button" class="placa-editar-btn" title="Corrigir placa" onclick="editarPlaca(this)">✏️</button>
              <button type="button" class="placa-excluir-btn" title="Excluir veículo" onclick="excluirPlaca(this)">🗑️</button>
            </td>
            <td><?= htmlspecialchars($v['motorista_texto'] ?? '—') ?></td>
            <td><?= htmlspecialchars($v['rota'] ?: '—') ?></td>
            <td><?= $v['data_checklist'] ? htmlspecialchars(date('d/m/Y', strtotime($v['data_checklist']))) : '—' ?></td>
            <td><span class="status-tag <?= $statusClasse ?>"><?= htmlspecialchars($statusTexto) ?></span></td>
            <td><?= $temChecklist ? htmlspecialchars($v['percentual_conformidade']) . '%' : '—' ?></td>
            <td><a class="ver-tudo" href="veiculo_detalhe.php?placa=<?= urlencode($v['placa']) ?>">Ver →</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$frota): ?>
          <tr><td colspan="7">Nenhum veículo cadastrado ainda.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <div class="modal-overlay" id="modalExcluir">
    <div class="modal-box">
      <h3>⚠️ Excluir veículo</h3>
      <p>Tem certeza que quer excluir o veículo <span class="placa-destaque" id="modalPlacaTexto"></span>?</p>
      <div class="modal-aviso">Isso apaga também <strong>todo o histórico de checklists</strong> desse veículo (saídas, chegadas, notas fiscais, documentos e revisões). Não tem como desfazer.</div>
      <div class="modal-actions">
        <button type="button" class="modal-cancelar" onclick="fecharModalExcluir()">Cancelar</button>
        <button type="button" class="modal-confirmar" id="modalConfirmarBtn" onclick="confirmarExclusao()">Sim, excluir</button>
      </div>
    </div>
  </div>
</div>
<script>
function editarPlaca(btn){
  const td = btn.closest('td');
  const span = td.querySelector('.placa-texto');
  const placaAtual = span.textContent.trim();

  td.innerHTML = `
    <input type="text" class="placa-edit-input" value="${placaAtual}" maxlength="10">
    <div class="placa-edit-actions">
      <button type="button" class="placa-salvar-btn">Salvar</button>
      <button type="button" class="placa-cancelar-btn">Cancelar</button>
    </div>
  `;
  const input = td.querySelector('.placa-edit-input');
  input.focus();
  input.select();

  td.querySelector('.placa-cancelar-btn').addEventListener('click', function(){
    location.reload();
  });

  td.querySelector('.placa-salvar-btn').addEventListener('click', async function(){
    const novaPlaca = input.value.trim().toUpperCase();
    if (!novaPlaca) { alert('A placa não pode ficar em branco.'); return; }
    if (novaPlaca === placaAtual) { location.reload(); return; }

    const veiculoId = td.closest('tr').dataset.veiculoId;
    const btnSalvar = td.querySelector('.placa-salvar-btn');
    btnSalvar.textContent = 'Salvando...';
    btnSalvar.disabled = true;

    try {
      const resp = await fetch('editar_placa.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'veiculo_id=' + encodeURIComponent(veiculoId) + '&nova_placa=' + encodeURIComponent(novaPlaca)
      });
      const data = await resp.json();
      if (data.sucesso) {
        location.reload();
      } else {
        alert(data.erro || 'Não foi possível salvar a placa.');
        btnSalvar.textContent = 'Salvar';
        btnSalvar.disabled = false;
      }
    } catch (e) {
      alert('Erro de conexão ao salvar a placa.');
      btnSalvar.textContent = 'Salvar';
      btnSalvar.disabled = false;
    }
  });
}
function excluirPlaca(btn){
  const tr = btn.closest('tr');
  const placa = tr.querySelector('.placa-texto').textContent.trim();
  const veiculoId = tr.dataset.veiculoId;

  document.getElementById('modalPlacaTexto').textContent = placa;
  const modal = document.getElementById('modalExcluir');
  modal.dataset.veiculoId = veiculoId;
  modal.classList.add('aberto');
}

function fecharModalExcluir(){
  document.getElementById('modalExcluir').classList.remove('aberto');
}

async function confirmarExclusao(){
  const modal = document.getElementById('modalExcluir');
  const veiculoId = modal.dataset.veiculoId;
  const btnConfirmar = document.getElementById('modalConfirmarBtn');
  btnConfirmar.textContent = 'Excluindo...';
  btnConfirmar.disabled = true;

  try {
    const resp = await fetch('excluir_veiculo.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'veiculo_id=' + encodeURIComponent(veiculoId)
    });
    const data = await resp.json();
    if (data.sucesso) {
      location.reload();
    } else {
      alert(data.erro || 'Não foi possível excluir o veículo.');
      btnConfirmar.textContent = 'Sim, excluir';
      btnConfirmar.disabled = false;
    }
  } catch (e) {
    alert('Erro de conexão ao excluir.');
    btnConfirmar.textContent = 'Sim, excluir';
    btnConfirmar.disabled = false;
  }
}
</script>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
