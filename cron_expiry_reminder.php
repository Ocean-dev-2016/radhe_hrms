<?php

/**
 * Cron Job / Manual URL Runner for Expiry Reminder Emails (DSC + Stability Certificate)
 *
 * Schedule (based on days left until expiry):
 *   30, 23, 16 days left -> weekly reminder
 *   7 to 0 days left     -> daily reminder
 *
 * Run once per day.
 * Access via Browser URL:
 * http://localhost/arti/radhe_hrms/cron_expiry_reminder.php?token=radhe_expiry_reminder_2026
 */

$is_cli = (php_sapi_name() === 'cli');
$token = $_GET['token'] ?? '';
$cron_token = 'radhe_expiry_reminder_2026';

if (!$is_cli && $token !== $cron_token) {
    die("Access denied. Invalid or missing security token.");
}

@set_time_limit(600);
ignore_user_abort(true);

include_once __DIR__ . '/root/config.php';
require_once __DIR__ . '/root/ai_core/class.mailer.php';

$lock_file = __DIR__ . '/expiry_reminder_cron.lock';
$lock_fp = @fopen($lock_file, 'c');
if ($lock_fp && !flock($lock_fp, LOCK_EX | LOCK_NB)) {
    echo "Another expiry reminder process is already running. Skipping this run.";
    @fclose($lock_fp);
    exit;
}

foreach (['dsc_id', 'stability_id'] as $col) {
    if (empty($ai_db->aiGetQueryObj("SHOW COLUMNS FROM `tbl_renewal_logs` LIKE '$col'"))) {
        $ai_db->aiQuery("ALTER TABLE `tbl_renewal_logs` ADD COLUMN `$col` INT(11) DEFAULT NULL AFTER `id`");
    }
}

if (empty($ai_db->aiGetQueryObj("SHOW COLUMNS FROM `tbl_stability` LIKE 'expiry_date'"))) {
    $ai_db->aiQuery("ALTER TABLE `tbl_stability` ADD COLUMN `expiry_date` DATE DEFAULT NULL AFTER `stability_date`");
}

$weekly_days = [30, 23, 16];
$daily_from_days = 7;
$office_email = 'radheconsultancy17@yahoo.com';
$office_phone_dsc = '+919913014575';
$office_phone_stability = '+918154014575';

$mailer = new RadheMailer();
$today = date('Y-m-d');

/**
 * Each row must have: id, name, email, expiry, days_left.
 * $build_mail($row, $days_text, $expiry_fmt) returns [subject, message].
 */
function sendExpiryReminders($list, $policy_type, $id_col, $build_mail)
{
    global $ai_db, $mailer, $office_email, $weekly_days, $daily_from_days, $today;

    $stats = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

    foreach ((array) $list as $row) {
        $days_left = (int) $row->days_left;

        if (!in_array($days_left, $weekly_days) && $days_left > $daily_from_days) {
            continue;
        }

        $record_id = (int) $row->id;
        $email_esc = addslashes(trim($row->email));
        $expiry = $row->expiry;

        $already = $ai_db->aiGetQueryObj("
            SELECT id FROM tbl_renewal_logs
            WHERE policy_type = '$policy_type' AND $id_col = '$record_id'
              AND expiry_date = '$expiry' AND DATE(sent_date) = '$today'
            LIMIT 1
        ");
        if (!empty($already)) {
            $stats['skipped']++;
            continue;
        }

        $expiry_fmt = date('d M Y', strtotime($expiry));
        $days_text = $days_left === 0 ? 'expires today' : "{$days_left} day(s) left";
        [$subject, $message] = $build_mail($row, $days_text, $expiry_fmt);

        $ok = $mailer->sendMail([trim($row->email), $office_email], $subject, $message);
        $status = $ok ? 'Successful' : 'Failed';
        $ok ? $stats['sent']++ : $stats['failed']++;

        $name_esc = addslashes($row->name ?? '');
        $ai_db->aiQuery("INSERT INTO tbl_renewal_logs SET
            $id_col = '$record_id',
            policy_type = '$policy_type',
            client_name = '$name_esc',
            client_email = '$email_esc',
            reminder_type = 'EMAIL',
            status = '$status',
            expiry_date = '$expiry'");
    }

    return $stats;
}

// ---------- DSC ----------
$dsc_list = $ai_db->aiGetQueryObj("
    SELECT d.id, d.entity_name AS name, d.certification_name, d.email,
           d.dsc_date AS expiry,
           DATEDIFF(d.dsc_date, '$today') AS days_left
    FROM tbl_dsc d
    WHERE d.dsc_date IS NOT NULL AND d.dsc_date != '0000-00-00'
      AND d.email IS NOT NULL AND d.email != ''
      AND DATEDIFF(d.dsc_date, '$today') BETWEEN 0 AND 30
      AND EXISTS (
          SELECT 1 FROM tbl_vendors_companies c
          WHERE TRIM(c.company_name) = TRIM(d.entity_name)
            AND TRIM(c.email) = TRIM(d.email)
            AND c.status = 'active'
      )
");

$dsc_stats = sendExpiryReminders($dsc_list, 'DSC', 'dsc_id', function ($row, $days_text, $expiry_fmt) use ($office_phone_dsc) {
    $entity = htmlspecialchars($row->name ?? '');
    $cert = htmlspecialchars($row->certification_name ?? '');
    $subject = "DSC Expiry Reminder - {$row->certification_name} ({$days_text})";
    $message = "Dear {$entity},<br><br>"
        . "This is a reminder that the Digital Signature Certificate (DSC) of <b>{$cert}</b> "
        . "will expire on <b>{$expiry_fmt}</b> ({$days_text}).<br><br>"
        . "Please contact us at the earliest to renew your DSC.<br><br>"
        . "Regards,<br>Radhe Consultancy<br>". $office_phone_dsc;
    return [$subject, $message];
});

// ---------- Stability Certificate ----------
// Must stay in sync with stabilityExpiryDate() in stability_management.php
$expiry_sql = "IF(expiry_date IS NOT NULL AND expiry_date != '0000-00-00', expiry_date, DATE_SUB(DATE_ADD(stability_date, INTERVAL 5 YEAR), INTERVAL 1 DAY))";

$stability_list = $ai_db->aiGetQueryObj("
    SELECT id, name, email, expiry, days_left FROM (
        SELECT id, company_name AS name, email,
               $expiry_sql AS expiry,
               DATEDIFF($expiry_sql, '$today') AS days_left
        FROM tbl_stability
        WHERE ((expiry_date IS NOT NULL AND expiry_date != '0000-00-00')
               OR (stability_date IS NOT NULL AND stability_date != '0000-00-00'))
          AND email IS NOT NULL AND email != ''
    ) s
    WHERE days_left BETWEEN 0 AND 30
");

$stability_stats = sendExpiryReminders($stability_list, 'Stability', 'stability_id', function ($row, $days_text, $expiry_fmt) use ($office_phone_stability) {
    $company = htmlspecialchars($row->name ?? '');
    $subject = "Stability Certificate Expiry Reminder - {$row->name} ({$days_text})";
    $message = "Dear {$company},<br><br>"
        . "This is a reminder that your <b>Stability Certificate</b> "
        . "will expire on <b>{$expiry_fmt}</b> ({$days_text}).<br><br>"
        . "Please contact us at the earliest to renew your Stability Certificate.<br><br>"
        . "Regards,<br>Radhe Consultancy <br>". $office_phone_stability;
    return [$subject, $message];
});

if ($lock_fp) {
    flock($lock_fp, LOCK_UN);
    fclose($lock_fp);
}

echo "Expiry reminder run complete.<br>\n"
    . "DSC - Sent: {$dsc_stats['sent']}, Failed: {$dsc_stats['failed']}, Already sent today: {$dsc_stats['skipped']}<br>\n"
    . "Stability - Sent: {$stability_stats['sent']}, Failed: {$stability_stats['failed']}, Already sent today: {$stability_stats['skipped']}";
