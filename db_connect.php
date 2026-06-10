<?php
/**
 * db_connect.php - Shared Database Connection Configuration (SQL Server)
 */

$serverName = "tcp:databasetubeskel1.database.windows.net,1433";
$database = "free-sql-db-3898895";
$user = "CloudSA9f6ea78c";
$pass = ""; // Masukkan password Azure SQL Anda

$dsn = "sqlsrv:server = $serverName; Database = $database";
$db_connection_error = null;
$pdo = null;

try {
    $pdo = new PDO($dsn, $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    $db_connection_error = $e->getMessage();
    
    // If called from the API backend, return a structured JSON response
    if (defined('IS_API') && IS_API) {
        http_response_code(500);
        header("Content-Type: application/json; charset=UTF-8");
        echo json_encode([
            "error" => "Gagal terhubung ke Azure SQL Server. Silakan periksa password dan status server Azure Anda.",
            "details" => $db_connection_error
        ]);
        exit;
    }
}
