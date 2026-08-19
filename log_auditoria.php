<?php
// ============================================================
// Função auxiliar para registrar ações no log de auditoria.
// Chamada em pontos importantes do sistema: login, logout,
// criação/edição de checklist, alterações em revisões, etc.
// ============================================================

function registrarLog(PDO $pdo, string $tipoUsuario, ?int $usuarioId, ?string $usuarioNome, string $acao, string $detalhe = ''): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = $pdo->prepare('INSERT INTO log_auditoria (tipo_usuario, usuario_id, usuario_nome, acao, detalhe, ip) VALUES (?,?,?,?,?,?)');
    $stmt->execute([$tipoUsuario, $usuarioId, $usuarioNome, $acao, $detalhe, $ip]);
}
