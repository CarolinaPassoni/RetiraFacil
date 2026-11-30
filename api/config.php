<?php
// ============================================================================
// CONFIGURAÇÃO DO BANCO DE DADOS (HOSTGATOR / MYSQL) - RETIRAFÁCIL
// ============================================================================
ini_set('display_errors', '0');
error_reporting(E_ALL);

define('DB_HOST', 'localhost');
define('DB_NAME', 'SEU_BANCO_AQUI');
define('DB_USER', 'SEU_USUARIO_MYSQL_AQUI');
define('DB_PASS', 'SUA_SENHA_MYSQL_AQUI');

// Credenciais iniciais do Super Admin (você pode alterar depois no painel)
define('ADMIN_NOME_PADRAO', 'Carolina Passoni');
define('ADMIN_EMAIL_PADRAO', 'passonicarol@gmail.com');
define('ADMIN_SENHA_PADRAO', 'Carol@2026');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function jsonResponse($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getDB() {
    static $pdo = null;
    if ($pdo !== null) return $pdo;
    try {
        $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return $pdo;
    } catch (PDOException $e) {
        jsonResponse(['erro' => 'Erro ao conectar no banco de dados. Confira DB_NAME, DB_USER e DB_PASS em api/config.php.'], 500);
    }
}
