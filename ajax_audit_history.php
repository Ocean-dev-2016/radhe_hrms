<?php
include_once("root/config.php");
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

$module = mysqli_real_escape_string($ai_conn, trim($_GET['module'] ?? ''));
$record_id = intval($_GET['record_id'] ?? 0);

if ($module === '' || $record_id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid parameters']);
    exit;
}

$rows = $ai_db->aiGetQueryObj("SELECT * FROM tbl_audit_logs WHERE module='{$module}' AND record_id='{$record_id}' ORDER BY id DESC");
$logs = [];
if (!empty($rows)) {
    foreach ($rows as $r) {
        $logs[] = [
            'id' => intval($r->id),
            'action' => $r->action,
            'updated_by_name' => $r->updated_by_name ?: ('User #' . $r->updated_by),
            'created_at' => date('d-m-Y h:i A', strtotime($r->created_at)),
            'changes' => json_decode($r->changes ?? '{}', true) ?: [],
        ];
    }
}

echo json_encode(['status' => 'success', 'logs' => $logs]);
