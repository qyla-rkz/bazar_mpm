<?php
// api/admin_get_dept_inventory.php
session_start();
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../inventory_helper.php';

$userRole = strtolower($_SESSION['role'] ?? '');
if (!isset($_SESSION['user_id']) || !in_array($userRole, ['admin', 'super admin', 'superadmin'])) {
    jsonResponse('error', 'Akses ditolak. Sila log masuk semula.');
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
    } catch (PDOException $e) {
        // Fallback to session department
    }
}

try {
    // Segerak kiraan inventori secara automatik daripada staff_assets mengikut kategori
    syncDepartmentInventory($pdo, $isAdmin ? $adminDept : null);

    if ($isAdmin) {
        if (!empty($adminDept)) {
            // Cuba padanan tepat dahulu
            $stmt = $pdo->prepare("SELECT * FROM department_inventory WHERE TRIM(LOWER(department_name)) = TRIM(LOWER(?)) ORDER BY department_name ASC");
            $stmt->execute([$adminDept]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Jika tiada padanan tepat, cuba padanan fleksibel
            if (empty($data)) {
                $stmt = $pdo->prepare("SELECT * FROM department_inventory WHERE TRIM(LOWER(department_name)) LIKE TRIM(LOWER(?)) ORDER BY department_name ASC");
                $stmt->execute(['%' . $adminDept . '%']);
                $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            }
        } else {
            $stmt = $pdo->query("SELECT * FROM department_inventory ORDER BY department_name ASC LIMIT 1");
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        // Jika masih tiada dalam department_inventory tetapi ada dalam staff_assets, bina data secara automatik
        if (empty($data) && !empty($adminDept)) {
            $staffCountsStmt = $pdo->prepare("SELECT sa.asset_type, COUNT(*) as cnt 
                                              FROM staff_assets sa 
                                              LEFT JOIN users u ON sa.user_id = u.id 
                                              WHERE (TRIM(LOWER(COALESCE(u.department, ''))) = TRIM(LOWER(?)) 
                                                  OR TRIM(LOWER(COALESCE(sa.jabatan_unit, ''))) = TRIM(LOWER(?)))
                                              GROUP BY sa.asset_type");
            $staffCountsStmt->execute([$adminDept, $adminDept]);
            $scRows = $staffCountsStmt->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($scRows)) {
                $dynamicAssets = [];
                foreach ($scRows as $scr) {
                    $type = trim($scr['asset_type'] ?: 'Desktop PC');
                    $dynamicAssets[$type] = (int)$scr['cnt'];
                }
                $data = [[
                    'id' => 0,
                    'department_name' => $adminDept,
                    'assets_data' => json_encode($dynamicAssets),
                    'updated_at' => date('Y-m-d H:i:s')
                ]];
            }
        }
    } else {
        $stmt = $pdo->query("SELECT * FROM department_inventory ORDER BY department_name ASC");
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Dapatkan kiraan aset lupus mengikut jabatan dan jenis aset
    try {
        $dispStmt = $pdo->query("SELECT LOWER(TRIM(jabatan_unit)) as dept, LOWER(TRIM(asset_type)) as asset_type, COUNT(*) as cnt 
                                 FROM disposed_assets 
                                 WHERE jabatan_unit IS NOT NULL AND jabatan_unit != '' 
                                 GROUP BY LOWER(TRIM(jabatan_unit)), LOWER(TRIM(asset_type))");
        $disposedRows = $dispStmt->fetchAll(PDO::FETCH_ASSOC);

        $staffDispStmt = $pdo->query("SELECT LOWER(TRIM(COALESCE(u.department, sa.jabatan_unit))) as dept, 
                                             LOWER(TRIM(sa.asset_type)) as asset_type, 
                                             COUNT(*) as cnt 
                                      FROM staff_assets sa 
                                      LEFT JOIN users u ON sa.user_id = u.id 
                                      WHERE sa.status = 'Dilupuskan' 
                                        AND sa.id NOT IN (SELECT asset_id FROM disposed_assets WHERE asset_id IS NOT NULL)
                                      GROUP BY LOWER(TRIM(COALESCE(u.department, sa.jabatan_unit))), LOWER(TRIM(sa.asset_type))");
        $staffDispRows = $staffDispStmt->fetchAll(PDO::FETCH_ASSOC);

        $disposedMap = [];
        foreach (array_merge($disposedRows, $staffDispRows) as $row) {
            $d = $row['dept'] ?? '';
            $t = $row['asset_type'] ?? '';
            $c = (int)($row['cnt'] ?? 0);
            if ($d && $t) {
                $disposedMap[$d][$t] = ($disposedMap[$d][$t] ?? 0) + $c;
            }
        }

        foreach ($data as &$deptRow) {
            $deptKey = strtolower(trim($deptRow['department_name'] ?? ''));
            $deptRow['disposed_counts'] = $disposedMap[$deptKey] ?? [];
        }
    } catch (Exception $ex) {
        // Jika berlaku ralat, biarkan disposed_counts kosong
        foreach ($data as &$deptRow) {
            $deptRow['disposed_counts'] = [];
        }
    }

    jsonResponse('success', 'Data fetched', $data);
} catch (PDOException $e) {
    jsonResponse('error', $e->getMessage());
}
?>