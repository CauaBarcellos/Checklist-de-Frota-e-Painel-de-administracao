<?php
session_start();
require '../config.php';
require '../log_auditoria.php';
header('Content-Type: application/json');

if (!isset($_SESSION['admin_id'])) {
    echo json_encode(['sucesso' => false, 'erro' => 'Sessão expirada. Faça login novamente.']);
    exit;
}

$veiculoId = (int) ($_POST['veiculo_id'] ?? 0);
if (!$veiculoId) {
    echo json_encode(['sucesso' => false, 'erro' => 'Veículo inválido.']);
    exit;
}

try {
    $stmt = $pdo->prepare('SELECT placa FROM veiculos WHERE id = ?');
    $stmt->execute([$veiculoId]);
    $placa = $stmt->fetchColumn();
    if ($placa === false) {
        echo json_encode(['sucesso' => false, 'erro' => 'Veículo não encontrado.']);
        exit;
    }

    $pdo->beginTransaction();

    // Apaga na ordem certa: tabelas que dependem dos checklists desse veículo primeiro
    $stmt = $pdo->prepare('SELECT id FROM checklists WHERE veiculo_id = ?');
    $stmt->execute([$veiculoId]);
    $checklistIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if ($checklistIds) {
        $placeholders = implode(',', array_fill(0, count($checklistIds), '?'));
        $pdo->prepare("DELETE FROM notas_fiscais WHERE checklist_id IN ($placeholders)")->execute($checklistIds);
        $pdo->prepare("DELETE FROM checklist_itens WHERE checklist_id IN ($placeholders)")->execute($checklistIds);
    }

    $pdo->prepare('DELETE FROM checklists WHERE veiculo_id = ?')->execute([$veiculoId]);
    $pdo->prepare('DELETE FROM documentos_veiculo WHERE veiculo_id = ?')->execute([$veiculoId]);
    $pdo->prepare('DELETE FROM revisoes_veiculo WHERE veiculo_id = ?')->execute([$veiculoId]);
    $pdo->prepare('DELETE FROM veiculos WHERE id = ?')->execute([$veiculoId]);

    registrarLog(
        $pdo,
        'admin',
        $_SESSION['admin_id'],
        $_SESSION['admin_nome'] ?? null,
        'Excluiu veículo',
        'Placa ' . $placa . ' (veículo #' . $veiculoId . ') e todo o histórico de checklists relacionado'
    );

    $pdo->commit();
    echo json_encode(['sucesso' => true]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['sucesso' => false, 'erro' => 'Erro ao excluir: ' . $e->getMessage()]);
}
