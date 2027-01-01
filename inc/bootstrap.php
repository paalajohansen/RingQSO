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
        require_once __DIR__ . '/migrate.php';
        migrate($pdo);
        end_forgotten_sessions($pdo);
        require_once __DIR__ . '/backup.php';
        maybe_daily_backup();
    }
    return $pdo;
}

/**
 * Ringer som har pågått lenger enn auto_end_hours (standard 3 timer), avsluttes automatisk,
 * akkurat som med «Avslutt ringen». Det er lett å glemme å avslutte, og webhotellet har ikke cron,
 * så sjekken gjøres når noen bruker siden. Sluttiden settes til start + grensen, ikke tidspunktet sjekken kjørte.
 */
function end_forgotten_sessions(PDO $pdo): void
{
    global $CONFIG;
    $hours = (int)($CONFIG['auto_end_hours'] ?? 3);
    if ($hours <= 0) {
        return;
    }
    $where = "status = 'aktiv' AND started_at IS NOT NULL AND started_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? HOUR)";
    $st = $pdo->prepare("SELECT id FROM ring_sessions WHERE $where");
    $st->execute([$hours]);
    $ids = $st->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) {
        return;
    }
    $pdo->prepare("UPDATE ring_sessions SET status = 'avsluttet', current_participant_id = NULL, message = NULL,
                     ended_at = DATE_ADD(started_at, INTERVAL ? HOUR)
                   WHERE $where")
        ->execute([$hours, $hours]);
    // Som ved «Avslutt ringen»: den beste Sendt-rapporten blir stående.
    require_once __DIR__ . '/rapport_beste.php';
    reports_keep_best($ids);
}

/**
 * Om users har kolonnene own_name og own_qth (migrering 011). Mangler de, prøves de lagt til her.
 * Gir false hvis det ikke går, så Min side og oppslaget virker som før i stedet for å feile.
 */
function has_own_fields(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    try {
        $have = array_column(q("SHOW COLUMNS FROM users WHERE Field IN ('own_name', 'own_qth')")->fetchAll(), 'Field');
        foreach (['own_name', 'own_qth'] as $col) {
            if (!in_array($col, $have, true)) {
                db()->exec("ALTER TABLE users ADD COLUMN $col VARCHAR(80) NULL");
            }
        }
        return $ok = true;
    } catch (PDOException $e) {
        error_log('RingQSO: kolonnene own_name/own_qth mangler og kunne ikke legges til: ' . $e->getMessage());
        return $ok = false;
    }
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

// Uventede feil: skriv dem i feilloggen og vis en forståelig side i stedet for en tom feilside.
// Administratorer ser selve feilmeldingen, så det er lettere å finne ut hva som er galt.
set_exception_handler(function (Throwable $e): void {
    error_log('RingQSO: ' . $e->getMessage() . ' i ' . $e->getFile() . ':' . $e->getLine());
    if (defined('RINGQSO_API')) {
        // API-et for eksterne tjenester svarer alltid med JSON.
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['error' => 'Noe gikk galt på serveren. Prøv igjen om litt.'], JSON_UNESCAPED_UNICODE);
        return;
    }
    $detail = '';
    try {
        $u = current_user();
        if ($u && !empty($u['is_admin'])) {
            $detail = $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')';
        }
    } catch (Throwable $ignored) {
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    echo '<!doctype html><html lang="nb"><head><meta charset="utf-8"><title>Noe gikk galt · RingQSO</title>',
        '<link rel="stylesheet" href="assets/style.css"></head><body><div class="wrap"><section class="panel"><div class="pad">',
        '<h2>Noe gikk galt</h2><p>Siden kunne ikke vises. Prøv igjen om litt, eller gå til <a href="index.php">forsiden</a>.</p>',
        $detail !== '' ? '<p class="err">' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</p>' : '',
        '</div></section></div></body></html>';
});

// API-et for eksterne tjenester (api/v1.php) logger inn med API-nøkkel, aldri med sesjonscookien.
// Da kan ikke en annen nettside få nettleseren til å gjøre noe i API-et på vegne av den som er innlogget.
if (!defined('RINGQSO_API')) {
    session_name('ringqso');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (bool)($CONFIG['secure_cookies'] ?? false),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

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



function today_local(): string
{
    return (new DateTimeImmutable('now', local_tz()))->format('Y-m-d');
}


function normalize_callsign(string $s): string
{
    return strtoupper(preg_replace('/\s+/', '', $s));
}

/** Selve kallesignalet uten prefiks og suffiks, så LA1ABC/P og LA/LA1ABC regnes som LA1ABC. */
function base_callsign(string $cs): string
{
    $parts = explode('/', normalize_callsign($cs));
    usort($parts, fn($a, $b) => strlen($b) <=> strlen($a));
    return $parts[0];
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
    return freq_input($mhz) . ' MHz';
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
    if (defined('RINGQSO_API')) {
        return $GLOBALS['API_USER'] ?? null;
    }
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['uid'])) {
            $user = q('SELECT id, callsign, name, is_admin FROM users WHERE id = ?', [$_SESSION['uid']])->fetch() ?: null;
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

/** Nøkkel som eier private rapporter. Bare innloggede brukere kan skrive rapporter. */
function report_owner_key(): ?string
{
    $u = current_user();
    return $u ? 'u:' . $u['id'] : null;
}

/**
 * Sletter en bruker, men ikke ringer, deltakerlister, rapporter eller logger.
 * Ringene brukeren eide, mister eieren (owner_id = NULL), og kallesignalet blir godkjent ringleder,
 * så ringen vises og kan ledes som før. Rapportene blir liggende, men knyttes ikke lenger til en bruker-id,
 * så en ny bruker som skulle få samme id, aldri ser dem. Kaster RuntimeException hvis databasen ikke er klar.
 */
function delete_user(int $id, string $callsign): void
{
    // Migrering 012 gjør rings.owner_id valgfri. Uten den ville databasen slettet ringene sammen med brukeren.
    $col = q("SHOW COLUMNS FROM rings LIKE 'owner_id'")->fetch();
    if (($col['Null'] ?? '') !== 'YES') {
        try {
            db()->exec('ALTER TABLE rings MODIFY owner_id INT UNSIGNED NULL');
        } catch (PDOException $e) {
            error_log('RingQSO: kunne ikke gjøre rings.owner_id valgfri: ' . $e->getMessage());
        }
        $col = q("SHOW COLUMNS FROM rings LIKE 'owner_id'")->fetch();
        if (($col['Null'] ?? '') !== 'YES') {
            throw new RuntimeException('Brukeren kan ikke slettes akkurat nå, fordi databasen ikke er oppdatert. Ingenting er slettet. Prøv igjen senere.');
        }
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q('INSERT IGNORE INTO ring_leaders (ring_id, callsign) SELECT id, ? FROM rings WHERE owner_id = ?', [$callsign, $id]);
        q('UPDATE rings SET owner_id = NULL WHERE owner_id = ?', [$id]);
        if (q('SELECT COUNT(*) FROM rings WHERE owner_id = ?', [$id])->fetchColumn()) {
            throw new RuntimeException('Ringene kunne ikke flyttes fra brukeren. Ingenting er slettet.');
        }
        q('UPDATE reports SET owner_key = ? WHERE owner_key = ?', ['slettet:' . $id, 'u:' . $id]);
        q('DELETE FROM users WHERE id = ?', [$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// ---------- Ringer ----------

/**
 * Ringen med eierens kallesignal. En slettet ring (deleted_at satt, migrering 030) finnes ikke for resten av siden,
 * bare for slettede_ringer.php, som ber om den med $withDeleted.
 */
function find_ring(int $id, bool $withDeleted = false): ?array
{
    return q('SELECT r.*, u.callsign AS owner_callsign FROM rings r LEFT JOIN users u ON u.id = r.owner_id WHERE r.id = ?'
        . ($withDeleted ? '' : ' AND r.deleted_at IS NULL'), [$id])->fetch() ?: null;
}

function ring_leaders(int $ringId): array
{
    return q('SELECT callsign FROM ring_leaders WHERE ring_id = ? ORDER BY callsign', [$ringId])->fetchAll(PDO::FETCH_COLUMN);
}

function is_owner(array $ring, ?array $user): bool
{
    return $user !== null && $ring['owner_id'] !== null && (int)$ring['owner_id'] === (int)$user['id'];
}

/** Administratorer (users.is_admin) kan styre alle ringer for å rydde opp, uten å stå som eier. */
function is_admin(?array $user): bool
{
    return !empty($user['is_admin']);
}

/** Eieren, eller en administrator: kan endre, slette og bestemme ringledere. */
function can_manage(array $ring, ?array $user): bool
{
    return is_owner($ring, $user) || is_admin($user);
}

/** Eier, administrator eller godkjent kallesignal kan lede ringen. */
function can_lead(array $ring, ?array $user): bool
{
    if ($user === null) {
        return false;
    }
    if (can_manage($ring, $user)) {
        return true;
    }
    return (bool)q('SELECT 1 FROM ring_leaders WHERE ring_id = ? AND callsign = ?', [$ring['id'], $user['callsign']])->fetchColumn();
}

// ---------- Ukedager og gjennomføringer ----------
// En ring gjentas på valgte ukedager (bitmaske, mandag = 1 ... søndag = 64),
// eller er en engangsring (one_day) som bare holdes på datoen i valid_from.
// every_weeks sier hvor ofte de faste ukedagene gjentas: 1 = hver uke, 2–4 = hver 2.–4. uke,
// regnet fra uken valid_from ligger i (den uken holdes ringen, så hver n-te uke etter).
// En ring med faste dager kan ha pause fra pause_from til og med pause_until (tom = til pausen skrus av).
// Hver dag den holdes er en gjennomføring. Den lagres i ring_sessions først når noe skjer (start, deltakere);
// fram til da er den bare «planlagt» ut fra ukedagene.

const DAY_SHORT = ['man', 'tir', 'ons', 'tor', 'fre', 'lør', 'søn'];

function weekday_bit(string $ymd): int
{
    return 1 << ((int)(new DateTimeImmutable($ymd))->format('N') - 1);
}

function format_weekdays(int $mask): string
{
    if ($mask === 0) {
        return 'Ingen faste dager';
    }
    if ($mask === 127) {
        return 'Hver dag';
    }
    $days = [];
    foreach (DAY_SHORT as $i => $d) {
        if ($mask & (1 << $i)) {
            $days[] = $d;
        }
    }
    return implode(', ', $days);
}

/** Hvor ofte ringen gjentas, 1–4 uker. */
function every_weeks(array $ring): int
{
    return min(4, max(1, (int)($ring['every_weeks'] ?? 1)));
}

/** Ukedagene med hvor ofte de gjentas, f.eks. «tir, tor · hver 2. uke». */
function format_weekly(array $ring): string
{
    $days = format_weekdays((int)$ring['weekdays']);
    $n = every_weeks($ring);
    return $n > 1 && (int)$ring['weekdays'] !== 0 ? "$days · hver $n. uke" : $days;
}

/** Når ringen holdes, til visning: ukedagene, eller datoen for en engangsring. */
function format_schedule(array $ring): string
{
    if (!empty($ring['one_day'])) {
        return 'Bare ' . format_day(new DateTimeImmutable($ring['valid_from']));
    }
    return format_weekly($ring);
}

/** Dagen ligger i en uke ringen holdes, regnet i hele uker (mandag–søndag) fra uken til valid_from. */
function in_ring_week(array $ring, string $ymd): bool
{
    $n = every_weeks($ring);
    if ($n === 1) {
        return true;
    }
    $monday = fn(string $d) => (new DateTimeImmutable($d))->modify('-' . ((int)(new DateTimeImmutable($d))->format('N') - 1) . ' days');
    $weeks = intdiv((int)$monday($ring['valid_from'])->diff($monday($ymd))->format('%r%a'), 7);
    return (($weeks % $n) + $n) % $n === 0;
}

/** Ringen har pause denne dagen. */
function paused_on(array $ring, string $ymd): bool
{
    $from = $ring['pause_from'] ?? null;
    $until = $ring['pause_until'] ?? null;
    return empty($ring['one_day']) && $from !== null && $ymd >= $from && ($until === null || $ymd <= $until);
}

/** Pausen til visning, f.eks. «Pause til og med fredag 9. januar», eller null hvis ringen ikke har pause nå eller senere. */
function format_pause(array $ring): ?string
{
    $from = $ring['pause_from'] ?? null;
    $until = $ring['pause_until'] ?? null;
    if (!empty($ring['one_day']) || $from === null || ($until !== null && $until < today_local())) {
        return null;
    }
    $text = $from > today_local() ? 'Pause fra ' . format_day(new DateTimeImmutable($from)) : 'Pause';
    return $text . ($until !== null ? ' til og med ' . format_day(new DateTimeImmutable($until)) : ' til videre');
}

/** Ringen skal holdes igjen: har faste ukedager uten pause på ubestemt tid, eller er en engangsring som ikke er passert. */
function ring_running(array $ring): bool
{
    if (!empty($ring['one_day'])) {
        return $ring['valid_from'] >= today_local();
    }
    return (int)$ring['weekdays'] !== 0 && !(paused_on($ring, today_local()) && ($ring['pause_until'] ?? null) === null);
}

/** Dagen passer med ringens plan: riktig ukedag i en uke ringen holdes, eller datoen for en engangsring. */
function planned_day(array $ring, string $ymd): bool
{
    return !empty($ring['one_day']) ? $ymd === $ring['valid_from']
        : (bool)((int)$ring['weekdays'] & weekday_bit($ymd)) && in_ring_week($ring, $ymd);
}

function hm(string $time): string
{
    return substr($time, 0, 5);
}

/** Ringen holdes etter planen denne dagen (fra i dag og framover). */
function scheduled_on(array $ring, string $ymd): bool
{
    return $ymd >= today_local() && $ymd >= $ring['valid_from'] && planned_day($ring, $ymd) && !paused_on($ring, $ymd);
}

/**
 * Alle gjennomføringer i perioden [fra, til], gruppert per dato og sortert på klokkeslett.
 * Hver rad er ringen med date, time, status og session_id (null hvis den ikke er startet ennå).
 */
function occurrences_range(string $from, string $to): array
{
    $byDay = [];
    $taken = [];
    // freq_mhz er frekvensen den dagen (ringlederen kan ha flyttet den), ring_freq_mhz ringens faste frekvens.
    foreach (q('SELECT r.*, r.freq_mhz AS ring_freq_mhz, COALESCE(s.freq_mhz, r.freq_mhz) AS freq_mhz,
                       s.id AS session_id, s.date, s.start_time AS time, s.status
                FROM ring_sessions s JOIN rings r ON r.id = s.ring_id WHERE r.deleted_at IS NULL AND s.date BETWEEN ? AND ?', [$from, $to]) as $row) {
        $byDay[$row['date']][] = $row;
        $taken[$row['id'] . '|' . $row['date']] = true;
    }
    $start = max($from, today_local());
    if ($start <= $to) {
        $rings = q('SELECT * FROM rings WHERE deleted_at IS NULL AND (weekdays <> 0 OR one_day = 1) AND valid_from <= ?', [$to])->fetchAll();
        for ($d = new DateTimeImmutable($start); ($ymd = $d->format('Y-m-d')) <= $to; $d = $d->modify('+1 day')) {
            foreach ($rings as $r) {
                if (scheduled_on($r, $ymd) && empty($taken[$r['id'] . '|' . $ymd])) {
                    $byDay[$ymd][] = $r + ['ring_freq_mhz' => $r['freq_mhz'], 'session_id' => null, 'date' => $ymd, 'time' => $r['start_time'], 'status' => 'planlagt'];
                }
            }
        }
    }
    foreach ($byDay as &$list) {
        usort($list, fn($a, $b) => [$a['time'], $a['name']] <=> [$b['time'], $b['name']]);
    }
    ksort($byDay);
    return $byDay;
}

function occurrences_on(string $ymd): array
{
    return occurrences_range($ymd, $ymd)[$ymd] ?? [];
}

function find_session(int $ringId, string $ymd): ?array
{
    return q('SELECT * FROM ring_sessions WHERE ring_id = ? AND date = ?', [$ringId, $ymd])->fetch() ?: null;
}

/** Gjennomføringen av ringen en gitt dag, eller null hvis ringen ikke holdes da. */
function occurrence(array $ring, string $ymd): ?array
{
    if ($s = find_session((int)$ring['id'], $ymd)) {
        return $s;
    }
    if (scheduled_on($ring, $ymd)) {
        return ['id' => null, 'ring_id' => $ring['id'], 'date' => $ymd, 'start_time' => $ring['start_time'],
            'status' => 'planlagt', 'current_participant_id' => null, 'message' => null, 'freq_mhz' => null];
    }
    return null;
}

/** Frekvensen ringen holdes på denne dagen: den ringlederen har flyttet til, ellers ringens faste frekvens. */
function occurrence_freq(array $ring, ?array $occ): float
{
    return (float)(($occ['freq_mhz'] ?? null) ?? $ring['freq_mhz']);
}

/** Ringlederen har flyttet ringen til en annen frekvens denne dagen. */
function freq_moved(array $ring, ?array $occ): bool
{
    return abs(occurrence_freq($ring, $occ) - (float)$ring['freq_mhz']) > 1e-6;
}

/**
 * Frekvensen med komma og alltid tre desimaler (kHz), f.eks. «28,550» og «3,650». En fjerde desimal
 * (100 Hz) tas med bare når den er brukt, f.eks. «7,0455». Samme regel i assets/frekvens.js.
 */
function freq_input($mhz): string
{
    return str_replace('.', ',', preg_replace('/(\.\d{3})0$/', '$1', number_format((float)$mhz, 4, '.', '')));
}

/** Amatørbånd (og PMR/CB) i MHz, brukt til å gjette om en frekvens er skrevet i kHz eller Hz. */
const FREQ_BANDS = [
    [0.1357, 0.1378], [0.472, 0.479], [1.81, 2.0], [3.5, 3.8], [5.25, 5.45], [7.0, 7.3], [10.1, 10.15],
    [14.0, 14.35], [18.068, 18.168], [21.0, 21.45], [24.89, 24.99], [26.96, 27.41], [28.0, 29.7],
    [50.0, 54.0], [69.9, 70.5], [144.0, 148.0], [430.0, 440.0], [446.0, 446.2], [1240.0, 1300.0],
    [2300.0, 2450.0], [3400.0, 3475.0], [5650.0, 5850.0], [10000.0, 10500.0], [24000.0, 24250.0],
];

function in_freq_band(float $mhz): bool
{
    foreach (FREQ_BANDS as [$lo, $hi]) {
        if ($mhz >= $lo - 1e-9 && $mhz <= $hi + 1e-9) {
            return true;
        }
    }
    return false;
}

/**
 * Leser en frekvens i MHz og retter vanlige skrivefeil: punktum eller komma som desimaltegn, «MHz» bak,
 * mellomrom, og frekvens skrevet i kHz eller Hz (3725 blir 3,725 og 145500 blir 145,500) når det bare
 * passer med et bånd slik. Gir null hvis den ikke er gyldig. Samme regler i assets/frekvens.js.
 */
function parse_freq(string $text): ?float
{
    $t = preg_replace('/\s+/u', '', preg_replace('/\s*(mhz|khz|hz)\s*$/i', '', trim($text)));
    // Flere skilletegn (3.725.000) er tusenskille, ett er desimaltegn.
    $t = preg_match_all('/[.,]/', $t) > 1 ? str_replace(['.', ','], '', $t) : str_replace(',', '.', $t);
    if (!preg_match('/^\d+(\.\d+)?$/', $t)) {
        return null;
    }
    $f = (float)$t;
    $keep = in_freq_band($f) && !($f >= 10000 && in_freq_band($f / 1000));
    if (!$keep) {
        foreach ([1000, 1000000] as $div) {
            if (in_freq_band($f / $div)) {
                $f /= $div;
                break;
            }
        }
    }
    $f = round($f, 4);
    return $f > 0 && $f <= 300000 ? $f : null;
}

/**
 * Tidligste tidspunkt ringen kan startes: ved midnatt den dagen den holdes, eller en time før starttid
 * hvis det er tidligere (en ring kl. 00:00 kan startes fra kl. 23:00 dagen før).
 */
function earliest_start(array $occ): DateTimeImmutable
{
    $day = new DateTimeImmutable($occ['date'] . ' 00:00:00', local_tz());
    $early = new DateTimeImmutable($occ['date'] . ' ' . $occ['start_time'], local_tz());
    return min($day, $early->modify('-1 hour'));
}

/** Ringen kan startes nå: fra earliest_start() og ut dagen den holdes (norsk tid etter serverens klokke). */
function can_start_now(array $occ): bool
{
    return today_local() <= $occ['date'] && new DateTimeImmutable('now', local_tz()) >= earliest_start($occ);
}

/** Feilmeldingen når ringen ikke kan startes nå. */
function wrong_day_message(array $occ): string
{
    $when = format_day(new DateTimeImmutable($occ['date'])) . ' kl. ' . hm($occ['start_time']);
    if (today_local() > $occ['date']) {
        return "Ringen var satt opp for $when og kan ikke startes nå.";
    }
    $e = earliest_start($occ);
    return "Ringen er satt opp for $when og kan tidligst startes " . format_day($e) . ' kl. ' . $e->format('H:i') . '.';
}

/** Henter gjennomføringen, og lagrer den først hvis den bare var planlagt. */
function ensure_session(array $ring, array $occ): array
{
    if ($occ['id'] === null) {
        q('INSERT IGNORE INTO ring_sessions (ring_id, date, start_time) VALUES (?, ?, ?)', [$ring['id'], $occ['date'], $occ['start_time']]);
        $occ = find_session((int)$ring['id'], $occ['date']);
    }
    return $occ;
}

/** Neste dag ringen holdes (i dag, hvis den ikke er avsluttet, eller senere), ellers null. */
function next_date(array $ring): ?string
{
    if (!ring_running($ring)) {
        return null;
    }
    $d = new DateTimeImmutable(max(today_local(), $ring['valid_from']));
    for ($i = 0; $i < 7 * every_weeks($ring) + 1; $i++, $d = $d->modify('+1 day')) {
        $ymd = $d->format('Y-m-d');
        if (paused_on($ring, $ymd)) {
            if ($ring['pause_until'] === null) {
                return null; // pause til videre
            }
            $d = new DateTimeImmutable($ring['pause_until']); // hopp over pausen, den teller ikke som dager
            $i = -1;
            continue;
        }
        if (scheduled_on($ring, $ymd) && (find_session((int)$ring['id'], $ymd)['status'] ?? '') !== 'avsluttet') {
            return $ymd;
        }
    }
    return null;
}

function valid_ymd(?string $s): bool
{
    return is_string($s) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) && checkdate((int)substr($s, 5, 2), (int)substr($s, 8, 2), (int)substr($s, 0, 4));
}

// ---------- E-post og passord ----------

function valid_email(string $e): bool
{
    return strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false;
}

function valid_password(string $p): bool
{
    return strlen($p) >= 8;
}

/** Full adresse til en side på RingQSO, til lenker i e-post. */
function site_url(string $page): string
{
    global $CONFIG;
    $base = $CONFIG['base_url'] ?? '';
    if ($base === '') {
        $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
        $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $base = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $dir;
    }
    return rtrim($base, '/') . '/' . $page;
}

/** Sender en enkel tekst-e-post med PHPs mail(). */
function send_mail(string $to, string $subject, string $body): bool
{
    global $CONFIG;
    $from = $CONFIG['mail_from'] ?? ('noreply@' . preg_replace('/^www\./', '', preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost')));
    $headers = implode("\r\n", [
        'From: RingQSO <' . $from . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ]);
    $subject = mb_encode_mimeheader($subject, 'UTF-8');
    // Noen webhotell godtar ikke -f; da prøves det uten.
    return mail($to, $subject, $body, $headers, '-f' . $from) || mail($to, $subject, $body, $headers);
}
