<?php
include_once("root/config.php");
if (!isset($_SESSION['id'])) {
    $ai_core->aiGoPage("index.php");
}

$page_title = "Audit Logs";
$filter_module = trim($_GET['module'] ?? '');
$filter_user = trim($_GET['user'] ?? '');
$search = trim($_GET['search'] ?? '');
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 25;
$offset = ($page - 1) * $limit;

$where = " WHERE 1=1";
if ($filter_module !== '') {
    $mod_safe = mysqli_real_escape_string($ai_conn, $filter_module);
    $where .= " AND module = '{$mod_safe}'";
}
if ($filter_user !== '') {
    $usr_safe = mysqli_real_escape_string($ai_conn, $filter_user);
    $where .= " AND updated_by_name LIKE '%{$usr_safe}%'";
}
if ($search !== '') {
    $src_safe = mysqli_real_escape_string($ai_conn, $search);
    $where .= " AND (changes LIKE '%{$src_safe}%' OR record_id = '{$src_safe}' OR module LIKE '%{$src_safe}%')";
}

$total_res = $ai_db->aiGetQueryObj("SELECT COUNT(*) as total FROM tbl_audit_logs {$where}");
$total_records = !empty($total_res) ? intval($total_res[0]->total) : 0;
$total_pages = max(1, ceil($total_records / $limit));

$logs = $ai_db->aiGetQueryObj("SELECT * FROM tbl_audit_logs {$where} ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");
$modules = $ai_db->aiGetQueryObj("SELECT DISTINCT module FROM tbl_audit_logs ORDER BY module ASC");

include("includes/header.php");
include("includes/sidebar.php");
?>

<div class="page-wrapper">
    <div class="content">
        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Audit Logs (Update History)</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="dashboard.php"><i class="ti ti-smart-home"></i></a></li>
                        <li class="breadcrumb-item">Logs</li>
                        <li class="breadcrumb-item active" aria-current="page">Audit Logs</li>
                    </ol>
                </nav>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label">Module</label>
                        <select name="module" class="form-select">
                            <option value="">All Modules</option>
                            <?php if (!empty($modules)): foreach ($modules as $m): ?>
                                <option value="<?= htmlspecialchars($m->module) ?>" <?= ($filter_module === $m->module) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($m->module) ?>
                                </option>
                            <?php endforeach; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Updated By</label>
                        <input type="text" name="user" class="form-control" placeholder="User name..." value="<?= htmlspecialchars($filter_user) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Search (Record ID / Field / Value)</label>
                        <input type="text" name="search" class="form-control" placeholder="Search changes..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                        <a href="audit_logs.php" class="btn btn-light">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>#</th>
                                <th>Date & Time</th>
                                <th>Module</th>
                                <th>Record ID</th>
                                <th>Updated By</th>
                                <th>Changes (Old &rarr; New)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($logs)): foreach ($logs as $idx => $log):
                                $changes = json_decode($log->changes ?? '{}', true);
                            ?>
                                <tr>
                                    <td><?= $offset + $idx + 1 ?></td>
                                    <td class="text-nowrap"><?= date('d-m-Y h:i A', strtotime($log->created_at)) ?></td>
                                    <td><span class="badge bg-info-transparent"><?= htmlspecialchars($log->module) ?></span></td>
                                    <td>#<?= intval($log->record_id) ?></td>
                                    <td><?= htmlspecialchars($log->updated_by_name ?: ('User #' . $log->updated_by)) ?></td>
                                    <td>
                                        <?php if (!empty($changes) && is_array($changes)): ?>
                                            <ul class="list-unstyled mb-0 small">
                                                <?php foreach ($changes as $field => $vals): ?>
                                                    <li>
                                                        <strong><?= htmlspecialchars($field) ?>:</strong>
                                                        <span class="text-danger"><?= htmlspecialchars((string)($vals['old'] ?? '')) ?></span>
                                                        &rarr;
                                                        <span class="text-success"><?= htmlspecialchars((string)($vals['new'] ?? '')) ?></span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">No audit logs found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php if ($total_pages > 1): ?>
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <div class="small text-muted">Total: <?= $total_records ?> records</div>
                    <nav>
                        <ul class="pagination pagination-sm mb-0">
                            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                                <li class="page-item <?= ($p === $page) ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=<?= $p ?>&module=<?= urlencode($filter_module) ?>&user=<?= urlencode($filter_user) ?>&search=<?= urlencode($search) ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include("includes/footer.php"); ?>
