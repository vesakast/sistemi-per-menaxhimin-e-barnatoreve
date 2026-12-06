<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/db.php';

function prompt_value(string $label): string
{
    fwrite(STDOUT, $label);
    $value = fgets(STDIN);
    if ($value === false) {
        fwrite(STDERR, "Gabim: input-i nuk u lexua.\n");
        exit(1);
    }

    return trim($value);
}

$name = prompt_value('Emri i administratorit: ');
$username = prompt_value('Username: ');
$email = prompt_value('Email per hyrje/OTP: ');
$password = getenv('HERBABLOOM_INITIAL_ADMIN_PASSWORD');

if ($name === '' || strlen($name) > 100) {
    fwrite(STDERR, "Gabim: emri duhet te kete 1 deri ne 100 karaktere.\n");
    exit(1);
}
if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
    fwrite(STDERR, "Gabim: username duhet te kete 3-50 karaktere: shkronja, numra, _, . ose -.\n");
    exit(1);
}
if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
    fwrite(STDERR, "Gabim: vendosni nje email te vlefshem me maksimum 100 karaktere.\n");
    exit(1);
}
if ($password === false || strlen($password) < 12 || strlen($password) > 72) {
    fwrite(STDERR, "Gabim: vendosni HERBABLOOM_INITIAL_ADMIN_PASSWORD me 12-72 karaktere.\n");
    exit(1);
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);
unset($password);

$databaseName = $pdo->query('SELECT DATABASE()')->fetchColumn();
if (!is_string($databaseName) || $databaseName === '') {
    throw new RuntimeException('Could not determine the connected database.');
}
$lockName = 'hb_admin_bootstrap_' . substr(hash('sha256', $databaseName), 0, 32);
$lockQuery = $pdo->prepare('SELECT GET_LOCK(?, 10)');
$lockQuery->execute([$lockName]);
if ((int) $lockQuery->fetchColumn() !== 1) {
    fwrite(STDERR, "Gabim: nuk u mor lock-u per konfigurimin fillestar.\n");
    exit(1);
}

$setupError = null;
try {
    if ((int) $pdo->query('SELECT COUNT(*) FROM me_perdoruesit')->fetchColumn() > 0) {
        $setupError = 'Konfigurimi lejohet vetem kur nuk ekziston asnje llogari stafi.';
    } else {
        $pdo->beginTransaction();
        try {
            $settings = $pdo->query('SELECT id FROM me_cilesimet WHERE id = 1 FOR UPDATE')->fetchColumn();
            if ($settings === false) {
                $saveSettings = $pdo->prepare('INSERT INTO me_cilesimet (id, otp_email) VALUES (1, ?)');
            } else {
                $saveSettings = $pdo->prepare('UPDATE me_cilesimet SET otp_email = ? WHERE id = 1');
            }
            $saveSettings->execute([$email]);

            $saveUser = $pdo->prepare(
                'INSERT INTO me_perdoruesit
                 (emri, username, email, fjalekalimi, rooli, statusi, duhet_ndryshim_fjalekalimi)
                 VALUES (?, ?, ?, ?, \'admin\', \'Aktiv\', 1)'
            );
            $saveUser->execute([$name, $username, $email, $passwordHash]);
            $pdo->commit();
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }
} finally {
    $releaseLock = $pdo->prepare('SELECT RELEASE_LOCK(?)');
    $releaseLock->execute([$lockName]);
}

if ($setupError !== null) {
    fwrite(STDERR, "Gabim: {$setupError}\n");
    exit(1);
}

fwrite(STDOUT, "U krijua administratori '{$username}'. Nderroni fjalekalimin ne hyrjen e pare.\n");
fwrite(STDOUT, "Per OTP konfiguroni SMTP_*; email-i i OTP-se u vendos te adresa e dhene.\n");
