<?php
/**
 * CatatKeu - PHP API Backend Controller (SQL Server / Azure SQL Edition)
 * Connects to Azure SQL Server and serves data for the frontend SPA.
 */

// Enable CORS and define JSON response type
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

define('IS_API', true);
require_once 'db_connect.php';

// REST Request Processing
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$id = $_GET['id'] ?? '';

// Read JSON Input Payload for POST/PUT requests
$input = [];
if (in_array($method, ['POST', 'PUT'])) {
    $rawInput = file_get_contents('php://input');
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $input = $decoded;
    }
}

switch ($action) {
    case 'categories':
        handleCategories($pdo, $method, $id, $input);
        break;

    case 'transactions':
        handleTransactions($pdo, $method, $id, $input);
        break;

    default:
        http_response_code(400);
        echo json_encode(["error" => "Aksi API tidak valid atau tidak didukung."]);
        break;
}

// ==================== ENDPOINT HANDLERS ====================

// 1. Categories Handler
function handleCategories($pdo, $method, $id, $input)
{
    switch ($method) {
        case 'GET':
            try {
                $stmt = $pdo->query("SELECT * FROM categories");
                $categories = $stmt->fetchAll();
                echo json_encode($categories);
            } catch (\PDOException $e) {
                http_response_code(500);
                echo json_encode(["error" => "Gagal mengambil data kategori.", "details" => $e->getMessage()]);
            }
            break;

        case 'POST':
            $catId = $input['id'] ?? '';
            $name = $input['name'] ?? '';
            $icon = $input['icon'] ?? '';
            $color = $input['color'] ?? '';

            if (empty($catId) || empty($name) || empty($icon) || empty($color)) {
                http_response_code(400);
                echo json_encode(["error" => "Kolom ID, Nama, Icon, dan Warna wajib diisi."]);
                return;
            }

            try {
                $stmt = $pdo->prepare("INSERT INTO categories (id, name, icon, color) VALUES (?, ?, ?, ?)");
                $stmt->execute([$catId, $name, $icon, $color]);
                http_response_code(201);
                echo json_encode(["success" => true, "message" => "Kategori berhasil ditambahkan."]);
            } catch (\PDOException $e) {
                // SQL Server Duplicate Key Error code (2627 or 2601)
                if ($e->getCode() == '23000') {
                    http_response_code(400);
                    echo json_encode(["error" => "Kategori dengan nama atau ID tersebut sudah terdaftar."]);
                } else {
                    http_response_code(500);
                    echo json_encode(["error" => "Gagal menyimpan kategori.", "details" => $e->getMessage()]);
                }
            }
            break;

        case 'DELETE':
            if (empty($id)) {
                http_response_code(400);
                echo json_encode(["error" => "ID kategori tidak boleh kosong untuk aksi hapus."]);
                return;
            }

            try {
                // Check if used in transactions
                $checkStmt = $pdo->prepare("SELECT id FROM transactions WHERE category_id = ?");
                $checkStmt->execute([$id]);
                if ($checkStmt->fetch()) {
                    http_response_code(400);
                    echo json_encode(["error" => "Kategori tidak dapat dihapus karena sedang digunakan oleh transaksi lain."]);
                    return;
                }

                $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
                $stmt->execute([$id]);

                if ($stmt->rowCount() === 0) {
                    http_response_code(404);
                    echo json_encode(["error" => "Kategori tidak ditemukan."]);
                } else {
                    echo json_encode(["success" => true, "message" => "Kategori berhasil dihapus."]);
                }
            } catch (\PDOException $e) {
                http_response_code(500);
                echo json_encode(["error" => "Gagal menghapus kategori.", "details" => $e->getMessage()]);
            }
            break;

        default:
            http_response_code(405);
            echo json_encode(["error" => "Metode HTTP tidak didukung untuk kategori."]);
            break;
    }
}

// 2. Transactions Handler
function handleTransactions($pdo, $method, $id, $input)
{
    switch ($method) {
        case 'GET':
            try {
                $stmt = $pdo->query("SELECT * FROM transactions ORDER BY date DESC, id DESC");
                $rows = $stmt->fetchAll();

                $transactions = [];
                foreach ($rows as $row) {
                    $transactions[] = [
                        "id" => $row['id'],
                        "type" => $row['type'],
                        "amount" => (float) $row['amount'],
                        "categoryId" => $row['category_id'],
                        "date" => $row['date'],
                        "note" => $row['note']
                    ];
                }
                echo json_encode($transactions);
            } catch (\PDOException $e) {
                http_response_code(500);
                echo json_encode(["error" => "Gagal mengambil data transaksi.", "details" => $e->getMessage()]);
            }
            break;

        case 'POST':
            $txId = $input['id'] ?? '';
            $type = $input['type'] ?? '';
            $amount = $input['amount'] ?? 0;
            $categoryId = $input['categoryId'] ?? '';
            $date = $input['date'] ?? '';
            $note = $input['note'] ?? null;

            if (empty($txId) || empty($type) || empty($amount) || empty($categoryId) || empty($date)) {
                http_response_code(400);
                echo json_encode(["error" => "Kolom ID, Tipe, Nominal, Kategori, dan Tanggal wajib diisi."]);
                return;
            }

            try {
                $stmt = $pdo->prepare("INSERT INTO transactions (id, type, amount, category_id, date, note) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$txId, $type, $amount, $categoryId, $date, $note]);
                http_response_code(201);
                echo json_encode(["success" => true, "message" => "Transaksi berhasil ditambahkan."]);
            } catch (\PDOException $e) {
                http_response_code(500);
                echo json_encode(["error" => "Gagal menyimpan transaksi.", "details" => $e->getMessage()]);
            }
            break;

        case 'PUT':
            if (empty($id)) {
                http_response_code(400);
                echo json_encode(["error" => "ID transaksi diperlukan untuk memperbarui data."]);
                return;
            }

            $type = $input['type'] ?? '';
            $amount = $input['amount'] ?? 0;
            $categoryId = $input['categoryId'] ?? '';
            $date = $input['date'] ?? '';
            $note = $input['note'] ?? null;

            if (empty($type) || empty($amount) || empty($categoryId) || empty($date)) {
                http_response_code(400);
                echo json_encode(["error" => "Kolom Tipe, Nominal, Kategori, dan Tanggal wajib diisi."]);
                return;
            }

            try {
                $stmt = $pdo->prepare("UPDATE transactions SET type = ?, amount = ?, category_id = ?, date = ?, note = ? WHERE id = ?");
                $stmt->execute([$type, $amount, $categoryId, $date, $note, $id]);

                // Note: RowCount in SQL Server might be 0 if the query ran but no changes were made.
                // We'll perform a quick exist check if rowCount is 0.
                if ($stmt->rowCount() === 0) {
                    $checkStmt = $pdo->prepare("SELECT id FROM transactions WHERE id = ?");
                    $checkStmt->execute([$id]);
                    if (!$checkStmt->fetch()) {
                        http_response_code(404);
                        echo json_encode(["error" => "Transaksi tidak ditemukan."]);
                        return;
                    }
                }
                echo json_encode(["success" => true, "message" => "Transaksi berhasil diperbarui."]);
            } catch (\PDOException $e) {
                http_response_code(500);
                echo json_encode(["error" => "Gagal memperbarui transaksi.", "details" => $e->getMessage()]);
            }
            break;

        case 'DELETE':
            if (empty($id)) {
                http_response_code(400);
                echo json_encode(["error" => "ID transaksi diperlukan untuk menghapus."]);
                return;
            }

            try {
                $stmt = $pdo->prepare("DELETE FROM transactions WHERE id = ?");
                $stmt->execute([$id]);

                if ($stmt->rowCount() === 0) {
                    http_response_code(404);
                    echo json_encode(["error" => "Transaksi tidak ditemukan."]);
                } else {
                    echo json_encode(["success" => true, "message" => "Transaksi berhasil dihapus."]);
                }
            } catch (\PDOException $e) {
                http_response_code(500);
                echo json_encode(["error" => "Gagal menghapus transaksi.", "details" => $e->getMessage()]);
            }
            break;

        default:
            http_response_code(405);
            echo json_encode(["error" => "Metode HTTP tidak didukung untuk transaksi."]);
            break;
    }
}
