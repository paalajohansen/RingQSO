<?php
// KOPA (Kom Og Prøv Amatørradio): rekrutteringsaktivitet der en klubbstasjon logger kontakter for rekrutter.
// Poengene regnes ut her, og bare her, så reglene er lette å endre:
//   kontakt:  avstandspoeng × kallesignalfaktor (LA1ABC = 1, /M = 2, /P = 3, /MM = 3, /AM = 4)
//             avstandspoeng = 1 poeng per hele 10 km fra klubbstasjonen, minst 1 per kontakt
//   klubbkallesignal: 10 000 poeng per aktivitet (med minst én kontakt)
//   ansvarlig operatør: 5 000 poeng per påbegynte kvarter, regnet fra første loggede kontakt til aktiviteten avsluttes.
//             Med flere ansvarlige operatører får hver tiden fra sine kontakter fram til neste kontakt (eller slutten).
// Poengene lagres i kopa_scores når aktiviteten avsluttes, per kallesignal uten /P o.l. og per rekrutt (navn).

/** Kallesignalfaktoren for suffikset etter skråstreken. Uten suffiks (eller ukjent suffiks) er faktoren 1. */
const KOPA_SUFFIX_FACTOR = ['M' => 2, 'P' => 3, 'MM' => 3, 'AM' => 4];
/** Antall km per avstandspoeng. */
const KOPA_KM_PER_POINT = 10;
/** Minste avstandspoeng for en kontakt, også når avstanden ikke er kjent eller er under 10 km. */
const KOPA_MIN_DISTANCE_POINTS = 1;
const KOPA_CLUB_POINTS = 10000;
const KOPA_OPERATOR_POINTS_PER_QUARTER = 5000;
const KOPA_NOTES = 'Kom Og Prøv Amatørradio. Rekrutteringsaktivitet.';

/** Diplomgrenser for KOPA: poeng (radioamatører og rekrutter) og antall kontakter (rekrutter). */
const KOPA_DIPLOM_POENG = [100, 1000, 10000, 50000, 100000, 500000, 1000000];
const KOPA_DIPLOM_KONTAKTER = [1, 5, 10, 25, 50, 100];

function is_kopa(?array $ring): bool
{
    return !empty($ring['kopa']);
}

function kopa_factor(string $callsign): int
{
    $parts = explode('/', normalize_callsign($callsign));
    $base = base_callsign($callsign);
    $f = 1;
    foreach ($parts as $p) {
        if ($p !== $base) {
            $f = max($f, KOPA_SUFFIX_FACTOR[$p] ?? 1);
        }
    }
    return $f;
}

function kopa_distance_points(?int $km): int
{
    return max(KOPA_MIN_DISTANCE_POINTS, $km === null ? 0 : intdiv(max(0, $km), KOPA_KM_PER_POINT));
}

/** Poengene for én kontakt. */
function kopa_points(string $callsign, ?int $km): int
{
    return kopa_distance_points($km) * kopa_factor($callsign);
}

/** Forklaring på poengene, til tooltip i deltakerlisten. */
function kopa_points_explain(string $callsign, ?int $km): string
{
    return ($km === null ? 'Avstand ukjent' : "$km km") . ': ' . kopa_distance_points($km) . ' × ' . kopa_factor($callsign) . ' = ' . kopa_points($callsign, $km);
}

/** Påbegynte kvarter fra første loggede kontakt til slutt (UTC, ÅÅÅÅ-MM-DD TT:MM:SS). */
function kopa_quarters(?string $first, ?string $end): int
{
    if (!$first || !$end) {
        return 0;
    }
    $secs = strtotime($end . ' UTC') - strtotime($first . ' UTC');
    return max(1, (int)ceil($secs / 900));
}

/**
 * Samme kallesignal kan stå flere ganger på listen i en KOPA. Den gamle unike nøkkelen på (session_id, callsign)
 * fjernes første gang det trengs. Andre aktiviteter sjekker selv at kallesignalet ikke står der fra før.
 */
function kopa_allow_duplicates(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    try {
        $keys = [];
        foreach (q('SHOW INDEX FROM participants') as $ix) {
            if ((int)$ix['Non_unique'] === 0 && $ix['Key_name'] !== 'PRIMARY') {
                $keys[$ix['Key_name']][(int)$ix['Seq_in_index']] = $ix['Column_name'];
            }
        }
        foreach ($keys as $name => $cols) {
            ksort($cols);
            if (array_values($cols) === ['session_id', 'callsign']) {
                // Fremmednøkkelen på session_id trenger en indeks, så den vanlige indeksen må finnes først (migrering 027).
                if (!q("SHOW INDEX FROM participants WHERE Key_name = 'participants_session_call'")->fetch()) {
                    db()->exec('ALTER TABLE participants ADD INDEX participants_session_call (session_id, callsign)');
                }
                db()->exec('ALTER TABLE participants DROP INDEX `' . str_replace('`', '', $name) . '`');
            }
        }
    } catch (PDOException $e) {
        error_log('RingQSO: kunne ikke tillate samme kallesignal flere ganger: ' . $e->getMessage());
    }
}

/** Kallesignalene avstanden regnes fra, i rekkefølge: klubbstasjonen, ansvarlig operatør, den som logger. */
function kopa_origins(array $occ, ?array $user): array
{
    return array_values(array_unique(array_filter([
        (string)($occ['kopa_club'] ?? ''), (string)($occ['kopa_operator'] ?? ''), (string)($user['callsign'] ?? ''),
    ], 'strlen')));
}

/**
 * Fyller inn avstanden (kopa_km) for kontakter som mangler den, når posisjonene er kjent.
 * $all: regn ut alle på nytt (når aktiviteten avsluttes, eller klubbkallesignalet er endret).
 */
function kopa_fill_km(array $occ, ?array $user, bool $all = false): void
{
    if (empty($occ['id'])) {
        return;
    }
    $rows = q('SELECT id, callsign FROM participants WHERE session_id = ?' . ($all ? '' : ' AND kopa_km IS NULL'), [$occ['id']])->fetchAll();
    $origins = kopa_origins($occ, $user);
    if (!$rows || !$origins) {
        return;
    }
    require_once __DIR__ . '/avstand.php';
    try {
        $pos = callsign_positions(array_merge($origins, array_column($rows, 'callsign')));
    } catch (Throwable $e) {
        error_log('RingQSO: KOPA-avstand: ' . $e->getMessage());
        return;
    }
    $from = null;
    foreach ($origins as $cs) {
        if (!empty($pos[$cs])) {
            $from = $pos[$cs];
            break;
        }
    }
    if ($from === null) {
        return;
    }
    foreach ($rows as $r) {
        if (!empty($pos[$r['callsign']])) {
            q('UPDATE participants SET kopa_km = ? WHERE id = ?', [(int)round(distance_km($from, $pos[$r['callsign']])), $r['id']]);
        }
    }
}

/** Kontaktene i en gjennomføring med poeng, i rekkefølgen på listen. */
function kopa_contacts(int $sessionId): array
{
    $rows = q('SELECT id, callsign, kopa_km, kopa_recruit, kopa_operator, added_at FROM participants WHERE session_id = ? ORDER BY position, id', [$sessionId])->fetchAll();
    foreach ($rows as &$r) {
        $km = $r['kopa_km'] === null ? null : (int)$r['kopa_km'];
        $r['points'] = kopa_points($r['callsign'], $km);
        $r['explain'] = kopa_points_explain($r['callsign'], $km);
    }
    return $rows;
}

/**
 * Lagrer poengene for avsluttede KOPA-gjennomføringer (andre hoppes over). Regnes ut på nytt hver gang,
 * så det kan kalles igjen når rekrutten eller klubbkallesignalet rettes etterpå.
 */
function kopa_store_scores(array $sessionIds): void
{
    foreach ($sessionIds as $sid) {
        $s = q("SELECT s.* FROM ring_sessions s JOIN rings r ON r.id = s.ring_id WHERE s.id = ? AND r.kopa = 1", [(int)$sid])->fetch();
        q('DELETE FROM kopa_scores WHERE session_id = ?', [(int)$sid]);
        if (!$s || $s['status'] !== 'avsluttet') {
            continue;
        }
        $contacts = kopa_contacts((int)$sid);
        if (!$contacts) {
            continue;
        }
        $add = [];
        $put = function (string $kind, string $who, string $role, int $n, int $points) use (&$add) {
            $k = "$kind|$who|$role";
            $add[$k] ??= [$kind, $who, $role, 0, 0];
            $add[$k][3] += $n;
            $add[$k][4] += $points;
        };
        foreach ($contacts as $c) {
            $put('call', base_callsign($c['callsign']), 'kontakt', 1, $c['points']);
            $recruit = trim((string)$c['kopa_recruit']);
            if ($recruit !== '') {
                $put('recruit', mb_substr($recruit, 0, 80), 'rekrutt', 1, $c['points']);
            }
        }
        if (($club = (string)$s['kopa_club']) !== '') {
            $put('call', base_callsign($club), 'klubb', 0, KOPA_CLUB_POINTS);
        }
        // Ansvarlig operatør: hver kontakt regnes som operatørens tid fram til neste kontakt, den siste fram til slutten.
        $byTime = $contacts;
        usort($byTime, fn($a, $b) => [$a['added_at'], $a['id']] <=> [$b['added_at'], $b['id']]);
        $end = strtotime(($s['ended_at'] ?? now_utc()) . ' UTC');
        $secs = [];
        foreach ($byTime as $i => $c) {
            $op = (string)($c['kopa_operator'] ?? '');
            if ($op === '') continue;
            $until = isset($byTime[$i + 1]) ? strtotime($byTime[$i + 1]['added_at'] . ' UTC') : $end;
            $key = base_callsign($op);
            $secs[$key] = ($secs[$key] ?? 0) + max(0, $until - strtotime($c['added_at'] . ' UTC'));
        }
        foreach ($secs as $op => $t) {
            $put('call', $op, 'operator', 0, KOPA_OPERATOR_POINTS_PER_QUARTER * max(1, (int)ceil($t / 900)));
        }
        foreach ($add as $row) {
            q('INSERT INTO kopa_scores (session_id, kind, who, role, contacts, points) VALUES (?, ?, ?, ?, ?, ?)', [(int)$sid, ...$row]);
        }
    }
}

/** Rekruttnavn sammenlignes uten forskjell på store og små bokstaver og ekstra mellomrom. */
function kopa_recruit_key(string $name): string
{
    return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name)));
}

/**
 * Poeng og diplomer for et kallesignal (LA1ABC/P regnes som LA1ABC) eller en rekrutt (navn).
 * Gir ['who', 'kind' => call|recruit, 'name', 'points', 'contacts', 'activities', 'roles' => [rolle => poeng], 'diplomas', 'next'].
 */
function kopa_person(string $input): array
{
    $input = trim(preg_replace('/\s+/u', ' ', $input));
    $cs = normalize_callsign($input);
    $isCall = valid_callsign($cs) && q("SELECT 1 FROM kopa_scores WHERE kind = 'call' AND who = ? LIMIT 1", [base_callsign($cs)])->fetchColumn();
    if ($isCall || (valid_callsign($cs) && !preg_match('/\s/', $input))) {
        $kind = 'call';
        $who = base_callsign($cs);
        $rows = q("SELECT k.*, s.date FROM kopa_scores k JOIN ring_sessions s ON s.id = k.session_id WHERE k.kind = 'call' AND k.who = ? ORDER BY s.date, s.id", [$who])->fetchAll();
        $name = (string)(q('SELECT name FROM users WHERE callsign = ?', [$who])->fetchColumn() ?: '');
    } else {
        $kind = 'recruit';
        $key = kopa_recruit_key($input);
        $rows = array_values(array_filter(
            q("SELECT k.*, s.date FROM kopa_scores k JOIN ring_sessions s ON s.id = k.session_id WHERE k.kind = 'recruit' ORDER BY s.date, s.id")->fetchAll(),
            fn($r) => kopa_recruit_key($r['who']) === $key));
        $who = $rows ? $rows[count($rows) - 1]['who'] : $input;
        $name = '';
    }
    $out = ['who' => $who, 'kind' => $kind, 'name' => $name, 'points' => 0, 'contacts' => 0, 'activities' => 0, 'roles' => [], 'diplomas' => [], 'next' => []];
    $sessions = [];
    // Diplomene regnes i den rekkefølgen poengene og kontaktene kom.
    require_once __DIR__ . '/diplom.php';
    foreach ($rows as $r) {
        $beforeP = $out['points'];
        $beforeC = $out['contacts'];
        $out['points'] += (int)$r['points'];
        $out['contacts'] += (int)$r['contacts'];
        $out['roles'][$r['role']] = ($out['roles'][$r['role']] ?? 0) + (int)$r['points'];
        $sessions[(int)$r['session_id']] = true;
        foreach (KOPA_DIPLOM_POENG as $n) {
            if ($beforeP < $n && $out['points'] >= $n) {
                $out['diplomas']["poeng-$n"] = [
                    'key' => "poeng-$n", 'kind' => 'kopa', 'ring_id' => null, 'tier' => diplom_niva(KOPA_DIPLOM_POENG, $n), 'date' => $r['date'],
                    'badge' => kopa_short($n), 'title' => kopa_num($n) . ' KOPA-poeng',
                    'line1' => 'for ' . kopa_num($n) . ' poeng i', 'line2' => 'KOPA · Kom Og Prøv Amatørradio', 'sub' => 'på RingQSO.no',
                ];
            }
        }
        if ($kind === 'recruit') {
            foreach (KOPA_DIPLOM_KONTAKTER as $n) {
                if ($beforeC < $n && $out['contacts'] >= $n) {
                    $out['diplomas']["kontakter-$n"] = [
                        'key' => "kontakter-$n", 'kind' => 'kopa', 'ring_id' => null, 'tier' => diplom_niva(KOPA_DIPLOM_KONTAKTER, $n), 'date' => $r['date'],
                        'badge' => (string)$n, 'title' => $n === 1 ? 'Første QSO' : "$n QSO-er",
                        'line1' => $n === 1 ? 'for sin første QSO på amatørradio i' : "for $n QSO-er på amatørradio i", 'line2' => 'KOPA · Kom Og Prøv Amatørradio', 'sub' => 'på RingQSO.no',
                    ];
                }
            }
        }
    }
    foreach ($out['diplomas'] as &$d) {
        $d['tier_name'] = DIPLOM_NIVAA[$d['tier']];
    }
    unset($d);
    $out['activities'] = count($sessions);
    foreach (KOPA_DIPLOM_POENG as $n) {
        if ($n > $out['points']) {
            $out['next']['poeng'] = ['goal' => $n, 'left' => $n - $out['points']];
            break;
        }
    }
    if ($kind === 'recruit') {
        foreach (KOPA_DIPLOM_KONTAKTER as $n) {
            if ($n > $out['contacts']) {
                $out['next']['kontakter'] = ['goal' => $n, 'left' => $n - $out['contacts']];
                break;
            }
        }
    }
    return $out;
}

function kopa_num(int $n): string
{
    return number_format($n, 0, ',', ' ');
}

/** Kort tall til medaljen på diplomet: 10 000 blir 10k, 1 000 000 blir 1M. */
function kopa_short(int $n): string
{
    return $n >= 1000000 ? intdiv($n, 1000000) . 'M' : ($n >= 1000 ? intdiv($n, 1000) . 'k' : (string)$n);
}
