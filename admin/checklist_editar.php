<?php
session_start();
require '../config.php';
require '../log_auditoria.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: ../login.php');
    exit;
}

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if (!$id) {
    header('Location: situacao_frota.php');
    exit;
}

$prioridades = require '../prioridade_itens.php';
$erro = null;

// ---------- Salvar alterações ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $motorista_texto = trim($_POST['motorista_texto'] ?? '');
    $placa_texto     = trim($_POST['placa_texto'] ?? '');
    $data_checklist  = $_POST['data_checklist'] ?? null;
    $rota            = trim($_POST['rota'] ?? '');
    $roteiro_num     = trim($_POST['roteiro_num'] ?? '');
    $km_inicial      = $_POST['km_inicial'] !== '' ? (int) $_POST['km_inicial'] : null;
    $km_final        = $_POST['km_final'] !== '' ? (int) $_POST['km_final'] : null;
    $horario_saida   = $_POST['horario_saida'] ?: null;
    $horario_chegada = $_POST['horario_chegada'] ?: null;

    $doc_licenciamento = ($_POST['doc_licenciamento'] ?? '') !== '' ? $_POST['doc_licenciamento'] : null;
    $doc_crlv           = ($_POST['doc_crlv'] ?? '') !== '' ? $_POST['doc_crlv'] : null;
    $doc_livro_bordo     = ($_POST['doc_livro_bordo'] ?? '') !== '' ? $_POST['doc_livro_bordo'] : null;
    $doc_manual          = ($_POST['doc_manual'] ?? '') !== '' ? $_POST['doc_manual'] : null;
    $doc_falta_algo      = isset($_POST['doc_falta_algo']) ? 1 : 0;

    $quantidade_pallets   = (int) ($_POST['quantidade_pallets'] ?? 0);
    $canhotos_retornados  = (int) ($_POST['canhotos_retornados'] ?? 0);
    $ocorrencia_cliente   = ($_POST['ocorrencia_cliente'] ?? '') !== '' ? $_POST['ocorrencia_cliente'] : null;
    $ocorrencia_descricao = trim($_POST['ocorrencia_descricao'] ?? '');
    $observacoes          = trim($_POST['observacoes'] ?? '');

    if ($motorista_texto === '' || $placa_texto === '') {
        $erro = 'Motorista e placa são obrigatórios.';
    } else {
        $pdo->beginTransaction();
        try {
            // ---------- Itens (Saindo / Chegando) ----------
            $conf = $_POST['conf'] ?? []; // conf[secao][item][etapa] = valor
            $stmtUpdItem = $pdo->prepare('UPDATE checklist_itens SET classificacao = ? WHERE checklist_id = ? AND secao = ? AND item = ? AND etapa = ?');
            $stmtInsItem = $pdo->prepare('INSERT INTO checklist_itens (checklist_id, secao, item, etapa, classificacao) VALUES (?,?,?,?,?)');
            $stmtCheckItem = $pdo->prepare('SELECT id FROM checklist_itens WHERE checklist_id = ? AND secao = ? AND item = ? AND etapa = ?');

            $todos_itens = []; // [secao, item, etapa, classificacao] só p/ cálculo do status
            foreach ($conf as $secao => $itensSecao) {
                foreach ($itensSecao as $item => $etapas) {
                    foreach ($etapas as $etapa => $valor) {
                        $valor = trim($valor);
                        if ($valor === '') {
                            // Item sem seleção: remove o registro (se existir) em vez de salvar vazio,
                            // já que a coluna 'classificacao' não aceita valor em branco.
                            $pdo->prepare('DELETE FROM checklist_itens WHERE checklist_id = ? AND secao = ? AND item = ? AND etapa = ?')
                                ->execute([$id, $secao, $item, $etapa]);
                            continue;
                        }
                        $stmtCheckItem->execute([$id, $secao, $item, $etapa]);
                        if ($stmtCheckItem->fetchColumn()) {
                            $stmtUpdItem->execute([$valor, $id, $secao, $item, $etapa]);
                        } else {
                            $stmtInsItem->execute([$id, $secao, $item, $etapa, $valor]);
                        }
                        $todos_itens[] = [$secao, $item, $etapa, $valor];
                    }
                }
            }

            // ---------- Notas fiscais ----------
            $pdo->prepare('DELETE FROM notas_fiscais WHERE checklist_id = ?')->execute([$id]);
            $stmtNf = $pdo->prepare('INSERT INTO notas_fiscais (checklist_id, numero_nf, conferido) VALUES (?,?,?)');
            foreach (($_POST['nf'] ?? []) as $nf) {
                $numero = trim($nf['numero'] ?? '');
                if ($numero === '') continue;
                $conferido = ($nf['conferido'] ?? '') !== '' ? $nf['conferido'] : null;
                $stmtNf->execute([$id, $numero, $conferido]);
            }

            // ---------- Recalcular status geral (mesma lógica ponderada por prioridade) ----------
            $total = count($todos_itens);
            $ok = $atencao = $nao_conforme = 0;
            foreach ($todos_itens as $it) {
                if ($it[3] === 'OK') $ok++;
                elseif ($it[3] === 'Atenção') $atencao++;
                elseif ($it[3] === 'Não Conforme') $nao_conforme++;
            }
            $percentual = $total > 0 ? round(($ok / $total) * 100, 2) : 0;

            $pesos = [
                'critico'  => ['Não Conforme' => 10, 'Atenção' => 3],
                'moderado' => ['Não Conforme' => 4,  'Atenção' => 1],
                'baixo'    => ['Não Conforme' => 1,  'Atenção' => 0],
            ];
            $pontuacao = 0;
            foreach ($todos_itens as $it) {
                [$itSecao, $itItem, , $itClass] = $it;
                if ($itClass === 'OK' || $itClass === '') continue;
                $prioridade = $prioridades[$itSecao][$itItem] ?? 'moderado';
                $pontuacao += $pesos[$prioridade][$itClass] ?? 0;
            }
            $status_geral = $pontuacao >= 10 ? 'Não Conforme' : ($pontuacao >= 3 ? 'Atenção' : 'Conforme');

            $stmt = $pdo->prepare('UPDATE checklists SET
                motorista_texto = ?, placa_texto = ?, data_checklist = ?, rota = ?, roteiro_num = ?,
                km_inicial = ?, km_final = ?, horario_saida = ?, horario_chegada = ?,
                doc_licenciamento = ?, doc_crlv = ?, doc_livro_bordo = ?, doc_manual = ?, doc_falta_algo = ?,
                total_itens = ?, total_ok = ?, total_atencao = ?, total_nao_conforme = ?, percentual_conformidade = ?, status_geral = ?,
                quantidade_pallets = ?, canhotos_retornados = ?,
                ocorrencia_cliente = ?, ocorrencia_descricao = ?, observacoes = ?
                WHERE id = ?');
            $stmt->execute([
                $motorista_texto, $placa_texto, $data_checklist, $rota, $roteiro_num,
                $km_inicial, $km_final, $horario_saida, $horario_chegada,
                $doc_licenciamento, $doc_crlv, $doc_livro_bordo, $doc_manual, $doc_falta_algo,
                $total, $ok, $atencao, $nao_conforme, $percentual, $status_geral,
                $quantidade_pallets, $canhotos_retornados,
                $ocorrencia_cliente, $ocorrencia_descricao, $observacoes,
                $id,
            ]);

            registrarLog($pdo, 'admin', $_SESSION['admin_id'], $_SESSION['admin_nome'], 'Editou checklist', 'Checklist #' . $id . ' · Placa ' . $placa_texto . ' · Novo status: ' . $status_geral);

            $pdo->commit();
            header('Location: checklist_detalhe.php?id=' . $id . '&editado=1');
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $erro = 'Erro ao salvar: ' . $e->getMessage();
        }
    }
}

// ---------- Carregar dados atuais ----------
$stmt = $pdo->prepare('SELECT * FROM checklists WHERE id = ?');
$stmt->execute([$id]);
$c = $stmt->fetch();
if (!$c) {
    die('Checklist não encontrado. <a href="situacao_frota.php">Voltar</a>');
}

$stmtItens = $pdo->prepare('SELECT secao, item, etapa, classificacao FROM checklist_itens WHERE checklist_id = ?');
$stmtItens->execute([$id]);
$itensSalvos = [];
foreach ($stmtItens->fetchAll() as $row) {
    $etapaKey = $row['etapa'] ?? '_';
    $itensSalvos[$row['secao']][$row['item']][$etapaKey] = $row['classificacao'];
}

$stmtNf = $pdo->prepare('SELECT numero_nf, conferido FROM notas_fiscais WHERE checklist_id = ?');
$stmtNf->execute([$id]);
$nfsSalvas = $stmtNf->fetchAll();
if (!$nfsSalvas) {
    $nfsSalvas = [['numero_nf' => '', 'conferido' => '']];
}

function opcaoSelecionada(?string $atual, string $valor): string {
    return $atual === $valor ? 'selected' : '';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Editar checklist #<?= (int) $c['id'] ?></title>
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

  .grid{display:grid;grid-template-columns:repeat(3, 1fr);gap:14px 20px;}
  .field label{display:block;font-size:0.78rem;color:#5c6a70;margin-bottom:4px;font-weight:600;}
  .field input, .field select, .field textarea{
    width:100%;padding:8px 10px;border:1px solid #d7dfe1;border-radius:6px;font-size:0.85rem;font-family:inherit;
  }
  .field textarea{resize:vertical;}

  table{width:100%;border-collapse:collapse;}
  table th, table td{padding:9px 14px;border-bottom:1px solid #eef2f3;text-align:left;font-size:0.82rem;}
  table th{background:#f7f9f9;color:#5c6a70;font-weight:600;}
  table tr:last-child td{border-bottom:none;}
  .subhead{font-weight:700;font-size:0.78rem;color:#5c6a70;text-transform:uppercase;letter-spacing:0.4px;padding:10px 20px 4px;}
  .prio-tag{display:inline-block;padding:1px 8px;border-radius:8px;font-size:0.68rem;font-weight:700;margin-left:6px;}
  .prio-critico{background:#fbe1e1;color:#a12727;}
  .prio-moderado{background:#fdf1d6;color:#8a6100;}
  .prio-baixo{background:#eef2f3;color:#5c6a70;}

  .sel-mini{padding:5px 6px;font-size:0.8rem;}
  .nf-row{display:grid;grid-template-columns:2fr 1fr auto;gap:10px;align-items:center;margin-bottom:8px;}
  .add-row-btn{background:#eef2f3;border:1px dashed #b8c4c7;border-radius:6px;padding:8px 14px;font-size:0.82rem;color:#5c6a70;cursor:pointer;}
  .rm-row-btn{background:none;border:none;color:#a12727;cursor:pointer;font-size:0.85rem;}

  .erro-box{background:#fbe1e1;color:#a12727;padding:12px 16px;border-radius:8px;margin-bottom:20px;font-size:0.85rem;}
  .acoes-final{display:flex;justify-content:flex-end;gap:10px;margin-top:6px;}
  .btn{padding:10px 20px;border-radius:7px;font-size:0.88rem;font-weight:700;border:none;cursor:pointer;text-decoration:none;display:inline-block;}
  .btn-salvar{background:#2f6f76;color:#fff;}
  .btn-cancelar{background:#eef2f3;color:#5c6a70;}
</style>
</head>
<body>
<div class="admin-wrap">
  <div class="top-bar">
    <h1>Editar checklist #<?= (int) $c['id'] ?></h1>
    <nav>
      <a href="checklist_detalhe.php?id=<?= (int) $c['id'] ?>">← Cancelar e voltar</a>
    </nav>
  </div>

  <?php if ($erro): ?><div class="erro-box"><?= htmlspecialchars($erro) ?></div><?php endif; ?>

  <form method="POST">
    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">

    <!-- DADOS GERAIS -->
    <div class="card">
      <div class="card-header">Dados gerais</div>
      <div class="card-body grid">
        <div class="field"><label>Motorista</label><input name="motorista_texto" value="<?= htmlspecialchars($c['motorista_texto']) ?>" required></div>
        <div class="field"><label>Placa</label><input name="placa_texto" value="<?= htmlspecialchars($c['placa_texto']) ?>" required></div>
        <div class="field"><label>Data</label><input type="date" name="data_checklist" value="<?= htmlspecialchars($c['data_checklist']) ?>"></div>
        <div class="field"><label>Rota</label><input name="rota" value="<?= htmlspecialchars($c['rota'] ?? '') ?>"></div>
        <div class="field"><label>Roteiro N°</label><input name="roteiro_num" value="<?= htmlspecialchars($c['roteiro_num'] ?? '') ?>"></div>
        <div class="field"><label>KM inicial</label><input type="number" name="km_inicial" value="<?= htmlspecialchars($c['km_inicial'] ?? '') ?>"></div>
        <div class="field"><label>KM final</label><input type="number" name="km_final" value="<?= htmlspecialchars($c['km_final'] ?? '') ?>"></div>
        <div class="field"><label>Horário de saída</label><input type="time" name="horario_saida" value="<?= htmlspecialchars($c['horario_saida'] ?? '') ?>"></div>
        <div class="field"><label>Horário de chegada</label><input type="time" name="horario_chegada" value="<?= htmlspecialchars($c['horario_chegada'] ?? '') ?>"></div>
      </div>
    </div>

    <!-- DOCUMENTAÇÃO -->
    <div class="card">
      <div class="card-header">Documentação</div>
      <div class="card-body grid">
        <?php
        $docs = [
            'doc_licenciamento' => 'Licenciamento anual',
            'doc_crlv'          => 'CRLV',
            'doc_livro_bordo'   => 'Livro de bordo',
            'doc_manual'        => 'Manual do veículo',
        ];
        foreach ($docs as $campo => $label): ?>
          <div class="field">
            <label><?= $label ?></label>
            <select name="<?= $campo ?>">
              <option value="">—</option>
              <option <?= opcaoSelecionada($c[$campo], 'OK') ?>>OK</option>
              <option <?= opcaoSelecionada($c[$campo], 'Atenção') ?>>Atenção</option>
              <option <?= opcaoSelecionada($c[$campo], 'Não Conforme') ?>>Não Conforme</option>
            </select>
          </div>
        <?php endforeach; ?>
        <div class="field">
          <label>Falta algum documento?</label>
          <select disabled style="display:none;"></select>
          <label style="font-weight:400;margin-top:6px;">
            <input type="checkbox" name="doc_falta_algo" style="width:auto;" <?= $c['doc_falta_algo'] ? 'checked' : '' ?>> Sim, falta algum documento
          </label>
        </div>
      </div>
    </div>

    <!-- ITENS DO VEÍCULO -->
    <div class="card">
      <div class="card-header">Quanto ao veículo</div>
      <?php foreach ($prioridades as $secao => $itensSecao): ?>
        <div class="subhead"><?= htmlspecialchars($secao) ?></div>
        <table>
          <thead><tr><th>Item</th><th style="width:170px;">Saindo</th><th style="width:170px;">Chegando</th></tr></thead>
          <tbody>
            <?php foreach ($itensSecao as $item => $prio): ?>
              <?php
                $textos = ['critico' => 'Crítico', 'moderado' => 'Moderado', 'baixo' => 'Baixo'];
                $classes = ['critico' => 'prio-critico', 'moderado' => 'prio-moderado', 'baixo' => 'prio-baixo'];
                $valSaindo = $itensSalvos[$secao][$item]['Saindo'] ?? '';
                $valChegando = $itensSalvos[$secao][$item]['Chegando'] ?? '';
              ?>
              <tr>
                <td><?= htmlspecialchars($item) ?><span class="prio-tag <?= $classes[$prio] ?>"><?= $textos[$prio] ?></span></td>
                <td>
                  <select class="sel-mini" name="conf[<?= htmlspecialchars($secao) ?>][<?= htmlspecialchars($item) ?>][Saindo]">
                    <option value="">—</option>
                    <option <?= opcaoSelecionada($valSaindo, 'OK') ?>>OK</option>
                    <option <?= opcaoSelecionada($valSaindo, 'Atenção') ?>>Atenção</option>
                    <option <?= opcaoSelecionada($valSaindo, 'Não Conforme') ?>>Não Conforme</option>
                  </select>
                </td>
                <td>
                  <select class="sel-mini" name="conf[<?= htmlspecialchars($secao) ?>][<?= htmlspecialchars($item) ?>][Chegando]">
                    <option value="">—</option>
                    <option <?= opcaoSelecionada($valChegando, 'OK') ?>>OK</option>
                    <option <?= opcaoSelecionada($valChegando, 'Atenção') ?>>Atenção</option>
                    <option <?= opcaoSelecionada($valChegando, 'Não Conforme') ?>>Não Conforme</option>
                  </select>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endforeach; ?>
    </div>

    <!-- OBSERVAÇÕES -->
    <div class="card">
      <div class="card-header">Observações</div>
      <div class="card-body">
        <div class="field"><textarea name="observacoes" rows="3"><?= htmlspecialchars($c['observacoes'] ?? '') ?></textarea></div>
      </div>
    </div>

    <!-- PALLETS / NFS -->
    <div class="card">
      <div class="card-header">Pallets e notas fiscais</div>
      <div class="card-body">
        <div class="grid" style="margin-bottom:16px;">
          <div class="field"><label>Quantidade de pallets</label><input type="number" min="0" name="quantidade_pallets" value="<?= (int) $c['quantidade_pallets'] ?>"></div>
          <div class="field"><label>Canhotos retornados assinados</label><input type="number" min="0" name="canhotos_retornados" value="<?= (int) $c['canhotos_retornados'] ?>"></div>
          <div class="field">
            <label>Ocorrência com o cliente?</label>
            <select name="ocorrencia_cliente">
              <option value="">—</option>
              <option <?= opcaoSelecionada($c['ocorrencia_cliente'], 'Sim') ?>>Sim</option>
              <option <?= opcaoSelecionada($c['ocorrencia_cliente'], 'Não') ?>>Não</option>
            </select>
          </div>
        </div>
        <div class="field" style="margin-bottom:16px;">
          <label>Descrição da ocorrência</label>
          <textarea name="ocorrencia_descricao" rows="2"><?= htmlspecialchars($c['ocorrencia_descricao'] ?? '') ?></textarea>
        </div>

        <div class="subhead" style="padding-left:0;">Notas fiscais</div>
        <div id="nfContainer">
          <?php foreach ($nfsSalvas as $i => $nf): ?>
            <div class="nf-row">
              <input type="text" name="nf[<?= $i ?>][numero]" placeholder="Número da NF" value="<?= htmlspecialchars($nf['numero_nf']) ?>">
              <select name="nf[<?= $i ?>][conferido]">
                <option value="">—</option>
                <option <?= opcaoSelecionada($nf['conferido'], 'Sim') ?>>Sim</option>
                <option <?= opcaoSelecionada($nf['conferido'], 'Não') ?>>Não</option>
              </select>
              <button type="button" class="rm-row-btn" onclick="this.closest('.nf-row').remove()">✕ remover</button>
            </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="add-row-btn" onclick="addNfRow()">+ Adicionar linha de NF</button>
      </div>
    </div>

    <div class="acoes-final">
      <a href="checklist_detalhe.php?id=<?= (int) $c['id'] ?>" class="btn btn-cancelar">Cancelar</a>
      <button type="submit" class="btn btn-salvar">Salvar alterações</button>
    </div>
  </form>
</div>

<script>
  let nfIndex = <?= count($nfsSalvas) ?>;
  function addNfRow(){
    const container = document.getElementById('nfContainer');
    const div = document.createElement('div');
    div.className = 'nf-row';
    div.innerHTML = `
      <input type="text" name="nf[${nfIndex}][numero]" placeholder="Número da NF">
      <select name="nf[${nfIndex}][conferido]">
        <option value="">—</option>
        <option>Sim</option>
        <option>Não</option>
      </select>
      <button type="button" class="rm-row-btn" onclick="this.closest('.nf-row').remove()">✕ remover</button>
    `;
    container.appendChild(div);
    nfIndex++;
  }
</script>
<script src="../css/admin-mobile.js"></script>
</body>
</html>
