<?php
declare(strict_types=1);

function receive_supply(PDO $pdo, int $orderId, array $receiveInput, ?int $userId): array
{
    if($orderId<1){throw new DomainException('Furnizimi nuk është i vlefshëm.');}
    $ownsTransaction=!$pdo->inTransaction();
    if($ownsTransaction){$pdo->beginTransaction();}
    try {
        $orderQuery=$pdo->prepare('SELECT id,status FROM me_supply_orders WHERE id=? FOR UPDATE');$orderQuery->execute([$orderId]);$order=$orderQuery->fetch();
        if(!$order||!in_array($order['status'],['draft','partially_received'],true)){throw new DomainException('Ky furnizim nuk ka sasi të hapura për pranim.');}
        $itemsQuery=$pdo->prepare('SELECT id,product_id,batch_number,quantity,received_quantity,unit_cost,expiry_date FROM me_supply_order_items WHERE supply_order_id=? ORDER BY id FOR UPDATE');$itemsQuery->execute([$orderId]);$items=$itemsQuery->fetchAll();
        if($items===[]){throw new DomainException('Drafti nuk ka artikuj.');}
        $receivedNow=0;$allComplete=true;
        foreach($items as $item){
            $amount=filter_var($receiveInput[$item['id']]??0,FILTER_VALIDATE_INT);$remaining=(int)$item['quantity']-(int)$item['received_quantity'];
            if($amount===false||$amount<0||$amount>$remaining){throw new DomainException('Sasia reale duhet të jetë nga zero deri në sasinë ende të papranuar.');}
            if($amount===0){if($remaining>0){$allComplete=false;}continue;}
            $receivedNow+=$amount;
            $existing=$pdo->prepare('SELECT id,data_skadence FROM me_stoku_batch WHERE produkt_id=? AND nr_batch=? FOR UPDATE');$existing->execute([$item['product_id'],$item['batch_number']]);$batch=$existing->fetch();
            if($batch&&$batch['data_skadence']!==$item['expiry_date']){throw new DomainException('Batch-i ekziston me datë tjetër skadence; pranimi u ndal për siguri.');}
            if($batch){$recallCheck=$pdo->prepare("SELECT 1 FROM me_batch_recalls WHERE batch_id=? AND status='active' LIMIT 1");$recallCheck->execute([$batch['id']]);if($recallCheck->fetchColumn()){throw new DomainException('Ky batch është i bllokuar me recall aktiv dhe nuk mund të rritet nga furnizimi.');}}
            if($batch){$batchId=(int)$batch['id'];$pdo->prepare('UPDATE me_stoku_batch SET sasia=sasia+? WHERE id=?')->execute([$amount,$batchId]);}
            else{$pdo->prepare('INSERT INTO me_stoku_batch (produkt_id,nr_batch,sasia,data_skadence) VALUES (?,?,?,?)')->execute([$item['product_id'],$item['batch_number'],$amount,$item['expiry_date']]);$batchId=(int)$pdo->lastInsertId();}
            $pdo->prepare("INSERT INTO me_stoku_levizjet (produkt_id,batch_id,sasia,lloji,nga_user_id) VALUES (?,?,?,'shtim',?)")->execute([$item['product_id'],$batchId,$amount,$userId]);
            $newTotal=(int)$item['received_quantity']+$amount;$allComplete=$allComplete&&$newTotal===(int)$item['quantity'];
            $pdo->prepare('UPDATE me_supply_order_items SET received_batch_id=?,received_quantity=? WHERE id=?')->execute([$batchId,$newTotal,$item['id']]);
        }
        if($receivedNow<1){throw new DomainException('Vendos të paktën një sasi reale për pranim.');}
        $newStatus=$allComplete?'received':'partially_received';
        $pdo->prepare('UPDATE me_supply_orders SET status=?,received_at=COALESCE(received_at,CURRENT_TIMESTAMP) WHERE id=?')->execute([$newStatus,$orderId]);
        $pdo->prepare("INSERT INTO me_admin_njoftimet (lloji,titulli,mesazhi,roli_target,ref_tipi,ref_id) VALUES ('stok','Furnizimi u pranua',?,'admin','stock_movement',?)")->execute(["Furnizimi #{$orderId} u pranua; sasitë u shtuan në batch-et përkatëse.",$orderId]);
        intelligence_audit($pdo,'Pranoi furnizim #'.$orderId,'supplier','supply_order',$orderId,['status'=>$order['status']],['status'=>$newStatus,'received_now'=>$receivedNow]);
        if($ownsTransaction){$pdo->commit();}
        return ['status'=>$newStatus,'received_now'=>$receivedNow];
    } catch(Throwable $exception) {
        if($ownsTransaction&&$pdo->inTransaction()){$pdo->rollBack();}
        throw $exception;
    }
}
