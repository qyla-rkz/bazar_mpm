<?php
// api/logout.php
session_start();
session_unset();
session_destroy();

if (isset($_GET['redirect'])) {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/config.php';
jsonResponse('success', 'Berjaya log keluar', ['redirect' => '../login.php']);
