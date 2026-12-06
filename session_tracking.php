<?php
declare(strict_types=1);

function session_tracking_hash(): string
{
    return hash('sha256', session_id());
}

function session_tracking_open(PDO $pdo, string $type, int $id, string $label, string $role): void
{
    $statement = $pdo->prepare(
        'INSERT INTO me_user_sessions
         (account_type,account_id,account_label,role_label,session_hash,ip,user_agent)
         VALUES (?,?,?,?,?,?,?)'
    );
    $statement->execute([
        $type,
        $id,
        substr($label, 0, 120),
        substr($role, 0, 40),
        session_tracking_hash(),
        substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
        substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500) ?: null,
    ]);
}

function session_tracking_touch(PDO $pdo, string $type, int $id, string $label, string $role): bool
{
    $hash = session_tracking_hash();
    $statement = $pdo->prepare('SELECT logout_at FROM me_user_sessions WHERE session_hash=? LIMIT 1');
    $statement->execute([$hash]);
    $session = $statement->fetch();
    if ($session && $session['logout_at'] !== null) {
        return false;
    }
    if (!$session) {
        session_tracking_open($pdo, $type, $id, $label, $role);
        return true;
    }
    $pdo->prepare('UPDATE me_user_sessions SET last_seen_at=NOW() WHERE session_hash=? AND logout_at IS NULL')
        ->execute([$hash]);
    return true;
}

function session_tracking_end(PDO $pdo, string $reason): void
{
    if (!in_array($reason, ['logout', 'timeout', 'revoked'], true) || session_id() === '') {
        return;
    }
    $pdo->prepare(
        'UPDATE me_user_sessions SET logout_at=COALESCE(logout_at,NOW()), ended_reason=COALESCE(ended_reason,?)
         WHERE session_hash=? AND logout_at IS NULL'
    )->execute([$reason, session_tracking_hash()]);
}
