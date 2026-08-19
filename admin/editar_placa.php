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
$novaPlaca = strtoupper(trim($_POST['nova_placa'] ?? ''));

if (!$veiculoId || $novaPlaca === '') {
    echo json_encode(['sucesso' => false, 'erro' => 'Dados inválidos.']);
    exit;
}

// Validação simples de formato de placa (Mercosul ou antiga): 7 caracteres alfanuméricos
if (!preg_match('/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', $novaPlaca)) {
    echo json_encode(['sucesso' => false, 'erro' => 'Formato de placa inválido. Use o padrão ABC1234 ou ABC1D23.']);
    exit;
}

try {
    $stmt = $pdo->prepare('SELECT placa FROM veiculos WHERE id = ?');
    $stmt->execute([$veiculoId]);
    $placaAntiga = $stmt->fetchColumn();
    if ($placaAntiga === false) {
        echo json_encode(['sucesso' => false, 'erro' => 'Veículo não encontrado.']);
        exit;
    }

    if ($placaAntiga === $novaPlaca) {
        echo json_encode(['sucesso' => true]);
        exit;
    }

    // Impede duplicidade: já existe outro veículo com essa placa nova?
    $stmt = $pdo->prepare('SELECT id FROM veiculos WHERE placa = ? AND id <> ?');
    $stmt->execute([$novaPlaca, $veiculoId]);
    if ($stmt->fetchColumn()) {
        echo json_encode(['sucesso' => false, 'erro' => 'Já existe outro veículo cadastrado com essa placa.']);
        exit;
    }

    $pdo->beginTransaction();

    $pdo->prepare('UPDATE veiculos SET placa = ? WHERE id = ?')->execute([$novaPlaca, $veiculoId]);
    $pdo->prepare('UPDATE checklists SET placa_texto = ? WHERE veiculo_id = ?')->execute([$novaPlaca, $veiculoId]);

    registrarLog(
        $pdo,
        'admin',
        $_SESSION['admin_id'],
        $_SESSION['admin_nome'] ?? null,
        'Corrigiu placa do veículo',
        'Placa alterada de ' . $placaAntiga . ' para ' . $novaPlaca . ' (veículo #' . $veiculoId . ')'
    );

    $pdo->commit();
    echo json_encode(['sucesso' => true]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo json_encode(['sucesso' => false, 'erro' => 'Erro ao salvar: ' . $e->getMessage()]);
}
