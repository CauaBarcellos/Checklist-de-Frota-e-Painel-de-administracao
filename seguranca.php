<?php
// ============================================================
// Proteção contra força bruta: bloqueia um IP depois de várias
// tentativas erradas de senha (usado no login do admin e no
// login do checklist).
// ============================================================

define('MAX_TENTATIVAS', 5);
define('BLOQUEIO_MINUTOS', 10);

function obterIP(): string {
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

// Retorna null se não estiver bloqueado, ou o número de minutos restantes de bloqueio
function verificarBloqueio(PDO $pdo, string $tipo): ?int {
    $ip = obterIP();
    $stmt = $pdo->prepare('SELECT bloqueado_ate FROM tentativas_login WHERE tipo = ? AND ip = ?');
    $stmt->execute([$tipo, $ip]);
    $bloqueado_ate = $stmt->fetchColumn();

    if ($bloqueado_ate && strtotime($bloqueado_ate) > time()) {
        return (int) ceil((strtotime($bloqueado_ate) - time()) / 60);
    }
    return null;
}

// Registra uma tentativa errada; bloqueia o IP se atingir o limite
function registrarFalha(PDO $pdo, string $tipo): void {
    $ip = obterIP();
    $stmt = $pdo->prepare('SELECT id, tentativas FROM tentativas_login WHERE tipo = ? AND ip = ?');
    $stmt->execute([$tipo, $ip]);
    $row = $stmt->fetch();

    if ($row) {
        $tentativas = $row['tentativas'] + 1;
        $bloqueado_ate = $tentativas >= MAX_TENTATIVAS
            ? date('Y-m-d H:i:s', time() + BLOQUEIO_MINUTOS * 60)
            : null;
        $stmt = $pdo->prepare('UPDATE tentativas_login SET tentativas = ?, ultima_tentativa = NOW(), bloqueado_ate = ? WHERE id = ?');
        $stmt->execute([$tentativas, $bloqueado_ate, $row['id']]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO tentativas_login (tipo, ip, tentativas) VALUES (?, ?, 1)');
        $stmt->execute([$tipo, $ip]);
    }
}

// Limpa o histórico de tentativas do IP quando o login dá certo
function limparTentativas(PDO $pdo, string $tipo): void {
    $ip = obterIP();
    $pdo->prepare('DELETE FROM tentativas_login WHERE tipo = ? AND ip = ?')->execute([$tipo, $ip]);
}
