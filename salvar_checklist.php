<?php
session_start();
require 'config.php';
require 'log_auditoria.php';

if (!isset($_SESSION['checklist_user_id'])) {
    header('Location: checklist_login.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: checklist.php');
    exit;
}

function val(string $key, $default = '') {
    return $_POST[$key] ?? $default;
}

$userId   = (int) $_SESSION['checklist_user_id'];
$userNome = $_SESSION['checklist_user_nome'];
$modo     = val('modo');

// Transforma o array aninhado "conf" em uma lista simples [secao, item, etapa, classificacao]
function achatarConf(array $conf): array {
    $itens_flat = [];
    foreach ($conf as $secao => $itens) {
        foreach ($itens as $item => $valor) {
            if (is_array($valor)) {
                foreach ($valor as $etapa => $classificacao) {
                    if ($classificacao !== '') {
                        $itens_flat[] = [$secao, $item, $etapa, $classificacao];
                    }
                }
            } elseif ($valor !== '') {
                $itens_flat[] = [$secao, $item, null, $valor];
            }
        }
    }
    return $itens_flat;
}

// ================================================================
// MODO "INICIAR" — salva os dados da Saída e deixa o checklist aberto
// ================================================================
if ($modo === 'iniciar') {

    $motorista_nome  = $userNome; // sempre o nome de quem está logado, nunca vindo do formulário
    $placa           = strtoupper(trim(val('placa')));
    $data_checklist  = val('data') ?: null;
    $rota            = trim(val('rota'));
    $roteiro_num     = trim(val('roteiro_num'));
    $km_inicial      = val('km_inicial') !== '' ? (int) val('km_inicial') : null;
    $horario_saida   = val('horario_saida') ?: null;

    if ($placa === '' || !$data_checklist || !$horario_saida) {
        die('Preencha ao menos placa, data e horário de saída. <a href="checklist.php">Voltar</a>');
    }

    // Impede iniciar um novo checklist se já existir um em aberto pra esse usuário
    $stmt = $pdo->prepare("SELECT id FROM checklists WHERE checklist_user_id = ? AND status_preenchimento = 'aberto'");
    $stmt->execute([$userId]);
    if ($stmt->fetchColumn()) {
        die('Você já tem um checklist em aberto aguardando a chegada. <a href="checklist.php">Continuar checklist</a>');
    }

    // Impede iniciar se essa PLACA já tiver um checklist em andamento (de qualquer motorista)
    $stmt = $pdo->prepare("SELECT motorista_texto FROM checklists WHERE placa_texto = ? AND status_preenchimento = 'aberto' LIMIT 1");
    $stmt->execute([$placa]);
    $emAndamentoCom = $stmt->fetchColumn();
    if ($emAndamentoCom) {
        die('Esse veículo já está com um checklist em andamento, iniciado por ' . htmlspecialchars($emAndamentoCom) . '. Aguarde a chegada ser registrada antes de iniciar outro. <a href="checklist.php">Voltar</a>');
    }

    // Motorista: busca ou cria
    $stmt = $pdo->prepare('SELECT id FROM motoristas WHERE nome = ?');
    $stmt->execute([$motorista_nome]);
    $motorista_id = $stmt->fetchColumn();
    if (!$motorista_id) {
        $stmt = $pdo->prepare('INSERT INTO motoristas (nome) VALUES (?)');
        $stmt->execute([$motorista_nome]);
        $motorista_id = $pdo->lastInsertId();
    }

    // Veículo: busca ou cria
    $stmt = $pdo->prepare('SELECT id FROM veiculos WHERE placa = ?');
    $stmt->execute([$placa]);
    $veiculo_id = $stmt->fetchColumn();
    if (!$veiculo_id) {
        $stmt = $pdo->prepare('INSERT INTO veiculos (placa) VALUES (?)');
        $stmt->execute([$placa]);
        $veiculo_id = $pdo->lastInsertId();
    }

    $doc_licenciamento = val('doc_licenciamento', null) ?: null;
    $doc_crlv           = val('doc_crlv', null) ?: null;
    $doc_livro_bordo    = val('doc_livro_bordo', null) ?: null;
    $doc_manual         = val('doc_manual', null) ?: null;
    $doc_falta_algo     = isset($_POST['doc_falta_algo']) ? 1 : 0;

    $stmt = $pdo->prepare('INSERT INTO checklists
      (motorista_id, checklist_user_id, veiculo_id, placa_texto, motorista_texto, data_checklist, rota, roteiro_num,
       km_inicial, horario_saida,
       doc_licenciamento, doc_crlv, doc_livro_bordo, doc_manual, doc_falta_algo,
       status_preenchimento)
      VALUES (?,?,?,?,?,?,?,?, ?,?, ?,?,?,?,?, ?)');

    $stmt->execute([
        $motorista_id, $userId, $veiculo_id, $placa, $motorista_nome, $data_checklist, $rota, $roteiro_num,
        $km_inicial, $horario_saida,
        $doc_licenciamento, $doc_crlv, $doc_livro_bordo, $doc_manual, $doc_falta_algo,
        'aberto',
    ]);

    $checklist_id = $pdo->lastInsertId();

    $itens_flat = achatarConf(val('conf', []));
    $stmtItem = $pdo->prepare('INSERT INTO checklist_itens (checklist_id, secao, item, etapa, classificacao) VALUES (?,?,?,?,?)');
    foreach ($itens_flat as $it) {
        $stmtItem->execute([$checklist_id, $it[0], $it[1], $it[2], $it[3]]);
    }

    registrarLog($pdo, 'checklist', $userId, $userNome, 'Iniciou checklist (saída)', 'ID ' . $checklist_id . ' · Placa ' . $placa);

    header('Location: checklist.php');
    exit;
}

// ================================================================
// MODO "FINALIZAR" — completa a Chegada de um checklist já aberto
// ================================================================
if ($modo === 'finalizar') {

    $checklist_id = (int) val('checklist_id', 0);

    // Confirma que esse checklist é realmente do usuário logado e está aberto
    $stmt = $pdo->prepare("SELECT * FROM checklists WHERE id = ? AND checklist_user_id = ? AND status_preenchimento = 'aberto'");
    $stmt->execute([$checklist_id, $userId]);
    $checklist = $stmt->fetch();
    if (!$checklist) {
        die('Checklist não encontrado ou já finalizado. <a href="checklist.php">Voltar</a>');
    }

    $km_final        = val('km_final') !== '' ? (int) val('km_final') : null;
    $horario_chegada = val('horario_chegada') ?: null;

    if ($km_final === null || !$horario_chegada) {
        die('Preencha o KM final e o horário de chegada. <a href="checklist.php">Voltar</a>');
    }

    $quantidade_pallets  = (int) val('quantidade_pallets', 0);
    $quantidade_nfs      = (int) val('quantidade_nfs', 0);
    $canhotos_retornados = (int) val('canhotos_retornados', 0);
    $ocorrencia_cliente   = val('ocorrencia_cliente', 'Não');
    $ocorrencia_descricao = trim(val('ocorrencia_descricao'));

    $obs_veiculo = trim(val('obs_veiculo'));
    $obs_gerais  = trim(val('obs_gerais'));
    $observacoes = trim($obs_veiculo . ($obs_gerais !== '' ? "\n\n[Pallets/NF] " . $obs_gerais : ''));

    // Itens da chegada (novos)
    $itens_chegada = achatarConf(val('conf', []));

    // Itens da saída (já salvos) — para calcular o resumo geral considerando as duas etapas
    $stmtSaida = $pdo->prepare("SELECT secao, item, etapa, classificacao FROM checklist_itens WHERE checklist_id = ?");
    $stmtSaida->execute([$checklist_id]);
    $itens_saida = array_map(fn($r) => [$r['secao'], $r['item'], $r['etapa'], $r['classificacao']], $stmtSaida->fetchAll());

    $todos_itens = array_merge($itens_saida, $itens_chegada);

    $total = count($todos_itens);
    $ok = $atencao = $nao_conforme = 0;
    foreach ($todos_itens as $it) {
        if ($it[3] === 'OK') $ok++;
        elseif ($it[3] === 'Atenção') $atencao++;
        elseif ($it[3] === 'Não Conforme') $nao_conforme++;
    }
    $percentual = $total > 0 ? round(($ok / $total) * 100, 2) : 0;

    // ---------- Status geral ponderado por prioridade (critérios DETRAN) ----------
    $prioridades = require 'prioridade_itens.php';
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
        km_final = ?, horario_chegada = ?,
        total_itens = ?, total_ok = ?, total_atencao = ?, total_nao_conforme = ?, percentual_conformidade = ?, status_geral = ?,
        quantidade_pallets = ?, quantidade_nfs = ?, canhotos_retornados = ?,
        ocorrencia_cliente = ?, ocorrencia_descricao = ?, observacoes = ?,
        status_preenchimento = ?
        WHERE id = ?');

    $stmt->execute([
        $km_final, $horario_chegada,
        $total, $ok, $atencao, $nao_conforme, $percentual, $status_geral,
        $quantidade_pallets, $quantidade_nfs, $canhotos_retornados,
        $ocorrencia_cliente, $ocorrencia_descricao, $observacoes,
        'finalizado',
        $checklist_id,
    ]);

    $stmtItem = $pdo->prepare('INSERT INTO checklist_itens (checklist_id, secao, item, etapa, classificacao) VALUES (?,?,?,?,?)');
    foreach ($itens_chegada as $it) {
        $stmtItem->execute([$checklist_id, $it[0], $it[1], $it[2], $it[3]]);
    }

    $nfs = val('nf', []);
    if (is_array($nfs)) {
        $stmtNf = $pdo->prepare('INSERT INTO notas_fiscais (checklist_id, numero_nf, conferido) VALUES (?,?,?)');
        foreach ($nfs as $nf) {
            $numero = trim($nf['numero'] ?? '');
            if ($numero !== '') {
                $stmtNf->execute([$checklist_id, $numero, $nf['conferido'] ?? null]);
            }
        }
    }

    registrarLog($pdo, 'checklist', $userId, $userNome, 'Finalizou checklist (chegada)', 'ID ' . $checklist_id . ' · Placa ' . $checklist['placa_texto']);

    header('Location: checklist.php?sucesso=1');
    exit;
}

// Modo inválido
header('Location: checklist.php');
exit;
