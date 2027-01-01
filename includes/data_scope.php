<?php

/**
 * Record visibility:
 * - admin: every branch
 * - branch: only that branch
 * - employee: only records created by that employee
 */

function dataScopeUserType()
{
    return $_SESSION['user_type'] ?? '';
}

function dataScopeIsAdmin()
{
    return dataScopeUserType() === 'admin';
}

function dataScopeUserId()
{
    return intval($_SESSION['id'] ?? 0);
}

function dataScopeBranchName()
{
    return trim((string) ($_SESSION['branch'] ?? ''));
}

function dataScopeBranchIsAll()
{
    $branch = dataScopeBranchName();
    return $branch !== '' && strtolower($branch) === 'all';
}

function dataScopeBranchId()
{
    global $ai_db;

    $branch = dataScopeBranchName();
    if ($branch === '' || strtolower($branch) === 'all') {
        return 0;
    }

    $branch_esc = addslashes($branch);
    $row = $ai_db->aiGetQueryObj("SELECT id FROM tbl_branches WHERE LOWER(name)=LOWER('$branch_esc') LIMIT 1");
    return !empty($row) ? intval($row[0]->id) : 0;
}

function dataScopeCreatedBySql($alias = '', $column = 'created_by')
{
    $user_id = dataScopeUserId();
    if ($user_id <= 0) {
        return '1=0';
    }
    $prefix = $alias !== '' ? $alias . '.' : '';
    return $prefix . $column . " = '" . $user_id . "'";
}

function dataScopeOfficeBranchSql($column = 'office_branch')
{
    $branch = dataScopeBranchName();
    if ($branch === '' || strtolower($branch) === 'all') {
        return '1=0';
    }

    $branch_esc = addslashes($branch);
    $parts = ["LOWER(TRIM($column)) = LOWER(TRIM('$branch_esc'))"];
    $branch_id = dataScopeBranchId();
    if ($branch_id > 0) {
        $parts[] = "$column = '$branch_id'";
    }

    return '(' . implode(' OR ', $parts) . ')';
}

function dataScopeDenySql()
{
    return ' AND 1=0';
}

/**
 * Company dropdown / lookup:
 * - admin: all companies
 * - branch with All: all companies
 * - branch / employee: only companies of the logged-in branch
 */
function dataScopeCompanyWhere($alias = '')
{
    if (dataScopeIsAdmin()) {
        return '';
    }

    if (dataScopeUserType() === 'branch' && dataScopeBranchIsAll()) {
        return '';
    }

    if (dataScopeUserType() === 'branch' || dataScopeUserType() === 'employee') {
        $column = ($alias !== '' ? $alias . '.' : '') . 'office_branch';
        $branchSql = dataScopeOfficeBranchSql($column);
        if ($branchSql === '' || $branchSql === '1=0') {
            return dataScopeDenySql();
        }
        return ' AND ' . $branchSql;
    }

    return dataScopeDenySql();
}

function dataScopeCompanyBelongsToUserBranch($office_branch)
{
    if (dataScopeIsAdmin()) {
        return true;
    }

    if (dataScopeUserType() === 'branch' && dataScopeBranchIsAll()) {
        return true;
    }

    if (dataScopeUserType() !== 'branch' && dataScopeUserType() !== 'employee') {
        return false;
    }

    $office_branch = trim((string) $office_branch);
    $branch = dataScopeBranchName();
    if ($branch === '' || strtolower($branch) === 'all' || $office_branch === '') {
        return false;
    }

    if (strcasecmp($office_branch, $branch) === 0) {
        return true;
    }

    $branch_id = dataScopeBranchId();
    return $branch_id > 0 && (string) $office_branch === (string) $branch_id;
}

function dataScopeFindCompany($company_id = 0, $company_name = '', $company_code = '')
{
    global $ai_db;

    $company_id = intval($company_id);
    if ($company_id > 0) {
        $row = $ai_db->aiGetQueryObj("SELECT id, company_name, company_code, office_branch FROM tbl_vendors_companies WHERE id='$company_id' LIMIT 1");
        return $row[0] ?? null;
    }

    $company_code = trim((string) $company_code);
    if ($company_code !== '') {
        $code_esc = addslashes($company_code);
        $row = $ai_db->aiGetQueryObj("SELECT id, company_name, company_code, office_branch FROM tbl_vendors_companies WHERE company_code='$code_esc' LIMIT 1");
        if (!empty($row)) {
            return $row[0];
        }
    }

    $company_name = trim((string) $company_name);
    if ($company_name !== '') {
        $name_esc = addslashes($company_name);
        $scope = dataScopeCompanyWhere();
        $row = $ai_db->aiGetQueryObj("SELECT id, company_name, company_code, office_branch FROM tbl_vendors_companies WHERE company_name='$name_esc' $scope LIMIT 1");
        return $row[0] ?? null;
    }

    return null;
}

function dataScopeRequireCompany($redirect_url, $message, $company_id = 0, $company_name = '', $company_code = '')
{
    global $ai_core;

    if (dataScopeIsAdmin() || (dataScopeUserType() === 'branch' && dataScopeBranchIsAll())) {
        return dataScopeFindCompany($company_id, $company_name, $company_code);
    }

    $company = dataScopeFindCompany($company_id, $company_name, $company_code);
    if (!$company || !dataScopeCompanyBelongsToUserBranch($company->office_branch ?? '')) {
        $_SESSION['error'] = $message;
        $ai_core->aiGoPage($redirect_url);
        exit;
    }

    return $company;
}

/**
 * Consumer dropdown / lookup:
 * - admin: all consumers
 * - branch with All: all consumers
 * - branch / employee: only consumers of the logged-in branch
 */
function dataScopeConsumerWhere($alias = '')
{
    if (dataScopeIsAdmin()) {
        return '';
    }

    if (dataScopeUserType() === 'branch' && dataScopeBranchIsAll()) {
        return '';
    }

    if (dataScopeUserType() === 'branch' || dataScopeUserType() === 'employee') {
        $column = ($alias !== '' ? $alias . '.' : '') . 'office_branch';
        $branchSql = dataScopeOfficeBranchSql($column);
        if ($branchSql === '' || $branchSql === '1=0') {
            return dataScopeDenySql();
        }
        return ' AND ' . $branchSql;
    }

    return dataScopeDenySql();
}

function dataScopeFindConsumer($consumer_id = 0)
{
    global $ai_db;

    $consumer_id = intval($consumer_id);
    if ($consumer_id <= 0) {
        return null;
    }

    $row = $ai_db->aiGetQueryObj("SELECT id, name, office_branch FROM tbl_vendors_consumers WHERE id='$consumer_id' LIMIT 1");
    return $row[0] ?? null;
}

function dataScopeRequireConsumer($redirect_url, $message, $consumer_id = 0)
{
    global $ai_core;

    if (dataScopeIsAdmin() || (dataScopeUserType() === 'branch' && dataScopeBranchIsAll())) {
        return dataScopeFindConsumer($consumer_id);
    }

    $consumer = dataScopeFindConsumer($consumer_id);
    if (!$consumer || !dataScopeCompanyBelongsToUserBranch($consumer->office_branch ?? '')) {
        $_SESSION['error'] = $message;
        $ai_core->aiGoPage($redirect_url);
        exit;
    }

    return $consumer;
}

function dataScopeRequireRow($table, $id, $where_sql, $redirect_url, $message)
{
    global $ai_db, $ai_core;
    $id = intval($id);
    if ($id <= 0) {
        return;
    }
    $row = $ai_db->aiGetQueryObj("SELECT id FROM $table WHERE id='$id' $where_sql LIMIT 1");
    if (empty($row)) {
        $_SESSION['error'] = $message;
        $ai_core->aiGoPage($redirect_url);
        exit;
    }
}

function dataScopeEmployeeOrBranchWhere($alias, $branchSql)
{
    if (dataScopeIsAdmin()) {
        return '';
    }

    if (dataScopeUserType() === 'employee') {
        return ' AND ' . dataScopeCreatedBySql($alias);
    }

    if (dataScopeUserType() === 'branch') {
        if (dataScopeBranchIsAll()) {
            return '';
        }
        if ($branchSql === '' || $branchSql === '1=0') {
            return dataScopeDenySql();
        }
        return ' AND ' . $branchSql;
    }

    return dataScopeDenySql();
}
