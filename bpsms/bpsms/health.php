<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/initialize.php';
require_once __DIR__ . '/classes/DBConnection.php';

$db = new DBConnection();
$conn = $db->conn;

$configured = $conn->isConfigured();
$d1Ok = false;
$tables = 0;
$error = '';

if ($configured) {
    $res = $conn->query("SELECT COUNT(*) AS cnt FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE '_cf_%'");
    if ($res) {
        $row = $res->fetch_assoc();
        $d1Ok = true;
        $tables = isset($row['cnt']) ? (int)$row['cnt'] : 0;
    } else {
        $error = $conn->error;
    }
} else {
    $error = 'Cloudflare D1 environment variables not configured';
}

http_response_code($d1Ok ? 200 : 503);
echo json_encode(array(
    'status' => $d1Ok ? 'ok' : 'error',
    'database' => 'cloudflare-d1',
    'configured' => $configured,
    'connected' => $d1Ok,
    'tables' => $tables,
    'error' => $error,
));
