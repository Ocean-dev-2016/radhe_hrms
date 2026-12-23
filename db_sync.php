<?php

/**
 * Database Migration / Table Sync Script
 * Run this file in your browser or server: e.g., http://localhost/arti/radhe_hrms/db_sync.php
 */
include_once __DIR__ . '/root/config.php';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Database Sync - Radhe HRMS</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f4f6f9;
            padding: 30px;
            margin: 0;
        }

        .container {
            max-width: 800px;
            margin: 0 auto;
            background: #fff;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
        }

        h2 {
            color: #333;
            margin-top: 0;
            border-bottom: 2px solid #eee;
            padding-bottom: 12px;
        }

        .success {
            color: #155724;
            background: #d4edda;
            border: 1px solid #c3e6cb;
            padding: 12px;
            border-radius: 6px;
            margin: 10px 0;
        }

        .info {
            color: #0c5460;
            background: #d1ecf1;
            border: 1px solid #bee5eb;
            padding: 12px;
            border-radius: 6px;
            margin: 10px 0;
        }

        .error {
            color: #721c24;
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            padding: 12px;
            border-radius: 6px;
            margin: 10px 0;
        }

        .btn {
            display: inline-block;
            padding: 10px 20px;
            background: #3b82f6;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            margin-top: 15px;
            font-weight: 600;
        }

        .btn:hover {
            background: #2563eb;
        }
    </style>
</head>

<body>
    <div class="container">
        <h2>Database Synchronization</h2>
        <?php

        $sql = "CREATE TABLE IF NOT EXISTS `tbl_branches` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `name` varchar(255) NOT NULL,
    `status` enum('active','inactive') DEFAULT 'active',
    `sort_order` int(11) DEFAULT 0,
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

        $create_res = $ai_db->aiQuery($sql);

        // Update user_type enum in tbl_users to include 'branch' if not already present
        $alter_user_type = $ai_db->aiQuery("ALTER TABLE `tbl_users` MODIFY COLUMN `user_type` ENUM('admin','employee','consumer','companies','branch') NOT NULL DEFAULT 'employee'");
        if ($alter_user_type !== false) {
            echo "<div class='success'><strong>Success:</strong> <code>user_type</code> ENUM in <code>tbl_users</code> updated with 'branch'!</div>";
        } else {
            echo "<div class='error'><strong>Notice:</strong> Could not alter <code>user_type</code> ENUM: " . mysqli_error($ai_conn) . "</div>";
        }

        /**
         * Add a column to a table if it does not already exist.
         */
        function syncColumnIfMissing($ai_db, $ai_conn, $table, $column, $definition)
        {
            $table_safe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
            $col_safe = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
            $check = $ai_db->aiGetQueryObj("SHOW COLUMNS FROM `{$table_safe}` LIKE '{$col_safe}'");
            if (empty($check)) {
                $res = $ai_db->aiQuery("ALTER TABLE `{$table_safe}` ADD COLUMN `{$col_safe}` {$definition}");
                if ($res !== false) {
                    echo "<div class='info'><strong>Updated:</strong> Added <code>{$col_safe}</code> column to <code>{$table_safe}</code> table.</div>";
                } else {
                    echo "<div class='error'><strong>Error:</strong> Failed adding <code>{$col_safe}</code> to <code>{$table_safe}</code>: " . mysqli_error($ai_conn) . "</div>";
                }
            }
        }

        $column_migrations = [
            // tbl_bulk_email_logs
            ['tbl_bulk_email_logs', 'filter_type', "VARCHAR(100) DEFAULT 'All' AFTER `to_email`"],

            // tbl_factory_quotations
            ['tbl_factory_quotations', 'office_branch', "varchar(255) DEFAULT 'Rajkot'"],
            ['tbl_factory_quotations', 'created_by', "varchar(255) DEFAULT NULL"],
            ['tbl_factory_quotations', 'updated_by', "varchar(255) DEFAULT NULL"],

            // tbl_factory_renewals
            ['tbl_factory_renewals', 'office_branch', "varchar(255) DEFAULT 'Rajkot'"],
            ['tbl_factory_renewals', 'created_by', "varchar(255) DEFAULT NULL"],
            ['tbl_factory_renewals', 'updated_by', "varchar(255) DEFAULT NULL"],

            // tbl_renewal_logs
            ['tbl_renewal_logs', 'dsc_id', "INT(11) DEFAULT NULL AFTER `id`"],

            // tbl_stability
            ['tbl_stability', 'created_by', "varchar(255) DEFAULT NULL"],
            ['tbl_stability', 'updated_by', "varchar(255) DEFAULT NULL"],
            ['tbl_stability', 'expiry_date', "DATE DEFAULT NULL AFTER `stability_date`"],

            // tbl_users
            ['tbl_users', 'branch', "VARCHAR(255) DEFAULT 'All' AFTER `dept`"],
            ['tbl_users', 'file_path', "varchar(255) DEFAULT ''"],

            // tbl_vendors_companies
            ['tbl_vendors_companies', 'establishment_registration_number', "varchar(255) DEFAULT NULL"],
            ['tbl_vendors_companies', 'created_by', "varchar(255) DEFAULT NULL"],
            ['tbl_vendors_companies', 'updated_by', "varchar(255) DEFAULT NULL"],

            // tbl_vendors_consumers
            ['tbl_vendors_consumers', 'office_branch', "varchar(255) DEFAULT 'Rajkot'"],
            ['tbl_vendors_consumers', 'created_by', "varchar(255) DEFAULT NULL"],
            ['tbl_vendors_consumers', 'updated_by', "varchar(255) DEFAULT NULL"],
        ];

        foreach ($column_migrations as [$tbl, $col, $def]) {
            syncColumnIfMissing($ai_db, $ai_conn, $tbl, $col, $def);
        }

        // Backfill stability expiry_date (stability_date + 5 years - 1 day) for old records
        $stab_backfill = $ai_db->aiQuery("UPDATE `tbl_stability` SET `expiry_date` = DATE_SUB(DATE_ADD(`stability_date`, INTERVAL 5 YEAR), INTERVAL 1 DAY) WHERE (`expiry_date` IS NULL OR `expiry_date` = '0000-00-00') AND `stability_date` IS NOT NULL AND `stability_date` != '0000-00-00'");
        if ($stab_backfill !== false) {
            echo "<div class='success'><strong>Success:</strong> <code>expiry_date</code> backfilled in <code>tbl_stability</code>.</div>";
        } else {
            echo "<div class='error'><strong>Error:</strong> Failed to backfill <code>expiry_date</code> in <code>tbl_stability</code>: " . mysqli_error($ai_conn) . "</div>";
        }

        $dsc_history_res = $ai_db->aiQuery("CREATE TABLE IF NOT EXISTS `tbl_dsc_renewal_history` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `dsc_id` int(11) NOT NULL,
    `old_expiry_date` date DEFAULT NULL,
    `new_expiry_date` date NOT NULL,
    `remarks` varchar(255) DEFAULT '',
    `renewed_by` varchar(255) DEFAULT '',
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    KEY `idx_dsc_id` (`dsc_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;");
        if ($dsc_history_res !== false) {
            echo "<div class='success'><strong>Success:</strong> Table <code>tbl_dsc_renewal_history</code> verified/created successfully!</div>";
        } else {
            echo "<div class='error'><strong>Error:</strong> Failed to create table <code>tbl_dsc_renewal_history</code>: " . mysqli_error($ai_conn) . "</div>";
        }

        $stab_history_res = $ai_db->aiQuery("CREATE TABLE IF NOT EXISTS `tbl_stability_renewal_history` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `stability_id` int(11) NOT NULL,
    `old_stability_date` date DEFAULT NULL,
    `new_stability_date` date NOT NULL,
    `old_expiry_date` date DEFAULT NULL,
    `new_expiry_date` date NOT NULL,
    `remarks` varchar(255) DEFAULT '',
    `renewed_by` varchar(255) DEFAULT '',
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    PRIMARY KEY (`id`),
    KEY `idx_stability_id` (`stability_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;");
        if ($stab_history_res !== false) {
            echo "<div class='success'><strong>Success:</strong> Table <code>tbl_stability_renewal_history</code> verified/created successfully!</div>";
        } else {
            echo "<div class='error'><strong>Error:</strong> Failed to create table <code>tbl_stability_renewal_history</code>: " . mysqli_error($ai_conn) . "</div>";
        }

        if ($create_res !== false) {
            echo "<div class='success'><strong>Success:</strong> Table <code>tbl_branches</code> verified/created successfully!</div>";

            // Insert default branches if table is empty
            $check_count = $ai_db->aiGetQueryObj("SELECT COUNT(*) as cnt FROM tbl_branches");
            if (!empty($check_count) && $check_count[0]->cnt == 0) {
                $ai_db->aiQuery("INSERT INTO `tbl_branches` (`name`, `status`, `sort_order`) VALUES 
            ('Rajkot', 'active', 1),
            ('Morbi', 'active', 2),
            ('Ahmedabad', 'active', 3)");
                echo "<div class='info'><strong>Default Data:</strong> Inserted default branches (Rajkot, Morbi, Ahmedabad).</div>";
            } else {
                echo "<div class='info'><strong>Existing Records:</strong> Table has {$check_count[0]->cnt} records.</div>";
            }
        } else {
            echo "<div class='error'><strong>Error:</strong> Failed to create table <code>tbl_branches</code>.</div>";
        }
        ?>
        <a href="branches.php" class="btn">Go to Branches Module</a>
    </div>
</body>

</html>