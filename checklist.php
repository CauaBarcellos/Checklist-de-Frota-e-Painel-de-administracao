<?php
session_start();
require 'config.php';

// Protege o acesso ao checklist com login individual (tabela usuarios_checklist)
if (!isset($_SESSION['checklist_user_id'])) {
    header('Location: checklist_login.php');
    exit;
}

$userId   = (int) $_SESSION['checklist_user_id'];
$userNome = $_SESSION['checklist_user_nome'];

// Verifica se esse usuário já tem um checklist em aberto (preencheu a Saída, falta a Chegada)
$stmt = $pdo->prepare("SELECT * FROM checklists WHERE checklist_user_id = ? AND status_preenchimento = 'aberto' ORDER BY criado_em DESC LIMIT 1");
$stmt->execute([$userId]);
$aberto = $stmt->fetch();

$modo = $aberto ? 'finalizar' : 'iniciar';

// Se está finalizando, carrega os itens que já foram classificados na Saída
$itensSaindoSalvos = [];
if ($modo === 'finalizar') {
    $stmtItens = $pdo->prepare("SELECT secao, item, classificacao FROM checklist_itens WHERE checklist_id = ? AND etapa = 'Saindo'");
    $stmtItens->execute([$aberto['id']]);
    foreach ($stmtItens->fetchAll() as $row) {
        $itensSaindoSalvos[$row['secao']][$row['item']] = $row['classificacao'];
    }
}

// Estrutura da seção "Quanto ao veículo".
$secoes_veiculo = [
    'Condições gerais' => ['itens' => ['Lataria', 'Cabine', 'Baú — adesivo', 'Baú — furo', 'Baú — trava']],
    'Condições gerais internas' => ['itens' => ['Bancada', 'Tapete', 'Forros', 'Painéis', 'Limpeza', 'Volante', 'Cinto de segurança', 'Extintor de incêndio', 'Marcadores do painel']],
    'Condições de rodagem' => ['itens' => ['Pneus dianteiros', 'Pneus traseiros', 'Rodas', 'Pressão de ar', 'Estepe', 'Triângulo', 'Macaco', 'Carrinho', 'Chave de roda (conforme?)']],
    'Sistema de suspensão' => ['itens' => ['Amortecedores', 'Molas', 'Buchas', 'Articulações']],
    'Freios' => ['itens' => ['Freio de mão', 'Freio de estacionamento']],
    'Fluidos e lubrificantes' => ['itens' => ['Óleo do motor', 'Água do radiador', 'Fluido de freio']],
    'Itens diversos' => [
        'itens'  => [
            'As lanternas dianteiras estão em boas condições?',
            'As lanternas traseiras estão em boas condições?',
            'As setas estão funcionando normalmente?',
            'O pisca-alerta está funcionando normalmente?',
            'A buzina está funcionando normalmente?',
            'As portas estão fechando corretamente?',
            'O para-brisa encontra-se sem trincas?',
            'Os limpadores de para-brisa estão funcionando normalmente?',
            'O para-choque encontra-se bem fixado?',
            'Faixa refletiva fixada?',
            'A placa está lisa e nítida?',
            'A placa possui lacre?',
            'Os retrovisores estão em bom estado?',
        ],
    ],
];

function selectConf(string $name, string $prioridade = 'moderado'): string {
    return '<select class="conf-select" data-prioridade="' . htmlspecialchars($prioridade) . '" name="' . htmlspecialchars($name) . '" required>'
        . '<option value="">—</option><option>OK</option><option>Atenção</option><option>Não Conforme</option>'
        . '</select>';
}

// Monta UM único campo por item — no PC aparece como linha com select, no celular vira
// cartão com botões grandes. Não há duplicação de campo, então não há risco de conflito ao salvar.
function itemRow(string $secao, string $item, string $etapa, array $prioridades, ?string $saindoInfo = null): string {
    $prioridade = $prioridades[$secao][$item] ?? 'moderado';
    $html  = '<div class="item-row">';
    $html .= '<div class="item-row-head"><span class="item-nome">' . htmlspecialchars($item) . '</span>' . badgePrioridade($secao, $item, $prioridades);
    if ($saindoInfo !== null) {
        $html .= '<span class="saindo-chip">Na saída: ' . $saindoInfo . '</span>';
    }
    $html .= '</div>';
    $html .= selectConf("conf[$secao][$item][$etapa]", $prioridade);
    $html .= '<div class="choice-group">';
    $html .= '<button type="button" class="choice-btn" data-value="OK">OK</button>';
    $html .= '<button type="button" class="choice-btn" data-value="Atenção">Atenção</button>';
    $html .= '<button type="button" class="choice-btn" data-value="Não Conforme">Não conf.</button>';
    $html .= '</div></div>';
    return $html;
}

function badgeSaindo(?string $classificacao): string {
    if ($classificacao === null) return '<span class="status-tag">—</span>';
    $classe = $classificacao === 'OK' ? 'venc-ok' : ($classificacao === 'Atenção' ? 'venc-atencao' : 'venc-vencido');
    return '<span class="status-tag ' . $classe . '">' . htmlspecialchars($classificacao) . '</span>';
}

$prioridades = require 'prioridade_itens.php';
function badgePrioridade(string $secao, string $item, array $prioridades): string {
    $p = $prioridades[$secao][$item] ?? 'moderado';
    $textos = ['critico' => 'Crítico', 'moderado' => 'Moderado', 'baixo' => 'Baixo'];
    $classes = ['critico' => 'prio-critico', 'moderado' => 'prio-moderado', 'baixo' => 'prio-baixo'];
    return '<span class="prio-tag ' . $classes[$p] . '">' . $textos[$p] . '</span>';
}

$sucesso = isset($_GET['sucesso']);
$placasCadastradas = $pdo->query('SELECT placa FROM veiculos ORDER BY placa')->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Checklist de Transporte e Logística</title>
<link rel="stylesheet" href="css/style.css">
<style>
  .status-tag{display:inline-block;padding:3px 10px;border-radius:12px;font-size:0.78rem;font-weight:600;}
  .venc-ok{background:#e1f3e6;color:#1e7a3b;}
  .venc-atencao{background:#fdf1d6;color:#8a6100;}
  .venc-vencido{background:#fbe1e1;color:#a12727;}
  .prio-tag{display:inline-block;padding:1px 8px;border-radius:8px;font-size:0.68rem;font-weight:700;margin-left:6px;vertical-align:middle;}
  .prio-critico{background:#fbe1e1;color:#a12727;}
  .prio-moderado{background:#fdf1d6;color:#8a6100;}
  .prio-baixo{background:#eef2f3;color:#5c6a70;}
  .resumo-saida{background:#f3f6f7;border-radius:8px;padding:14px 18px;margin-bottom:18px;font-size:0.85rem;color:#3a4a4f;}
  .resumo-saida strong{color:#1f2d31;}
  .resumo-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px 20px;margin-top:8px;}

  /* ===== Item (linha no PC, cartão no celular) — MESMO campo, aparência diferente ===== */
  .item-row{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:9px 4px;border-bottom:1px solid var(--line);}
  .item-row:last-child{border-bottom:none;}
  .item-row-head{display:flex;align-items:center;flex-wrap:wrap;gap:6px;}
  .item-nome{font-size:0.88rem;color:var(--ink);}
  .saindo-chip{font-size:0.76rem;color:#5c6a70;background:#f0f3f4;padding:2px 9px;border-radius:10px;}
  .item-row .conf-select{width:170px;flex-shrink:0;}
  .choice-group{display:none;} /* só aparece no celular */

  .secao-nav-header, .secao-nav-btns{display:none;} /* stepper só existe no celular */

  /* ===== A partir daqui, só vale para telas de celular ===== */
  @media (max-width:720px){
    .item-row{
      flex-direction:column;align-items:stretch;gap:8px;
      padding:12px 14px;margin-bottom:10px;background:#fff;
      border:1px solid var(--line);border-radius:8px;
    }
    .item-row .conf-select{display:none;}
    .choice-group{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;}
    .choice-btn{min-height:46px;border-radius:6px;background:#fff;border:1.5px solid var(--line-strong);color:#556067;font-size:0.82rem;font-weight:700;cursor:pointer;}
    .choice-btn:active{transform:scale(0.98);}
    .choice-btn.active-ok{background:#e5f1ec;border-color:var(--ok);color:#1c4a3d;}
    .choice-btn.active-atencao{background:#fbf1de;border-color:var(--warn);color:#7a5511;}
    .choice-btn.active-nc{background:#fbeceb;border-color:var(--danger);color:#7a2c21;}

    .secao-nav-header{display:flex;justify-content:space-between;align-items:center;margin:16px 2px 12px;padding-bottom:8px;border-bottom:2px solid var(--sub-bg);}
    .secao-nav-titulo{font-size:0.92rem;font-weight:700;color:var(--head-bg);text-transform:uppercase;letter-spacing:0.03em;}
    .secao-nav-contador{font-size:0.75rem;color:#8b979d;font-weight:600;}
    .secao-panel{display:none;}
    .secao-panel.active{display:block;}
    .secao-nav-btns{display:flex;justify-content:space-between;gap:10px;margin:14px 2px 24px;}
    .secao-nav-btns .btn{flex:1;}
    .secao-nav-btns .btn:disabled{opacity:0.4;cursor:default;}
  }
  /* No PC/tablet largo, garante que todas as seções aparecem juntas, sem stepper */
  @media (min-width:721px){
    .secao-panel{display:block !important;}
  }
</style>
</head>
<body>
<div class="sheet">

  <div class="titlebar">
    <h1>Checklist de Transporte e Logística</h1>
    <div class="tag">Olá, <?= htmlspecialchars($userNome) ?> · <a href="checklist_logout.php" style="color:inherit;">Sair</a></div>
  </div>

  <?php if ($sucesso): ?>
    <div class="alert alert-success">Checklist finalizado com sucesso.</div>
  <?php endif; ?>

  <?php if ($modo === 'iniciar'): ?>

    <!-- ===================== ETAPA 1: SAÍDA ===================== -->
    <div class="tab active">
      <p style="font-size:0.85rem;color:#5c6a70;margin:2px 2px 14px;">Você está iniciando um novo checklist. Preencha os dados de <strong>saída</strong>; a chegada será preenchida depois, quando você voltar a acessar o checklist.</p>

      <form method="post" action="salvar_checklist.php" id="checklistForm">
        <input type="hidden" name="modo" value="iniciar">

        <datalist id="placasCadastradas">
          <?php foreach ($placasCadastradas as $p): ?>
            <option value="<?= htmlspecialchars($p) ?>">
          <?php endforeach; ?>
        </datalist>

        <div class="meta">
          <div class="meta-grid">
            <div class="field"><label>Motorista</label><input type="text" value="<?= htmlspecialchars($userNome) ?>" disabled style="background:#f0f0f0;color:#5c6a70;"></div>
            <div class="field"><label>Data</label><input type="date" name="data" required></div>
            <div class="field"><label>Rota</label><input type="text" name="rota" required></div>
            <div class="field">
              <label>Placa</label>
              <input type="text" name="placa" id="placaInput" list="placasCadastradas" required style="text-transform:uppercase;">
              <div id="checklistsHojeAviso" style="font-size:0.72rem;margin-top:3px;"></div>
            </div>
            <div class="field"><label>Roteiro N°</label><input type="text" name="roteiro_num" required></div>
            <div class="field"><label>KM inicial</label><input type="number" name="km_inicial" id="kmInicialInput" required><div id="kmInicialHint" style="font-size:0.72rem;color:#5c6a70;margin-top:3px;"></div></div>
            <div class="field"><label>Horário de saída</label><input type="time" name="horario_saida" required></div>
            <div class="field"><label>Quantidade de notas fiscais</label><input type="number" name="qtd_notas_fiscais" min="0" required></div>
          </div>
        </div>

        <!-- NOTAS FISCAIS -->
        <section class="block">
          <div class="section-title">Notas fiscais</div>
          <table id="nfTable">
            <thead><tr><th class="item-col">NF N°</th><th style="width:180px;">Conferido?</th></tr></thead>
            <tbody id="nfTableBody">
              <?php for ($i = 1; $i <= 3; $i++): ?>
                <tr>
                  <td><input type="text" name="nf[<?= $i ?>][numero]" placeholder="Número da NF" style="width:100%;border:1px solid var(--line-strong);border-radius:3px;padding:6px;"></td>
                  <td class="check-pair">
                    <label><input type="radio" name="nf[<?= $i ?>][conferido]" value="Sim"> Sim</label>
                    <label><input type="radio" name="nf[<?= $i ?>][conferido]" value="Não"> Não</label>
                  </td>
                </tr>
              <?php endfor; ?>
            </tbody>
          </table>
          <button type="button" class="add-row-btn" onclick="addNfRow()">+ Adicionar linha de NF</button>
        </section>

        <!-- DOCUMENTAÇÃO -->
        <section class="block">
          <div class="section-title">1. Documentação</div>
          <table>
            <thead><tr><th class="item-col">Item</th><th>Sim</th><th>Não</th></tr></thead>
            <tbody>
              <?php
              $docs = [
                  'doc_licenciamento' => 'Licenciamento anual',
                  'doc_crlv'          => 'CRLV',
                  'doc_livro_bordo'   => 'Livro de bordo',
                  'doc_manual'        => 'Manual do veículo e motorista',
              ];
              foreach ($docs as $name => $label): ?>
                <tr>
                  <td class="item"><?= $label ?></td>
                  <td class="check"><input type="radio" name="<?= $name ?>" value="Sim" required></td>
                  <td class="check"><input type="radio" name="<?= $name ?>" value="Não" required></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </section>

        <!-- HISTÓRICO DE REVISÕES DO VEÍCULO -->
        <section class="block">
          <div class="section-title">Histórico de revisões do veículo</div>
          <p style="font-size:0.78rem;color:#5c6a70;margin:2px 2px 10px;">Preenchido automaticamente a partir da placa informada acima.</p>
          <div class="summary-box" id="ultimaRevisaoBox">
            <div class="summary-head">Última revisão</div>
            <div id="ultimaRevisaoTexto" style="padding:4px 2px;font-size:0.85rem;color:#3a4a4f;">Informe a placa acima para ver o histórico.</div>
          </div>
          <div class="subhead">Todas as revisões</div>
          <table>
            <thead><tr><th>Data</th><th>Próxima recomendada</th><th>KM</th><th>Serviço</th><th>Observações</th></tr></thead>
            <tbody id="historicoRevisoesBody">
              <tr><td colspan="5" style="color:#8a9aa0;">Nenhuma revisão encontrada ainda.</td></tr>
            </tbody>
          </table>
        </section>

        <!-- QUANTO AO VEÍCULO — SAÍDA -->
        <section class="block">
          <div class="section-title">2. Quanto ao veículo — Saída</div>
          <p style="font-size:0.78rem;color:#5c6a70;margin:2px 2px 10px;">Classifique cada item como <strong>OK</strong>, <strong>Atenção</strong> ou <strong>Não Conforme</strong>. A etiqueta ao lado de cada item mostra a prioridade (<span class="prio-tag prio-critico">Crítico</span> <span class="prio-tag prio-moderado">Moderado</span> <span class="prio-tag prio-baixo">Baixo</span>) segundo os critérios de segurança do DETRAN.</p>

          <div class="secao-nav-header">
            <span class="secao-nav-titulo" id="secaoTituloSaida">—</span>
            <span class="secao-nav-contador" id="secaoContadorSaida">—</span>
          </div>
          <div id="secoesWrapSaida">
            <?php $i = 0; foreach ($secoes_veiculo as $secao => $dados): $i++; ?>
              <div class="secao-panel<?= $i === 1 ? ' active' : '' ?>">
                <div class="subhead"><?= htmlspecialchars($secao) ?></div>
                <?php foreach ($dados['itens'] as $item): ?>
                  <?= itemRow($secao, $item, 'Saindo', $prioridades) ?>
                <?php endforeach; ?>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="secao-nav-btns">
            <button type="button" class="btn btn-secondary" id="secaoPrevSaida">← Anterior</button>
            <button type="button" class="btn btn-primary" id="secaoNextSaida">Próxima seção →</button>
          </div>

          <div class="summary-box">
            <div class="summary-head">Resumo da saída</div>
            <div class="summary-grid">
              <div class="summary-cell"><span class="num" id="sumTotal">0</span><span class="lbl">Itens avaliados</span></div>
              <div class="summary-cell"><span class="num" id="sumOk">0</span><span class="lbl">OK</span></div>
              <div class="summary-cell"><span class="num" id="sumAtencao">0</span><span class="lbl">Atenção</span></div>
              <div class="summary-cell"><span class="num" id="sumNC">0</span><span class="lbl">Não conforme</span></div>
              <div class="summary-cell"><span class="num" id="sumPct">0%</span><span class="lbl">% de conformidade</span></div>
            </div>
            <div class="status-banner" id="sumStatus">—</div>
          </div>
        </section>

        <div class="nav-row">
          <button type="submit" class="btn btn-primary">Salvar saída e iniciar rota →</button>
        </div>
      </form>
    </div>

  <?php else: /* ===================== ETAPA 2: CHEGADA ===================== */ ?>

    <div class="resumo-saida">
      Continuando o checklist iniciado na saída. Os dados abaixo não podem mais ser alterados.
      <div class="resumo-grid">
        <div><strong>Motorista:</strong> <?= htmlspecialchars($aberto['motorista_texto']) ?></div>
        <div><strong>Data:</strong> <?= htmlspecialchars($aberto['data_checklist']) ?></div>
        <div><strong>Placa:</strong> <?= htmlspecialchars($aberto['placa_texto']) ?></div>
        <div><strong>Rota:</strong> <?= htmlspecialchars($aberto['rota'] ?: '—') ?></div>
        <div><strong>Roteiro N°:</strong> <?= htmlspecialchars($aberto['roteiro_num'] ?: '—') ?></div>
        <div><strong>Horário de saída:</strong> <?= htmlspecialchars($aberto['horario_saida'] ?: '—') ?></div>
        <div><strong>KM inicial:</strong> <?= $aberto['km_inicial'] !== null ? (int) $aberto['km_inicial'] : '—' ?></div>
      </div>
    </div>

    <form method="post" action="salvar_checklist.php" id="checklistForm">
      <input type="hidden" name="modo" value="finalizar">
      <input type="hidden" name="checklist_id" value="<?= (int) $aberto['id'] ?>">

      <div class="meta">
        <div class="meta-grid">
          <div class="field"><label>KM final</label><input type="number" name="km_final" required></div>
          <div class="field"><label>Horário de chegada</label><input type="time" name="horario_chegada" required></div>
        </div>
      </div>

      <!-- QUANTO AO VEÍCULO — CHEGADA -->
      <section class="block">
        <div class="section-title">Quanto ao veículo — Chegada</div>
        <p style="font-size:0.78rem;color:#5c6a70;margin:2px 2px 10px;">A coluna "Saindo" mostra o que foi registrado na saída. Preencha apenas a coluna "Chegando".</p>

        <div class="secao-nav-header">
          <span class="secao-nav-titulo" id="secaoTituloChegada">—</span>
          <span class="secao-nav-contador" id="secaoContadorChegada">—</span>
        </div>
        <div id="secoesWrapChegada">
          <?php $i = 0; foreach ($secoes_veiculo as $secao => $dados): $i++; ?>
            <div class="secao-panel<?= $i === 1 ? ' active' : '' ?>">
              <div class="subhead"><?= htmlspecialchars($secao) ?></div>
              <?php foreach ($dados['itens'] as $item): ?>
                <?php $saindoVal = $itensSaindoSalvos[$secao][$item] ?? null; ?>
                <?= itemRow($secao, $item, 'Chegando', $prioridades, badgeSaindo($saindoVal)) ?>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="secao-nav-btns">
          <button type="button" class="btn btn-secondary" id="secaoPrevChegada">← Anterior</button>
          <button type="button" class="btn btn-primary" id="secaoNextChegada">Próxima seção →</button>
        </div>

        <div class="summary-box">
          <div class="summary-head">Resumo da chegada</div>
          <div class="summary-grid">
            <div class="summary-cell"><span class="num" id="sumTotal">0</span><span class="lbl">Itens avaliados</span></div>
            <div class="summary-cell"><span class="num" id="sumOk">0</span><span class="lbl">OK</span></div>
            <div class="summary-cell"><span class="num" id="sumAtencao">0</span><span class="lbl">Atenção</span></div>
            <div class="summary-cell"><span class="num" id="sumNC">0</span><span class="lbl">Não conforme</span></div>
            <div class="summary-cell"><span class="num" id="sumPct">0%</span><span class="lbl">% de conformidade</span></div>
          </div>
          <div class="status-banner" id="sumStatus">—</div>
        </div>

        <div class="obs">
          <label>Observações</label>
          <textarea name="obs_veiculo" placeholder="Descreva aqui qualquer não conformidade encontrada..."></textarea>
        </div>
      </section>

      <!-- PALLETS E NFS -->
      <section class="block">
        <div class="section-title">Pallets e notas fiscais</div>
        <div class="meta" style="padding-left:0;padding-right:0;">
          <div class="meta-grid" style="grid-template-columns:repeat(2,1fr);">
            <div class="field"><label>Quantidade de pallets</label><input type="number" min="0" name="quantidade_pallets" required></div>
            <div class="field"><label>Qtd. de canhotos retornados assinados</label><input type="number" min="0" name="canhotos_retornados" required></div>
          </div>
        </div>

        <div class="obs">
          <label>Ocorrências com o cliente?</label>
          <div class="check-pair" style="justify-content:flex-start;gap:20px;margin-bottom:8px;">
            <label><input type="radio" name="ocorrencia_cliente" value="Sim" required> Sim</label>
            <label><input type="radio" name="ocorrencia_cliente" value="Não" checked required> Não</label>
          </div>
          <textarea name="ocorrencia_descricao" placeholder="Descreva a ocorrência, se houver..."></textarea>
        </div>

        <div class="obs">
          <label>Observações gerais</label>
          <textarea name="obs_gerais" placeholder="Observações adicionais sobre a entrega..."></textarea>
        </div>
      </section>

      <div class="nav-row">
        <button type="submit" class="btn btn-primary">Finalizar checklist</button>
      </div>
    </form>

  <?php endif; ?>

</div>

<script>
  let nfCount = 3;
  function addNfRow(){
    nfCount++;
    const tbody = document.getElementById('nfTableBody');
    if (!tbody) return;
    const tr = document.createElement('tr');
    tr.innerHTML = '<td><input type="text" name="nf['+nfCount+'][numero]" placeholder="Número da NF" style="width:100%;border:1px solid #8fa0a8;border-radius:3px;padding:6px;"></td>'+
      '<td class="check-pair"><label><input type="radio" name="nf['+nfCount+'][conferido]" value="Sim"> Sim</label>'+
      '<label><input type="radio" name="nf['+nfCount+'][conferido]" value="Não"> Não</label></td>';
    tbody.appendChild(tr);
  }

  function updateSummary(){
    const selects = document.querySelectorAll('.conf-select');
    let total = selects.length;
    let ok=0, atencao=0, naoConforme=0, naoConformeGrave=0, naoConformeBaixo=0;
    selects.forEach(function(s){
      s.classList.remove('sel-ok','sel-atencao','sel-nc');
      const prioridade = s.dataset.prioridade || 'moderado';
      if(s.value==='OK'){ ok++; s.classList.add('sel-ok'); }
      else if(s.value==='Atenção'){ atencao++; s.classList.add('sel-atencao'); }
      else if(s.value==='Não Conforme'){
        naoConforme++;
        s.classList.add('sel-nc');
        if(prioridade==='baixo'){ naoConformeBaixo++; } else { naoConformeGrave++; }
      }
    });
    const naoConformidades = naoConforme + atencao;
    const pct = total>0 ? ((ok/total)*100).toFixed(1) : '0.0';

    document.getElementById('sumTotal').textContent = total;
    document.getElementById('sumOk').textContent = ok;
    document.getElementById('sumAtencao').textContent = atencao;
    document.getElementById('sumNC').textContent = naoConforme;
    document.getElementById('sumPct').textContent = pct + '%';

    // Só itens de prioridade Crítica ou Moderada marcados como "Não Conforme"
    // derrubam o resultado final para NÃO CONFORME. Itens de prioridade Baixa
    // entram na contagem de atenção, sem reprovar o checklist sozinhos.
    const statusEl = document.getElementById('sumStatus');
    statusEl.classList.remove('status-ok','status-atencao','status-nc');
    if(naoConformeGrave>0){
      statusEl.textContent = 'NÃO CONFORME  (' + naoConformidades + ' não conformidade' + (naoConformidades>1?'s':'') + ')';
      statusEl.classList.add('status-nc');
    } else if(atencao>0 || naoConformeBaixo>0){
      const totalAtencao = atencao + naoConformeBaixo;
      statusEl.textContent = 'ATENÇÃO  (' + totalAtencao + ' item' + (totalAtencao>1?'s':'') + ' em atenção)';
      statusEl.classList.add('status-atencao');
    } else if(ok>0){
      statusEl.textContent = 'CONFORME';
      statusEl.classList.add('status-ok');
    } else {
      statusEl.textContent = 'Aguardando avaliação';
    }
  }

  document.addEventListener('change', function(e){
    if(e.target.classList.contains('conf-select')) updateSummary();
  });
  updateSummary();

  // ---------- Botões de escolha (aparecem só no celular) sincronizados com o <select> ----------
  document.addEventListener('click', function(e){
    const btn = e.target.closest('.choice-btn');
    if(!btn) return;
    e.preventDefault();
    e.stopPropagation();
    const row = btn.closest('.item-row');
    const select = row.querySelector('.conf-select');
    if(!select) return;
    select.value = btn.dataset.value;
    select.dispatchEvent(new Event('change', { bubbles: true }));
    row.querySelectorAll('.choice-btn').forEach(function(b){
      b.classList.remove('active-ok','active-atencao','active-nc');
    });
    const cls = btn.dataset.value === 'OK' ? 'active-ok' : (btn.dataset.value === 'Atenção' ? 'active-atencao' : 'active-nc');
    btn.classList.add(cls);
  });

  // ---------- Navegação seção por seção (visual só no celular; no PC todas ficam visíveis) ----------
  const nomesSecoes = <?= json_encode(array_keys($secoes_veiculo), JSON_UNESCAPED_UNICODE) ?>;

  function initStepper(wrapId, tituloId, contadorId, prevId, nextId){
    const wrap = document.getElementById(wrapId);
    if(!wrap) return;
    const paineis = Array.from(wrap.querySelectorAll('.secao-panel'));
    if(!paineis.length) return;
    let idx = 0;
    const tituloEl = document.getElementById(tituloId);
    const contadorEl = document.getElementById(contadorId);
    const prevBtn = document.getElementById(prevId);
    const nextBtn = document.getElementById(nextId);

    function render(){
      paineis.forEach(function(p, i){ p.classList.toggle('active', i === idx); });
      tituloEl.textContent = nomesSecoes[idx] || '';
      contadorEl.textContent = (idx + 1) + ' de ' + paineis.length;
      prevBtn.disabled = idx === 0;
      nextBtn.textContent = idx === paineis.length - 1 ? 'Concluído ✓' : 'Próxima seção →';
      const header = tituloEl.closest('.secao-nav-header');
      if (header) header.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    prevBtn.addEventListener('click', function(e){
      e.preventDefault();
      e.stopPropagation();
      if(idx > 0){ idx--; render(); }
    });
    nextBtn.addEventListener('click', function(e){
      e.preventDefault();
      e.stopPropagation();
      if(idx < paineis.length - 1){ idx++; render(); }
    });
    render();
  }

  initStepper('secoesWrapSaida', 'secaoTituloSaida', 'secaoContadorSaida', 'secaoPrevSaida', 'secaoNextSaida');
  initStepper('secoesWrapChegada', 'secaoTituloChegada', 'secaoContadorChegada', 'secaoPrevChegada', 'secaoNextChegada');

  // ---------- Impede que a tecla "Ir"/"Concluído" do teclado do celular envie o checklist sem querer ----------
  const checklistFormEl = document.getElementById('checklistForm');
  if (checklistFormEl) {
    checklistFormEl.addEventListener('keydown', function(e){
      if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && e.target.type !== 'submit') {
        e.preventDefault();
      }
    });
  }

  // ---------- Histórico de revisões do veículo (só existe na etapa de Saída) ----------
  const placaInput = document.getElementById('placaInput');
  const dataInput = document.querySelector('input[name="data"]');
  if (placaInput) {
    const kmInicialInput = document.getElementById('kmInicialInput');
    const kmInicialHint = document.getElementById('kmInicialHint');

    async function buscarRevisoes(){
      const placa = placaInput.value.trim();
      const dataInformada = dataInput ? dataInput.value : '';
      const box = document.getElementById('ultimaRevisaoTexto');
      const body = document.getElementById('historicoRevisoesBody');
      if(!placa){
        box.textContent = 'Informe a placa acima para ver o histórico.';
        body.innerHTML = '<tr><td colspan="5" style="color:#8a9aa0;">Nenhuma revisão encontrada ainda.</td></tr>';
        kmInicialHint.textContent = '';
        return;
      }
      box.textContent = 'Buscando...';
      try {
        const resp = await fetch('buscar_revisoes.php?placa=' + encodeURIComponent(placa) + '&data=' + encodeURIComponent(dataInformada) + '&t=' + Date.now(), { cache: 'no-store' });
        const data = await resp.json();
        if (data.ultima) {
          box.textContent = 'Data: ' + data.ultima.data_revisao +
            ' · KM: ' + (data.ultima.km_revisao ?? '—') +
            ' · Serviço: ' + (data.ultima.tipo_servico || '—') +
            (data.ultima.proxima_revisao_recomendada ? ' · Próxima revisão recomendada: ' + data.ultima.proxima_revisao_recomendada : '');
        } else {
          box.textContent = 'Nenhuma revisão registrada para esta placa ainda.';
        }
        if (data.historico && data.historico.length){
          body.innerHTML = data.historico.map(function(r){
            return '<tr><td>'+r.data_revisao+'</td><td>'+(r.proxima_revisao_recomendada || '—')+'</td><td>'+(r.km_revisao ?? '—')+'</td><td>'+(r.tipo_servico || '—')+'</td><td>'+(r.observacoes || '—')+'</td></tr>';
          }).join('');
        } else {
          body.innerHTML = '<tr><td colspan="5" style="color:#8a9aa0;">Nenhuma revisão encontrada ainda.</td></tr>';
        }
        if (data.ultimo_km !== null && data.ultimo_km !== undefined) {
          if (!kmInicialInput.value) kmInicialInput.value = data.ultimo_km;
          kmInicialHint.textContent = 'Último KM registrado para esta placa: ' + data.ultimo_km + ' km';
        } else {
          kmInicialHint.textContent = '';
        }

        const avisoEl = document.getElementById('checklistsHojeAviso');
        if (data.checklists_hoje && data.checklists_hoje.length) {
          const linhas = data.checklists_hoje.map(function(c){
            const statusTxt = c.status_preenchimento === 'aberto' ? 'em andamento' : 'finalizado';
            return (c.horario_saida || '—') + ' · ' + c.motorista_texto + ' (' + statusTxt + ')';
          }).join(' | ');
          const dataRef = dataInformada || 'hoje';
          avisoEl.innerHTML = '⚠️ Essa placa já tem ' + data.checklists_hoje.length + ' checklist(s) em ' + dataRef + ': ' + linhas + '. Confira antes de cadastrar de novo.';
          avisoEl.style.color = '#8a6100';
        } else {
          avisoEl.textContent = '';
        }
      } catch(e) {
        box.textContent = 'Não foi possível carregar o histórico agora.';
      }
    }
    placaInput.addEventListener('blur', buscarRevisoes);
    placaInput.addEventListener('keydown', function(e){
      if (e.key === 'Enter') { e.preventDefault(); buscarRevisoes(); }
    });
    if (dataInput) {
      dataInput.addEventListener('change', buscarRevisoes);
    }
  }
</script>
</body>
</html>
