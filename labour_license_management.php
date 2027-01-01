<?php
include 'root/config.php';
$ai_core->aiCheckLogin();

$mode = $_REQUEST['mode'] ?? 'list';

// Check Permissions
if ($mode == 'list' && !$ai_core->aiCheckPermission('labour_license', 'view')) {
    $_SESSION['error'] = "You do not have permission to view labour licenses.";
    $ai_core->aiGoPage("dashboard.php");
}
if ($mode == 'add' && !$ai_core->aiCheckPermission('labour_license', 'add')) {
    $_SESSION['error'] = "You do not have permission to add labour licenses.";
    $ai_core->aiGoPage("labour_license_management.php");
}
if ($mode == 'edit' && !$ai_core->aiCheckPermission('labour_license', 'edit')) {
    $_SESSION['error'] = "You do not have permission to edit labour licenses.";
    $ai_core->aiGoPage("labour_license_management.php");
}
if ($mode == 'delete' && !$ai_core->aiCheckPermission('labour_license', 'delete')) {
    $_SESSION['error'] = "You do not have permission to delete labour licenses.";
    $ai_core->aiGoPage("labour_license_management.php");
}

// --- CONFIGURATION ---
$page_nm = "Labour License Management";
$table = "tbl_labour_licenses";
$redirection_url = "labour_license_management.php";

// --- ROLE & USER RESTRICTION HELPER ---
function getLabourLicenseBranchWhere($table_alias = '')
{
    $prefix = $table_alias ? "$table_alias." : "";
    $branch_sql = dataScopeOfficeBranchSql('office_branch');
    $branch_filter = "{$prefix}company_id IN (SELECT id FROM tbl_vendors_companies WHERE $branch_sql)";
    return dataScopeEmployeeOrBranchWhere($table_alias, $branch_filter);
}

$mode = $_REQUEST['mode'] ?? 'list';
$id = isset($_REQUEST['id']) ? intval($_REQUEST['id']) : 0;
$data = null;

// --- AJAX FETCH HANDLER ---
if (isset($_POST['ajax_fetch'])) {
    $where = " WHERE 1=1";
    $search = $_POST['search'] ?? '';
    $expiry_month = isset($_POST['expiry_month']) ? intval($_POST['expiry_month']) : 0;
    $expiry_year = isset($_POST['expiry_year']) ? intval($_POST['expiry_year']) : 0;
    $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;

    if (!empty($search)) {
        $search = addslashes($search);
        $where .= " AND (t.license_number LIKE '%$search%' OR c.company_name LIKE '%$search%')";
    }
    if ($expiry_month > 0 && $expiry_month <= 12) {
        $where .= " AND MONTH(t.license_date) = '$expiry_month'";
    }
    if ($expiry_year > 1900 && $expiry_year < 2100) {
        $where .= " AND YEAR(t.license_date) = '$expiry_year'";
    }

    $where .= getLabourLicenseBranchWhere('t');

    $total_res = $ai_db->aiGetQueryObj("SELECT COUNT(*) as total FROM $table t LEFT JOIN tbl_vendors_companies c ON t.company_id = c.id $where");
    $total_records = $total_res[0]->total;
    $total_pages = ceil($total_records / $limit);

    $sql = "SELECT t.*, c.company_name as company_name FROM $table t LEFT JOIN tbl_vendors_companies c ON t.company_id = c.id $where ORDER BY t.id DESC LIMIT $limit OFFSET $offset";
    $list_data = attachLicenseRenewCounts($ai_db->aiGetQueryObj($sql));

    ob_start();
    if (empty($list_data)) {
        echo '<tr><td colspan="7" class="text-center py-5 text-muted">
                <i class="ti ti-file-off fs-40 mb-2 d-block"></i>
                No licenses found.
              </td></tr>';
    } else {
        foreach ($list_data as $row) {
?>
            <tr>
                <td class="ps-4">#<?php echo $row->id; ?></td>
                <td><span class="fw-bold d-block text-dark"><?php echo $row->company_name; ?></span></td>
                <td><span class="badge bg-soft-info text-info px-2"><?php echo $row->license_number; ?></span></td>
                <td><span class="text-muted"><i
                            class="ti ti-calendar me-1"></i><?php echo date('d M Y', strtotime($row->license_date)); ?></span></td>
                <td>
                    <span class="fw-medium"><?php echo $row->license_type; ?></span>
                    <?php if (!empty($row->attachment)): ?>
                        <a href="uploads/labour_licenses/<?php echo $row->attachment; ?>" target="_blank" class="ms-1 text-primary"
                            title="View Attachment">
                            <i class="ti ti-file-text"></i>
                        </a>
                    <?php endif; ?>
                </td>
                <td>
                    <?php
                    $badgeClass = 'bg-soft-success text-success';
                    if ($row->status == 'Expired')
                        $badgeClass = 'bg-soft-danger text-danger';
                    if ($row->status == 'Pending')
                        $badgeClass = 'bg-soft-warning text-warning';
                    ?>
                    <span class="badge <?php echo $badgeClass; ?> px-3"><?php echo $row->status; ?></span>
                </td>
                <td class="text-end pe-4">
                    <div class="dropdown dropdown-action">
                        <a href="#" class="action-icon dropdown-toggle" data-bs-toggle="dropdown"><i
                                class="ti ti-dots-vertical"></i></a>
                        <div class="dropdown-menu dropdown-menu-end shadow border-0">
                            <?php if ($ai_core->aiCheckPermission('labour_license', 'edit')): ?>
                                <a class="dropdown-item py-2"
                                    href="labour_license_management.php?mode=edit&id=<?php echo $row->id; ?>"><i
                                        class="ti ti-edit me-2 text-info"></i> Edit</a>
                            <?php endif; ?>
                            <?php if (aiHasAuditHistory($ai_db, $ai_conn, 'Labour License', $row->id)): ?>
                            <a class="dropdown-item py-2" href="javascript:void(0);"
                                onclick="openAuditHistoryModal('Labour License', <?php echo intval($row->id); ?>)"><i
                                    class="ti ti-history me-2 text-primary"></i> Updated History</a>
                            <?php endif; ?>
                            <?php if (isLicenseRenewable($row->license_date) && $ai_core->aiCheckPermission('labour_license', 'edit')): ?>
                                <a class="dropdown-item py-2" href="javascript:void(0)"
                                    onclick="openRenewModal(<?php echo $row->id; ?>, '<?php echo htmlspecialchars(addslashes($row->company_name ?? ''), ENT_QUOTES); ?>', '<?php echo $row->license_date; ?>')"><i
                                        class="ti ti-refresh me-2 text-success"></i> Renew</a>
                            <?php endif; ?>
                            <?php if ($row->renew_count > 0): ?>
                                <a class="dropdown-item py-2" href="javascript:void(0)"
                                    onclick="viewRenewHistory(<?php echo $row->id; ?>, '<?php echo htmlspecialchars(addslashes($row->company_name ?? ''), ENT_QUOTES); ?>')"><i
                                        class="ti ti-history me-2 text-primary"></i> Renewal History</a>
                            <?php endif; ?>
                            <?php if ($ai_core->aiCheckPermission('labour_license', 'delete')): ?>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item py-2 text-danger"
                                    href="labour_license_management.php?mode=delete&id=<?php echo $row->id; ?>"
                                    onclick="return confirm('Delete?')"><i class="ti ti-trash me-2"></i> Delete</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </td>
            </tr>
        <?php
        }
    }
    $table_html = ob_get_clean();

    // Pagination
    ob_start();
    if ($total_pages > 1): ?>
        <nav>
            <ul class="pagination pagination-sm justify-content-end mb-0">
                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>"><a class="page-link" href="javascript:void(0)"
                        onclick="loadData(<?php echo $page - 1; ?>)">Previous</a></li>
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>"><a class="page-link" href="javascript:void(0)"
                            onclick="loadData(<?php echo $i; ?>)"><?php echo $i; ?></a></li>
                <?php endfor; ?>
                <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>"><a class="page-link"
                        href="javascript:void(0)" onclick="loadData(<?php echo $page + 1; ?>)">Next</a></li>
            </ul>
        </nav>
<?php endif;
    $pagination_html = listPagerBar($offset, $limit, $total_records, ob_get_clean());

    echo json_encode(['status' => 'success', 'table' => $table_html, 'pagination' => $pagination_html]);
    exit;
}

function isLicenseRenewable($expiry_date) {
    if (empty($expiry_date) || $expiry_date === '0000-00-00') {
        return false;
    }
    $renew_from = date('Y-m-d', strtotime($expiry_date . ' -1 month'));
    return date('Y-m-d') >= $renew_from;
}

function attachLicenseRenewCounts($list_data) {
    global $ai_db;
    if (empty($list_data) || !is_array($list_data)) {
        return $list_data;
    }
    foreach ($list_data as $row) {
        $row->renew_count = 0;
    }
    if (empty($ai_db->aiGetQueryObj("SHOW TABLES LIKE 'tbl_labour_license_renewal_history'"))) {
        return $list_data;
    }
    $ids = implode(',', array_map('intval', array_column($list_data, 'id')));
    $counts = $ai_db->aiGetQueryObj("SELECT license_id, COUNT(*) AS cnt FROM tbl_labour_license_renewal_history WHERE license_id IN ($ids) GROUP BY license_id");
    $count_map = [];
    foreach ((array) $counts as $c) {
        $count_map[$c->license_id] = (int) $c->cnt;
    }
    foreach ($list_data as $row) {
        $row->renew_count = $count_map[$row->id] ?? 0;
    }
    return $list_data;
}

// --- HANDLE RENEW ---
if (isset($_POST['btn_renew'])) {
    if (!$ai_core->aiCheckPermission('labour_license', 'edit')) {
        $_SESSION['error'] = "You do not have permission to renew Labour License records.";
        $ai_core->aiGoPage($redirection_url);
        exit;
    }

    $renew_id = intval($_POST['renew_id'] ?? 0);
    $new_expiry = trim($_POST['new_expiry_date'] ?? '');
    $renew_remarks = addslashes(trim($_POST['renew_remarks'] ?? ''));
    $new_expiry_dt = DateTime::createFromFormat('Y-m-d', $new_expiry);

    if ($renew_id <= 0 || !$new_expiry_dt || $new_expiry_dt->format('Y-m-d') !== $new_expiry) {
        $_SESSION['error'] = "Please select a valid new expiry date.";
        $ai_core->aiGoPage($redirection_url);
        exit;
    }

    $res = $ai_db->aiGetQueryObj("SELECT id, license_date FROM $table WHERE id='$renew_id' " . getLabourLicenseBranchWhere() . " LIMIT 1");
    if (empty($res)) {
        $_SESSION['error'] = "Labour License record not found.";
        $ai_core->aiGoPage($redirection_url);
        exit;
    }

    $old_expiry = $res[0]->license_date;
    if (!isLicenseRenewable($old_expiry)) {
        $_SESSION['error'] = "Renewal is allowed only within 1 month before the license date.";
        $ai_core->aiGoPage($redirection_url);
        exit;
    }

    if (empty($ai_db->aiGetQueryObj("SHOW TABLES LIKE 'tbl_labour_license_renewal_history'"))) {
        $ai_db->aiQuery("CREATE TABLE IF NOT EXISTS `tbl_labour_license_renewal_history` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `license_id` INT(11) NOT NULL,
            `old_expiry_date` DATE DEFAULT NULL,
            `new_expiry_date` DATE NOT NULL,
            `remarks` TEXT DEFAULT NULL,
            `renewed_by` VARCHAR(255) DEFAULT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_license_id` (`license_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    $old_expiry_sql = (!empty($old_expiry) && $old_expiry != '0000-00-00') ? "'$old_expiry'" : "NULL";
    $admin_name = addslashes($_SESSION['username'] ?? 'Admin');

    $history_sql = "INSERT INTO tbl_labour_license_renewal_history SET license_id='$renew_id', old_expiry_date=$old_expiry_sql, new_expiry_date='$new_expiry', remarks='$renew_remarks', renewed_by='$admin_name'";

    if ($ai_db->aiQuery($history_sql) && $ai_db->aiQuery("UPDATE $table SET license_date='$new_expiry' WHERE id='$renew_id'")) {
        $_SESSION['success'] = "Labour License renewed successfully. New license date: " . date('d M Y', strtotime($new_expiry));
    } else {
        $_SESSION['error'] = "Failed to renew Labour License: " . mysqli_error($ai_conn);
    }
    $ai_core->aiGoPage($redirection_url);
    exit;
}

// --- AJAX RENEWAL HISTORY ---
if (isset($_POST['ajax_renew_history'])) {
    $history_id = intval($_POST['id'] ?? 0);
    $owner = $ai_db->aiGetQueryObj("SELECT id FROM $table WHERE id='$history_id' " . getLabourLicenseBranchWhere() . " LIMIT 1");
    if (empty($owner)) {
        echo json_encode(['status' => 'error', 'message' => 'Record not found.']);
        exit;
    }

    $history = $ai_db->aiGetQueryObj("SELECT * FROM tbl_labour_license_renewal_history WHERE license_id='$history_id' ORDER BY id DESC");
    $rows = [];
    foreach ((array) $history as $h) {
        $rows[] = [
            'old_expiry_date' => (!empty($h->old_expiry_date) && $h->old_expiry_date != '0000-00-00') ? date('d M Y', strtotime($h->old_expiry_date)) : '-',
            'new_expiry_date' => date('d M Y', strtotime($h->new_expiry_date)),
            'remarks' => htmlspecialchars($h->remarks),
            'renewed_by' => htmlspecialchars($h->renewed_by),
            'renewed_on' => date('d M Y h:i A', strtotime($h->created_at)),
        ];
    }
    echo json_encode(['status' => 'success', 'history' => $rows]);
    exit;
}

if (isset($_POST['btn_submit'])) {
    if ($mode === 'edit' && $id) {
        dataScopeRequireRow($table, $id, getLabourLicenseBranchWhere(), $redirection_url, "You do not have permission to update this licence record.");
    }
    $company_id = intval($_POST['company_id'] ?? 0);
    $license_number = addslashes($_POST['license_number'] ?? '');
    $license_date = $_POST['license_date'] ?? '';
    $license_type = addslashes($_POST['license_type'] ?? '');

    // Server-side validation
    if (empty($company_id) || empty($license_number) || empty($license_date) || empty($license_type) || ($mode === 'add' && empty($_FILES['attachment']['name']))) {
        $_SESSION['error'] = "Please fill in all compulsory fields marked with *";
        $_SESSION['old_post'] = $_POST;
        $ai_core->aiGoPage($redirection_url . "?mode=$mode&id=$id");
        exit;
    }

    dataScopeRequireCompany($redirection_url . "?mode=$mode&id=$id", "You can only use companies from your branch.", $company_id);

    $remarks = addslashes($_POST['remarks']);
    $status = $_POST['status'] ?? 'Active';

    // File Upload Handling
    $attachment = '';
    $attachment_history = '[]';

    if ($id > 0) {
        $existing_data = $ai_db->aiGetQueryObj("SELECT attachment, attachment_history FROM $table WHERE id='$id' LIMIT 1");
        if (!empty($existing_data)) {
            $attachment = $existing_data[0]->attachment;
            $attachment_history = $existing_data[0]->attachment_history ?: '[]';
        }
    }

    if (!empty($_FILES['attachment']['name'])) {
        $target_dir = "uploads/labour_licenses/";
        if (!is_dir($target_dir))
            mkdir($target_dir, 0777, true);

        $file_ext = strtolower(pathinfo($_FILES['attachment']['name'], PATHINFO_EXTENSION));
        $file_name = "lic_" . time() . "_" . rand(1000, 9999) . "." . $file_ext;
        $target_file = $target_dir . $file_name;

        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $target_file)) {
            // If there was an old attachment, move it to history
            if (!empty($attachment)) {
                $history_arr = json_decode($attachment_history, true) ?: [];
                array_unshift($history_arr, [
                    'file' => $attachment,
                    'replaced_on' => date('Y-m-d H:i:s')
                ]);
                $attachment_history = json_encode($history_arr);
            }
            $attachment = $file_name;
        }
    }

    $current_logged_user_id = $_SESSION['id'] ?? '';
    $old_audit_row = ($mode !== "add") ? aiFetchAuditRow($ai_db, $table, $id) : null;
    if ($mode === "add") {
        $sql = "INSERT INTO $table SET 
                company_id='$company_id', license_number='$license_number', 
                license_date='$license_date', license_type='$license_type', 
                remarks='$remarks', attachment='$attachment', 
                attachment_history='$attachment_history', status='$status', created_by='$current_logged_user_id'";
        $msg = 1;
    } else {
        $sql = "UPDATE $table SET 
                company_id='$company_id', license_number='$license_number', 
                license_date='$license_date', license_type='$license_type', 
                remarks='$remarks', attachment='$attachment', 
                attachment_history='$attachment_history', status='$status', updated_by='$current_logged_user_id' 
                WHERE id='$id'";
        $msg = 2;
    }

    if ($ai_db->aiQuery($sql)) {
        if ($mode !== "add") {
            aiLogAuditChanges($ai_db, $ai_conn, $table, $id, 'Labour License', $old_audit_row, 'update');
        }
        $ai_core->aiGoPage($redirection_url . "?msg=$msg");
    } else {
        $error = mysqli_error($ai_conn);
        $_SESSION['error'] = "Database Error: " . $error;
        $_SESSION['old_post'] = $_POST;
        $ai_core->aiGoPage($redirection_url . "?mode=$mode&id=$id");
    }
    exit;
}

// --- DATE NORMALIZATION HELPER ---
if (!function_exists('normalizeLabourLicenseDateValue')) {
    function normalizeLabourLicenseDateValue($value, $default = '')
    {
        $value = trim((string) $value);
        if ($value === '') {
            return $default;
        }

        if (is_numeric($value)) {
            $excelSerial = floatval($value);
            if ($excelSerial > 20000 && $excelSerial < 80000) {
                $unix = (intval($excelSerial) - 25569) * 86400;
                return gmdate('Y-m-d', $unix);
            }
        }

        $formats = ['Y-m-d', 'd-m-Y', 'd-m-y', 'Y/m/d', 'd/m/Y', 'd/m/y', 'd.m.Y', 'd.m.y', 'm/d/Y', 'm/d/y'];
        foreach ($formats as $format) {
            $dt = DateTime::createFromFormat($format, $value);
            if ($dt instanceof DateTime) {
                return $dt->format('Y-m-d');
            }
        }

        $timestamp = strtotime($value);
        if ($timestamp !== false) {
            return date('Y-m-d', $timestamp);
        }

        return $default;
    }
}

// --- HANDLE IMPORT (CSV or XLSX) ---
if (isset($_POST['btn_import'])) {
    if (!$ai_core->aiCheckPermission('labour_license', 'add')) {
        $_SESSION['error'] = "You do not have permission to import data.";
        $ai_core->aiGoPage($redirection_url);
        exit;
    }
    $file = $_FILES['import_file']['tmp_name'];
    $filename = $_FILES['import_file']['name'];
    if (!empty($file)) {
        $rows = $ai_core->aiParseImportFile($file, $filename);
        if ($rows !== false && count($rows) > 1) {
            $header = array_shift($rows); // Skip header row

            $normalize_col = function ($value) {
                $value = strtolower(trim((string) $value));
                $value = str_replace([' ', '-'], '_', $value);
                return preg_replace('/[^a-z0-9_]/', '', $value);
            };

            $header_map = [];
            if (is_array($header)) {
                foreach ($header as $index => $column) {
                    $header_map[$normalize_col($column)] = $index;
                }
            }

            $get_col_by_index_or_name = function ($row, $idx, $key) use ($header_map, $normalize_col) {
                $normalized_key = $normalize_col($key);
                if (isset($header_map[$normalized_key])) {
                    return trim((string) ($row[$header_map[$normalized_key]] ?? ''));
                }
                return trim((string) ($row[$idx] ?? ''));
            };

            $companies_lookup = $ai_db->aiGetQueryObj("SELECT id, company_name FROM tbl_vendors_companies WHERE 1=1" . dataScopeCompanyWhere());
            $company_map = [];
            foreach ($companies_lookup as $c) {
                $company_map[$normalize_col($c->company_name)] = $c->id;
            }

            $count = 0;
            foreach ($rows as $data_row) {
                $company_name = $get_col_by_index_or_name($data_row, 0, 'Company Name');
                if (empty($company_name))
                    continue;

                $company_id = 0;
                $norm_comp_name = $normalize_col($company_name);
                if (isset($company_map[$norm_comp_name])) {
                    $company_id = $company_map[$norm_comp_name];
                }

                $license_number = addslashes($get_col_by_index_or_name($data_row, 1, 'License Number'));
                $license_date = addslashes($get_col_by_index_or_name($data_row, 2, 'License Expiry Date'));
                $license_type = addslashes($get_col_by_index_or_name($data_row, 3, 'License Type'));
                $remarks = addslashes($get_col_by_index_or_name($data_row, 4, 'Remark'));
                $status = addslashes($get_col_by_index_or_name($data_row, 5, 'Status'));

                $license_date = normalizeLabourLicenseDateValue($license_date, date('Y-m-d'));
                if (empty($status)) {
                    $status = 'Active';
                }

                $current_logged_user_id = $_SESSION['id'] ?? '';
                $sql = "INSERT INTO $table SET 
                        company_id='$company_id', license_number='$license_number', 
                        license_date='$license_date', license_type='$license_type', 
                        remarks='$remarks', attachment='', attachment_history='[]', status='$status', created_by='$current_logged_user_id'";

                if ($ai_db->aiQuery($sql)) {
                    $count++;
                }
            }
            $_SESSION['success'] = "$count licenses imported successfully!";
        } else {
            $_SESSION['error'] = "Invalid or empty import file!";
        }
        $ai_core->aiGoPage($redirection_url);
        exit;
    }
}

// --- HANDLE EXCEL EXPORT ---
if (isset($_GET['action']) && $_GET['action'] == 'export_excel') {
    if (!$ai_core->aiCheckPermission('labour_license', 'view')) {
        $_SESSION['error'] = "You do not have permission to export labour licenses.";
        $ai_core->aiGoPage($redirection_url);
        exit;
    }
    ob_clean();
    require_once 'includes/xlsx_helper.php';

    $where = " WHERE 1=1";
    $search = $_GET['search'] ?? '';
    $expiry_month = isset($_GET['expiry_month']) ? intval($_GET['expiry_month']) : 0;
    $expiry_year = isset($_GET['expiry_year']) ? intval($_GET['expiry_year']) : 0;

    if (!empty($search)) {
        $search_esc = addslashes($search);
        $where .= " AND (t.license_number LIKE '%$search_esc%' OR c.company_name LIKE '%$search_esc%')";
    }
    if ($expiry_month > 0 && $expiry_month <= 12) {
        $where .= " AND MONTH(t.license_date) = '$expiry_month'";
    }
    if ($expiry_year > 1900 && $expiry_year < 2100) {
        $where .= " AND YEAR(t.license_date) = '$expiry_year'";
    }
    $where .= getLabourLicenseBranchWhere('t');

    $sql = "SELECT t.*, c.company_name as company_name 
            FROM $table t 
            LEFT JOIN tbl_vendors_companies c ON t.company_id = c.id 
            $where ORDER BY t.id DESC";
    $licenses = $ai_db->aiGetQueryObj($sql);
    if (!is_array($licenses)) {
        $licenses = [];
    }

    $columns = [
        'Sr No',
        'Company Name',
        'License Number',
        'License Expiry Date',
        'License Type',
        'Remarks',
        'Status'
    ];

    $rows = [];
    $sr = 1;
    foreach ($licenses as $row) {
        $license_date = (!empty($row->license_date) && $row->license_date != '0000-00-00') ? date('d-m-Y', strtotime($row->license_date)) : '';
        $rows[] = [
            $sr++,
            $row->company_name ?? '',
            $row->license_number ?? '',
            $license_date,
            $row->license_type ?? '',
            $row->remarks ?? '',
            ucfirst($row->status ?? '')
        ];
    }

    $export_filename = 'Labour_Licenses_' . date('Ymd_His') . '.xlsx';
    download_sample_xlsx($export_filename, $columns, $rows);
    exit;
}

// --- HANDLE SAMPLE DOWNLOAD ---
if (isset($_GET['action']) && $_GET['action'] == 'download_sample') {
    if (!$ai_core->aiCheckPermission('labour_license', 'add')) {
        $_SESSION['error'] = "You do not have permission to download sample.";
        $ai_core->aiGoPage($redirection_url);
        exit;
    }
    ob_clean();
    require_once 'includes/xlsx_helper.php';
    $sample_columns = ['Company Name', 'License Number', 'License Expiry Date', 'License Type', 'Remark', 'Status'];
    $sample_row = ['Demo Company Pvt Ltd', 'LIC123456', date('Y-m-d'), 'State', 'Sample Remark', 'Active'];
    download_sample_xlsx('sample_labour_licenses.xlsx', $sample_columns, [$sample_row]);
}

// --- HANDLE DELETE ---
if ($mode === "delete" && $id) {
    $scope_ok = $ai_db->aiGetQueryObj("SELECT id FROM $table WHERE id='$id' " . getLabourLicenseBranchWhere() . " LIMIT 1");
    if (empty($scope_ok)) {
        $_SESSION['error'] = "You do not have permission to delete this licence record.";
        $ai_core->aiGoPage($redirection_url);
        exit;
    }
    $ai_db->aiQuery("DELETE FROM $table WHERE id='$id'");
    $ai_core->aiGoPage($redirection_url . "?msg=3");
}

include 'includes/header.php';
include 'includes/sidebar.php';

// Fetch Companies for dropdown (Filtered by Branch for non-admin)
$comp_where = " WHERE status='Active'" . dataScopeCompanyWhere();
$companies = $ai_db->aiGetQueryObj("SELECT id, company_name as name, labour_license_number FROM tbl_vendors_companies $comp_where ORDER BY company_name ASC");

// Fetch for Edit
if (($mode === "edit") && $id && !isset($_POST['btn_submit'])) {
    $res_where = getLabourLicenseBranchWhere('');
    $result = $ai_db->aiGetQueryObj("SELECT * FROM $table WHERE id='$id' $res_where LIMIT 1");
    $data = $result[0] ?? null;

    if (!$data && !empty($res_where)) {
        $_SESSION['error'] = "You do not have permission to access this licence record.";
        $ai_core->aiGoPage($redirection_url);
        exit;
    }
}

// Check for old session data (validation errors)
if (isset($_SESSION['old_post'])) {
    if (!$data) {
        $data = new stdClass();
    }
    foreach ($_SESSION['old_post'] as $key => $val) {
        $data->$key = $val;
    }
    unset($_SESSION['old_post']);
}

// Initial Stats and List Data
if ($mode === 'list') {
    $branch_w_stat = getLabourLicenseBranchWhere('');
    $branch_w_join = getLabourLicenseBranchWhere('t');
    $stats = [
        'total' => count($ai_db->aiGetQueryObj("SELECT id FROM $table WHERE 1=1 $branch_w_stat")),
        'active' => count($ai_db->aiGetQueryObj("SELECT id FROM $table WHERE status='Active' $branch_w_stat")),
        'pending' => count($ai_db->aiGetQueryObj("SELECT id FROM $table WHERE status='Pending' $branch_w_stat")),
        'expired' => count($ai_db->aiGetQueryObj("SELECT id FROM $table WHERE status='Expired' $branch_w_stat"))
    ];

    $limit = 10;
    $total_res = $ai_db->aiGetQueryObj("SELECT COUNT(*) as total FROM $table t LEFT JOIN tbl_vendors_companies c ON t.company_id = c.id WHERE 1=1 $branch_w_join");
    $total_records = $total_res[0]->total;
    $total_pages = ceil($total_records / $limit);
    $list_data = attachLicenseRenewCounts($ai_db->aiGetQueryObj("SELECT t.*, c.company_name as company_name FROM $table t LEFT JOIN tbl_vendors_companies c ON t.company_id = c.id WHERE 1=1 $branch_w_join ORDER BY t.id DESC LIMIT $limit"));
}
?>

<div class="page-wrapper">
    <div class="content">

        <?php if ($mode == 'list'): ?>
            <div class="d-md-flex d-block align-items-center justify-content-between mb-4">
                <div class="my-auto mb-2">
                    <h3 class="page-title mb-1"><?php echo $page_nm; ?></h3>
                </div>
                <div class="mb-2 d-flex gap-2">
                    <button class="btn btn-soft-secondary d-flex align-items-center shadow-sm" type="button"
                        data-bs-toggle="collapse" data-bs-target="#filterCollapse" aria-expanded="false">
                        <i class="ti ti-filter me-2"></i>Filter
                    </button>
                    <a href="javascript:void(0)" onclick="exportData()" class="btn btn-soft-success d-flex align-items-center px-3" title="Export to Excel" style="text-transform: capitalize !important; font-weight: 600;">
                        <i class="ti ti-file-spreadsheet me-2"></i>Export
                    </a>
                    <?php if ($ai_core->aiCheckPermission('labour_license', 'add')): ?>
                        <button class="btn btn-soft-primary d-flex align-items-center shadow-sm" type="button"
                            data-bs-toggle="modal" data-bs-target="#importModal">
                            <i class="ti ti-file-import me-2"></i>Import
                        </button>
                        <a href="labour_license_management.php?mode=add"
                            class="btn btn-primary d-flex align-items-center shadow-sm"><i class="ti ti-plus me-2"></i>Add
                            License</a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Filters Section (Collapsible) -->
            <div class="collapse mb-4" id="filterCollapse">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-3">
                        <form id="filterForm" class="row g-3 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold text-muted">Search Keyword</label>
                                <input type="text" name="search" id="searchInput" class="form-control"
                                    placeholder="Search by Company or License No...">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold text-muted">Expiry Month</label>
                                <select name="expiry_month" id="expiryMonth" class="form-select">
                                    <option value="">All Months</option>
                                    <option value="1">January (01)</option>
                                    <option value="2">February (02)</option>
                                    <option value="3">March (03)</option>
                                    <option value="4">April (04)</option>
                                    <option value="5">May (05)</option>
                                    <option value="6">June (06)</option>
                                    <option value="7">July (07)</option>
                                    <option value="8">August (08)</option>
                                    <option value="9">September (09)</option>
                                    <option value="10">October (10)</option>
                                    <option value="11">November (11)</option>
                                    <option value="12">December (12)</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold text-muted">Expiry Year</label>
                                <select name="expiry_year" id="expiryYear" class="form-select">
                                    <option value="">All Years</option>
                                    <?php
                                    $current_year = intval(date('Y'));
                                    for ($y = $current_year - 5; $y <= $current_year + 10; $y++) {
                                        echo "<option value='$y'>$y</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-2 d-flex gap-2">
                                <button type="submit" class="btn btn-primary w-100 shadow-sm"><i class="ti ti-search me-1"></i>Filter</button>
                                <button type="button" id="resetFilterBtn" class="btn btn-premium-reset w-100" style="border-radius: 5px !important;"><i class="ti ti-refresh me-1"></i>Reset</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white border-bottom-0 py-3">
                    <h5 class="card-title mb-0">License Records</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-4">ID</th>
                                    <th>Company</th>
                                    <th>License Number</th>
                                    <th>License Expiry Date</th>
                                    <th>Type</th>
                                    <th>Status</th>
                                    <th class="text-end pe-4">Action</th>
                                </tr>
                            </thead>
                            <tbody id="tableBody">
                                <?php if (empty($list_data)): ?>
                                    <tr>
                                        <td colspan="7" class="text-center py-5 text-muted">
                                            <i class="ti ti-file-off fs-40 mb-2 d-block"></i>
                                            No licenses found.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($list_data as $row): ?>
                                        <tr>
                                            <td class="ps-4">#<?php echo $row->id; ?></td>
                                            <td><span class="fw-bold d-block text-dark"><?php echo $row->company_name; ?></span>
                                            </td>
                                            <td><span
                                                    class="badge bg-soft-info text-info px-2"><?php echo $row->license_number; ?></span>
                                            </td>
                                            <td><span class="text-muted"><i
                                                        class="ti ti-calendar me-1"></i><?php echo date('d M Y', strtotime($row->license_date)); ?></span>
                                            </td>
                                            <td>
                                                <span class="fw-medium"><?php echo $row->license_type; ?></span>
                                                <?php if (!empty($row->attachment)): ?>
                                                    <a href="uploads/labour_licenses/<?php echo $row->attachment; ?>" target="_blank"
                                                        class="ms-1 text-primary" title="View Attachment">
                                                        <i class="ti ti-file-text"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php
                                                $badgeClass = 'bg-soft-success text-success';
                                                if ($row->status == 'Expired')
                                                    $badgeClass = 'bg-soft-danger text-danger';
                                                if ($row->status == 'Pending')
                                                    $badgeClass = 'bg-soft-warning text-warning';
                                                ?>
                                                <span
                                                    class="badge <?php echo $badgeClass; ?> px-3"><?php echo $row->status; ?></span>
                                            </td>
                                            <td class="text-end pe-4">
                                                <div class="dropdown dropdown-action">
                                                    <a href="#" class="action-icon dropdown-toggle" data-bs-toggle="dropdown"><i
                                                            class="ti ti-dots-vertical"></i></a>
                                                    <div class="dropdown-menu dropdown-menu-end shadow border-0">
                                                        <?php if ($ai_core->aiCheckPermission('labour_license', 'edit')): ?>
                                                            <a class="dropdown-item py-2"
                                                                href="labour_license_management.php?mode=edit&id=<?php echo $row->id; ?>"><i
                                                                    class="ti ti-edit me-2 text-info"></i> Edit</a>
                                                        <?php endif; ?>
                                                        <?php if (aiHasAuditHistory($ai_db, $ai_conn, 'Labour License', $row->id)): ?>
                                                        <a class="dropdown-item py-2" href="javascript:void(0);"
                                                            onclick="openAuditHistoryModal('Labour License', <?php echo intval($row->id); ?>)"><i
                                                                class="ti ti-history me-2 text-primary"></i> Updated History</a>
                                                        <?php endif; ?>
                                                        <?php if (isLicenseRenewable($row->license_date) && $ai_core->aiCheckPermission('labour_license', 'edit')): ?>
                                                            <a class="dropdown-item py-2" href="javascript:void(0)"
                                                                onclick="openRenewModal(<?php echo $row->id; ?>, '<?php echo htmlspecialchars(addslashes($row->company_name ?? ''), ENT_QUOTES); ?>', '<?php echo $row->license_date; ?>')"><i
                                                                    class="ti ti-refresh me-2 text-success"></i> Renew</a>
                                                        <?php endif; ?>
                                                        <?php if (!empty($row->renew_count) && $row->renew_count > 0): ?>
                                                            <a class="dropdown-item py-2" href="javascript:void(0)"
                                                                onclick="viewRenewHistory(<?php echo $row->id; ?>, '<?php echo htmlspecialchars(addslashes($row->company_name ?? ''), ENT_QUOTES); ?>')"><i
                                                                    class="ti ti-history me-2 text-primary"></i> Renewal History</a>
                                                        <?php endif; ?>
                                                        <?php if ($ai_core->aiCheckPermission('labour_license', 'delete')): ?>
                                                            <div class="dropdown-divider"></div>
                                                            <a class="dropdown-item py-2 text-danger"
                                                                href="labour_license_management.php?mode=delete&id=<?php echo $row->id; ?>"
                                                                onclick="return confirm('Delete?')"><i class="ti ti-trash me-2"></i>
                                                                Delete</a>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer bg-white border-top-0 p-3" id="paginationContainer">
                    <?php
                    ob_start();
                    if ($total_pages > 1): ?>
                        <nav>
                            <ul class="pagination pagination-sm justify-content-end mb-0">
                                <li class="page-item disabled"><a class="page-link" href="#">Previous</a></li>
                                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                    <li class="page-item <?php echo $i == 1 ? 'active' : ''; ?>">
                                        <a class="page-link" href="javascript:void(0)"
                                            onclick="loadData(<?php echo $i; ?>)"><?php echo $i; ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?php echo $total_pages <= 1 ? 'disabled' : ''; ?>"><a class="page-link"
                                        href="javascript:void(0)" onclick="loadData(2)">Next</a></li>
                            </ul>
                        </nav>
                    <?php endif;
                    echo listPagerBar(0, $limit, $total_records, ob_get_clean());
                    ?>
                </div>
            </div>

        <?php elseif ($mode == 'add' || $mode == 'edit'): ?>
            <script>
                function handleCompanyLicenseChange(select) {
                    const selectedOption = select.options[select.selectedIndex];
                    if (selectedOption && selectedOption.value !== "") {
                        const licenseNo = selectedOption.getAttribute('data-labour-license') || '';
                        const licenseInput = document.getElementById('license_number_input');
                        if (licenseInput) {
                            licenseInput.value = licenseNo;
                        }
                    } else {
                        const licenseInput = document.getElementById('license_number_input');
                        if (licenseInput) {
                            licenseInput.value = '';
                        }
                    }
                }

                // Bind to select2 change event
                window.addEventListener('DOMContentLoaded', () => {
                    const selectEl = document.getElementById('company_select_license');
                    if (selectEl) {
                        $(selectEl).on('change', function() {
                            handleCompanyLicenseChange(this);
                        });
                    }
                });
            </script>

            <div class="form-header-bar">
                <nav>
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                        <li class="breadcrumb-item"><a href="labour_license_management.php">Labour License</a></li>
                        <li class="breadcrumb-item active"><?php echo $mode == 'add' ? 'Add License' : 'Edit License'; ?>
                        </li>
                    </ol>
                </nav>
                <a href="labour_license_management.php" class="btn-back-standard">
                    <i class="ti ti-chevrons-left"></i> Back
                </a>
            </div>

            <form action="labour_license_management.php" method="POST" enctype="multipart/form-data"
                class="needs-validation" novalidate>
                <input type="hidden" name="mode" value="<?php echo $mode; ?>">
                <input type="hidden" name="id" value="<?php echo $id; ?>">

                <div class="form-card-standard">
                    <div class="row g-4">
                        <!-- License Details -->
                        <div class="col-md-3">
                            <label class="form-label">Select Company <span class="text-danger">*</span></label>
                            <select name="company_id" id="company_select_license" class="form-select select2" required
                                onchange="handleCompanyLicenseChange(this)">
                                <option value="">Select Company</option>
                                <?php foreach ($companies as $c): ?>
                                    <option value="<?php echo $c->id; ?>"
                                        data-labour-license="<?php echo htmlspecialchars($c->labour_license_number ?? ''); ?>"
                                        <?php echo ($data && isset($data->company_id) && $data->company_id == $c->id) ? 'selected' : ''; ?>>
                                        <?php echo $c->name; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">License Number <span class="text-danger">*</span></label>
                            <input type="text" name="license_number" id="license_number_input" class="form-control" required
                                value="<?php echo $data->license_number ?? ''; ?>" placeholder="Enter License Number">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">License Expiry Date <span class="text-danger">*</span></label>
                            <input type="date" name="license_date" class="form-control" required
                                value="<?php echo $data->license_date ?? date('Y-m-d'); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">License Type <span class="text-danger">*</span></label>
                            <select name="license_type" class="form-select select2-no-search" required>
                                <option value="">Select Type</option>
                                <option value="State" <?php echo ($data && isset($data->license_type) && $data->license_type == 'State') ? 'selected' : ''; ?>>State</option>
                                <option value="Central" <?php echo ($data && isset($data->license_type) && $data->license_type == 'Central') ? 'selected' : ''; ?>>Central</option>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Remark</label>
                            <input type="text" name="remarks" class="form-control"
                                value="<?php echo $data->remarks ?? ''; ?>" placeholder="Enter remarks">
                        </div>

                        <div class="col-md-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select select2-no-search">
                                <option value="Active" <?php echo ($data && isset($data->status) && $data->status == 'Active') ? 'selected' : ''; ?>>
                                    Active</option>
                                <option value="Expired" <?php echo ($data && isset($data->status) && $data->status == 'Expired') ? 'selected' : ''; ?>>Expired</option>
                                <option value="Pending" <?php echo ($data && isset($data->status) && $data->status == 'Pending') ? 'selected' : ''; ?>>Pending</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">License Attachment<span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="file" name="attachment" class="form-control" <?php echo ($mode == 'add' && (!isset($data->attachment) || empty($data->attachment))) ? 'required' : ''; ?>>
                                <?php if ($data && !empty($data->attachment)): ?>
                                    <a href="uploads/labour_licenses/<?php echo $data->attachment; ?>" target="_blank"
                                        class="input-group-text bg-soft-info text-info"><i class="ti ti-eye me-1"></i>View</a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($data && !empty($data->attachment_history) && $data->attachment_history != '[]'):
                            $history = json_decode($data->attachment_history, true);
                        ?>
                            <div class="col-md-12">
                                <h6 class="fw-bold small text-uppercase text-muted mb-3">Attachment History</h6>
                                <div class="row g-2">
                                    <?php foreach ($history as $h): ?>
                                        <div class="col-md-4">
                                            <div
                                                class="d-flex align-items-center justify-content-between p-2 border rounded-3 bg-light bg-opacity-50">
                                                <div class="d-flex align-items-center gap-2 overflow-hidden">
                                                    <i class="ti ti-file-zip text-muted"></i>
                                                    <div class="text-truncate">
                                                        <span class="d-block small text-truncate"
                                                            style="max-width: 150px;"><?php echo $h['file']; ?></span>
                                                        <span class="text-muted"
                                                            style="font-size: 10px;"><?php echo date('d M Y, h:i A', strtotime($h['replaced_on'])); ?></span>
                                                    </div>
                                                </div>
                                                <a href="uploads/labour_licenses/<?php echo $h['file']; ?>" target="_blank"
                                                    class="btn btn-sm btn-icon text-primary"><i class="ti ti-download"></i></a>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-action-btns">
                        <button type="submit" name="btn_submit" class="btn-submit-standard">
                            <i class="ti ti-device-floppy me-1"></i> Submit
                        </button>
                        <a href="labour_license_management.php" class="btn-cancel-standard">
                            Cancel
                        </a>
                    </div>
                </div>
            </form>
        <?php endif; ?>

    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-soft-success py-3">
                <h5 class="modal-title d-flex align-items-center text-success">
                    <i class="ti ti-file-import me-2 fs-20"></i>Import Licenses from CSV
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="labour_license_management.php" method="POST" enctype="multipart/form-data">
                <div class="modal-body p-4">
                    <div class="mb-4 text-center">
                        <div class="bg-light p-3 rounded-3 mb-3 border-dashed">
                            <i class="ti ti-download fs-32 text-muted mb-2"></i>
                            <p class="mb-2 small">First, download the template to ensure correct format.</p>
                            <a href="labour_license_management.php?action=download_sample"
                                class="btn btn-sm btn-white border">
                                <i class="ti ti-download me-1"></i>Download Sample Excel (XLSX)
                            </a>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Select CSV File</label>
                        <input type="file" name="import_file" class="form-control" accept=".csv" required>
                        <div class="form-text mt-2 small text-muted">
                            <i class="ti ti-info-circle me-1"></i>Make sure columns match the sample file.
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0">
                    <button type="button" class="btn btn-white border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="btn_import" class="btn btn-success px-4">
                        <i class="ti ti-check me-1"></i>Start Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
    .bg-soft-success {
        background-color: rgba(40, 199, 111, 0.1);
    }

    .text-success {
        color: #28c76f !important;
    }
</style>

<script src="assets/js/jquery-3.7.1.min.js"></script>
<script src="assets/plugins/select2/js/select2.min.js"></script>
<script>
    $(document).ready(function() {
        if ($('.select2').length > 0) {
            $('.select2').select2({
                placeholder: "Select an option",
                allowClear: true,
                width: '100%'
            });
        }
        if ($('.select2-no-search').length > 0) {
            $('.select2-no-search').select2({
                minimumResultsForSearch: -1,
                width: '100%'
            });
        }
    });

    function loadData(page = 1) {
        const filterForm = document.getElementById('filterForm');
        if (!filterForm) return;
        const formData = new FormData(filterForm);
        formData.append('ajax_fetch', '1');
        formData.append('page', page);

        fetch('labour_license_management.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    document.getElementById('tableBody').innerHTML = data.table;
                    document.getElementById('paginationContainer').innerHTML = data.pagination;
                }
            });
    }

    document.getElementById('filterForm')?.addEventListener('submit', function(e) {
        e.preventDefault();
        loadData(1);
    });

    document.getElementById('expiryMonth')?.addEventListener('change', function() {
        loadData(1);
    });

    document.getElementById('expiryYear')?.addEventListener('change', function() {
        loadData(1);
    });

    document.getElementById('resetFilterBtn')?.addEventListener('click', function() {
        const form = document.getElementById('filterForm');
        if (form) {
            form.reset();
        }
        loadData(1);
    });

    function exportData() {
        const search = document.getElementById('searchInput') ? encodeURIComponent(document.getElementById('searchInput').value.trim()) : '';
        const expiryMonth = document.getElementById('expiryMonth') ? encodeURIComponent(document.getElementById('expiryMonth').value.trim()) : '';
        const expiryYear = document.getElementById('expiryYear') ? encodeURIComponent(document.getElementById('expiryYear').value.trim()) : '';
        let url = 'labour_license_management.php?action=export_excel';
        if (search) {
            url += '&search=' + search;
        }
        if (expiryMonth) {
            url += '&expiry_month=' + expiryMonth;
        }
        if (expiryYear) {
            url += '&expiry_year=' + expiryYear;
        }
        window.location.href = url;
    }

    let timeout = null;
    document.getElementById('searchInput')?.addEventListener('keyup', function() {
        clearTimeout(timeout);
        timeout = setTimeout(() => {
            loadData(1);
        }, 500);
    });

    function formatDisplayDate(dateStr) {
        if (!dateStr || dateStr === '0000-00-00') return '-';
        const d = new Date(dateStr + 'T00:00:00');
        return isNaN(d) ? dateStr : d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function openRenewModal(id, company, currentDate) {
        document.getElementById('renew_id').value = id;
        document.getElementById('renew_entity').textContent = company;
        document.getElementById('renew_current_date').value = formatDisplayDate(currentDate);
        const newDate = document.getElementById('new_expiry_date');
        newDate.value = '';
        newDate.min = (currentDate && currentDate !== '0000-00-00') ? currentDate : '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('renewModal')).show();
    }

    function viewRenewHistory(id, company) {
        const body = document.getElementById('historyBody');
        document.getElementById('history_entity').textContent = company;
        body.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">Loading...</td></tr>';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('renewHistoryModal')).show();

        $.post('labour_license_management.php', { ajax_renew_history: 1, id: id }, function (res) {
            if (res.status !== 'success') {
                body.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-danger">' + res.message + '</td></tr>';
                return;
            }
            if (!res.history.length) {
                body.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted">No renewal history found.</td></tr>';
                return;
            }
            body.innerHTML = res.history.map((h, i) => `
                <tr>
                    <td class="ps-4">${i + 1}</td>
                    <td>${h.old_expiry_date}</td>
                    <td><span class="text-success fw-semibold">${h.new_expiry_date}</span></td>
                    <td>${h.remarks || '-'}</td>
                    <td>${h.renewed_by}</td>
                    <td class="pe-4">${h.renewed_on}</td>
                </tr>`).join('');
        }, 'json');
    }
</script>

<!-- Renew Modal -->
<div class="modal fade" id="renewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-soft-success py-3">
                <h5 class="modal-title d-flex align-items-center text-success">
                    <i class="ti ti-refresh me-2 fs-20"></i>Renew Labour License
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="labour_license_management.php" method="POST">
                <input type="hidden" name="renew_id" id="renew_id">
                <div class="modal-body p-4">
                    <p class="mb-3"><span class="text-muted">Company:</span> <strong id="renew_entity"></strong></p>
                    <div class="mb-3">
                        <label class="form-label">Current License Date</label>
                        <input type="text" id="renew_current_date" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New License Date <span class="text-danger">*</span></label>
                        <input type="date" name="new_expiry_date" id="new_expiry_date" class="form-control" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Remarks</label>
                        <input type="text" name="renew_remarks" class="form-control" placeholder="Optional">
                    </div>
                </div>
                <div class="modal-footer bg-light border-0">
                    <button type="button" class="btn btn-white border" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="btn_renew" class="btn btn-success px-4">
                        <i class="ti ti-check me-1"></i>Renew
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Renewal History Modal -->
<div class="modal fade" id="renewHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header py-3">
                <h5 class="modal-title d-flex align-items-center">
                    <i class="ti ti-history me-2 fs-20"></i>Renewal History - <span id="history_entity" class="ms-1"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-4">#</th>
                                <th>Old Date</th>
                                <th>New Date</th>
                                <th>Remarks</th>
                                <th>Renewed By</th>
                                <th class="pe-4">Renewed On</th>
                            </tr>
                        </thead>
                        <tbody id="historyBody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>