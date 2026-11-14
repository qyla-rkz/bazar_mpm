<?php
// api/admin/admin_get_staff_list.php
session_start();
header('Content-Type: application/json');
require_once '../config.php';

$userRole = strtolower($_SESSION['role'] ?? '');
if (!isset($_SESSION['user_id']) || !in_array($userRole, ['admin', 'super admin', 'superadmin'])) {
    jsonResponse('error', 'Unauthorized');
}

$isAdmin = ($userRole === 'admin');
$adminDept = $_SESSION['department'] ?? '';

if ($isAdmin) {
    try {
        $uStmt = $pdo->prepare("SELECT department FROM users WHERE id = ?");
        $uStmt->execute([$_SESSION['user_id']]);
        $dbDept = $uStmt->fetchColumn();
        if ($dbDept) {
            $adminDept = trim($dbDept);
            $_SESSION['department'] = $adminDept;
        }
    } catch (PDOException $e) {}
}

try {
    if ($isAdmin && !empty($adminDept)) {
        $stmt = $pdo->prepare("SELECT id, name, staff_id, department, jawatan FROM users WHERE (LOWER(status) = 'active' OR status IS NULL) AND TRIM(LOWER(department)) = TRIM(LOWER(?)) ORDER BY name ASC");
        $stmt->execute([$adminDept]);
    } else {
        $stmt = $pdo->query("SELECT id, name, staff_id, department, jawatan FROM users WHERE LOWER(status) = 'active' OR status IS NULL ORDER BY name ASC");
    }
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    jsonResponse('success', 'Staff list fetched', $users);
} catch (PDOException $e) {
    jsonResponse('error', $e->getMessage());
}
?>
