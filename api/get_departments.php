<?php
// api/get_departments.php
// Mendapatkan senarai jabatan (aktif secara lalai untuk pendaftaran & pilihan pengguna)
header('Content-Type: application/json');
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/departments_helper.php';

// Pastikan jadual departments wujud dan disemai data awal
ensureDepartmentsTable($pdo);

$status = $_GET['status'] ?? 'active';

try {
    if ($status === 'all') {
        $stmt = $pdo->query("SELECT id, name, code, status, description FROM departments ORDER BY name ASC");
    } else {
        $stmt = $pdo->prepare("SELECT id, name, code, status, description FROM departments WHERE status = ? ORDER BY name ASC");
        $stmt->execute([$status]);
    }
    
    $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    jsonResponse('success', 'Senarai jabatan berjaya diambil', $departments);
} catch (PDOException $e) {
    jsonResponse('error', 'Ralat pangkalan data: ' . $e->getMessage());
}
?>
