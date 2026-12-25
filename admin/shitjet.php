<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/_inventory.php';

$error = '';
$isCourier = $current_role === 'kurier';
$canViewRevenue = $current_role === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        if ($action === 'create_manual' && !$isCourier) {
            $customer = trim((string) ($_POST['klienti'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $phone = trim((string) ($_POST['telefoni'] ?? ''));
            $city = trim((string) ($_POST['qyteti'] ?? ''));
            $address = trim((string) ($_POST['adresa'] ?? ''));
            $notes = trim((string) ($_POST['shenime'] ?? ''));
            $productIds = $_POST['produkt_id'] ?? [];
            $quantities = $_POST['sasia'] ?? [];
            if ($customer === '' || strlen($customer) > 100 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))
                || strlen($email) > 100 || $phone === '' || strlen($phone) > 30 || $city === ''
                || strlen($city) > 50 || $address === '' || strlen($address) > 255
                || !is_array($productIds) || !is_array($quantities) || $productIds === []
                || count($productIds) !== count($quantities)) {
                throw new DomainException('Plotësoni të dhënat e klientit dhe zgjidhni së paku një produkt.');
            }

            $lineItems = [];
            foreach ($productIds as $index => $productIdValue) {
                $productId = filter_var($productIdValue, FILTER_VALIDATE_INT);
                $quantity = filter_var($quantities[$index] ?? null, FILTER_VALIDATE_INT);
                if (!$productId || $productId < 1 || !$quantity || $quantity < 1) {
                    throw new DomainException('Kontrolloni produktet dhe sasitë e porosisë.');
                }
                $lineItems[$productId] = ($lineItems[$productId] ?? 0) + $quantity;
            }

            $pdo->beginTransaction();
            $productIdsToLoad = array_keys($lineItems);
            sort($productIdsToLoad, SORT_NUMERIC);
            $placeholders = implode(',', array_fill(0, count($productIdsToLoad), '?'));
            $productQuery = $pdo->prepare(
                "SELECT id, emri, cmimi FROM me_produktet WHERE aktiv = 1 AND id IN ({$placeholders}) ORDER BY id FOR UPDATE"
            );
            $productQuery->execute($productIdsToLoad);
            $availableProducts = [];
            foreach ($productQuery->fetchAll() as $product) {
                $availableProducts[(int) $product['id']] = $product;
            }
            if (count($availableProducts) !== count($lineItems)) {
                throw new DomainException('Një ose më shumë produkte nuk janë aktive.');
            }

            $subtotal = 0.0;
            foreach ($lineItems as $productId => $quantity) {
                $subtotal += (float) $availableProducts[$productId]['cmimi'] * $quantity;
            }
            $settings = $pdo->query('SELECT tarifa_dorezimit, dergesa_falas_mbi FROM me_cilesimet WHERE id = 1')->fetch();
            $shipping = $settings && $settings['dergesa_falas_mbi'] !== null
                && $subtotal >= (float) $settings['dergesa_falas_mbi'] ? 0.0 : (float) ($settings['tarifa_dorezimit'] ?? 0);
            $orderLines=[];
            foreach ($lineItems as $productId => $quantity) {
                $product = $availableProducts[$productId];
                $orderLines[]=['product_id'=>(int)$productId,'name'=>$product['emri'],'price'=>(float)$product['cmimi'],'quantity'=>(int)$quantity,'allocations'=>[['product_id'=>(int)$productId,'quantity'=>(int)$quantity]]];
            }
            $createdOrder=create_order_with_lines($pdo,['name'=>$customer,'email'=>$email,'phone'=>$phone,'city'=>$city,'address'=>$address,'notes'=>$notes],$orderLines,(float)$subtotal,(float)$shipping,'manual',$current_user_id,'Porosi manuale');
            $trackingCode=$createdOrder['tracking_code'];$orderId=$createdOrder['id'];
            audit_log($pdo, "Regjistroi porosinë manuale {$trackingCode}", ['module'=>'sales','object_type'=>'order','object_id'=>$orderId,'after'=>['status'=>'Në pritje','items'=>count($lineItems),'source'=>'manual']]);
            $pdo->commit();
            hb_delivery_try_plan($pdo);
            flash_message("Porosia u regjistrua. Kodi i gjurmimit: {$trackingCode}");
            redirect('/admin/shitjet.php');
        }

        if ($action === 'assign_courier' && !$isCourier) {
            $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
            $courierId = filter_input(INPUT_POST, 'kurier_id', FILTER_VALIDATE_INT);
            if (!$orderId || !$courierId) {
                throw new DomainException('Zgjidhni porosinë dhe kurierin.');
            }
            $calendarReady = hb_delivery_calendar_ready($pdo);
            $pdo->beginTransaction();
            if ($calendarReady) {
                hb_delivery_lock($pdo);
            }
            $orderQuery = $pdo->prepare("SELECT statusi FROM me_porosite_online WHERE id = ? FOR UPDATE");
            $orderQuery->execute([$orderId]);
            $orderStatus = $orderQuery->fetchColumn();
            $courierQuery = $pdo->prepare(
                "SELECT id FROM me_perdoruesit WHERE id = ? AND rooli = 'kurier' AND statusi = 'Aktiv'"
            );
            $courierQuery->execute([$courierId]);
            if (!$orderStatus || in_array($orderStatus, ['Dorëzuar', 'Anuluar'], true) || !$courierQuery->fetchColumn()) {
                throw new DomainException('Porosia ose kurieri nuk mund të caktohet.');
            }
            if ($calendarReady) {
                hb_delivery_assign_next($pdo, $orderId, (int) $courierId, $current_user_id);
            } else {
                $pdo->prepare('UPDATE me_porosite_online SET kurier_id = ? WHERE id = ?')->execute([$courierId, $orderId]);
            }
            $pdo->prepare(
                'INSERT INTO me_porosi_statuset (porosia_id, statusi, nga_user_id, shenim) VALUES (?, ?, ?, ?)'
            )->execute([$orderId, $orderStatus, $current_user_id, 'U caktua kurieri']);
            audit_log($pdo, "Caktoi kurierin #{$courierId} në porosinë #{$orderId}", ['module'=>'sales','object_type'=>'order','object_id'=>$orderId,'after'=>['status'=>$orderStatus,'courier_id'=>$courierId]]);
            $pdo->commit();
            flash_message('Kurieri u caktua.');
            redirect('/admin/shitjet.php');
        }

        if ($action === 'update_status') {
            $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
            $newStatus = (string) ($_POST['statusi'] ?? '');
            $reason = trim((string) ($_POST['arsyeja'] ?? ''));
            $allowedStatus = ['Në pritje', 'Në përgatitje', 'Në rrugë', 'Dorëzuar', 'Anuluar'];
            if (!$orderId || !in_array($newStatus, $allowedStatus, true) || ($newStatus === 'Anuluar' && $reason === '')) {
                throw new DomainException('Zgjidhni status të vlefshëm dhe shkruani arsyen e anulimit.');
            }
            $pdo->beginTransaction();
            transition_order_status($pdo,$orderId,$newStatus,$reason,$current_user_id,$isCourier?'kurier':$current_role,(string)($_POST['pagesa_pranuar']??'')==='1');
            $pdo->commit();
            flash_message('Statusi i porosisë u përditësua.');
            redirect('/admin/shitjet.php');
        }

        if ($action === 'confirm_picking' && !$isCourier) {
            $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$orderId) { throw new DomainException('Porosia nuk është e vlefshme.'); }
            $pdo->beginTransaction();
            $orderQuery = $pdo->prepare("SELECT statusi FROM me_porosite_online WHERE id=? FOR UPDATE");
            $orderQuery->execute([$orderId]);
            if ($orderQuery->fetchColumn() !== 'Në pritje') { throw new DomainException('Lotet konfirmohen vetëm për porosi në pritje.'); }
            $movesQuery = $pdo->prepare("SELECT id,batch_id,-sasia AS quantity FROM me_stoku_levizjet WHERE porosia_id=? AND lloji='shitje' AND sasia<0 ORDER BY id FOR UPDATE");
            $movesQuery->execute([$orderId]);
            $movements = $movesQuery->fetchAll();
            if ($movements === []) { throw new DomainException('Porosia nuk ka lëvizje FEFO për konfirmim fizik.'); }
            $save = $pdo->prepare('INSERT INTO me_porosi_batch_konfirmimet (porosia_id,movement_id,batch_id,sasia,konfirmuar_nga) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE batch_id=VALUES(batch_id),sasia=VALUES(sasia),konfirmuar_nga=VALUES(konfirmuar_nga),konfirmuar_me=CURRENT_TIMESTAMP');
            foreach ($movements as $movement) { $save->execute([$orderId,$movement['id'],$movement['batch_id'],$movement['quantity'],$current_user_id]); }
            audit_log($pdo, 'Konfirmoi lotet fizikë për porosinë #' . $orderId, ['module'=>'sales','object_type'=>'order','object_id'=>$orderId,'after'=>['confirmed_batches'=>count($movements)]]);
            $pdo->commit();
            flash_message('Lotet e rezervuara u konfirmuan fizikisht.');
            redirect('/admin/shitjet.php');
        }

        throw new DomainException('Veprimi nuk njihet.');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('HerbaBloom order operation failed: ' . $exception->getMessage());
        $error = 'Veprimi nuk u ruajt. Rifreskoni faqen dhe provoni përsëri.';
    }
}

$financialColumns = $canViewRevenue ? 'o.totali,' : '';
$search=trim((string)($_GET['q']??''));$statusFilter=trim((string)($_GET['status']??''));$page=max(1,(int)($_GET['page']??1));$pageSize=25;
$activeStatuses=['Në pritje','Në përgatitje','Në rrugë'];if($statusFilter!==''&&!in_array($statusFilter,$activeStatuses,true)){$statusFilter='';}
$orderSql = "SELECT o.id,o.kodi_gjurmimit,o.klienti,o.telefoni,o.data_porosise,
                    o.qyteti,o.adresa,o.statusi,o.pagesa,o.statusi_pageses,o.fatura_nr,o.kurier_id,{$financialColumns}
                    u.emri AS emri_kurierit FROM me_porosite_online o
             LEFT JOIN me_perdoruesit u ON u.id = o.kurier_id
             WHERE o.statusi IN ('Në pritje','Në përgatitje','Në rrugë')";
$filters=[];$filterParams=[];if($isCourier){$filters[]='o.kurier_id=?';$filterParams[]=$current_user_id;}if($statusFilter!==''){$filters[]='o.statusi=?';$filterParams[]=$statusFilter;}if($search!==''){$filters[]='(o.kodi_gjurmimit LIKE ? OR o.klienti LIKE ? OR o.qyteti LIKE ?)';array_push($filterParams,'%'.$search.'%','%'.$search.'%','%'.$search.'%');}if($filters!==[]){$orderSql.=' AND '.implode(' AND ',$filters);}
$countSql="SELECT COUNT(*) FROM me_porosite_online o WHERE o.statusi IN ('Në pritje','Në përgatitje','Në rrugë')".($filters!==[]?' AND '.implode(' AND ',$filters):'');$countQuery=$pdo->prepare($countSql);$countQuery->execute($filterParams);$totalOrders=(int)$countQuery->fetchColumn();$page=max(1,min($page,max(1,(int)ceil($totalOrders/$pageSize))));
$orderSql .= ' ORDER BY o.data_porosise ASC LIMIT '.$pageSize.' OFFSET '.(($page-1)*$pageSize);
$orderQuery = $pdo->prepare($orderSql);
$orderQuery->execute($filterParams);
$orders = $orderQuery->fetchAll();
$orderItems = [];
$pickingMovements = [];
if ($orders !== []) {
    $placeholders = implode(',', array_fill(0, count($orders), '?'));
    $itemQuery = $pdo->prepare(
        "SELECT porosia_id, emri_produktit, cmimi, sasia FROM me_porosi_items WHERE porosia_id IN ({$placeholders}) ORDER BY id"
    );
    $itemQuery->execute(array_column($orders, 'id'));
    foreach ($itemQuery->fetchAll() as $item) {
        $orderItems[$item['porosia_id']][] = $item;
    }
    $movementQuery = $pdo->prepare("SELECT l.porosia_id,l.id,l.batch_id,-l.sasia AS sasia,b.nr_batch,b.data_skadence,c.movement_id AS confirmed FROM me_stoku_levizjet l JOIN me_stoku_batch b ON b.id=l.batch_id LEFT JOIN me_porosi_batch_konfirmimet c ON c.movement_id=l.id WHERE l.porosia_id IN ({$placeholders}) AND l.lloji='shitje' AND l.sasia<0 ORDER BY l.porosia_id,l.id");
    $movementQuery->execute(array_column($orders, 'id'));
    foreach ($movementQuery->fetchAll() as $move) { $pickingMovements[$move['porosia_id']][] = $move; }
}
$products = $pdo->query(
    "SELECT id, sku, emri, cmimi, stoku_aktual FROM me_produktet_stoku
     WHERE aktiv = 1 AND stoku_aktual > 0 ORDER BY emri"
)->fetchAll();
$couriers = $isCourier ? [] : $pdo->query(
    "SELECT id, emri FROM me_perdoruesit WHERE rooli = 'kurier' AND statusi = 'Aktiv' ORDER BY emri"
)->fetchAll();

admin_header($isCourier ? 'Dërgesat e mia' : 'Porositë & dërgesat');
render_flash();
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if (!$isCourier): ?>
<section class="panel manual-order-panel" aria-labelledby="manual-order-heading">
    <div class="panel-heading-copy">
        <h2 id="manual-order-heading">Regjistro porosi manuale</h2>
        <p class="panel-intro">Plotësoni të dhënat e klientit dhe shtoni produktet për të regjistruar një porosi të re.</p>
    </div>
    <form method="post" id="manual-order-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="create_manual">
        <div class="form-grid">
            <div class="field"><label for="customer">Klienti</label><input id="customer" name="klienti" maxlength="100" required></div>
            <div class="field"><label for="phone">Telefoni</label><input id="phone" name="telefoni" maxlength="30" required></div>
            <div class="field"><label for="email">Email (opsionale)</label><input id="email" name="email" type="email" maxlength="100"></div>
            <div class="field"><label for="city">Qyteti</label><input id="city" name="qyteti" maxlength="50" value="Prizren" required></div>
            <div class="field"><label for="address">Adresa</label><input id="address" name="adresa" maxlength="255" required></div>
            <div class="field"><label for="notes">Shënime</label><input id="notes" name="shenime" maxlength="1000"></div>
        </div>
        <div class="order-lines">
            <div class="topline"><div><h3>Produktet e porosisë</h3><p class="help">Shtoni produkte dhe caktoni sasinë për secilin.</p></div>
                <button class="btn secondary" type="button" id="add-order-item">+ Shto produkt</button></div>
            <div id="order-items">
                <div class="order-item-row">
                    <div class="field"><label>Produkti</label><select name="produkt_id[]" required><option value="">Zgjidh produktin</option>
                        <?php foreach ($products as $product): ?><option value="<?= e($product['id']) ?>"><?= e($product['emri']) ?> · <?= e(number_format((float) $product['cmimi'], 2)) ?> € (stok <?= e($product['stoku_aktual']) ?>)</option><?php endforeach; ?>
                    </select></div>
                    <div class="field"><label>Sasia</label><input name="sasia[]" type="number" min="1" value="1" required></div>
                    <button class="btn danger small remove-order-item" type="button" aria-label="Largo produktin" disabled>Largo</button>
                </div>
            </div>
        </div>
        <button class="btn" type="submit">Krijo porosinë</button>
    </form>
</section>
<template id="order-item-template">
    <div class="order-item-row">
        <div class="field"><label>Produkti</label><select name="produkt_id[]" required><option value="">Zgjidh produktin</option>
            <?php foreach ($products as $product): ?><option value="<?= e($product['id']) ?>"><?= e($product['emri']) ?> · <?= e(number_format((float) $product['cmimi'], 2)) ?> € (stok <?= e($product['stoku_aktual']) ?>)</option><?php endforeach; ?>
        </select></div>
        <div class="field"><label>Sasia</label><input name="sasia[]" type="number" min="1" value="1" required></div>
        <button class="btn danger small remove-order-item" type="button">Largo</button>
    </div>
</template>
<script>
const orderItems = document.getElementById('order-items');
document.getElementById('add-order-item').addEventListener('click', () => {
    orderItems.append(document.getElementById('order-item-template').content.cloneNode(true));
});
orderItems.addEventListener('click', (event) => {
    if (event.target.closest('.remove-order-item') && orderItems.querySelectorAll('.order-item-row').length > 1) {
        event.target.closest('.order-item-row').remove();
    }
});
</script>
<?php endif; ?>
<section class="panel active-orders-panel" aria-labelledby="active-orders-heading">
    <div class="delivery-order-heading"><h2 id="active-orders-heading"><?= $isCourier ? 'Porositë e caktuara për ju' : 'Porositë aktive' ?></h2>
        <a class="btn secondary small" href="<?= e(app_url('/admin/kalendari.php')) ?>">Shiko kalendarin e porosive</a></div>
    <form method="get" class="filters"><label class="field"><span>Kërko kod, klient ose qytet</span><input name="q" value="<?= e($search) ?>" maxlength="100"></label><label class="field"><span>Statusi</span><select name="status"><option value="">Të gjitha</option><?php foreach($activeStatuses as $option): ?><option value="<?= e($option) ?>" <?= $statusFilter===$option?'selected':'' ?>><?= e($option) ?></option><?php endforeach; ?></select></label><button class="btn secondary">Filtro</button></form>
    <?php if ($orders === []): ?><p class="empty">Nuk ka porosi aktive në këtë listë.</p>
    <?php else: ?><div class="table-wrap"><table><thead><tr><th>Porosia / Klienti</th><th>Artikujt</th><th>Adresa</th><?php if ($canViewRevenue): ?><th>Totali</th><?php endif; ?><th>Kurieri</th><th>Statusi & veprimet</th></tr></thead><tbody>
    <?php foreach ($orders as $order): ?>
        <tr><td><strong><?= e($order['kodi_gjurmimit']) ?></strong><br><?= e($order['klienti']) ?><br><span class="help"><?= e($order['telefoni']) ?> · <?= e($order['data_porosise']) ?></span></td>
            <td><?php foreach ($orderItems[$order['id']] ?? [] as $item): ?><?= e($item['emri_produktit']) ?> × <?= e($item['sasia']) ?><br><?php endforeach; ?></td>
            <td><?= e($order['qyteti']) ?><br><?= e($order['adresa']) ?></td>
            <?php if ($canViewRevenue): ?><td><?= e(number_format((float) $order['totali'], 2)) ?> €<br><span class="help"><?= e($order['pagesa']) ?> · <?= e($order['statusi_pageses']) ?></span><br><a class="text-link" href="<?= e(app_url('/admin/fatura.php?id=' . $order['id'])) ?>">Fatura</a></td><?php endif; ?>
            <td>
                <?php if (!$isCourier): ?><form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="assign_courier"><input type="hidden" name="order_id" value="<?= e($order['id']) ?>">
                    <select name="kurier_id" aria-label="Cakto kurierin" required><option value="">Cakto kurier</option><?php foreach ($couriers as $courier): ?><option value="<?= e($courier['id']) ?>" <?= (int) $order['kurier_id'] === (int) $courier['id'] ? 'selected' : '' ?>><?= e($courier['emri']) ?></option><?php endforeach; ?></select><button class="btn secondary small" type="submit">Ruaj</button></form>
                <?php else: ?><?= e($order['emri_kurierit'] ?? $current_name) ?><?php endif; ?>
            </td>
            <td><span class="badge"><?= e($order['statusi']) ?></span>
                <?php if (!$isCourier && $order['statusi'] === 'Në pritje' && !empty($pickingMovements[$order['id']])): ?><details style="margin-top:8px"><summary>Konfirmo lotet fizikisht</summary><?php foreach($pickingMovements[$order['id']] as $move): ?><p class="help"><?= e($move['nr_batch']) ?> · skad. <?= e($move['data_skadence'] ?? 'pa datë') ?> · sasia <?= e($move['sasia']) ?> <?= $move['confirmed'] ? '✓ konfirmuar' : '' ?></p><?php endforeach; ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="confirm_picking"><input type="hidden" name="order_id" value="<?= e($order['id']) ?>"><label><input type="checkbox" required> Kam kontrolluar që produktet fizike përputhen me lotet e listuara.</label><button class="btn secondary small" type="submit">Regjistro konfirmimin</button></form></details><?php endif; ?>
                <form method="post" style="margin-top:8px;display:grid;gap:6px"><?= csrf_field() ?><input type="hidden" name="action" value="update_status"><input type="hidden" name="order_id" value="<?= e($order['id']) ?>">
                    <select name="statusi" required>
                        <?php foreach (($order['statusi'] === 'Në pritje' ? ['Në përgatitje','Anuluar'] : ($order['statusi'] === 'Në përgatitje' ? ['Në rrugë','Anuluar'] : ['Dorëzuar','Anuluar'])) as $status): ?>
                            <?php if ($isCourier && $status === 'Dorëzuar' && $order['statusi'] !== 'Në rrugë') { continue; } ?>
                            <option value="<?= e($status) ?>"><?= e($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input name="arsyeja" maxlength="255" placeholder="Arsyeja (e detyrueshme për anulim)">
                    <?php if ($order['statusi'] === 'Në rrugë'): ?><label class="help"><input type="checkbox" name="pagesa_pranuar" value="1"> Pagesa cash u pranua te klienti</label><?php endif; ?>
                    <button class="btn small" type="submit">Përditëso</button>
                </form></td></tr>
    <?php endforeach; ?>
    </tbody></table></div><nav class="pagination" aria-label="Faqet e porosive"><?php for($p=1;$p<=max(1,(int)ceil($totalOrders/$pageSize));$p++): ?><a class="btn small <?= $p===$page?'':'secondary' ?>" href="<?= e(app_url('/admin/shitjet.php?q='.rawurlencode($search).'&status='.rawurlencode($statusFilter).'&page='.$p)) ?>"><?= e($p) ?></a><?php endfor; ?><span class="help">Gjithsej <?= e($totalOrders) ?> porosi</span></nav><?php endif; ?>
</section>
<?php admin_footer(); ?>
