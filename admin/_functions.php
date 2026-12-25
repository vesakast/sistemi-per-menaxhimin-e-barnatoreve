<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/db.php';
require_once dirname(__DIR__) . '/web/_design.php';
require_once __DIR__ . '/_delivery_calendar.php';
require_once dirname(__DIR__) . '/lib/business_rules.php';

function tracking_rate_allowed(PDO $pdo, string $ip, int $limit = 10, string $scope = 'public-order-tracking'): bool
{
    $bucket = hash('sha256', $scope . '|' . $ip);
    $query = $pdo->prepare(
        "INSERT INTO me_tracking_rate_limits (bucket_hash,window_started,request_count)
         VALUES (?,NOW(),1) ON DUPLICATE KEY UPDATE
         request_count=IF(window_started<DATE_SUB(NOW(),INTERVAL 1 MINUTE),1,request_count+1),
         window_started=IF(window_started<DATE_SUB(NOW(),INTERVAL 1 MINUTE),NOW(),window_started)"
    );
    $query->execute([$bucket]);
    $count = $pdo->prepare('SELECT request_count FROM me_tracking_rate_limits WHERE bucket_hash=?');
    $count->execute([$bucket]);
    return (int) $count->fetchColumn() <= $limit;
}

function send_store_email(string $recipient, string $subject, string $html): bool
{
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    $host=app_env('SMTP_HOST'); $user=app_env('SMTP_USER'); $password=app_env('SMTP_PASSWORD');
    if ($host===''||$user===''||$password===''||!is_file($autoload)) { error_log('HerbaBloom mail unavailable: configure SMTP and Composer dependencies.'); return false; }
    require_once $autoload;
    try { $mail=new PHPMailer\PHPMailer\PHPMailer(true); $mail->isSMTP(); $mail->Host=$host; $mail->SMTPAuth=true; $mail->Username=$user; $mail->Password=$password; $mail->SMTPSecure=PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS; $mail->Port=(int)app_env('SMTP_PORT','587'); $mail->CharSet='UTF-8'; $mail->setFrom(app_env('SMTP_FROM',$user),'HerbaBloom'); $mail->addAddress($recipient); $mail->isHTML(true); $mail->Subject=$subject; $mail->Body=$html; $mail->AltBody=trim(strip_tags(str_replace(['<br>','<br/>','<br />'],"\n",$html))); $mail->send(); return true; }
    catch(Throwable $exception) { error_log('HerbaBloom email failed: '.$exception->getMessage()); return false; }
}

function notify_recalled_batch_customers(PDO $pdo, int $recallId, int $batchId, string $product, string $batch, string $reason): void
{
    $query=$pdo->prepare("SELECT DISTINCT o.id,o.klient_id,o.email FROM me_stoku_levizjet l JOIN me_porosite_online o ON o.id=l.porosia_id WHERE l.batch_id=? AND l.lloji='shitje' AND l.sasia<0 AND o.statusi='Dorëzuar'");
    $query->execute([$batchId]);
    $insert=$pdo->prepare('INSERT IGNORE INTO me_customer_recall_notices (recall_id,porosia_id,klient_id,email,channel) VALUES (?,?,?,?,?)');
    foreach($query->fetchAll() as $order) {
        $email=filter_var($order['email']??'',FILTER_VALIDATE_EMAIL)?(string)$order['email']:null;
        if($email===null) { $insert->execute([$recallId,$order['id'],$order['klient_id'],$email,'manual']); continue; }
        $body='<p>Na kontaktojmë për porosinë tënde HerbaBloom. Produkti <strong>'.e($product).'</strong>, loti <strong>'.e($batch).'</strong>, është përfshirë në njoftim sigurie.</p><p>Arsyeja: '.e($reason).'. Ndalo përdorimin dhe kontakto farmacinë për udhëzime.</p>';
        if(send_store_email($email,'Njoftim sigurie për një produkt të porosisë HerbaBloom',$body)) { $insert->execute([$recallId,$order['id'],$order['klient_id'],$email,'email']); }
        else { $insert->execute([$recallId,$order['id'],$order['klient_id'],$email,'manual']); }
    }
}

function ensure_order_invoice_number(PDO $pdo, int $orderId): string
{
    $number='HB-' . date('Ymd') . '-' . str_pad((string)$orderId,6,'0',STR_PAD_LEFT);
    $pdo->prepare('UPDATE me_porosite_online SET fatura_nr=? WHERE id=? AND fatura_nr IS NULL')->execute([$number,$orderId]);
    $query=$pdo->prepare('SELECT fatura_nr FROM me_porosite_online WHERE id=?'); $query->execute([$orderId]);
    return (string)$query->fetchColumn();
}

function record_cash_on_delivery_payment(PDO $pdo, int $orderId, ?int $userId, string $note = 'Pagesa u pranua gjatë dorëzimit'): void
{
    $query=$pdo->prepare('SELECT totali,statusi_pageses FROM me_porosite_online WHERE id=? FOR UPDATE'); $query->execute([$orderId]); $order=$query->fetch();
    if(!$order||$order['statusi_pageses']==='Paguar') { return; }
    $sum=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN lloji='mbledhje' THEN shuma ELSE -shuma END),0) FROM me_pagesa_regjistri WHERE porosia_id=?");$sum->execute([$orderId]);$balance=max(0.0,(float)$order['totali']-(float)$sum->fetchColumn());
    if($balance>0){$pdo->prepare("INSERT INTO me_pagesa_regjistri (porosia_id,shuma,menyra,regjistruar_nga,shenim) VALUES (?,?,'Cash në dorëzim',?,?)")->execute([$orderId,$balance,$userId,$note]);}
    $pdo->prepare("UPDATE me_porosite_online SET statusi_pageses='Paguar' WHERE id=?")->execute([$orderId]);
}

function admin_store_uploaded_image(mixed $file): ?string
{
    if ($file === null) {
        return null;
    }
    if (!is_array($file)) {
        throw new DomainException('Skedari i fotografisë nuk është i vlefshëm.');
    }

    $uploadError = filter_var($file['error'] ?? UPLOAD_ERR_NO_FILE, FILTER_VALIDATE_INT);
    if ($uploadError === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($uploadError !== UPLOAD_ERR_OK) {
        $message = match ($uploadError) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Fotografia tejkalon madhësinë e lejuar.',
            UPLOAD_ERR_PARTIAL => 'Ngarkimi i fotografisë nuk përfundoi. Provojeni përsëri.',
            default => 'Fotografia nuk u ngarkua. Provojeni përsëri.',
        };
        throw new DomainException($message);
    }

    $temporaryPath = $file['tmp_name'] ?? null;
    if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
        throw new DomainException('Skedari i fotografisë nuk u pranua si ngarkim i vlefshëm.');
    }

    $fileSize = filesize($temporaryPath);
    if (!is_int($fileSize) || $fileSize < 1 || $fileSize > 8 * 1024 * 1024) {
        throw new DomainException('Fotografia duhet të jetë maksimumi 8 MB.');
    }

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
    ];
    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $imageInfo = getimagesize($temporaryPath);
    if (!is_string($mimeType) || !isset($allowedTypes[$mimeType])
        || $imageInfo === false || ($imageInfo['mime'] ?? '') !== $mimeType) {
        throw new DomainException('Përdorni fotografi të vlefshme JPG, PNG, WebP ose AVIF.');
    }

    $width = (int) ($imageInfo[0] ?? 0);
    $height = (int) ($imageInfo[1] ?? 0);
    if ($width < 1 || $height < 1 || $width > 12000 || $height > 12000
        || $width * $height > 40000000) {
        throw new DomainException('Përmasat e fotografisë janë tepër të mëdha.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
    $destination = dirname(__DIR__) . '/web-images/' . $filename;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        error_log('HerbaBloom could not store uploaded image in web-images.');
        throw new DomainException('Fotografia nuk u ruajt. Kontrolloni dosjen web-images dhe provoni përsëri.');
    }

    return 'web-images/' . $filename;
}

function admin_store_uploaded_media(mixed $file): ?string
{
    if ($file === null) {
        return null;
    }
    if (!is_array($file)) {
        throw new DomainException('Skedari i medias nuk është i vlefshëm.');
    }

    $uploadError = filter_var($file['error'] ?? UPLOAD_ERR_NO_FILE, FILTER_VALIDATE_INT);
    if ($uploadError === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($uploadError !== UPLOAD_ERR_OK) {
        $message = match ($uploadError) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Skedari tejkalon madhësinë e lejuar nga serveri.',
            UPLOAD_ERR_PARTIAL => 'Ngarkimi i skedarit nuk përfundoi. Provojeni përsëri.',
            default => 'Skedari nuk u ngarkua. Provojeni përsëri.',
        };
        throw new DomainException($message);
    }

    $temporaryPath = $file['tmp_name'] ?? null;
    if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
        throw new DomainException('Skedari nuk u pranua si ngarkim i vlefshëm.');
    }

    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    $imageTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/avif'];
    if (is_string($mimeType) && in_array($mimeType, $imageTypes, true)) {
        return admin_store_uploaded_image($file);
    }

    $allowedVideos = ['video/mp4' => 'mp4', 'video/webm' => 'webm'];
    if (!is_string($mimeType) || !isset($allowedVideos[$mimeType])) {
        throw new DomainException('Përdorni fotografi JPG, PNG, WebP, AVIF ose video MP4/WebM.');
    }

    $fileSize = filesize($temporaryPath);
    if (!is_int($fileSize) || $fileSize < 1 || $fileSize > 50 * 1024 * 1024) {
        throw new DomainException('Videoja duhet të jetë maksimumi 50 MB.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowedVideos[$mimeType];
    $destination = dirname(__DIR__) . '/web-images/' . $filename;
    if (!move_uploaded_file($temporaryPath, $destination)) {
        error_log('HerbaBloom could not store uploaded video in web-images.');
        throw new DomainException('Videoja nuk u ruajt. Kontrolloni dosjen web-images dhe provoni përsëri.');
    }

    return 'web-images/' . $filename;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

function audit_log(PDO $pdo, string $action, array $context = []): void
{
    $statement = $pdo->prepare(
        'INSERT INTO me_audit_log (perdorues_id, perdoruesi, veprimi, ip)
         VALUES (:user_id, :username, :action, :ip)'
    );
    $statement->execute([
        'user_id' => $_SESSION['user_id'] ?? null,
        'username' => substr((string) ($_SESSION['username'] ?? 'system'), 0, 50),
        'action' => $action,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);

    $replay = $pdo->prepare(
        'INSERT INTO me_activity_replay
         (user_id, username, action, module, object_type, object_id, before_json, after_json, ip)
         VALUES (:user_id, :username, :action, :module, :object_type, :object_id, :before_json, :after_json, :ip)'
    );
    $replay->execute([
        'user_id' => $_SESSION['user_id'] ?? null,
        'username' => substr((string) ($_SESSION['username'] ?? 'system'), 0, 50),
        'action' => $action,
        'module' => isset($context['module']) ? substr((string) $context['module'], 0, 50) : 'admin',
        'object_type' => isset($context['object_type']) ? substr((string) $context['object_type'], 0, 60) : null,
        'object_id' => isset($context['object_id']) ? (int) $context['object_id'] : null,
        'before_json' => isset($context['before']) ? json_encode(safe_audit_snapshot($context['before']), JSON_INVALID_UTF8_SUBSTITUTE) : null,
        'after_json' => isset($context['after']) ? json_encode(safe_audit_snapshot($context['after']), JSON_INVALID_UTF8_SUBSTITUTE) : null,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}

function safe_audit_snapshot(array $snapshot): array
{
    $safe = [];
    foreach (array_slice($snapshot, 0, 50, true) as $key => $value) {
        $name = strtolower((string) $key);
        if (preg_match('/password|fjalekalim|otp|token|secret|hash|csrf|credential|email|phone|telefon|address|adresa/i', $name)) {
            continue;
        }
        if (is_array($value)) {
            $safe[$key] = safe_audit_snapshot($value);
        } elseif (is_string($value)) {
            $safe[$key] = function_exists('mb_substr') ? mb_substr($value, 0, 1000, 'UTF-8') : substr($value, 0, 1000);
        } elseif (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
            $safe[$key] = $value;
        }
    }
    return $safe;
}

function insert_admin_notification(PDO $pdo, string $kind, string $title, string $message, string $target = 'te_gjithe', ?string $refType = null, ?int $refId = null): void
{
    try {
        $statement = $pdo->prepare(
            'INSERT INTO me_admin_njoftimet (lloji,titulli,mesazhi,roli_target,ref_tipi,ref_id)
             VALUES (?,?,?,?,?,?)'
        );
        $statement->execute([$kind, $title, $message, $target, $refType, $refId]);
    } catch (PDOException $exception) {
        $mysqlCode = (int) ($exception->errorInfo[1] ?? 0);
        if ($mysqlCode === 1146) {
            error_log('HerbaBloom notification table is missing; order processing continues: ' . $exception->getMessage());
            return;
        }
        if ($mysqlCode !== 1054) {
            throw $exception;
        }
        error_log('HerbaBloom notification insert using legacy columns: ' . $exception->getMessage());
        $legacy = $pdo->prepare(
            'INSERT INTO me_admin_njoftimet (lloji,titulli,mesazhi) VALUES (?,?,?)'
        );
        try {
            $legacy->execute([$kind, $title, $message]);
        } catch (PDOException $legacyException) {
            if ((int) ($legacyException->errorInfo[1] ?? 0) !== 1146) {
                throw $legacyException;
            }
            error_log('HerbaBloom legacy notification table is missing; order processing continues: ' . $legacyException->getMessage());
        }
    }
}

function sync_dashboard_stock_notifications(PDO $pdo, array $stockAlerts): void
{
    $activeIds = [];
    $lastState = $pdo->prepare(
        'SELECT lloji,mesazhi FROM me_admin_njoftimet
         WHERE ref_tipi=? AND ref_id=? ORDER BY id DESC LIMIT 1'
    );
    $insert = $pdo->prepare(
        'INSERT INTO me_admin_njoftimet (lloji,titulli,mesazhi,roli_target,ref_tipi,ref_id)
         VALUES (?,?,?,?,?,?)'
    );
    foreach ($stockAlerts as $alert) {
        $productId = (int) $alert['id'];
        $activeIds[$productId] = true;
        $expiry = (string) ($alert['skadenca_me_e_afert'] ?? '');
        $stockState = (string) $alert['statusi_stokut'];
        $stateParts = [];
        if ((int) $alert['stoku_aktual'] <= (int) $alert['stoku_minimal']) {
            $stateParts[] = $stockState === 'Pa stok' ? 'pa stok' : 'nën minimum';
        }
        if ($expiry !== '') {
            $stateParts[] = 'me skadencë më të afërt më ' . $expiry;
        }
        $message = (string) $alert['emri'] . ' është ' . implode(' dhe ', $stateParts) . '.';
        $lastState->execute(['dashboard_stock', $productId]);
        $previous = $lastState->fetch();
        if ($previous && $previous['lloji'] === 'stock' && $previous['mesazhi'] === $message) {
            continue;
        }
        $insert->execute(['stock', 'Kontrollo stokun', $message, 'te_gjithe', 'dashboard_stock', $productId]);
    }

    $latestAlerts = $pdo->query(
        "SELECT n.ref_id,n.lloji,n.mesazhi FROM me_admin_njoftimet n
         INNER JOIN (SELECT ref_id,MAX(id) AS latest_id FROM me_admin_njoftimet
                     WHERE ref_tipi='dashboard_stock' GROUP BY ref_id) latest ON latest.latest_id=n.id"
    )->fetchAll();
    foreach ($latestAlerts as $previous) {
        $productId = (int) $previous['ref_id'];
        if ($previous['lloji'] !== 'stock' || isset($activeIds[$productId])) {
            continue;
        }
        $insert->execute([
            'stock_resolved',
            'Alarmi i stokut u zgjidh',
            'Gjendja u përmirësua: ' . (string) $previous['mesazhi'],
            'te_gjithe',
            'dashboard_stock',
            $productId,
        ]);
    }
}

function hb_action_scroll_head_guard(): void
{
    echo <<<'HTML'
<script>
(() => {
    const now = Date.now();
    const keys = [
        ['herbabloom:action-scroll', 120_000],
        ['herbabloom:return-scroll', 15 * 60 * 1000],
    ];

    try {
        const pending = keys.some(([key, maxAge]) => {
            const saved = JSON.parse(sessionStorage.getItem(key) || 'null');
            const savedAt = Number(saved?.savedAt);
            return saved
                && saved.path === window.location.pathname
                && Number.isFinite(Number(saved.y))
                && Number.isFinite(savedAt)
                && savedAt <= now
                && now - savedAt <= maxAge;
        });
        if (!pending) {
            return;
        }

        const root = document.documentElement;
        const previousVisibility = {
            value: root.style.getPropertyValue('visibility'),
            priority: root.style.getPropertyPriority('visibility'),
        };
        const previousScrollRestoration = history.scrollRestoration;
        history.scrollRestoration = 'manual';
        root.style.setProperty('visibility', 'hidden', 'important');
        window.__hbActionScrollGuard = { previousVisibility };

        document.addEventListener('DOMContentLoaded', () => {
            const guard = window.__hbActionScrollGuard;
            if (!guard) {
                return;
            }
            if (guard.previousVisibility.value) {
                root.style.setProperty(
                    'visibility',
                    guard.previousVisibility.value,
                    guard.previousVisibility.priority
                );
            } else {
                root.style.removeProperty('visibility');
            }
            delete window.__hbActionScrollGuard;
        }, { once: true });

        window.addEventListener('pageshow', () => {
            window.setTimeout(() => {
                history.scrollRestoration = previousScrollRestoration;
            }, 500);
        }, { once: true });
    } catch (error) {
        console.warn('HerbaBloom could not prepare scroll restoration before rendering.', error);
    }
})();
</script>
HTML;
}

function admin_header(string $title): void
{
    $pageTitle = e($title);
    $notificationItems = [];
    $notificationCount = 0;
    $notificationsUnavailable = false;
    $role = (string) ($_SESSION['role'] ?? 'admin');
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    try {
        if ($userId > 0 && in_array($role, ['admin', 'farmacist', 'kurier'], true)) {
            $targets = $role === 'admin' ? ['admin', 'te_gjithe'] : [$role, 'te_gjithe'];
            $orderOnly = $role === 'kurier' ? " AND n.lloji = 'porosi'" : '';
            $notificationQuery = $GLOBALS['pdo']->prepare(
                'SELECT n.id,n.lloji,n.titulli,n.mesazhi,n.data_krijimit
                 FROM me_admin_njoftimet n
                 LEFT JOIN me_admin_njoftimet_lexuara r ON r.njoftim_id=n.id AND r.perdorues_id=?
                 WHERE n.roli_target IN (?,?) AND (n.perdorues_id IS NULL OR n.perdorues_id=?) AND r.njoftim_id IS NULL' . $orderOnly . '
                 ORDER BY n.id DESC LIMIT 20'
            );
            $notificationQuery->execute([$userId, $targets[0], $targets[1], $userId]);
            $notificationItems = $notificationQuery->fetchAll();
            $countQuery = $GLOBALS['pdo']->prepare(
                'SELECT COUNT(*) FROM me_admin_njoftimet n
                 LEFT JOIN me_admin_njoftimet_lexuara r ON r.njoftim_id=n.id AND r.perdorues_id=?
                 WHERE n.roli_target IN (?,?) AND (n.perdorues_id IS NULL OR n.perdorues_id=?) AND r.njoftim_id IS NULL' . $orderOnly
            );
            $countQuery->execute([$userId, $targets[0], $targets[1], $userId]);
            $notificationCount = (int) $countQuery->fetchColumn();
        }
    } catch (PDOException $exception) {
        $notificationsUnavailable = true;
        error_log('HerbaBloom notifications unavailable: ' . $exception->getMessage());
    }
    echo '<!doctype html><html lang="sq"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="theme-color" content="#344a38">';
    echo '<title>' . $pageTitle . ' · HerbaBloom</title>';
    hb_action_scroll_head_guard();
    echo '<link rel="icon" type="image/svg+xml" href="' . e(app_url('/web-images/herbabloom-favicon.svg')) . '">';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com">';
    echo '<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=DM+Serif+Display&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="' . e(app_url('/admin/style.css?v=20')) . '">';
    $snowEnabled = hb_design_public($GLOBALS['pdo'])['effects']['snow'];
    echo '<link rel="stylesheet" href="' . e(app_url('/public/snow.css?v=' . filemtime(dirname(__DIR__) . '/public/snow.css'))) . '">';
    if ($title === 'Kalendari i porosive') {
        echo '<link rel="stylesheet" href="' . e(app_url('/admin/kalendari.css?v=' . filemtime(__DIR__ . '/kalendari.css'))) . '">';
    }
    echo '<link rel="stylesheet" href="' . e(app_url('/admin/intelligence.css?v=4')) . '"></head><body data-snow-enabled="' . ($snowEnabled ? '1' : '0') . '">';
    echo '<div class="app-shell">';
    require __DIR__ . '/sidebar.php';
    echo '<main class="main-content"><header class="page-heading"><div><p class="eyebrow">HerbaBloom · Paneli i kontrollit</p>';
    echo '<h1>' . $pageTitle . '</h1></div><div class="page-heading-actions">';
    echo '<a class="btn secondary" href="' . e(app_url('/web/index.php')) . '">Shko në web</a>';
    echo '<details class="notification-center"><summary class="notification-trigger" aria-label="Njoftimet">'
        . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>';
    if ($notificationCount > 0) {
        echo '<span class="notification-count">' . e($notificationCount > 99 ? '99+' : $notificationCount) . '</span>';
    }
    echo '</summary><div class="notification-popover"><div class="notification-popover-heading"><div><strong>Njoftimet</strong><small>'
        . e($notificationCount) . ' të palexuara</small></div></div>';
    if ($notificationsUnavailable) {
        echo '<p class="notification-empty">Njoftimet nuk janë të disponueshme. Kontrolloni strukturën e databazës.</p>';
    } elseif ($notificationItems === []) {
        echo '<p class="notification-empty">Nuk ka njoftime për momentin.</p>';
    } else {
        echo '<ul class="notification-list">';
        foreach ($notificationItems as $item) {
            $kind = match ((string) $item['lloji']) {
                'porosi' => 'Porosi',
                'mesazh' => 'Mesazh i ri',
                'stock' => 'Alarm stoku',
                'stock_resolved' => 'Stoku u përmirësua',
                'stok' => 'Furnizim',
                default => 'Njoftim',
            };
            echo '<li class="notification-item"><div class="notification-item-content"><div class="notification-item-main">'
                . '<div class="notification-item-meta"><span class="notification-kind">' . e($kind) . '</span>'
                . '<time>' . e($item['data_krijimit']) . '</time></div>'
                . '<strong>' . e($item['titulli']) . '</strong><span>' . e($item['mesazhi']) . '</span>'
                . '</div><form class="notification-read-form" method="post" action="' . e(app_url('/admin/notification_read.php')) . '">'
                . csrf_field() . '<input type="hidden" name="notification_id" value="' . e($item['id']) . '">'
                . '<input type="hidden" name="return_page" value="' . e(basename($_SERVER['SCRIPT_NAME'] ?? 'dashboard.php')) . '">'
                . '<button type="submit" class="notification-read-button" aria-label="Shëno si të lexuar" title="Shëno si të lexuar">✓</button>'
                . '</form></div></li>';
        }
        echo '</ul>';
    }
    echo '</div></details><div class="user-chip">' . e($_SESSION['name'] ?? '') . '</div></div></header>';
}

function admin_footer(): void
{
    echo '</main></div><script src="' . e(app_url('/public/custom-dialog.js?v=' . filemtime(dirname(__DIR__) . '/public/custom-dialog.js'))) . '" defer></script>';
    echo '<script src="' . e(app_url('/public/snow.js?v=' . filemtime(dirname(__DIR__) . '/public/snow.js'))) . '" data-snow-area="admin" defer></script>';
    $pagesWithoutNumberAnimation = [
        'dashboard.php', 'raportet.php', 'intelligence.php', 'smart_pharmacy.php',
        'fefo_picking.php', 'digital_twin.php', 'product_recalls.php',
        'supplier_intelligence.php', 'activity_replay.php',
    ];
    if (!in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), $pagesWithoutNumberAnimation, true)) {
        echo '<script src="' . e(app_url('/admin/admin-motion.js?v=' . filemtime(__DIR__ . '/admin-motion.js'))) . '" defer></script>';
    }
    echo '</body></html>';
}

function flash_message(string $message, string $type = 'success'): void
{
    $_SESSION['_flash'] = ['message' => $message, 'type' => $type];
}

function render_flash(): void
{
    if (!isset($_SESSION['_flash'])) {
        return;
    }

    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    echo '<div class="alert ' . e($flash['type']) . '" role="status">' . e($flash['message']) . '</div>';
}

function valid_date_or_null(string $value): ?string
{
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : null;
}

function generate_tracking_code(PDO $pdo): string
{
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $code = 'HB' . strtoupper(bin2hex(random_bytes(6)));
        $statement = $pdo->prepare('SELECT 1 FROM me_porosite_online WHERE kodi_gjurmimit = ?');
        $statement->execute([$code]);
        if (!$statement->fetchColumn()) {
            return $code;
        }
    }
    throw new RuntimeException('Nuk u krijua kodi unik i gjurmimit.');
}
