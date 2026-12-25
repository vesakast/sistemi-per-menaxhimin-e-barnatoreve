<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(2); }
$database=(string)(getenv('DB_NAME')?:'');
if (!preg_match('/(?:^|_)test$/i',$database)) { fwrite(STDERR,"Refusing integration test: set DB_NAME to a dedicated database ending in _test.\n"); exit(2); }
ini_set('session.save_path',sys_get_temp_dir());
require dirname(__DIR__).'/web/_functions.php';
require_once dirname(__DIR__).'/admin/_inventory.php';
require_once dirname(__DIR__).'/admin/_functions.php';
require_once dirname(__DIR__).'/admin/_intelligence.php';
require_once dirname(__DIR__).'/admin/_supplier_inventory.php';

$checks=0;
$expect=static function(bool $condition,string $name)use(&$checks):void{if(!$condition)throw new RuntimeException('FAIL: '.$name);++$checks;};
$expectDomain=static function(callable $action,string $name)use($expect):void{try{$action();}catch(DomainException){$expect(true,$name);return;}$expect(false,$name);};
$pdo->beginTransaction();
try {
    $suffix=bin2hex(random_bytes(5));
    $user=$pdo->prepare("INSERT INTO me_perdoruesit (emri,username,email,fjalekalimi,rooli) VALUES (?,?,?,?,?)");
    $user->execute(['Test Pharmacist','test-pharm-'.$suffix,'pharm-'.$suffix.'@example.invalid',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),'farmacist']);
    $pharmacistId=(int)$pdo->lastInsertId();
    $user->execute(['Test Courier','test-cour-'.$suffix,'cour-'.$suffix.'@example.invalid',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),'kurier']);
    $courierId=(int)$pdo->lastInsertId();

    $customerEmail='customer-'.$suffix.'@example.invalid';
    $pdo->prepare('INSERT INTO me_klientet (emri,email,fjalekalimi_hash,email_verifikuar) VALUES (?,?,?,0)')->execute(['Test Customer',$customerEmail,password_hash('initial-password-123',PASSWORD_DEFAULT)]);
    $customerId=(int)$pdo->lastInsertId();
    $oldVerifyToken=create_customer_security_token($pdo,$customerId,'verify_email');
    $verifyToken=create_customer_security_token($pdo,$customerId,'verify_email');
    $storedToken=$pdo->prepare("SELECT token_hash,expires_at FROM me_klient_linket_sigurise WHERE klient_id=? AND purpose='verify_email' AND used_at IS NULL");
    $storedToken->execute([$customerId]);$tokenRecord=$storedToken->fetch();
    $expect($tokenRecord['token_hash']===hash('sha256',$verifyToken)&&$tokenRecord['token_hash']!==$verifyToken,'security token is stored only as a hash');
    $expect(strtotime((string)$tokenRecord['expires_at'])>time()+1700,'security token expires after a limited interval');
    $expect(consume_customer_security_token($pdo,$oldVerifyToken,'verify_email')===null,'reissued verification link invalidates the previous link');
    $verifiedCustomerId=consume_customer_security_token($pdo,$verifyToken,'verify_email');
    $expect($verifiedCustomerId===$customerId,'valid email verification token resolves to its customer');
    complete_customer_email_verification($pdo,$customerId);
    $expect((int)$pdo->query('SELECT email_verifikuar FROM me_klientet WHERE id='.$customerId)->fetchColumn()===1,'email verification activates the customer email');
    $expect(consume_customer_security_token($pdo,$verifyToken,'verify_email')===null,'verification token cannot be reused');
    $resetToken=create_customer_security_token($pdo,$customerId,'reset_password');
    $sessionHash=hash('sha256','review-session-'.$suffix);
    $pdo->prepare("INSERT INTO me_user_sessions (account_type,account_id,account_label,role_label,session_hash) VALUES ('customer',?,'Test Customer','Klient',?)")->execute([$customerId,$sessionHash]);
    $resetCustomerId=consume_customer_security_token($pdo,$resetToken,'reset_password');
    $expect($resetCustomerId===$customerId,'valid password-reset token resolves to its customer');
    complete_customer_password_reset($pdo,$customerId,'new-secure-password-456');
    $newHash=$pdo->query('SELECT fjalekalimi_hash FROM me_klientet WHERE id='.$customerId)->fetchColumn();
    $expect(password_verify('new-secure-password-456',(string)$newHash),'password reset stores a verifiable password hash');
    $expect($pdo->query("SELECT ended_reason FROM me_user_sessions WHERE session_hash=".$pdo->quote($sessionHash))->fetchColumn()==='revoked','password reset revokes the customer active session');
    $expiredToken=create_customer_security_token($pdo,$customerId,'reset_password');
    $pdo->prepare('UPDATE me_klient_linket_sigurise SET expires_at=DATE_SUB(NOW(),INTERVAL 1 MINUTE) WHERE token_hash=?')->execute([hash('sha256',$expiredToken)]);
    $expect(consume_customer_security_token($pdo,$expiredToken,'reset_password')===null,'expired password-reset token is rejected');

    $pdo->prepare('INSERT INTO me_produktet (sku,slug,emri,cmimi,aktiv,i_dukshem_ne_web) VALUES (?,?,?,5,1,1)')->execute(['PR-'.$suffix,'pr-'.$suffix,'Professor review '.$suffix]);
    $productId=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO me_stoku_batch (produkt_id,nr_batch,sasia,data_skadence) VALUES (?,?,10,DATE_ADD(CURDATE(),INTERVAL 180 DAY))')->execute([$productId,'PR-'.$suffix]);
    $batchId=(int)$pdo->lastInsertId();
    $expect(adjust_batch_stock($pdo,$batchId,2,'hiq','Prove produkt i dëmtuar',$pharmacistId)===8,'stock correction removes damaged units');
    $expect(adjust_batch_stock($pdo,$batchId,3,'shto','Prove diferencë inventarizimi',$pharmacistId)===11,'stock correction can add inventory difference');
    $movementQuery=$pdo->prepare("SELECT sasia,lloji,nga_user_id,shenim FROM me_stoku_levizjet WHERE batch_id=? AND lloji='korrigjim' ORDER BY id");$movementQuery->execute([$batchId]);$corrections=$movementQuery->fetchAll();
    $expect(count($corrections)===2&&(int)$corrections[0]['nga_user_id']===$pharmacistId&&$corrections[0]['shenim']==='Prove produkt i dëmtuar','stock correction records reason and responsible user');
    $expectDomain(static fn()=>adjust_batch_stock($pdo,$batchId,100,'hiq','Sasi e tepruar',$pharmacistId),'stock correction rejects removing more than available');
    $tracking=generate_tracking_code($pdo);
    $pdo->prepare('INSERT INTO me_porosite_online (kodi_gjurmimit,klienti,telefoni,adresa,totali) VALUES (?,?,?,?,12.50)')->execute([$tracking,'Test customer','000','Test address']);
    $orderId=(int)$pdo->lastInsertId();
    $invoice=ensure_order_invoice_number($pdo,$orderId);
    $expect((bool)preg_match('/^HB-\d{8}-\d{6}$/',$invoice),'invoice number is created in a stable format');

    reserve_stock($pdo,$productId,2,$orderId,$pharmacistId,true);
    $movement=$pdo->prepare("SELECT id FROM me_stoku_levizjet WHERE porosia_id=? AND lloji='shitje' AND batch_id=?");
    $movement->execute([$orderId,$batchId]);
    $movementId=(int)$movement->fetchColumn();
    $expectDomain(static fn()=>transition_order_status($pdo,$orderId,'Në përgatitje','',$pharmacistId,'farmacist',false),'preparation is blocked before physical batch confirmation');
    $pdo->prepare('INSERT INTO me_porosi_batch_konfirmimet (porosia_id,movement_id,batch_id,sasia,konfirmuar_nga) VALUES (?,?,?,?,?)')->execute([$orderId,$movementId,$batchId,2,$pharmacistId]);
    transition_order_status($pdo,$orderId,'Në përgatitje','',$pharmacistId,'farmacist',false);
    $pdo->prepare('UPDATE me_porosite_online SET kurier_id=? WHERE id=?')->execute([$courierId,$orderId]);
    $pdo->prepare("INSERT INTO me_batch_recalls (batch_id,reason,recalled_by) VALUES (?,?,?)")->execute([$batchId,'Test recall',$pharmacistId]);
    $expectDomain(static fn()=>transition_order_status($pdo,$orderId,'Në rrugë','',$pharmacistId,'farmacist',false),'active recalled batch blocks dispatch');
    transition_order_status($pdo,$orderId,'Anuluar','Test cancellation',$pharmacistId,'farmacist',false);
    $expect((int)$pdo->query('SELECT sasia FROM me_stoku_batch WHERE id='.$batchId)->fetchColumn()===11,'order cancellation restores the reserved batch stock');
    $expect($pdo->query("SELECT COUNT(*) FROM me_stoku_levizjet WHERE porosia_id={$orderId} AND lloji='anullim'")->fetchColumn()>=1,'order cancellation writes a stock reversal movement');

    $paymentTracking=generate_tracking_code($pdo);
    $pdo->prepare('INSERT INTO me_porosite_online (kodi_gjurmimit,klienti,telefoni,adresa,totali) VALUES (?,?,?,?,12.50)')->execute([$paymentTracking,'Test payment customer','000','Test address']);
    $paymentOrderId=(int)$pdo->lastInsertId();
    $expect(record_cash_on_delivery_payment($pdo,$paymentOrderId,$pharmacistId)===null,'cash-on-delivery payment helper runs');
    $payment=$pdo->prepare('SELECT statusi_pageses,(SELECT COUNT(*) FROM me_pagesa_regjistri WHERE porosia_id=?) AS payment_rows FROM me_porosite_online WHERE id=?');
    $payment->execute([$paymentOrderId,$paymentOrderId]);$paymentRow=$payment->fetch();
    $expect($paymentRow['statusi_pageses']==='Paguar'&&(int)$paymentRow['payment_rows']===1,'cash-on-delivery payment is recorded separately from delivery status');

    $ip='test-'.$suffix;
    for($i=0;$i<10;$i++){$expect(tracking_rate_allowed($pdo,$ip),'tracking request within limit is allowed');}
    $expect(!tracking_rate_allowed($pdo,$ip),'tracking request over limit is rejected');

    $supplierName='Review supplier '.$suffix;
    $pdo->prepare('INSERT INTO me_suppliers (name) VALUES (?)')->execute([$supplierName]);
    $supplierId=(int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO me_supply_orders (supplier_id) VALUES (?)")->execute([$supplierId]);
    $supplyOrderId=(int)$pdo->lastInsertId();
    $supplyBatchNumber='PR-SUP-'.$suffix;
    $pdo->prepare('INSERT INTO me_supply_order_items (supply_order_id,product_id,batch_number,quantity,unit_cost) VALUES (?,?,?,?,?)')->execute([$supplyOrderId,$productId,$supplyBatchNumber,10,4.00]);
    $lineOneId=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO me_supply_order_items (supply_order_id,product_id,batch_number,quantity,unit_cost) VALUES (?,?,?,?,?)')->execute([$supplyOrderId,$productId,$supplyBatchNumber,1,8.00]);
    $lineTwoId=(int)$pdo->lastInsertId();
    $partialReceipt=receive_supply($pdo,$supplyOrderId,[$lineOneId=>3,$lineTwoId=>1],$pharmacistId);
    $expect($partialReceipt['status']==='partially_received'&&(int)$partialReceipt['received_now']===4,'supply can be partially received and remains open');
    $supplierSummary=$pdo->prepare("SELECT COUNT(d.id) AS deliveries,COALESCE(SUM(d.total_value),0) AS total_value FROM me_suppliers s LEFT JOIN (SELECT o.id,o.supplier_id,SUM(i.received_quantity*i.unit_cost) AS total_value FROM me_supply_orders o JOIN me_supply_order_items i ON i.supply_order_id=o.id WHERE o.received_at IS NOT NULL AND i.received_quantity>0 GROUP BY o.id) d ON d.supplier_id=s.id WHERE s.id=? GROUP BY s.id");
    $supplierSummary->execute([$supplierId]);$summary=$supplierSummary->fetch();
    $expect((int)$summary['deliveries']===1,'partially received supply appears in supplier delivery count');
    $expect(abs((float)$summary['total_value']-20.0)<0.001,'supplier value uses received quantity rather than planned quantity');
    $batchCost=$pdo->prepare('SELECT SUM(unit_cost*received_quantity)/NULLIF(SUM(received_quantity),0) FROM me_supply_order_items WHERE received_batch_id=? AND received_quantity>0');
    $supplyBatchId=$pdo->query("SELECT received_batch_id FROM me_supply_order_items WHERE id={$lineOneId}")->fetchColumn();
    $batchCost->execute([$supplyBatchId]);
    $expect(abs((float)$batchCost->fetchColumn()-5.0)<0.001,'batch cost uses quantity-weighted supplier prices');
    $finalReceipt=receive_supply($pdo,$supplyOrderId,[$lineOneId=>7,$lineTwoId=>0],$pharmacistId);
    $expect($finalReceipt['status']==='received'&&(int)$finalReceipt['received_now']===7,'second receipt closes the remaining supply quantity');
    $expect((int)$pdo->query("SELECT sasia FROM me_stoku_batch WHERE id=".(int)$supplyBatchId)->fetchColumn()===11,'partial and final receipts accumulate in the matching batch');

    $pdo->rollBack();
    echo "PASS: {$checks} professor-review integration assertions (customer security links, invoice, physical picking, recall dispatch block, cash payment, tracking rate limit and partial supply reporting).\n";
} catch(Throwable $exception) {
    if($pdo->inTransaction()){$pdo->rollBack();}
    fwrite(STDERR,'FAIL: '.$exception->getMessage()."\n");
    exit(1);
}
