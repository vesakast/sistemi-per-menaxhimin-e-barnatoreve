<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Metoda nuk lejohet.');
}

verify_csrf();
$notificationId = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);
$role = (string) $current_role;
$targets = $role === 'admin' ? ['admin', 'te_gjithe'] : [$role, 'te_gjithe'];
$returnPage = basename((string) ($_POST['return_page'] ?? 'dashboard.php'));
$allowedPages = array_keys($pagePermissions);
if (!in_array($returnPage, $allowedPages, true) || $returnPage === 'notification_read.php') {
    $returnPage = 'dashboard.php';
}

if ($notificationId && $notificationId > 0) {
    $visible = $pdo->prepare(
        'SELECT id FROM me_admin_njoftimet
         WHERE id=? AND roli_target IN (?,?) AND (perdorues_id IS NULL OR perdorues_id=?) LIMIT 1'
    );
    $visible->execute([$notificationId, $targets[0], $targets[1], $current_user_id]);
    if ($visible->fetchColumn()) {
        $markRead = $pdo->prepare(
            'INSERT INTO me_admin_njoftimet_lexuara (njoftim_id,perdorues_id,pare_at,mbyllur_at)
             VALUES (?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE pare_at=COALESCE(pare_at,NOW()),mbyllur_at=NOW()'
        );
        $markRead->execute([$notificationId, $current_user_id]);
    }
}

redirect('/admin/' . $returnPage);
