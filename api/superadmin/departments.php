<?php
// api/superadmin/departments.php
// API Pengurusan Jabatan untuk Super Admin
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../departments_helper.php';

// Kawalan keselamatan: Super Admin sahaja dibenarkan
$userRole = strtolower($_SESSION['role'] ?? '');
if (!isset($_SESSION['user_id']) || ($userRole !== 'super admin' && $userRole !== 'superadmin')) {
    jsonResponse('error', 'Akses ditolak. Anda bukan Super Admin.');
}

// Pastikan jadual dan rekod asas wujud
ensureDepartmentsTable($pdo);

$method = $_SERVER['REQUEST_METHOD'];

// ─────────────────────────────────────────────────────────────
// 1. GET: Ambil senarai jabatan beserta bilangan pengguna & statistik
// ─────────────────────────────────────────────────────────────
if ($method === 'GET') {
    $statusFilter = $_GET['status'] ?? 'all';
    $search = trim($_GET['search'] ?? '');

    try {
        $sql = "SELECT 
                    d.id, 
                    d.name, 
                    d.code, 
                    d.status, 
                    d.description, 
                    d.created_at, 
                    d.updated_at,
                    COUNT(u.id) AS total_users,
                    SUM(CASE WHEN u.status = 'active' THEN 1 ELSE 0 END) AS active_users
                FROM departments d
                LEFT JOIN users u ON u.department = d.name";

        $where = [];
        $params = [];

        if ($statusFilter !== 'all') {
            $where[] = "d.status = ?";
            $params[] = $statusFilter;
        }

        if ($search !== '') {
            $where[] = "(d.name LIKE ? OR d.code LIKE ? OR d.description LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        if (!empty($where)) {
            $sql .= " WHERE " . implode(' AND ', $where);
        }

        $sql .= " GROUP BY d.id ORDER BY d.name ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Statistik keseluruhan
        $totalDepts = (int)$pdo->query("SELECT COUNT(*) FROM departments")->fetchColumn();
        $activeDepts = (int)$pdo->query("SELECT COUNT(*) FROM departments WHERE status = 'active'")->fetchColumn();
        $inactiveDepts = (int)$pdo->query("SELECT COUNT(*) FROM departments WHERE status = 'inactive'")->fetchColumn();
        $totalUsersWithDept = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE department IN (SELECT name FROM departments)")->fetchColumn();

        jsonResponse('success', 'Senarai jabatan berjaya diambil', [
            'departments' => $departments,
            'stats' => [
                'total_departments'    => $totalDepts,
                'active_departments'   => $activeDepts,
                'inactive_departments' => 0,
                'total_users'          => $totalUsersWithDept
            ]
        ]);
    } catch (PDOException $e) {
        jsonResponse('error', 'Ralat pangkalan data: ' . $e->getMessage());
    }
}

// ─────────────────────────────────────────────────────────────
// 2. POST: Tambah, Kemas Kini (Tukar Nama), Pindah, atau Padam
// ─────────────────────────────────────────────────────────────
elseif ($method === 'POST') {
    $action = $_POST['action'] ?? '';

    if (empty($action)) {
        jsonResponse('error', 'Tindakan (action) diperlukan.');
    }

    try {
        // A. TAMBAH JABATAN BARU
        if ($action === 'create') {
            $name        = trim($_POST['name'] ?? '');
            $code        = trim($_POST['code'] ?? '') ?: null;
            $status      = in_array($_POST['status'] ?? 'active', ['active', 'inactive']) ? $_POST['status'] : 'active';
            $description = trim($_POST['description'] ?? '') ?: null;

            if (empty($name)) {
                jsonResponse('error', 'Sila masukkan nama jabatan.');
            }

            // Semak nama unik
            $stmt = $pdo->prepare("SELECT id FROM departments WHERE LOWER(name) = LOWER(?) LIMIT 1");
            $stmt->execute([$name]);
            if ($stmt->fetch()) {
                jsonResponse('error', "Jabatan dengan nama '$name' sudah wujud dalam sistem.");
            }

            $stmt = $pdo->prepare("INSERT INTO departments (name, code, status, description) VALUES (?, ?, ?, ?)");
            $stmt->execute([$name, $code, $status, $description]);
            $newId = $pdo->lastInsertId();

            logAudit($pdo, $_SESSION['user_id'], 'Tambah Jabatan', "Jabatan baru '$name'" . ($code ? " ($code)" : "") . " telah ditambah oleh Super Admin.");

            jsonResponse('success', "Jabatan '$name' berjaya didaftarkan.", ['id' => $newId]);
        }

        // B. KEMAS KINI / TUKAR NAMA JABATAN / KEMAS KINI STATUS
        elseif ($action === 'update') {
            $id          = (int)($_POST['id'] ?? 0);
            $name        = trim($_POST['name'] ?? '');
            $code        = trim($_POST['code'] ?? '') ?: null;
            $status      = in_array($_POST['status'] ?? 'active', ['active', 'inactive']) ? $_POST['status'] : 'active';
            $description = trim($_POST['description'] ?? '') ?: null;
            $updateUsers = isset($_POST['update_users']) ? (int)$_POST['update_users'] : 1;

            if ($id <= 0 || empty($name)) {
                jsonResponse('error', 'ID dan nama jabatan yang sah diperlukan.');
            }

            // Ambil data asal jabatan
            $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
            $stmt->execute([$id]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$existing) {
                jsonResponse('error', 'Jabatan tidak dijumpai.');
            }

            $oldName = $existing['name'];

            // Semak jika nama baru bertindih dengan jabatan lain
            if (strcasecmp($oldName, $name) !== 0) {
                $check = $pdo->prepare("SELECT id FROM departments WHERE LOWER(name) = LOWER(?) AND id != ? LIMIT 1");
                $check->execute([$name, $id]);
                if ($check->fetch()) {
                    jsonResponse('error', "Nama jabatan '$name' sudah digunakan oleh jabatan lain.");
                }
            }

            $pdo->beginTransaction();

            $affectedUsers = 0;
            // Jika nama jabatan bertukar dan opsyen update_users aktif, kemas kini rekod berkaitan
            if ($oldName !== $name && $updateUsers) {
                // Kemas kini jadual users
                $stmtUsers = $pdo->prepare("UPDATE users SET department = ? WHERE department = ?");
                $stmtUsers->execute([$name, $oldName]);
                $affectedUsers = $stmtUsers->rowCount();

                // Kemas kini staff_assets jika wujud
                try {
                    $stmtAssets = $pdo->prepare("UPDATE staff_assets SET jabatan_unit = ? WHERE jabatan_unit = ?");
                    $stmtAssets->execute([$name, $oldName]);
                } catch (Exception $e) {}

                // Kemas kini department_inventory jika wujud
                try {
                    $stmtInv = $pdo->prepare("UPDATE department_inventory SET department_name = ? WHERE department_name = ?");
                    $stmtInv->execute([$name, $oldName]);
                } catch (Exception $e) {}
            }

            // Kemas kini rekod departments
            $updateStmt = $pdo->prepare("UPDATE departments SET name = ?, code = ?, status = ?, description = ? WHERE id = ?");
            $updateStmt->execute([$name, $code, $status, $description, $id]);

            $pdo->commit();

            $logDesc = "Jabatan ID $id dikemaskini. ";
            if ($oldName !== $name) {
                $logDesc .= "Nama ditukar daripada '$oldName' kepada '$name' (Kakitangan dikemas kini: $affectedUsers orang). ";
            }
            if ($existing['status'] !== $status) {
                $logDesc .= "Status ditukar kepada " . ($status === 'inactive' ? 'Nyahaktif' : 'Aktif') . ". ";
            }
            logAudit($pdo, $_SESSION['user_id'], 'Kemas Kini Jabatan', trim($logDesc));

            jsonResponse('success', "Maklumat jabatan berjaya dikemas kini." . ($affectedUsers > 0 ? " $affectedUsers orang kakitangan telah dipindahkan ke nama jabatan baru." : ""));
        }

        // C. TUKAR STATUS JABATAN (TOGGLE STATUS)
        elseif ($action === 'toggle_status' || $action === 'disband') {
            $id          = (int)($_POST['id'] ?? 0);
            $newStatus   = $_POST['status'] ?? 'active';
            $reassignTo  = trim($_POST['reassign_to'] ?? '');

            if (!in_array($newStatus, ['active', 'inactive'])) {
                jsonResponse('error', 'Status tidak sah.');
            }

            $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
            $stmt->execute([$id]);
            $dept = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$dept) {
                jsonResponse('error', 'Jabatan tidak dijumpai.');
            }

            $pdo->beginTransaction();

            $reassignedCount = 0;
            if (!empty($reassignTo) && $newStatus === 'inactive') {
                $stmtMove = $pdo->prepare("UPDATE users SET department = ? WHERE department = ?");
                $stmtMove->execute([$reassignTo, $dept['name']]);
                $reassignedCount = $stmtMove->rowCount();
            }

            $stmtUpdate = $pdo->prepare("UPDATE departments SET status = ? WHERE id = ?");
            $stmtUpdate->execute([$newStatus, $id]);

            $pdo->commit();

            $statusText = ($newStatus === 'inactive') ? 'dinyahaktifkan' : 'diaktifkan';
            $logMsg = "Jabatan '{$dept['name']}' telah $statusText.";
            if ($reassignedCount > 0) {
                $logMsg .= " $reassignedCount kakitangan dipindahkan ke '$reassignTo'.";
            }
            logAudit($pdo, $_SESSION['user_id'], ($newStatus === 'inactive' ? 'Nyahaktif Jabatan' : 'Aktifkan Jabatan'), $logMsg);

            $msg = "Jabatan '{$dept['name']}' telah berjaya $statusText.";
            if ($reassignedCount > 0) {
                $msg .= " Sebanyak $reassignedCount orang kakitangan telah dipindahkan ke '$reassignTo'.";
            }

            jsonResponse('success', $msg);
        }

        // D. PINDAHKAN KAKITANGAN ANTARA JABATAN (REASSIGN USERS)
        elseif ($action === 'reassign_users') {
            $sourceDept = trim($_POST['source_dept'] ?? '');
            $targetDept = trim($_POST['target_dept'] ?? '');

            if (empty($sourceDept) || empty($targetDept)) {
                jsonResponse('error', 'Sila pilih jabatan asal dan jabatan sasaran.');
            }
            if ($sourceDept === $targetDept) {
                jsonResponse('error', 'Jabatan asal dan jabatan sasaran tidak boleh sama.');
            }

            $stmtMove = $pdo->prepare("UPDATE users SET department = ? WHERE department = ?");
            $stmtMove->execute([$targetDept, $sourceDept]);
            $count = $stmtMove->rowCount();

            logAudit($pdo, $_SESSION['user_id'], 'Pindah Kakitangan', "Memindahkan $count kakitangan dari '$sourceDept' ke '$targetDept'.");

            jsonResponse('success', "Berjaya memindahkan $count orang kakitangan ke '$targetDept'.");
        }

        // E. PADAM JABATAN
        elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $force = isset($_POST['force']) && $_POST['force'] == '1';

            $stmt = $pdo->prepare("SELECT * FROM departments WHERE id = ?");
            $stmt->execute([$id]);
            $dept = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$dept) {
                jsonResponse('error', 'Jabatan tidak dijumpai.');
            }

            // Semak bilangan pengguna berdaftar di bawah jabatan ini
            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM users WHERE department = ?");
            $stmtCount->execute([$dept['name']]);
            $userCount = (int)$stmtCount->fetchColumn();

            if ($userCount > 0 && !$force) {
                jsonResponse('error', "Jabatan '{$dept['name']}' tidak boleh dipadam kerana masih mempunyai $userCount orang kakitangan berdaftar. Sila gunakan fungsi 'Pindah Kakitangan' ke jabatan lain terlebih dahulu sebelum memadam jabatan ini.", [
                    'user_count' => $userCount
                ]);
            }

            $pdo->beginTransaction();
            if ($userCount > 0 && $force) {
                // Set kakitangan ke '-' jika dipadam paksa
                $pdo->prepare("UPDATE users SET department = '-' WHERE department = ?")->execute([$dept['name']]);
            }
            $pdo->prepare("DELETE FROM departments WHERE id = ?")->execute([$id]);
            $pdo->commit();

            logAudit($pdo, $_SESSION['user_id'], 'Padam Jabatan', "Jabatan '{$dept['name']}' telah dipadam dari sistem.");

            jsonResponse('success', "Jabatan '{$dept['name']}' telah berjaya dipadam.");
        }

        else {
            jsonResponse('error', "Tindakan '$action' tidak dikenali.");
        }

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse('error', 'Ralat pangkalan data: ' . $e->getMessage());
    }
}
?>
