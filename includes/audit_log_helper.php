<?php
/**
 * Audit Log Helper
 * Tracks field-level changes on UPDATE across modules in tbl_audit_logs.
 */

if (!function_exists('aiFetchAuditRow')) {
    function aiFetchAuditRow($ai_db, $table, $id)
    {
        $table_safe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $id_int = intval($id);
        if ($id_int <= 0 || empty($table_safe)) {
            return null;
        }
        $rows = $ai_db->aiGetQueryObj("SELECT * FROM `{$table_safe}` WHERE id = '{$id_int}' LIMIT 1");
        return !empty($rows) ? (array)$rows[0] : null;
    }
}

if (!function_exists('aiLogAuditChanges')) {
    function aiLogAuditChanges($ai_db, $ai_conn, $table, $record_id, $module_name, $old_row, $action = 'update')
    {
        $table_safe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $id_int = intval($record_id);
        if ($id_int <= 0 || empty($table_safe) || !is_array($old_row)) {
            return;
        }

        $new_row = aiFetchAuditRow($ai_db, $table_safe, $id_int);
        if (!is_array($new_row)) {
            return;
        }

        $skip_fields = ['updated_at', 'updated_by', 'created_at', 'created_by'];
        $changes = [];
        foreach ($new_row as $col => $new_val) {
            if (in_array($col, $skip_fields, true)) {
                continue;
            }
            $old_val = array_key_exists($col, $old_row) ? $old_row[$col] : null;
            if ((string)$old_val !== (string)$new_val) {
                $changes[$col] = [
                    'old' => $old_val,
                    'new' => $new_val,
                ];
            }
        }

        if (empty($changes)) {
            return;
        }

        $module_safe = mysqli_real_escape_string($ai_conn, $module_name);
        $action_safe = mysqli_real_escape_string($ai_conn, $action);
        $changes_json = mysqli_real_escape_string($ai_conn, json_encode($changes, JSON_UNESCAPED_UNICODE));
        $user_id = intval($_SESSION['id'] ?? 0);
        $user_id_sql = $user_id > 0 ? "'{$user_id}'" : "NULL";
        $user_name = mysqli_real_escape_string($ai_conn, $_SESSION['name'] ?? ($_SESSION['username'] ?? 'Admin'));

        $ai_db->aiQuery("INSERT INTO `tbl_audit_logs` (`module`, `table_name`, `record_id`, `action`, `changes`, `updated_by`, `updated_by_name`) VALUES ('{$module_safe}', '{$table_safe}', '{$id_int}', '{$action_safe}', '{$changes_json}', {$user_id_sql}, '{$user_name}')");
    }
}

if (!function_exists('aiHasAuditHistory')) {
    function aiHasAuditHistory($ai_db, $ai_conn, $module_name, $record_id)
    {
        $id_int = intval($record_id);
        if ($id_int <= 0) {
            return false;
        }
        $module_safe = mysqli_real_escape_string($ai_conn, $module_name);
        $res = $ai_db->aiGetQueryObj("SELECT 1 FROM `tbl_audit_logs` WHERE `module` = '{$module_safe}' AND `record_id` = '{$id_int}' LIMIT 1");
        return !empty($res);
    }
}
