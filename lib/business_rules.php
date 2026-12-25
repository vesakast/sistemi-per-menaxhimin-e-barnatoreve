<?php
declare(strict_types=1);

function hb_cart_stock_requirements(array $cart, array $bundleCart, array $offers): array
{
    $required=[];
    foreach($cart as $productId=>$quantity){$id=(int)$productId;$required[$id]=($required[$id]??0)+(int)$quantity;}
    foreach($bundleCart as $offerId=>$bundleQuantity){$offer=$offers[$offerId]??null;if(!$offer)continue;foreach($offer['artikujt'] as $item){$id=(int)$item['produkt_id'];$required[$id]=($required[$id]??0)+(int)$item['sasia']*(int)$bundleQuantity;}}
    return $required;
}

function hb_cart_stock_is_available(array $cart, array $bundleCart, array $products, array $offers): bool
{
    $stock=[];foreach($products as $id=>$product){$stock[(int)$id]=(int)$product['stoku_aktual'];}foreach($offers as $offer){foreach($offer['artikujt'] as $item){$stock[(int)$item['produkt_id']]=(int)$item['stoku_aktual'];}}
    foreach(hb_cart_stock_requirements($cart,$bundleCart,$offers) as $id=>$quantity){if(!isset($stock[$id])||$stock[$id]<$quantity)return false;}return true;
}

function hb_order_transition_allowed(string $current, string $next, string $role, ?int $assignedCourier, int $userId): bool
{
    if (!in_array($role, ['admin', 'farmacist', 'kurier'], true)) {
        return false;
    }
    $transitions=['Në pritje'=>['Në përgatitje','Anuluar'],'Në përgatitje'=>['Në rrugë','Anuluar'],'Në rrugë'=>['Dorëzuar','Anuluar']];
    if(!in_array($next,$transitions[$current]??[],true))return false;
    if($next==='Në rrugë'&&$assignedCourier===null)return false;
    return $role!=='kurier'||($assignedCourier===$userId&&in_array($current,['Në përgatitje','Në rrugë'],true)&&in_array($next,['Në rrugë','Dorëzuar','Anuluar'],true));
}

function hb_order_subtotal(array $lines): float
{
    $sum=0.0;foreach($lines as $line){$price=(float)($line['price']??-1);$quantity=(int)($line['quantity']??0);if($price<0||$quantity<1)throw new DomainException('Çmimi dhe sasia e artikullit nuk janë të vlefshme.');$sum+=$price*$quantity;}return round($sum,2);
}

function hb_payment_status(float $netPaid, float $orderTotal): string
{
    if ($netPaid <= 0.009) {
        return 'Papaguar';
    }
    if ($orderTotal > 0 && $netPaid + 0.009 >= $orderTotal) {
        return 'Paguar';
    }
    return 'Pjesërisht paguar';
}

function hb_otp_is_valid(string $submittedCode, string $storedHash, string $expiresAt, int $attempts, ?int $now = null): bool
{
    return $attempts < 5
        && preg_match('/^\d{6}$/D', $submittedCode) === 1
        && strtotime($expiresAt) > ($now ?? time())
        && password_verify($submittedCode, $storedHash);
}

function hb_public_order_tracking(array $order, array $items): array
{
    return [
        'tracking_code' => (string) ($order['kodi_gjurmimit'] ?? ''),
        'status' => (string) ($order['statusi'] ?? ''),
        'items' => array_map(static fn(array $item): array => [
            'product_name' => (string) ($item['emri_produktit'] ?? ''),
            'quantity' => (int) ($item['sasia'] ?? 0),
        ], $items),
        'total' => (float) ($order['totali'] ?? 0),
        'delivery_fee' => (float) ($order['tarifa_dorezimit'] ?? 0),
        'created_at' => $order['data_porosise'] ?? null,
        'delivered_at' => $order['data_dorezimit'] ?? null,
    ];
}
