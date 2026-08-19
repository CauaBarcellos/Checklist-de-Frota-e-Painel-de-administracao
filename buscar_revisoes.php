<?php
session_start();
require 'config.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

// Só permite acesso a quem já está logado no checklist ou no admin
if (!isset($_SESSION['checklist_user_id']) && !isset($_SESSION['admin_id'])) {
    http_response_code(403);
    echo json_encode(['erro' => 'Acesso negado']);
    exit;
}

$placa = strtoupper(trim($_GET['placa'] ?? ''));

if ($placa === '') {
    echo json_encode(['ultima' => null, 'historico' => []]);
    exit;
}

$stmt = $pdo->prepare('SELECT id FROM veiculos WHERE placa = ?');
$stmt->execute([$placa]);
$veiculo_id = $stmt->fetchColumn();

if (!$veiculo_id) {
    // Mesmo sem veículo cadastrado, ainda tenta achar o último KM em checklists antigos
    $stmtKm = $pdo->prepare('SELECT km_final FROM checklists
                              WHERE placa_texto = ? AND km_final IS NOT NULL
                              ORDER BY criado_em DESC LIMIT 1');
    $stmtKm->execute([$placa]);
    $ultimoKmValor = $stmtKm->fetchColumn();

    echo json_encode([
        'ultima'    => null,
        'historico' => [],
        'ultimo_km' => $ultimoKmValor !== false ? (int) $ultimoKmValor : null,
    ]);
    exit;
}

$stmt = $pdo->prepare('SELECT data_revisao, proxima_revisao_recomendada, km_revisao, tipo_servico, observacoes
                        FROM revisoes_veiculo
                        WHERE veiculo_id = ?
                        ORDER BY data_revisao DESC, id DESC');
$stmt->execute([$veiculo_id]);
$historico = $stmt->fetchAll();

// Busca o último KM registrado em algum checklist anterior dessa placa
$stmtKm = $pdo->prepare('SELECT km_final FROM checklists
                          WHERE placa_texto = ? AND km_final IS NOT NULL
                          ORDER BY criado_em DESC LIMIT 1');
$stmtKm->execute([$placa]);
$ultimoKmValor = $stmtKm->fetchColumn();

// Checklists já registrados NA DATA INFORMADA para essa placa (aviso pra evitar duplicar cadastro)
// Se nenhuma data for passada, usa hoje como padrão.
$dataConsulta = trim($_GET['data'] ?? '');
if ($dataConsulta === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataConsulta)) {
    $dataConsulta = date('Y-m-d');
}
$stmtHoje = $pdo->prepare("SELECT horario_saida, motorista_texto, status_preenchimento, data_checklist
                            FROM checklists
                            WHERE placa_texto = ? AND data_checklist = ?
                            ORDER BY criado_em DESC");
$stmtHoje->execute([$placa, $dataConsulta]);
$checklistsHoje = $stmtHoje->fetchAll();

echo json_encode([
    'ultima'    => $historico[0] ?? null,
    'historico' => $historico,
    'ultimo_km' => $ultimoKmValor !== false ? (int) $ultimoKmValor : null,
    'checklists_hoje' => $checklistsHoje,
]);
