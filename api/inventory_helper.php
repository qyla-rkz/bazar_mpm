<?php
// api/inventory_helper.php
// Helper untuk mengira dan mengemas kini kuantiti kategori inventori jabatan
// secara automatik berasaskan rekod aset staf (staff_assets).

function syncDepartmentInventory($pdo, $filterDept = null) {
    try {
        // Ambil kiraan aset staf yang aktif mengikut jabatan dan kategori
        $sql = "SELECT 
                    TRIM(COALESCE(NULLIF(sa.jabatan_unit, ''), u.department, 'Lain-lain')) AS dept_name,
                    TRIM(COALESCE(NULLIF(sa.asset_type, ''), 'Desktop PC')) AS category_name,
                    COUNT(*) AS total_count
                FROM staff_assets sa
                LEFT JOIN users u ON sa.user_id = u.id
                WHERE (sa.status IS NULL OR sa.status = '' OR LOWER(sa.status) NOT IN ('dilupuskan', 'lupus', 'disposed', 'hapus'))
                GROUP BY dept_name, category_name";
        
        $stmt = $pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Susun mengikut jabatan => [category => count]
        $deptCategoryMap = [];
        foreach ($rows as $r) {
            $dept = trim($r['dept_name'] ?? '');
            if (empty($dept) || $dept === '-' || $dept === 'Lain-lain') continue;
            $cat = trim($r['category_name'] ?? 'Desktop PC');
            if (empty($cat)) $cat = 'Desktop PC';
            
            // Standardkan nama kategori untuk paparan kemas
            if (stripos($cat, 'laptop') !== false || stripos($cat, 'riba') !== false) {
                $standardCat = 'Laptop';
            } elseif (stripos($cat, 'printer') !== false || stripos($cat, 'cetak') !== false) {
                $standardCat = 'Printer';
            } elseif (stripos($cat, 'scanner') !== false || stripos($cat, 'imbas') !== false) {
                $standardCat = 'Scanner';
            } elseif (stripos($cat, 'monitor') !== false) {
                $standardCat = 'Monitor';
            } elseif (stripos($cat, 'desktop') !== false || stripos($cat, 'pc') !== false) {
                $standardCat = 'Desktop PC';
            } else {
                $standardCat = $cat;
            }

            $cnt = (int)$r['total_count'];
            if (!isset($deptCategoryMap[$dept])) {
                $deptCategoryMap[$dept] = [];
            }
            $deptCategoryMap[$dept][$standardCat] = ($deptCategoryMap[$dept][$standardCat] ?? 0) + $cnt;
        }

        // Ambil senarai rekod sedia ada dalam department_inventory
        $invStmt = $pdo->query("SELECT id, department_name, assets_data FROM department_inventory");
        $existingInvs = $invStmt->fetchAll(PDO::FETCH_ASSOC);

        $existingDepts = [];
        foreach ($existingInvs as $inv) {
            $key = strtolower(trim($inv['department_name']));
            $existingDepts[$key] = $inv;
        }

        // Kemas kini atau masukkan rekod bagi setiap jabatan yang mempunyai aset staf
        foreach ($deptCategoryMap as $dept => $categories) {
            if ($filterDept !== null && strtolower(trim($filterDept)) !== strtolower(trim($dept))) {
                continue;
            }

            $pcCount      = (int)($categories['Desktop PC'] ?? 0);
            $laptopCount  = (int)($categories['Laptop'] ?? 0);
            $printerCount = (int)($categories['Printer'] ?? 0);
            $monitorCount = (int)($categories['Monitor'] ?? 0);
            $wifiCount    = (int)($categories['WiFi'] ?? 0);

            $jsonAssets = json_encode($categories, JSON_UNESCAPED_UNICODE);
            $deptKey = strtolower(trim($dept));

            if (isset($existingDepts[$deptKey])) {
                // UPDATE rekod jabatan sedia ada
                $upStmt = $pdo->prepare("UPDATE department_inventory 
                                         SET assets_data = ?, 
                                             pc_count = ?, 
                                             laptop_count = ?, 
                                             printer_count = ?, 
                                             monitor_count = ?, 
                                             wifi_count = ?, 
                                             updated_at = NOW() 
                                         WHERE id = ?");
                $upStmt->execute([
                    $jsonAssets,
                    $pcCount,
                    $laptopCount,
                    $printerCount,
                    $monitorCount,
                    $wifiCount,
                    $existingDepts[$deptKey]['id']
                ]);
            } else {
                // INSERT jabatan baharu ke department_inventory secara automatik
                $inStmt = $pdo->prepare("INSERT INTO department_inventory 
                                         (department_name, assets_data, pc_count, laptop_count, printer_count, monitor_count, wifi_count, updated_at) 
                                         VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                $inStmt->execute([
                    $dept,
                    $jsonAssets,
                    $pcCount,
                    $laptopCount,
                    $printerCount,
                    $monitorCount,
                    $wifiCount
                ]);
            }
        }

        // Kemaskini jabatan dalam department_inventory yang kini mempunyai 0 aset aktif
        foreach ($existingDepts as $deptKey => $inv) {
            $hasActive = false;
            foreach ($deptCategoryMap as $dept => $categories) {
                if (strtolower(trim($dept)) === $deptKey) {
                    $hasActive = true;
                    break;
                }
            }
            if (!$hasActive) {
                if ($filterDept !== null && strtolower(trim($filterDept)) !== $deptKey) {
                    continue;
                }
                $zeroStmt = $pdo->prepare("UPDATE department_inventory 
                                           SET assets_data = '{}', 
                                               pc_count = 0, 
                                               laptop_count = 0, 
                                               printer_count = 0, 
                                               monitor_count = 0, 
                                               wifi_count = 0, 
                                               updated_at = NOW() 
                                           WHERE id = ?");
                $zeroStmt->execute([$inv['id']]);
            }
        }

        return true;
    } catch (Exception $e) {
        error_log("syncDepartmentInventory error: " . $e->getMessage());
        return false;
    }
}
