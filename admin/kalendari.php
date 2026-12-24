<?php
declare(strict_types=1);
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/_delivery_calendar.php';

$isCourier = $current_role === 'kurier';
$error = '';
$ready = true;
try {
    $pdo->query('SELECT id FROM me_kalendar_lock WHERE id=1')->fetchColumn();
} catch (PDOException $exception) {
    $ready = false;
    $error = 'Kalendarit i mungon migrimi 007_delivery_calendar.sql. Ekzekutojeni në databazë.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    verify_csrf();
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'plan' && !$isCourier) {
            $count = hb_delivery_plan($pdo);
            flash_message("U planifikuan $count porosi.");
        } elseif ($action === 'assign' && !$isCourier) {
            $ids = $_POST['orders'] ?? [];
            if (!is_array($ids)) {
                throw new DomainException('Zgjidhni porositë.');
            }
            $pdo->beginTransaction();
            hb_delivery_assign($pdo, $ids, (int) ($_POST['courier'] ?? 0), (string) ($_POST['date'] ?? ''), $current_user_id);
            $pdo->commit();
            flash_message('Porositë u planifikuan.');
        } elseif ($action === 'reschedule') {
            $pdo->beginTransaction();
            hb_delivery_reschedule($pdo, (int) ($_POST['day'] ?? 0), (string) ($_POST['date'] ?? ''),
                (string) ($_POST['reason'] ?? ''), $current_user_id, $current_role);
            $pdo->commit();
            flash_message('Data u ndryshua dhe u kyç. Data e mëparshme është e lirë.');
        } else {
            throw new DomainException('Veprimi nuk njihet.');
        }
        redirect('/admin/kalendari.php');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof DomainException) {
            $error = $exception->getMessage();
        } else {
            error_log('HerbaBloom calendar: ' . $exception->getMessage());
            $error = 'Veprimi nuk u ruajt. Provoni përsëri.';
        }
    }
}

$today = hb_delivery_today();
$month = (string) ($_GET['month'] ?? substr($today, 0, 7));
$first = DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01', new DateTimeZone('Europe/Belgrade'));
if (!$first || $first->format('Y-m') !== $month) {
    $first = new DateTimeImmutable(substr($today, 0, 7) . '-01', new DateTimeZone('Europe/Belgrade'));
}
$last = $first->modify('last day of this month')->format('Y-m-d');
$days = [];
$pending = [];
$couriers = [];
if ($ready) {
    $sql = "SELECT d.*,u.emri AS courier_name FROM me_kalendar_dite d
        JOIN me_perdoruesit u ON u.id=d.kurier_id WHERE d.data BETWEEN ? AND ?";
    $args = [$first->format('Y-m-d'), $last];
    if ($isCourier) {
        $sql .= ' AND d.kurier_id=?';
        $args[] = $current_user_id;
    }
    $q = $pdo->prepare($sql . ' ORDER BY d.data,u.emri');
    $q->execute($args);
    foreach ($q->fetchAll() as $day) {
        $days[$day['data']][] = $day;
    }
    $sql = "SELECT k.dita_id,o.id,o.kodi_gjurmimit,o.klienti,o.qyteti,o.adresa,o.statusi
        FROM me_kalendar_porosi k JOIN me_kalendar_dite d ON d.id=k.dita_id
        JOIN me_porosite_online o ON o.id=k.porosia_id
        WHERE d.data BETWEEN ? AND ? AND o.statusi <> 'Anuluar'";
    $args = [$first->format('Y-m-d'), $last];
    if ($isCourier) {
        $sql .= ' AND d.kurier_id=?';
        $args[] = $current_user_id;
    }
    $q = $pdo->prepare($sql . ' ORDER BY o.id');
    $q->execute($args);
    $ordersByDay = [];
    foreach ($q->fetchAll() as $order) {
        $ordersByDay[$order['dita_id']][] = $order;
    }
    if (!$isCourier) {
        $couriers = $pdo->query("SELECT id,emri FROM me_perdoruesit WHERE rooli='kurier' AND statusi='Aktiv' ORDER BY emri")->fetchAll();
        $q = $pdo->query("SELECT o.id,o.kodi_gjurmimit,o.qyteti,o.klienti FROM me_porosite_online o
            LEFT JOIN me_kalendar_porosi k ON k.porosia_id=o.id
            WHERE k.porosia_id IS NULL AND o.statusi IN ('Në pritje','Në përgatitje')
            ORDER BY o.qyteti,o.data_porosise,o.id");
        foreach ($q->fetchAll() as $order) {
            $key = hb_delivery_city($order['qyteti']);
            $pending[$key][] = $order;
        }
    }
}

$months = [1=>'Janar','Shkurt','Mars','Prill','Maj','Qershor','Korrik','Gusht','Shtator','Tetor','Nëntor','Dhjetor'];
admin_header('Kalendari i porosive');
render_flash();
?>
<?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($ready): ?>
<div class="delivery-layout">
<section class="panel delivery-main">
    <div class="delivery-toolbar">
        <div><p class="eyebrow">Planifikimi i dërgesave</p><h2><?= e($months[(int)$first->format('n')] . ' ' . $first->format('Y')) ?></h2></div>
        <div class="delivery-nav">
            <a class="btn secondary small" href="?month=<?= e($first->modify('-1 month')->format('Y-m')) ?>">← Muaji i kaluar</a>
            <a class="btn secondary small" href="?month=<?= e(substr($today,0,7)) ?>">Sot</a>
            <a class="btn secondary small" href="?month=<?= e($first->modify('+1 month')->format('Y-m')) ?>">Muaji tjetër →</a>
        </div>
    </div>
    <div class="delivery-grid">
        <?php foreach (['Hën','Mar','Mër','Enj','Pre','Sht','Die'] as $label): ?><div class="delivery-weekday"><?= e($label) ?></div><?php endforeach; ?>
        <?php for ($i=1; $i < (int)$first->format('N'); $i++): ?><div class="delivery-blank"></div><?php endfor; ?>
        <?php for ($date = $first; $date->format('Y-m-d') <= $last; $date = $date->modify('+1 day')): $key = $date->format('Y-m-d'); ?>
        <div class="delivery-cell <?= $key === $today ? 'is-today' : '' ?>">
            <strong><?= e($date->format('j')) ?></strong>
            <?php foreach ($days[$key] ?? [] as $day): ?>
                <a class="delivery-chip <?= $day['gjendja'] === 'lire' ? 'is-free' : '' ?>" href="#dita-<?= e($day['id']) ?>">
                    <?= e($day['courier_name']) ?> · <?= $day['gjendja'] === 'lire' ? 'E lirë' : count($ordersByDay[$day['id']] ?? []) . '/10' ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endfor; ?>
    </div>
    <h3 class="delivery-section-title">Dërgesat e muajit</h3>
    <?php if (!$days): ?><p class="help">Nuk ka dërgesa të planifikuara për këtë muaj.</p><?php endif; ?>
    <?php foreach ($days as $dateKey => $routes): foreach ($routes as $day): $routeOrders = $ordersByDay[$day['id']] ?? []; ?>
    <article class="delivery-route" id="dita-<?= e($day['id']) ?>">
        <h3><?= e($dateKey) ?> · <?= e($day['courier_name']) ?></h3>
        <p><span class="badge"><?= $day['gjendja'] === 'lire' ? 'Ditë e lirë' : count($routeOrders) . '/10 porosi' ?></span>
            <?php if ($day['ndryshuar']): ?><span class="badge">Datë e kyçur</span><?php endif; ?></p>
        <?php if ($day['arsyeja']): ?><p>Arsyeja: <?= e($day['arsyeja']) ?>
            <?php if ($day['nga_data']): ?> · Nga <?= e($day['nga_data']) ?><?php endif; ?>
            <?php if ($day['ne_data']): ?> · Në <?= e($day['ne_data']) ?><?php endif; ?></p><?php endif; ?>
        <?php if ($routeOrders): ?><ul class="delivery-orders">
            <?php foreach ($routeOrders as $order): ?><li><strong><?= e($order['kodi_gjurmimit']) ?></strong> · <?= e($order['qyteti']) ?> · <?= e($order['klienti']) ?>
                <small><?= e($order['adresa']) ?> · <?= e($order['statusi']) ?></small></li><?php endforeach; ?>
        </ul><?php endif; ?>
        <?php if ($isCourier && $day['gjendja'] === 'planifikuar' && !$day['ndryshuar'] && $dateKey >= $today && $routeOrders
            && !array_filter($routeOrders, fn($o) => !in_array($o['statusi'], ['Në pritje','Në përgatitje'], true))): ?>
        <details><summary>Ndrysho datën e kësaj dërgese</summary>
            <form method="post" class="delivery-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="reschedule"><input type="hidden" name="day" value="<?= e($day['id']) ?>">
                <label>Data e re <input type="date" name="date" min="<?= e($today) ?>" required></label>
                <label>Arsyeja <textarea name="reason" maxlength="500" required placeholder="P.sh. sëmundje ose angazhim tjetër"></textarea></label>
                <p class="help">Të gjitha porositë e kësaj dite kalojnë në datën e re. Ky veprim bëhet vetëm një herë.</p>
                <button class="btn secondary" type="submit">Ruaj dhe kyç datën</button>
            </form>
        </details>
        <?php endif; ?>
    </article>
    <?php endforeach; endforeach; ?>
</section>
<?php if (!$isCourier): ?>
<aside class="panel delivery-side">
    <h2>Porositë sipas qytetit</h2>
    <p class="help">Planifikimi automatik nis nga 5 porosi për qytet dhe cakton deri në 10 për kurier në ditë.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="plan">
        <button class="btn" type="submit">Planifiko automatikisht</button></form>
    <?php if (!$pending): ?><p class="help">Nuk ka porosi të paplanifikuara.</p><?php endif; ?>
    <?php foreach ($pending as $group): ?>
    <details class="delivery-group"><summary><?= e($group[0]['qyteti']) ?> · <?= count($group) ?> porosi</summary>
        <form method="post" class="delivery-form">
            <?= csrf_field() ?><input type="hidden" name="action" value="assign">
            <fieldset><legend>Zgjidh deri në 10 porosi</legend>
            <?php foreach ($group as $order): ?><label class="delivery-check"><input type="checkbox" name="orders[]" value="<?= e($order['id']) ?>">
                <?= e($order['kodi_gjurmimit']) ?> · <?= e($order['klienti']) ?></label><?php endforeach; ?></fieldset>
            <label>Kurieri <select name="courier" required><option value="">Zgjidh kurierin</option>
                <?php foreach ($couriers as $courier): ?><option value="<?= e($courier['id']) ?>"><?= e($courier['emri']) ?></option><?php endforeach; ?>
            </select></label>
            <label>Data <input type="date" name="date" min="<?= e($today) ?>" required></label>
            <button class="btn secondary" type="submit">Planifiko porositë</button>
        </form>
    </details>
    <?php endforeach; ?>
</aside>
<?php endif; ?>
</div>
<?php endif; admin_footer(); ?>
