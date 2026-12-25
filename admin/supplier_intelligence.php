<?php
declare(strict_types=1);

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/_intelligence.php';
require_once __DIR__ . '/_supplier_inventory.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'add_supplier') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            if ($name === '' || strlen($name) > 150 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || strlen($phone) > 40 || strlen($notes) > 5000) {
                throw new DomainException('Kontrolloni emrin, email-in, telefonin dhe shënimet e furnitorit.');
            }
            $insert = $pdo->prepare('INSERT INTO me_suppliers (name,email,phone,notes,created_by) VALUES (?,?,?,?,?)');
            $insert->execute([$name, $email === '' ? null : $email, $phone === '' ? null : $phone, $notes === '' ? null : $notes, $current_user_id]);
            $supplierId = (int) $pdo->lastInsertId();
            intelligence_audit($pdo, 'Krijoi furnitorin ' . $name, 'supplier', 'supplier', $supplierId, null, ['name'=>$name]);
            flash_message('Furnitori u regjistrua.');
            redirect('/admin/supplier_intelligence.php');
        }

        if ($action === 'create_supply') {
            $supplierId = filter_var($_POST['supplier_id'] ?? null, FILTER_VALIDATE_INT);
            $expectedDate = trim((string) ($_POST['expected_at'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));
            $productIds = $_POST['product_id'] ?? [];
            $batchNumbers = $_POST['batch_number'] ?? [];
            $quantities = $_POST['quantity'] ?? [];
            $costs = $_POST['unit_cost'] ?? [];
            $expiryDates = $_POST['expiry_date'] ?? [];
            if (!$supplierId || !is_array($productIds) || count($productIds) < 1 || count($productIds) > 30 || strlen($notes) > 500) {
                throw new DomainException('Zgjidhni furnitorin dhe të paktën një artikull (deri në 30).');
            }
            $expected = $expectedDate === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $expectedDate);
            if ($expectedDate !== '' && (!$expected || $expected->format('Y-m-d') !== $expectedDate)) {
                throw new DomainException('Data e pritshme nuk është e vlefshme.');
            }
            $supplierCheck = $pdo->prepare('SELECT id FROM me_suppliers WHERE id=? AND active=1');
            $supplierCheck->execute([$supplierId]);
            if (!$supplierCheck->fetchColumn()) { throw new DomainException('Furnitori nuk është aktiv.'); }
            $lines = [];
            foreach ($productIds as $index => $rawProductId) {
                $productId = filter_var($rawProductId, FILTER_VALIDATE_INT);
                $batch = trim((string) ($batchNumbers[$index] ?? ''));
                $quantity = filter_var($quantities[$index] ?? null, FILTER_VALIDATE_INT);
                $cost = filter_var($costs[$index] ?? null, FILTER_VALIDATE_FLOAT);
                $expiry = trim((string) ($expiryDates[$index] ?? ''));
                if (!$productId && $batch === '' && ($quantities[$index] ?? '') === '' && ($costs[$index] ?? '') === '' && $expiry === '') { continue; }
                $expiryDate = $expiry === '' ? null : DateTimeImmutable::createFromFormat('!Y-m-d', $expiry);
                if (!$productId || $batch === '' || strlen($batch) > 50 || $quantity === false || $quantity < 1 || $quantity > 100000 || $cost === false || $cost < 0 || $cost > 99999999 || ($expiry !== '' && (!$expiryDate || $expiryDate->format('Y-m-d') !== $expiry))) {
                    throw new DomainException('Një artikull ka produkt, batch, sasi, çmim ose skadencë të pavlefshme.');
                }
                $lines[] = [$productId,$batch,$quantity,number_format((float) $cost, 2, '.', ''),$expiry === '' ? null : $expiry];
            }
            if ($lines === []) { throw new DomainException('Shtoni të paktën një artikull të plotësuar.'); }
            $pdo->beginTransaction();
            $order = $pdo->prepare('INSERT INTO me_supply_orders (supplier_id,expected_at,notes,created_by) VALUES (?,?,?,?)');
            $order->execute([$supplierId, $expected ? $expected->format('Y-m-d 23:59:59') : null, $notes === '' ? null : $notes, $current_user_id]);
            $orderId = (int) $pdo->lastInsertId();
            $item = $pdo->prepare('INSERT INTO me_supply_order_items (supply_order_id,product_id,batch_number,quantity,unit_cost,expiry_date) VALUES (?,?,?,?,?,?)');
            foreach ($lines as [$productId,$batch,$quantity,$cost,$expiry]) { $item->execute([$orderId,$productId,$batch,$quantity,$cost,$expiry]); }
            intelligence_audit($pdo, 'Regjistroi draftin e furnizimit #' . $orderId, 'supplier', 'supply_order', $orderId, null, ['supplier_id'=>$supplierId,'items'=>count($lines)]);
            $pdo->commit();
            flash_message('Drafti i furnizimit u ruajt. Stoku ndryshon vetëm kur shënohet pranimi.');
            redirect('/admin/supplier_intelligence.php');
        }

        if ($action === 'receive_supply') {
            $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
            $receiveInput = $_POST['received_quantity'] ?? [];
            if (!is_array($receiveInput)) { throw new DomainException('Sasitë e pranuara nuk janë të vlefshme.'); }
            $result=receive_supply($pdo,(int)$orderId,$receiveInput,$current_user_id);
            flash_message($result['status'] === 'received' ? 'Furnizimi u pranua plotësisht.' : 'Pranimi i pjesshëm u regjistrua; sasitë e mbetura mund të pranohen më vonë.');
            redirect('/admin/supplier_intelligence.php');
        }

        if ($action === 'change_supply') {
            $orderId=filter_var($_POST['order_id']??null,FILTER_VALIDATE_INT); $itemId=filter_var($_POST['item_id']??null,FILTER_VALIDATE_INT); $quantity=filter_var($_POST['quantity']??null,FILTER_VALIDATE_INT);
            $batch=trim((string)($_POST['batch_number']??'')); $cost=filter_var($_POST['unit_cost']??null,FILTER_VALIDATE_FLOAT); $expiry=trim((string)($_POST['expiry_date']??''));
            $expiryCheck=$expiry===''?null:DateTimeImmutable::createFromFormat('!Y-m-d',$expiry);
            if(!$orderId||!$itemId||$quantity===false||$quantity<1||$batch===''||strlen($batch)>50||$cost===false||$cost<0||($expiry!==''&&(!$expiryCheck||$expiryCheck->format('Y-m-d')!==$expiry))) { throw new DomainException('Të dhënat e artikullit nuk janë të vlefshme.'); }
            $pdo->beginTransaction();
            $check=$pdo->prepare("SELECT i.received_quantity FROM me_supply_order_items i JOIN me_supply_orders o ON o.id=i.supply_order_id WHERE o.id=? AND i.id=? AND o.status='draft' FOR UPDATE"); $check->execute([$orderId,$itemId]); $received=$check->fetchColumn();
            if($received===false||(int)$received>$quantity) { throw new DomainException('Sasia e planifikuar nuk mund të jetë më e vogël se ajo e pranuar.'); }
            $batchCheck=$pdo->prepare('SELECT id,data_skadence FROM me_stoku_batch WHERE produkt_id=(SELECT product_id FROM me_supply_order_items WHERE id=?) AND nr_batch=?');$batchCheck->execute([$itemId,$batch]);$existingBatch=$batchCheck->fetch();if($existingBatch&&$existingBatch['data_skadence']!==($expiry===''?null:$expiry)){throw new DomainException('Batch-i ekziston me datë tjetër skadence.');}
            $pdo->prepare('UPDATE me_supply_order_items SET quantity=?,batch_number=?,unit_cost=?,expiry_date=? WHERE id=?')->execute([$quantity,$batch,number_format((float)$cost,2,'.',''),$expiry===''?null:$expiry,$itemId]);
            $pdo->commit(); flash_message('Artikulli i furnizimit u ndryshua.'); redirect('/admin/supplier_intelligence.php');
        }
        if ($action === 'cancel_supply') {
            $orderId=filter_var($_POST['order_id']??null,FILTER_VALIDATE_INT); if(!$orderId) { throw new DomainException('Furnizimi nuk është i vlefshëm.'); }
            $cancel=$pdo->prepare("UPDATE me_supply_orders SET status='cancelled' WHERE id=? AND status IN ('draft','partially_received')"); $cancel->execute([$orderId]);
            if($cancel->rowCount()!==1) { throw new DomainException('Vetëm furnizim i hapur mund të anulohet.'); }
            intelligence_audit($pdo,'Anuloi furnizimin #' . $orderId,'supplier','supply_order',$orderId);
            flash_message('Furnizimi dhe sasitë e papranuara u anuluan.'); redirect('/admin/supplier_intelligence.php');
        }
        throw new DomainException('Veprimi nuk njihet.');
    } catch (DomainException $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('HerbaBloom supplier operation failed: ' . $exception->getMessage());
        $error = 'Veprimi nuk u ruajt. Kontrolloni të dhënat dhe provoni përsëri.';
    }
}

$suppliers = $pdo->query("SELECT s.id,s.name,s.active,COUNT(d.id) AS deliveries,COALESCE(SUM(d.total_value),0) AS total_value,AVG(CASE WHEN d.expected_at IS NOT NULL THEN d.days_to_receive END) AS avg_days,AVG(CASE WHEN d.expected_at IS NOT NULL THEN d.on_time_percent END) AS on_time_percent FROM me_suppliers s LEFT JOIN (SELECT o.id,o.supplier_id,o.expected_at,TIMESTAMPDIFF(HOUR,o.created_at,o.received_at)/24 AS days_to_receive,(o.received_at<=o.expected_at)*100 AS on_time_percent,SUM(i.received_quantity*i.unit_cost) AS total_value FROM me_supply_orders o JOIN me_supply_order_items i ON i.supply_order_id=o.id WHERE o.received_at IS NOT NULL AND i.received_quantity>0 GROUP BY o.id) d ON d.supplier_id=s.id GROUP BY s.id ORDER BY s.name")->fetchAll();
$products = intelligence_products($pdo);
$orders = $pdo->query("SELECT o.id,o.status,o.created_at,o.expected_at,o.received_at,s.name,COALESCE(SUM(i.quantity*i.unit_cost),0) AS total FROM me_supply_orders o JOIN me_suppliers s ON s.id=o.supplier_id LEFT JOIN me_supply_order_items i ON i.supply_order_id=o.id GROUP BY o.id ORDER BY o.id DESC LIMIT 100")->fetchAll();
$supplyItems = [];
if ($orders !== []) { $orderIds=array_column($orders,'id'); $ph=implode(',',array_fill(0,count($orderIds),'?')); $lineQuery=$pdo->prepare("SELECT id,supply_order_id,product_id,batch_number,quantity,received_quantity,unit_cost,expiry_date FROM me_supply_order_items WHERE supply_order_id IN ({$ph}) ORDER BY id"); $lineQuery->execute($orderIds); foreach($lineQuery->fetchAll() as $line) { $supplyItems[$line['supply_order_id']][]=$line; } }
$priceHistory = $pdo->query("SELECT p.emri AS product_name,s.name AS supplier_name,i.unit_cost,o.received_at, LAG(i.unit_cost) OVER (PARTITION BY i.product_id,s.id ORDER BY o.received_at,i.id) AS previous_cost FROM me_supply_order_items i JOIN me_supply_orders o ON o.id=i.supply_order_id JOIN me_suppliers s ON s.id=o.supplier_id JOIN me_produktet p ON p.id=i.product_id WHERE i.received_quantity>0 ORDER BY o.received_at DESC,i.id DESC LIMIT 100")->fetchAll();

admin_header('Supplier Intelligence');
intelligence_nav('supplier_intelligence.php');
render_flash();
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="panel"><div class="panel-heading-copy"><h2>Shto furnitor</h2><p class="panel-intro">Vlerësimet shfaqen vetëm pasi të regjistrohen pranime reale. Email-i dhe telefoni nuk kopjohen në Activity Replay.</p></div><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="add_supplier"><label class="field"><span>Emri</span><input name="name" maxlength="150" required></label><label class="field"><span>Email</span><input name="email" type="email" maxlength="150"></label><label class="field"><span>Telefoni</span><input name="phone" maxlength="40"></label><label class="field"><span>Shënime</span><input name="notes" maxlength="500"></label><button class="btn" type="submit">Ruaj furnitorin</button></form></section>
<section class="panel"><div class="panel-heading-copy"><h2>Regjistro draft furnizimi</h2><p class="panel-intro">Drafti nuk prek stokun. Pranimi krijon ose shton batch dhe lëvizjen përkatëse.</p></div>
<?php if ($suppliers === []): ?><p class="empty">Shto fillimisht një furnitor për të regjistruar furnizim.</p><?php else: ?><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="create_supply"><label class="field"><span>Furnitori</span><select name="supplier_id" required><?php foreach ($suppliers as $supplier): if (!(int)$supplier['active']) continue; ?><option value="<?= e($supplier['id']) ?>"><?= e($supplier['name']) ?></option><?php endforeach; ?></select></label><label class="field"><span>Data e pritshme</span><input type="date" name="expected_at"></label><label class="field"><span>Shënime</span><input name="notes" maxlength="500"></label><div class="table-wrap" style="grid-column:1/-1"><table id="supply-lines"><thead><tr><th>Produkt</th><th>Batch</th><th>Sasi</th><th>Kosto/njësi (€)</th><th>Skadenca</th></tr></thead><tbody><?php for($i=0;$i<3;$i++): $required=$i===0?' required':''; ?><tr><td><select name="product_id[]"<?= $required ?>><option value="">Zgjidh</option><?php foreach($products as $product): ?><option value="<?= e($product['id']) ?>"><?= e($product['emri']) ?> · <?= e($product['sku']) ?></option><?php endforeach; ?></select></td><td><input name="batch_number[]" maxlength="50"<?= $required ?>></td><td><input name="quantity[]" type="number" min="1" max="100000"<?= $required ?>></td><td><input name="unit_cost[]" type="number" min="0" step="0.01"<?= $required ?>></td><td><input name="expiry_date[]" type="date"></td></tr><?php endfor; ?></tbody></table></div><button class="btn secondary" type="button" id="add-supply-line">+ Artikull</button><button class="btn" type="submit">Ruaj draftin</button></form><?php endif; ?></section>
<section class="panel"><h2>Performanca sipas të dhënave të regjistruara</h2><?php if ($suppliers === []): ?><p class="empty">Nuk ka të dhëna për furnitorë ende.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Furnitori</th><th>Pranime</th><th>Vlera totale</th><th>Mes. ditë</th><th>Në kohë</th></tr></thead><tbody><?php foreach($suppliers as $supplier): ?><tr><td><?= e($supplier['name']) ?></td><td><?= e($supplier['deliveries']) ?></td><td><?= e(number_format((float)$supplier['total_value'],2)) ?> €</td><td><?= $supplier['avg_days']===null?'Të dhëna të pamjaftueshme':e(number_format((float)$supplier['avg_days'],1)) ?></td><td><?= $supplier['on_time_percent']===null?'Të dhëna të pamjaftueshme':e(number_format((float)$supplier['on_time_percent'],1)).'%' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?><p class="help">Koha mesatare llogaritet nga krijimi i draftit deri në pranim. Përqindja në kohë mat pranimin deri në datën e pritshme dhe shfaqet vetëm kur data është regjistruar.</p></section>
<section class="panel"><h2>Historiku i furnizimeve</h2><?php if ($orders === []): ?><p class="empty">Nuk ka furnizime të regjistruara.</p><?php else: ?><?php foreach($orders as $order): ?><article class="panel"><h3>Furnizimi #<?= e($order['id']) ?> · <?= e($order['name']) ?></h3><p>Statusi: <?= e($order['status']) ?> · Vlera e planifikuar: <?= e(number_format((float)$order['total'],2)) ?> € · Krijuar: <?= e($order['created_at']) ?></p><?php if(in_array($order['status'],['draft','partially_received'],true)): ?>
<form method="post" class="form-stack"><input type="hidden" name="_csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="receive_supply"><input type="hidden" name="order_id" value="<?= e($order['id']) ?>"><div class="table-wrap"><table><thead><tr><th>Batch</th><th>Planifikuar</th><th>Pranuar</th><th>Mbetur</th><th>Prano tani</th></tr></thead><tbody><?php foreach($supplyItems[$order['id']]??[] as $line): $remaining=max(0,(int)$line['quantity']-(int)$line['received_quantity']); ?><tr><td><?= e($line['batch_number']) ?></td><td><?= e($line['quantity']) ?></td><td><?= e($line['received_quantity']) ?></td><td><?= e($remaining) ?></td><td><input aria-label="Sasia reale e pranuar" type="number" min="0" max="<?= e($remaining) ?>" name="received_quantity[<?= e($line['id']) ?>]" value="<?= e($remaining) ?>"></td></tr><?php endforeach; ?></tbody></table></div><button class="btn small" type="submit">Regjistro pranimin real</button></form>
<?php if($order['status']==='draft'): foreach($supplyItems[$order['id']]??[] as $line): ?><details><summary>Ndrysho artikullin <?= e($line['batch_number']) ?></summary><form method="post" class="form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="change_supply"><input type="hidden" name="order_id" value="<?= e($order['id']) ?>"><input type="hidden" name="item_id" value="<?= e($line['id']) ?>"><label class="field"><span>Sasia e planifikuar</span><input name="quantity" type="number" min="1" value="<?= e($line['quantity']) ?>"></label><label class="field"><span>Batch</span><input name="batch_number" value="<?= e($line['batch_number']) ?>" required></label><label class="field"><span>Kosto/njësi</span><input name="unit_cost" type="number" min="0" step="0.01" value="<?= e($line['unit_cost']) ?>" required></label><label class="field"><span>Skadenca</span><input name="expiry_date" type="date" value="<?= e($line['expiry_date']??'') ?>"></label><button class="btn secondary small">Ruaj ndryshimet</button></form></details><?php endforeach; endif; ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="cancel_supply"><input type="hidden" name="order_id" value="<?= e($order['id']) ?>"><button class="btn danger small" type="submit">Anulo pjesën e mbetur</button></form><?php else: ?><p>Pranuar: <?= e($order['received_at']??'—') ?></p><?php endif; ?></article><?php endforeach; ?><?php endif; ?></section>
<dialog class="supply-receive-dialog" id="supply-receive-dialog" aria-labelledby="supply-receive-title" aria-describedby="supply-receive-description">
    <div class="supply-receive-icon" aria-hidden="true">✓</div>
    <p class="eyebrow">KONFIRMIM I FURNIZIMIT</p>
    <h2 id="supply-receive-title">Prano furnizimin?</h2>
    <p id="supply-receive-description" class="supply-receive-description">Pas pranimit, sasitë regjistrohen në stok dhe drafti mbyllet.</p>
    <div class="supply-receive-summary">
        <div><span>Furnitori</span><strong data-receive-supplier>—</strong></div>
        <div><span>Vlera e furnizimit</span><strong><span data-receive-total>0.00</span> €</strong></div>
        <div><span>Referenca</span><strong>#<span data-receive-order>—</span></strong></div>
    </div>
    <p class="supply-receive-note">Kontrollo furnitorin dhe vlerën para se të vazhdosh. Sasia reale merret nga artikujt e këtij drafti.</p>
    <div class="supply-receive-actions">
        <button class="btn secondary" type="button" data-receive-cancel>Jo, kthehu</button>
        <button class="btn" type="button" data-receive-confirm>Po, pranoje</button>
    </div>
</dialog><section class="panel"><h2>Ndryshimet e çmimeve të furnizimit</h2><?php if ($priceHistory === []): ?><p class="empty">Nuk ka çmime furnizimi të regjistruara ende.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Produkti</th><th>Furnitori</th><th>Çmimi</th><th>Çmimi i mëparshëm</th><th>Data</th></tr></thead><tbody><?php foreach($priceHistory as $row): ?><tr><td><?= e($row['product_name']) ?></td><td><?= e($row['supplier_name']) ?></td><td><?= e(number_format((float)$row['unit_cost'],2)) ?> €</td><td><?= $row['previous_cost']===null?'Nuk ka bazë krahasimi':e(number_format((float)$row['previous_cost'],2)).' €' ?></td><td><?= e($row['received_at']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<script>
(() => {
    const table = document.querySelector('#supply-lines tbody');
    const addButton = document.getElementById('add-supply-line');
    if (!table || !addButton) return;
    addButton.addEventListener('click', () => {
        if (table.rows.length >= 30) {
            addButton.disabled = true;
            return;
        }
        const row = table.rows[table.rows.length - 1].cloneNode(true);
        row.querySelectorAll('select,input').forEach((field) => {
            field.value = '';
            field.required = false;
        });
        table.appendChild(row);
        if (table.rows.length >= 30) addButton.disabled = true;
    });
})();
</script><script>
(() => {
    const dialog = document.getElementById('supply-receive-dialog');
    if (!(dialog instanceof HTMLDialogElement)) return;
    const supplierOutput = dialog.querySelector('[data-receive-supplier]');
    const totalOutput = dialog.querySelector('[data-receive-total]');
    const orderOutput = dialog.querySelector('[data-receive-order]');
    const cancelButton = dialog.querySelector('[data-receive-cancel]');
    const confirmButton = dialog.querySelector('[data-receive-confirm]');
    let pendingForm = null;

    document.querySelectorAll('.receive-supply-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === 'true') {
                delete form.dataset.confirmed;
                return;
            }
            event.preventDefault();
            pendingForm = form;
            supplierOutput.textContent = form.dataset.supplier || '—';
            totalOutput.textContent = form.dataset.total || '0.00';
            orderOutput.textContent = form.dataset.order || '—';
            dialog.showModal();
        });
    });

    cancelButton?.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => { pendingForm = null; });
    confirmButton?.addEventListener('click', () => {
        if (!pendingForm) return;
        const form = pendingForm;
        pendingForm = null;
        form.dataset.confirmed = 'true';
        dialog.close();
        form.requestSubmit();
    });
})();
</script><?php admin_footer(); ?>
