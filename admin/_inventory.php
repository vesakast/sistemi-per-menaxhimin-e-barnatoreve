<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/business_rules.php';

function adjust_batch_stock(PDO $pdo, int $batchId, int $quantity, string $direction, string $reason, ?int $userId): int
{
    $reason=trim($reason);
    if($batchId<1||$quantity<1||$quantity>100000||!in_array($direction,['shto','hiq'],true)||$reason===''||mb_strlen($reason,'UTF-8')>500){throw new DomainException('Zgjidhni lotin, sasinë, drejtimin dhe arsyen e korrigjimit.');}
    $ownsTransaction=!$pdo->inTransaction();
    if($ownsTransaction){$pdo->beginTransaction();}
    try {
        $query=$pdo->prepare('SELECT id,produkt_id,nr_batch,sasia FROM me_stoku_batch WHERE id=? FOR UPDATE');$query->execute([$batchId]);$batch=$query->fetch();
        if(!$batch||($direction==='hiq'&&(int)$batch['sasia']<$quantity)){throw new DomainException('Loti nuk u gjet ose sasia për heqje tejkalon stokun aktual.');}
        $signed=$direction==='shto'?$quantity:-$quantity;
        $pdo->prepare('UPDATE me_stoku_batch SET sasia=sasia+? WHERE id=?')->execute([$signed,$batchId]);
        $pdo->prepare("INSERT INTO me_stoku_levizjet (produkt_id,batch_id,sasia,lloji,nga_user_id,shenim) VALUES (?,?,?,'korrigjim',?,?)")->execute([$batch['produkt_id'],$batchId,$signed,$userId,$reason]);
        audit_log($pdo,'Korrigjoi stokun e batch-it '.$batch['nr_batch'],['module'=>'stock','object_type'=>'batch','object_id'=>$batchId,'before'=>['quantity'=>(int)$batch['sasia']],'after'=>['quantity'=>(int)$batch['sasia']+$signed,'reason'=>$reason,'user_id'=>$userId]]);
        if($ownsTransaction){$pdo->commit();}
        return (int)$batch['sasia']+$signed;
    } catch(Throwable $exception) {
        if($ownsTransaction&&$pdo->inTransaction()){$pdo->rollBack();}
        throw $exception;
    }
}

function reserve_stock(PDO $pdo, int $productId, int $quantity, int $orderId, ?int $userId, bool $webOnly = false): void
{
    $productQuery = $pdo->prepare(
        'SELECT id FROM me_produktet WHERE id = ? AND aktiv = 1'
        . ($webOnly ? ' AND i_dukshem_ne_web = 1' : '')
        . ' FOR UPDATE'
    );
    $productQuery->execute([$productId]);
    if (!$productQuery->fetchColumn()) {
        throw new DomainException('Një produkt nuk është më i disponueshëm.');
    }

    $batchQuery = $pdo->prepare(
        "SELECT id, sasia FROM me_stoku_batch
         WHERE produkt_id = ? AND sasia > 0 AND (data_skadence IS NULL OR data_skadence >= CURDATE())
           AND NOT EXISTS (
             SELECT 1 FROM me_batch_recalls r WHERE r.batch_id = me_stoku_batch.id AND r.status = 'active'
           )
         ORDER BY data_skadence IS NULL, data_skadence, id FOR UPDATE"
    );
    $batchQuery->execute([$productId]);
    $remaining = $quantity;

    foreach ($batchQuery->fetchAll() as $batch) {
        if ($remaining === 0) {
            break;
        }
        $deduct = min($remaining, (int) $batch['sasia']);
        $stockUpdate = $pdo->prepare('UPDATE me_stoku_batch SET sasia = sasia - ? WHERE id = ? AND sasia >= ?');
        $stockUpdate->execute([$deduct, $batch['id'], $deduct]);
        if ($stockUpdate->rowCount() !== 1) {
            throw new DomainException('Stoku ndryshoi gjatë rezervimit. Provoni përsëri.');
        }
        if ($deduct > 0) {
            $pdo->prepare(
                "INSERT INTO me_stoku_levizjet
                 (produkt_id, batch_id, sasia, lloji, porosia_id, nga_user_id)
                 VALUES (?, ?, ?, 'shitje', ?, ?)"
            )->execute([$productId, $batch['id'], -$deduct, $orderId, $userId]);
            $remaining -= $deduct;
        }
    }

    if ($remaining > 0) {
        throw new DomainException('Nuk ka stok të mjaftueshëm për një nga produktet.');
    }
}

function order_has_active_recalled_batch(PDO $pdo, int $orderId): bool
{
    $query = $pdo->prepare(
        "SELECT 1 FROM me_stoku_levizjet l
         JOIN me_batch_recalls r ON r.batch_id=l.batch_id AND r.status='active'
         WHERE l.porosia_id=? AND l.lloji='shitje' AND l.sasia<0 LIMIT 1"
    );
    $query->execute([$orderId]);
    return (bool) $query->fetchColumn();
}

function transition_order_status(PDO $pdo, int $orderId, string $newStatus, string $reason, int $userId, string $role, bool $paymentCollected): array
{
    $query=$pdo->prepare('SELECT statusi,kurier_id FROM me_porosite_online WHERE id=? FOR UPDATE');$query->execute([$orderId]);$order=$query->fetch();
    if(!$order){throw new DomainException('Porosia nuk u gjet.');}
    $old=(string)$order['statusi'];
    if(!hb_order_transition_allowed($old,$newStatus,$role,$order['kurier_id']===null?null:(int)$order['kurier_id'],$userId)) { throw new DomainException('Ky ndryshim statusi nuk lejohet për këtë porosi.'); }
    if($newStatus==='Anuluar'&&trim($reason)===''){throw new DomainException('Arsyeja e anulimit është e detyrueshme.');}
    if($newStatus==='Dorëzuar'&&!$paymentCollected){throw new DomainException('Konfirmoni pranimin e pagesës cash para se porosia të shënohet e dorëzuar.');}
    if($newStatus==='Në përgatitje'){$missing=$pdo->prepare("SELECT COUNT(*) FROM me_stoku_levizjet l LEFT JOIN me_porosi_batch_konfirmimet c ON c.movement_id=l.id AND c.porosia_id=l.porosia_id AND c.batch_id=l.batch_id AND c.sasia=-l.sasia WHERE l.porosia_id=? AND l.lloji='shitje' AND l.sasia<0 AND c.movement_id IS NULL");$missing->execute([$orderId]);if((int)$missing->fetchColumn()>0){throw new DomainException('Konfirmoni fizikisht lotet FEFO para përgatitjes.');}}
    if(in_array($newStatus,['Në rrugë','Dorëzuar'],true)&&order_has_active_recalled_batch($pdo,$orderId)){throw new DomainException('Dërgimi u bllokua: porosia përmban produkt nga batch me recall aktiv.');}
    if($newStatus==='Anuluar'){restore_order_stock($pdo,$orderId,$userId);}
    $cancelledBy=$newStatus==='Anuluar'?($role==='kurier'?'kurieri':'stafi'):null;$delivered=$newStatus==='Dorëzuar'?date('Y-m-d H:i:s'):null;$reasonValue=$newStatus==='Anuluar'?substr($reason,0,255):null;
    $pdo->prepare('UPDATE me_porosite_online SET statusi=?,data_dorezimit=?,anuluar_nga=?,arsyeja_anullimit=? WHERE id=?')->execute([$newStatus,$delivered,$cancelledBy,$reasonValue,$orderId]);
    $pdo->prepare('INSERT INTO me_porosi_statuset (porosia_id,statusi,nga_user_id,shenim) VALUES (?,?,?,?)')->execute([$orderId,$newStatus,$userId,$reasonValue]);
    if($newStatus==='Dorëzuar'){record_cash_on_delivery_payment($pdo,$orderId,$userId);}
    $pdo->prepare("INSERT INTO me_admin_njoftimet (lloji,titulli,mesazhi,roli_target,ref_tipi,ref_id) VALUES ('porosi','U përditësua statusi i porosisë',?,'te_gjithe','porosi',?)")->execute(["Porosia #{$orderId}: {$old} → {$newStatus}.",$orderId]);
    audit_log($pdo,"Ndryshoi porosinë #{$orderId} nga {$old} në {$newStatus}",['module'=>'sales','object_type'=>'order','object_id'=>$orderId,'before'=>['status'=>$old],'after'=>['status'=>$newStatus]]);
    return ['old_status'=>$old,'courier_id'=>$order['kurier_id']];
}

function create_order_with_lines(PDO $pdo, array $customer, array $lines, float $subtotal, float $shipping, string $source, ?int $userId, string $statusNote, bool $webOnly = false): array
{
    if(!in_array($source,['web','manual'],true)||$lines===[]){throw new DomainException('Porosia ose artikujt nuk janë të vlefshëm.');}
    $subtotal=hb_order_subtotal($lines);
    $settings=$pdo->query('SELECT tarifa_dorezimit,dergesa_falas_mbi FROM me_cilesimet WHERE id=1')->fetch();if(!$settings){throw new DomainException('Cilësimet e dërgesës nuk janë konfiguruar.');}$shipping=$settings['dergesa_falas_mbi']!==null&&$subtotal>=(float)$settings['dergesa_falas_mbi']?0.0:(float)$settings['tarifa_dorezimit'];
    $tracking=generate_tracking_code($pdo);$customerId=filter_var($customer['customer_id']??null,FILTER_VALIDATE_INT)?:null;
    if($customerId){$insert=$pdo->prepare("INSERT INTO me_porosite_online (kodi_gjurmimit,burimi,klienti,klient_id,email,telefoni,qyteti,adresa,shenime,nentotali,tarifa_dorezimit,totali) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");$insert->execute([$tracking,$source,$customer['name'],$customerId,$customer['email']?:null,$customer['phone'],$customer['city'],$customer['address'],$customer['notes']?:null,$subtotal,$shipping,$subtotal+$shipping]);}
    else{$insert=$pdo->prepare("INSERT INTO me_porosite_online (kodi_gjurmimit,burimi,klienti,email,telefoni,qyteti,adresa,shenime,nentotali,tarifa_dorezimit,totali) VALUES (?,?,?,?,?,?,?,?,?,?,?)");$insert->execute([$tracking,$source,$customer['name'],$customer['email']?:null,$customer['phone'],$customer['city'],$customer['address'],$customer['notes']?:null,$subtotal,$shipping,$subtotal+$shipping]);}
    $orderId=(int)$pdo->lastInsertId();ensure_order_invoice_number($pdo,$orderId);
    $itemInsert=$pdo->prepare('INSERT INTO me_porosi_items (porosia_id,produkt_id,emri_produktit,cmimi,sasia) VALUES (?,?,?,?,?)');
    foreach($lines as $line){$itemInsert->execute([$orderId,$line['product_id']??null,$line['name'],$line['price'],$line['quantity']]);foreach(($line['allocations']??[]) as $allocation){reserve_stock($pdo,(int)$allocation['product_id'],(int)$allocation['quantity'],$orderId,$userId,$webOnly);}}
    $pdo->prepare('INSERT INTO me_porosi_statuset (porosia_id,statusi,nga_user_id,shenim) VALUES (?,?,?,?)')->execute([$orderId,'Në pritje',$userId,$statusNote]);
    insert_admin_notification($pdo,'porosi','U regjistrua porosia',"U regjistrua porosia {$tracking}.",'te_gjithe','porosi',$orderId);
    return ['id'=>$orderId,'tracking_code'=>$tracking,'subtotal'=>$subtotal,'shipping'=>$shipping,'total'=>$subtotal+$shipping];
}

function restore_order_stock(PDO $pdo, int $orderId, ?int $userId): void
{
    $movementsQuery = $pdo->prepare(
        "SELECT id, produkt_id, batch_id, -sasia AS sasia
         FROM me_stoku_levizjet
         WHERE porosia_id = ? AND lloji = 'shitje' AND sasia < 0
         ORDER BY id FOR UPDATE"
    );
    $movementsQuery->execute([$orderId]);
    $movements = $movementsQuery->fetchAll();
    if ($movements === []) {
        throw new DomainException('Nuk u gjet regjistrimi i stokut për këtë porosi.');
    }

    foreach ($movements as $movement) {
        if ($movement['batch_id'] === null) {
            throw new DomainException('Batch-i origjinal i stokut nuk është më i disponueshëm.');
        }
        $batchLock = $pdo->prepare('SELECT id FROM me_stoku_batch WHERE id = ? FOR UPDATE');
        $batchLock->execute([$movement['batch_id']]);
        if (!$batchLock->fetchColumn()) {
            throw new DomainException('Batch-i origjinal i stokut nuk është më i disponueshëm.');
        }
        $pdo->prepare('UPDATE me_stoku_batch SET sasia = sasia + ? WHERE id = ?')
            ->execute([$movement['sasia'], $movement['batch_id']]);
        $pdo->prepare(
            "INSERT INTO me_stoku_levizjet
             (produkt_id, batch_id, sasia, lloji, porosia_id, nga_user_id)
             VALUES (?, ?, ?, 'anullim', ?, ?)"
        )->execute([
            $movement['produkt_id'],
            $movement['batch_id'],
            $movement['sasia'],
            $orderId,
            $userId,
        ]);
    }
}
