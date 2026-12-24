<?php
declare(strict_types=1);

const HB_DELIVERY_CAPACITY = 10;
const HB_DELIVERY_MIN_GROUP = 5;

function hb_delivery_today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/Belgrade')))->format('Y-m-d');
}

function hb_delivery_date(string $date): DateTimeImmutable
{
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Europe/Belgrade'));
    if (!$parsed || $parsed->format('Y-m-d') !== $date || $date < hb_delivery_today()) {
        throw new DomainException('Zgjidhni një datë të vlefshme nga sot e tutje.');
    }
    return $parsed;
}

function hb_delivery_city(string $city): string
{
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $city) ?? $city), 'UTF-8');
}

// Every scheduling operation takes the same row lock inside its transaction.
function hb_delivery_lock(PDO $pdo): void
{
    if (!$pdo->inTransaction() || $pdo->query('SELECT id FROM me_kalendar_lock WHERE id=1 FOR UPDATE')->fetchColumn() === false) {
        throw new RuntimeException('Migrimi i kalendarit mungon ose transaksioni nuk është aktiv.');
    }
}

function hb_delivery_day_load(PDO $pdo, int $dayId): array
{
    $query = $pdo->prepare("SELECT o.qyteti FROM me_kalendar_porosi k
        JOIN me_porosite_online o ON o.id=k.porosia_id
        WHERE k.dita_id=? AND o.statusi <> 'Anuluar'");
    $query->execute([$dayId]);
    return $query->fetchAll(PDO::FETCH_COLUMN);
}

function hb_delivery_assign(PDO $pdo, array $ids, int $courier, string $date, ?int $actor): void
{
    hb_delivery_date($date);
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids || min($ids) < 1 || count($ids) > HB_DELIVERY_CAPACITY) {
        throw new DomainException('Zgjidhni nga 1 deri në 10 porosi.');
    }
    hb_delivery_lock($pdo);
    $q = $pdo->prepare("SELECT id FROM me_perdoruesit WHERE id=? AND rooli='kurier' AND statusi='Aktiv'");
    $q->execute([$courier]);
    if (!$q->fetchColumn()) {
        throw new DomainException('Kurieri nuk është aktiv.');
    }
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $q = $pdo->prepare("SELECT o.id,o.qyteti,o.statusi,k.dita_id FROM me_porosite_online o
        LEFT JOIN me_kalendar_porosi k ON k.porosia_id=o.id WHERE o.id IN ($marks) FOR UPDATE");
    $q->execute($ids);
    $orders = $q->fetchAll();
    if (count($orders) !== count($ids)) {
        throw new DomainException('Një ose më shumë porosi nuk u gjetën.');
    }
    $city = hb_delivery_city($orders[0]['qyteti']);
    foreach ($orders as $order) {
        if ($order['dita_id'] !== null || !in_array($order['statusi'], ['Në pritje','Në përgatitje'], true)
            || hb_delivery_city($order['qyteti']) !== $city) {
            throw new DomainException('Zgjidhni porosi të paplanifikuara, në përgatitje ose në pritje, nga i njëjti qytet.');
        }
    }
    $q = $pdo->prepare('SELECT * FROM me_kalendar_dite WHERE kurier_id=? AND data=? FOR UPDATE');
    $q->execute([$courier, $date]);
    $day = $q->fetch();
    if ($day && (int) $day['ndryshuar'] === 1) {
        throw new DomainException('Kjo ditë është e kyçur pas ndryshimit të datës.');
    }
    $load = $day ? hb_delivery_day_load($pdo, (int) $day['id']) : [];
    if (count($load) + count($ids) > HB_DELIVERY_CAPACITY) {
        throw new DomainException('Kufiri është 10 porosi për kurier në ditë.');
    }
    foreach ($load as $existingCity) {
        if (hb_delivery_city($existingCity) !== $city) {
            throw new DomainException('Kjo ditë përmban porosi për një qytet tjetër.');
        }
    }
    if ($day) {
        $dayId = (int) $day['id'];
        if ($day['gjendja'] === 'lire') {
            $pdo->prepare("UPDATE me_kalendar_dite SET gjendja='planifikuar',arsyeja=NULL,ndryshuar_nga=NULL,
                nga_data=NULL,ne_data=NULL,ndryshuar_me=NULL WHERE id=?")->execute([$dayId]);
        }
    } else {
        $pdo->prepare('INSERT INTO me_kalendar_dite (kurier_id,data) VALUES (?,?)')->execute([$courier, $date]);
        $dayId = (int) $pdo->lastInsertId();
    }
    $link = $pdo->prepare('INSERT INTO me_kalendar_porosi (porosia_id,dita_id) VALUES (?,?)');
    $update = $pdo->prepare('UPDATE me_porosite_online SET kurier_id=? WHERE id=?');
    $history = $pdo->prepare('INSERT INTO me_porosi_statuset (porosia_id,statusi,nga_user_id,shenim) VALUES (?,?,?,?)');
    foreach ($orders as $order) {
        $link->execute([$order['id'], $dayId]);
        $update->execute([$courier, $order['id']]);
        $history->execute([$order['id'], $order['statusi'], $actor, "U planifikua dërgesa më $date"]);
    }
    $pdo->prepare("INSERT INTO me_admin_njoftimet (lloji,titulli,mesazhi,roli_target,perdorues_id,ref_tipi,ref_id)
        VALUES ('porosi','Porosi të planifikuara',?,'kurier',?,'kalendar',?)")
        ->execute([count($ids) . " porosi për " . $orders[0]['qyteti'] . " më $date.", $courier, $dayId]);
}

// Preserve the existing API's courier assignment when no date was supplied.
function hb_delivery_assign_next(PDO $pdo, int $orderId, int $courier, int $actor): void
{
    hb_delivery_lock($pdo);
    $q = $pdo->prepare('SELECT o.qyteti,o.kurier_id,k.dita_id FROM me_porosite_online o
        LEFT JOIN me_kalendar_porosi k ON k.porosia_id=o.id WHERE o.id=? FOR UPDATE');
    $q->execute([$orderId]);
    $order = $q->fetch();
    if (!$order) {
        throw new DomainException('Porosia nuk u gjet.');
    }
    if ($order['dita_id'] !== null) {
        if ((int) $order['kurier_id'] === $courier) {
            return;
        }
        throw new DomainException('Porosia është në kalendar. Ndryshimet e planifikimit bëhen nga kalendari.');
    }
    $city = hb_delivery_city((string) $order['qyteti']);
    $q = $pdo->prepare('SELECT * FROM me_kalendar_dite WHERE kurier_id=? AND data>=?');
    $q->execute([$courier,hb_delivery_today()]);
    $days = [];
    foreach ($q->fetchAll() as $day) {
        $days[$day['data']] = $day;
    }
    $today = hb_delivery_date(hb_delivery_today());
    for ($i=0; $i<90; $i++) {
        $date = $today->modify("+$i days")->format('Y-m-d');
        $day = $days[$date] ?? null;
        if ($day && $day['ndryshuar']) {
            continue;
        }
        $load = $day ? hb_delivery_day_load($pdo, (int)$day['id']) : [];
        if (count($load) >= HB_DELIVERY_CAPACITY || array_filter($load, fn($c) => hb_delivery_city($c) !== $city)) {
            continue;
        }
        hb_delivery_assign($pdo, [$orderId], $courier, $date, $actor);
        return;
    }
    throw new DomainException('Nuk ka ditë të lirë për këtë kurier në 90 ditët e ardhshme.');
}

// Plan oldest orders first, keeping each courier/day in one city.
function hb_delivery_plan(PDO $pdo): int
{
    $pdo->beginTransaction();
    try {
        hb_delivery_lock($pdo);
        $couriers = $pdo->query("SELECT id FROM me_perdoruesit WHERE rooli='kurier' AND statusi='Aktiv' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        $orders = $pdo->query("SELECT o.id,o.qyteti,o.kurier_id FROM me_porosite_online o
            LEFT JOIN me_kalendar_porosi k ON k.porosia_id=o.id
            WHERE k.porosia_id IS NULL AND o.statusi IN ('Në pritje','Në përgatitje')
            ORDER BY o.data_porosise,o.id FOR UPDATE")->fetchAll();
        $groups = [];
        foreach ($orders as $order) {
            $key = hb_delivery_city($order['qyteti']) . '|' . (int) $order['kurier_id'];
            $groups[$key][] = $order;
        }
        $today = hb_delivery_today();
        $days = $pdo->prepare('SELECT * FROM me_kalendar_dite WHERE data>=?');
        $days->execute([$today]);
        $slots = [];
        foreach ($days->fetchAll() as $day) {
            $load = hb_delivery_day_load($pdo, (int) $day['id']);
            $slots[$day['data']][(int) $day['kurier_id']] = [
                'count' => count($load), 'city' => $load ? hb_delivery_city($load[0]) : '',
                'closed' => (int) $day['ndryshuar'] === 1,
            ];
        }
        $total = 0;
        foreach ($groups as $group) {
            $city = hb_delivery_city($group[0]['qyteti']);
            $preferred = (int) $group[0]['kurier_id'];
            $candidates = $preferred ? array_values(array_filter($couriers, fn($id) => (int) $id === $preferred)) : $couriers;
            for ($offset = 0; $group && $offset < 90; $offset++) {
                $date = hb_delivery_date($today)->modify("+$offset days")->format('Y-m-d');
                usort($candidates, fn($a, $b) => ($slots[$date][$a]['count'] ?? 0) <=> ($slots[$date][$b]['count'] ?? 0) ?: (int) $a <=> (int) $b);
                foreach ($candidates as $courier) {
                    $slot = $slots[$date][$courier] ?? ['count'=>0,'city'=>'','closed'=>false];
                    if ($slot['closed'] || ($slot['count'] && $slot['city'] !== $city)) {
                        continue;
                    }
                    if (count($group) < HB_DELIVERY_MIN_GROUP && (!$slot['count'] || $slot['city'] !== $city)) {
                        continue;
                    }
                    $take = min(HB_DELIVERY_CAPACITY - $slot['count'], count($group));
                    $remaining = count($group) - $take;
                    if ($remaining > 0 && $remaining < HB_DELIVERY_MIN_GROUP) {
                        $take -= HB_DELIVERY_MIN_GROUP - $remaining;
                    }
                    if ($take < HB_DELIVERY_MIN_GROUP && !$slot['count']) {
                        continue;
                    }
                    if ($take < 1) {
                        continue;
                    }
                    $ids = array_column(array_slice($group, 0, $take), 'id');
                    hb_delivery_assign($pdo, $ids, (int) $courier, $date, null);
                    $group = array_slice($group, $take);
                    $total += $take;
                    $slots[$date][$courier] = ['count'=>$slot['count']+$take,'city'=>$city,'closed'=>false];
                    if (!$group) {
                        break;
                    }
                }
            }
        }
        $pdo->commit();
        return $total;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

// Ordering must still succeed if the calendar migration has not been installed.
function hb_delivery_try_plan(PDO $pdo): void
{
    try {
        if (!hb_delivery_calendar_ready($pdo)) {
            return;
        }
        hb_delivery_plan($pdo);
    } catch (Throwable $error) {
        error_log('HerbaBloom delivery planning deferred: ' . $error->getMessage());
    }
}

function hb_delivery_calendar_ready(PDO $pdo): bool
{
    try {
        $pdo->query('SELECT id FROM me_kalendar_lock WHERE id=1')->fetchColumn();
        return true;
    } catch (PDOException $error) {
        return false;
    }
}

function hb_delivery_reschedule(PDO $pdo, int $dayId, string $date, string $reason, int $actor, string $role): void
{
    hb_delivery_date($date);
    $reason = trim($reason);
    if ($reason === '' || mb_strlen($reason, 'UTF-8') > 500) {
        throw new DomainException('Shkruani arsyen e ndryshimit, deri në 500 karaktere.');
    }
    hb_delivery_lock($pdo);
    $q = $pdo->prepare('SELECT * FROM me_kalendar_dite WHERE id=? FOR UPDATE');
    $q->execute([$dayId]);
    $day = $q->fetch();
    if (!$day || $role !== 'kurier' || (int) $day['kurier_id'] !== $actor
        || $day['data'] < hb_delivery_today() || $day['gjendja'] !== 'planifikuar' || (int) $day['ndryshuar'] === 1) {
        throw new DomainException('Kjo ditë nuk mund të ndryshohet.');
    }
    $q = $pdo->prepare('SELECT * FROM me_kalendar_dite WHERE kurier_id=? AND data=? FOR UPDATE');
    $q->execute([$day['kurier_id'], $date]);
    $target = $q->fetch();
    if ($target && ($target['gjendja'] !== 'lire' || (int) $target['ndryshuar'] === 1
        || hb_delivery_day_load($pdo, (int) $target['id']))) {
        throw new DomainException('Data e re duhet të jetë e lirë për këtë kurier.');
    }
    $q = $pdo->prepare("SELECT o.id,o.statusi FROM me_kalendar_porosi k JOIN me_porosite_online o ON o.id=k.porosia_id
        WHERE k.dita_id=? AND o.statusi <> 'Anuluar' FOR UPDATE");
    $q->execute([$dayId]);
    $orders = $q->fetchAll();
    if (!$orders) {
        throw new DomainException('Kjo ditë nuk ka porosi aktive.');
    }
    foreach ($orders as $order) {
        if (!in_array($order['statusi'], ['Në pritje','Në përgatitje'], true)) {
            throw new DomainException('Dita nuk ndryshohet pasi dërgesa ka nisur ose ka përfunduar.');
        }
    }
    $pdo->prepare("UPDATE me_kalendar_dite SET gjendja='lire',ndryshuar=0,arsyeja=?,ndryshuar_nga=?,
        ne_data=?,ndryshuar_me=NOW() WHERE id=?")->execute([$reason,$actor,$date,$dayId]);
    if ($target) {
        $newDay = (int) $target['id'];
        $pdo->prepare("UPDATE me_kalendar_dite SET gjendja='planifikuar',ndryshuar=1,arsyeja=?,
            ndryshuar_nga=?,nga_data=?,ne_data=?,ndryshuar_me=NOW() WHERE id=?")
            ->execute([$reason,$actor,$day['data'],$date,$newDay]);
    } else {
        $pdo->prepare("INSERT INTO me_kalendar_dite (kurier_id,data,ndryshuar,arsyeja,ndryshuar_nga,nga_data,ne_data,ndryshuar_me)
            VALUES (?,?,1,?,?,?,?,NOW())")->execute([$day['kurier_id'],$date,$reason,$actor,$day['data'],$date]);
        $newDay = (int) $pdo->lastInsertId();
    }
    $move = $pdo->prepare('UPDATE me_kalendar_porosi SET dita_id=? WHERE porosia_id=?');
    $history = $pdo->prepare('INSERT INTO me_porosi_statuset (porosia_id,statusi,nga_user_id,shenim) VALUES (?,?,?,?)');
    foreach ($orders as $order) {
        $move->execute([$newDay,$order['id']]);
        $history->execute([$order['id'],$order['statusi'],$actor,mb_substr("Data {$day['data']} → $date: $reason", 0, 255, 'UTF-8')]);
    }
    $pdo->prepare("INSERT INTO me_admin_njoftimet (lloji,titulli,mesazhi,roli_target,ref_tipi,ref_id)
        VALUES ('porosi','U ndryshua data e dërgesës',?,'admin','kalendar',?)")
        ->execute(["Kurier #{$day['kurier_id']}: {$day['data']} → $date. Arsyeja: $reason",$newDay]);
    $pdo->prepare("INSERT INTO me_admin_njoftimet (lloji,titulli,mesazhi,roli_target,ref_tipi,ref_id)
        VALUES ('porosi','U ndryshua data e dërgesës',?,'farmacist','kalendar',?)")
        ->execute(["Kurier #{$day['kurier_id']}: {$day['data']} → $date. Arsyeja: $reason",$newDay]);
}
