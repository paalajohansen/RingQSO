<?php
// Felles oppstart: konfig, database, sesjon, innlogging, CSRF og små hjelpere.

declare(strict_types=1);

$configFile = __DIR__ . '/../config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Mangler config.php. Kopier config.example.php til config.php og fyll inn databaseoppsettet.');
}
$CONFIG = require $configFile;

// All lagring skjer i UTC; visning konverteres til lokal tid.
date_default_timezone_set('UTC');
const LOCAL_TZ_DEFAULT = 'Europe/Oslo';

function local_tz(): DateTimeZone
{
    global $CONFIG;
    static $tz = null;
    return $tz ??= new DateTimeZone($CONFIG['timezone'] ?? LOCAL_TZ_DEFAULT);
}

function db(): PDO
{
    global $CONFIG;
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO($CONFIG['db_dsn'], $CONFIG['db_user'], $CONFIG['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

session_name('ringqso');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => (bool)($CONFIG['secure_cookies'] ?? false),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// ---------- Hjelpere ----------

function h(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function now_utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

/** UTC-tidsstempel fra databasen til lokal DateTime. */
function to_local(?string $utc): ?DateTimeImmutable
{
    if ($utc === null || $utc === '') {
        return null;
    }
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(local_tz());
}

/** Lokal dato/tid (fra skjema) til UTC-streng for databasen. */
function local_to_utc(string $local): string
{
    $dt = new DateTimeImmutable($local, local_tz());
    return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function today_local(): string
{
    return (new DateTimeImmutable('now', local_tz()))->format('Y-m-d');
}

/** Grenser for en lokal dag, som UTC-strenger [fra, til). */
function local_day_bounds_utc(string $ymd): array
{
    $start = new DateTimeImmutable($ymd . ' 00:00:00', local_tz());
    $end = $start->modify('+1 day');
    $utc = new DateTimeZone('UTC');
    return [$start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s')];
}

function normalize_callsign(string $s): string
{
    return strtoupper(preg_replace('/\s+/', '', $s));
}

/** Kallesignal: bokstaver, tall og skråstrek, minst ett tall og én bokstav. */
function valid_callsign(string $cs): bool
{
    return (bool)preg_match('#^[A-Z0-9]+(/[A-Z0-9]+){0,2}$#', $cs)
        && strlen($cs) >= 3 && strlen($cs) <= 16
        && preg_match('/[0-9]/', $cs) && preg_match('/[A-Z]/', $cs);
}

function format_freq($mhz): string
{
    return rtrim(rtrim(number_format((float)$mhz, 4, ',', ''), '0'), ',') . ' MHz';
}

const MODES = ['SSB', 'FM', 'AM', 'CW', 'DMR', 'D-STAR', 'C4FM', 'FT8', 'RTTY'];

const STATUS_LABEL = ['planlagt' => 'Planlagt', 'aktiv' => 'Pågår', 'avsluttet' => 'Avsluttet'];

const WEEKDAYS = ['mandag', 'tirsdag', 'onsdag', 'torsdag', 'fredag', 'lørdag', 'søndag'];
const MONTHS = ['januar', 'februar', 'mars', 'april', 'mai', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'desember'];

function format_day(DateTimeInterface $d): string
{
    return WEEKDAYS[(int)$d->format('N') - 1] . ' ' . (int)$d->format('j') . '. ' . MONTHS[(int)$d->format('n') - 1];
}

// ---------- CSRF ----------

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function require_csrf(): void
{
    $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Ugyldig skjema. Last siden på nytt og prøv igjen.');
    }
}

// ---------- Innlogging ----------

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = q('SELECT id, callsign, name FROM users WHERE id = ?', [$_SESSION['uid']])->fetch() ?: null;
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $here = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
        if (!empty($_SERVER['QUERY_STRING'])) {
            $here .= '?' . $_SERVER['QUERY_STRING'];
        }
        redirect('logginn.php?neste=' . urlencode($here));
    }
    return $u;
}

/** Nøkkel som eier private rapporter: innlogget bruker, ellers en tilfeldig gjeste-cookie. */
function report_owner_key(bool $create = true): ?string
{
    global $CONFIG;
    if ($u = current_user()) {
        return 'u:' . $u['id'];
    }
    $tok = $_COOKIE['ringqso_gjest'] ?? '';
    if (!is_string($tok) || !preg_match('/^[a-f0-9]{32}$/', $tok)) {
        if (!$create) {
            return null;
        }
        $tok = bin2hex(random_bytes(16));
        setcookie('ringqso_gjest', $tok, [
            'expires' => time() + 365 * 86400,
            'path' => '/',
            'secure' => (bool)($CONFIG['secure_cookies'] ?? false),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['ringqso_gjest'] = $tok;
    }
    return 'g:' . $tok;
}

// ---------- Ringer ----------

function find_ring(int $id): ?array
{
    return q('SELECT r.*, u.callsign AS owner_callsign FROM rings r JOIN users u ON u.id = r.owner_id WHERE r.id = ?', [$id])->fetch() ?: null;
}

function ring_leaders(int $ringId): array
{
    return q('SELECT callsign FROM ring_leaders WHERE ring_id = ? ORDER BY callsign', [$ringId])->fetchAll(PDO::FETCH_COLUMN);
}

function is_owner(array $ring, ?array $user): bool
{
    return $user !== null && (int)$ring['owner_id'] === (int)$user['id'];
}

/** Eier eller godkjent kallesignal kan lede ringen. */
function can_lead(array $ring, ?array $user): bool
{
    if ($user === null) {
        return false;
    }
    if (is_owner($ring, $user)) {
        return true;
    }
    return (bool)q('SELECT 1 FROM ring_leaders WHERE ring_id = ? AND callsign = ?', [$ring['id'], $user['callsign']])->fetchColumn();
}
