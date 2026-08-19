<?php
// ============================================================
// Configuração de conexão com o banco de dados
// ============================================================
// Copie este arquivo para "config.php" e preencha com os dados
// reais do seu ambiente. O arquivo config.php NÃO deve ser
// commitado no controle de versão (já está no .gitignore).
// ============================================================

$DB_HOST = 'localhost';
$DB_NAME = 'nome_do_banco_aqui';
$DB_USER = 'usuario_do_banco_aqui';
$DB_PASS = 'senha_do_banco_aqui';

// ------------------------------------------------------------
// Senha de acesso ao log de auditoria (área separada, fora do
// painel administrativo). Defina uma senha forte e própria.
// ------------------------------------------------------------
define('SENHA_AUDITORIA', 'defina_uma_senha_forte_aqui');

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // O erro técnico completo fica registrado no log do servidor (não aparece pro visitante)
    error_log('[transporte_checklist] Erro de conexão com o banco: ' . $e->getMessage());
    die('Erro ao conectar ao sistema. Tente novamente em alguns minutos. Se o problema persistir, entre em contato com o administrador.');
}
