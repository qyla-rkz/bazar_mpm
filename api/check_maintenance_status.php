<?php
// api/check_maintenance_status.php
header('Content-Type: application/json');
require_once __DIR__ . '/config.php';

try {
    $stmt = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode' LIMIT 1");
    $mode = $stmt ? $stmt->fetchColumn() : '0';
    echo json_encode(['maintenance_mode' => $mode === '1']);
} catch (Exception $e) {
    echo json_encode(['maintenance_mode' => false]);
}
