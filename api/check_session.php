<?php
// api/check_session.php
// Validates the PHP server-side session and returns user data
// Used by global.js to sync sessionStorage with real server session
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store, must-revalidate');

if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    $user_role = strtolower($_SESSION['role']);
    $is_super = in_array($user_role, ['super admin', 'superadmin']);

    // Jika bukan Super Admin, semak mod penyelenggaraan
    if (!$is_super) {
        try {
            require_once __DIR__ . '/config.php';
            $st = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'maintenance_mode' LIMIT 1");
            if ($st && $st->fetchColumn() === '1') {
                // Mod penyelenggaraan aktif: tamatkan sesi staf/admin serta-merta
                session_unset();
                session_destroy();
                echo json_encode([
                    'status' => 'maintenance',
                    'message' => 'Sistem sedang dalam mod penyelenggaraan. Akses ditutup untuk Staf dan Admin.'
                ]);
                exit;
            }
        } catch (Exception $e) {
            // Abaikan jika ralat db, benarkan sesi sedia ada teruskan
        }
    }

    echo json_encode([
        'status' => 'success',
        'data' => [
            'id'              => $_SESSION['user_id'],
            'full_name'       => $_SESSION['full_name'] ?? '',
            'role'            => $_SESSION['role'],
            'jawatan'         => $_SESSION['jawatan'] ?? '',
            'department'      => $_SESSION['department'] ?? '',
            'profile_picture' => $_SESSION['profile_picture'] ?? '',
            'username'        => $_SESSION['username'] ?? ''
        ]
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'No active session']);
}
?>
