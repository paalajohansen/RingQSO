<?php
// Forventede forhold på kort hold (0–400 km) for dagens ringer på forsiden, fra Radiovær sin prognose.
//
// For hver ring hentes forecast.php for ringlederens (eierens) posisjon, med ringens modus (ssb/cw/ft8), og ratingen
// for ringens bånd i avstandsklassen nvis (0–400 km) lagres time for time i ring_conditions. Prognosen hentes på nytt
// når den er eldre enn en time, så forsiden lager høyst ett kall per ring i timen uansett hvor mange som ser på den.
// Webhotellet har ikke cron, så oppdateringen gjøres av den første som åpner forsiden etter at timen har gått.

require_once __DIR__ . '/adif.php';
require_once __DIR__ . '/avstand.php';
require_once __DIR__ . '/stasjon.php';
require_once __DIR__ . '/propagasjon.php';

const RADIOVAER_FORECAST_API = 'https://johansenutvikling.no/radiovaer/api/v1/forecast.php';
// Prognosen hentes på nytt etter så mange sekunder.
const CONDITIONS_TTL = 3600;
// Feilet siste forsøk, prøves det igjen etter så mange sekunder.
const CONDITIONS_RETRY = 900;
// Så lenge kan forsiden vente på Radiovær før den vises (resten hentes ved neste visning).
const CONDITIONS_INLINE_S = 4.0;
// Båndene Radiovær har prognose for.
const CONDITIONS_BANDS = ['160m', '80m', '60m', '40m', '30m', '20m', '17m', '15m', '12m', '10m', '6m'];
// Ingen kjent posisjon for ringlederen: midt i Sør-Norge.
const CONDITIONS_DEFAULT_POS = [61.0, 10.0];
// En planlagt ring som ikke er startet så mange sekunder etter starttiden, regnes som ferdig: ingen linje og ingen kall.
const CONDITIONS_LATE_S = 3600;
const CONDITIONS_TEXT = [0 => 'Stengt', 1 => 'Svake forhold', 2 => 'Gode forhold', 3 => 'Meget gode forhold'];

/** Om tabellen ring_conditions finnes (migrering 031). */
function has_conditions_table(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            $ok = (bool)q("SHOW TABLES LIKE 'ring_conditions'")->fetch();
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/** Modusen som sendes til Radiovær: ssb, cw, ft8, eller 'std' (standardgrensene) for andre moduser. */
function conditions_mode(string $mode): string
{
    return station_api_mode($mode) ?? 'std';
}

/** Posisjonen prognosen regnes for: eieren av ringen, ellers første ringleder, ellers midt i Sør-Norge. */
function conditions_position(array $ring): array
{
    $calls = [];
    if (!empty($ring['owner_id']) && ($owner = q('SELECT callsign FROM users WHERE id = ?', [$ring['owner_id']])->fetchColumn())) {
        $calls[] = $owner;
    }
    array_push($calls, ...ring_leaders((int)$ring['id']));
    $calls = array_values(array_unique(array_filter($calls)));
    if ($calls) {
        $pos = callsign_positions($calls);
        foreach ($calls as $cs) {
            if (!empty($pos[$cs])) {
                return [round($pos[$cs][0], 2), round($pos[$cs][1], 2)];
            }
        }
    }
    return CONDITIONS_DEFAULT_POS;
}

/** Adressen til forecast.php for posisjonen og modusen. */
function conditions_url(array $pos, string $mode): string
{
    $q = ['lat' => $pos[0], 'lon' => $pos[1], 'step' => 60, 'steps' => 30];
    if ($mode !== 'std') {
        $q['mode'] = $mode;
    }
    return RADIOVAER_FORECAST_API . '?' . http_build_query($q);
}

/** Plukker ut båndet i nvis (0–400 km) fra svaret: [['t' =>, 'r' =>, 'po' =>, 'muf' =>], ...], eller null. */
function conditions_from_forecast($data, string $band): ?array
{
    if (!is_array($data) || empty($data['hours']) || !is_array($data['hours'])) {
        return null;
    }
    $out = [];
    foreach ($data['hours'] as $h) {
        $b = $h['paths']['nvis']['bands'][$band] ?? null;
        if (!isset($h['time'], $b['rating'])) {
            continue;
        }
        $out[] = ['t' => (string)$h['time'], 'r' => (int)$b['rating'], 'po' => isset($b['p_open']) ? (int)$b['p_open'] : null,
            'muf' => isset($h['paths']['nvis']['muf']) ? (float)$h['paths']['nvis']['muf'] : null];
    }
    return $out ?: null;
}

/** Tidspunktet (UTC, unix) prognosen skal gjelde for: starttiden for en planlagt ring, nå for en som pågår. */
function conditions_target_time(array $o): int
{
    $start = (new DateTimeImmutable($o['date'] . ' ' . $o['time'], local_tz()))->getTimestamp();
    return $o['status'] === 'aktiv' ? time() : max(time(), $start);
}

/**
 * Forholdene for dagens ringer: [ring-id => ['rating' =>, 'p_open' =>, 'muf' =>, 'time' =>, 'mode' =>, 'fetched_at' =>]].
 * Ringer som er avsluttet, ikke ble startet innen CONDITIONS_LATE_S etter starttiden, ikke er på et HF-bånd eller
 * ikke har prognose, er utelatt. For dem hentes heller ingenting fra Radiovær.
 * Prognoser som er eldre enn CONDITIONS_TTL hentes på nytt (høyst CONDITIONS_INLINE_S sekunder, flere samtidig).
 */
function conditions_for(array $occurrences): array
{
    if (!$occurrences || !has_conditions_table()) {
        return [];
    }
    $want = [];
    foreach ($occurrences as $o) {
        if ($o['status'] === 'avsluttet') {
            continue;
        }
        if ($o['status'] === 'planlagt'
            && (new DateTimeImmutable($o['date'] . ' ' . $o['time'], local_tz()))->getTimestamp() < time() - CONDITIONS_LATE_S) {
            continue;
        }
        $band = adif_band((float)$o['freq_mhz']);
        if (!in_array($band, CONDITIONS_BANDS, true)) {
            continue;
        }
        $want[(int)$o['id']] = ['o' => $o, 'band' => $band, 'mode' => conditions_mode((string)$o['mode'])];
    }
    if (!$want) {
        return [];
    }
    $ids = array_keys($want);
    $rows = [];
    foreach (q('SELECT * FROM ring_conditions WHERE ring_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $row) {
        $rows[(int)$row['ring_id']] = $row;
    }

    $now = time();
    $stale = [];
    foreach ($want as $id => $w) {
        $row = $rows[$id] ?? null;
        $age = $row ? $now - strtotime($row['fetched_at'] . ' UTC') : PHP_INT_MAX;
        $limit = ($row && $row['hours'] === null) ? CONDITIONS_RETRY : CONDITIONS_TTL;
        if (!$row || $row['band'] !== $w['band'] || $row['mode'] !== $w['mode'] || $age >= $limit) {
            $stale[] = $id;
        }
    }
    if ($stale) {
        conditions_refresh(array_intersect_key($want, array_flip($stale)), $rows);
    }

    $out = [];
    foreach ($want as $id => $w) {
        $row = $rows[$id] ?? null;
        if (!$row || $row['hours'] === null || $row['band'] !== $w['band'] || $row['mode'] !== $w['mode']) {
            continue;
        }
        $hours = json_decode($row['hours'], true) ?: [];
        $at = conditions_target_time($w['o']);
        $pick = null;
        foreach ($hours as $h) {
            if (strtotime($h['t']) <= $at) {
                $pick = $h;
            }
        }
        if ($pick === null || $at - strtotime($pick['t']) >= 3600) {
            continue;   // tidspunktet er utenfor prognosen
        }
        $out[$id] = ['rating' => (int)$pick['r'], 'p_open' => $pick['po'], 'muf' => $pick['muf'], 'time' => $at,
            'mode' => $w['mode'], 'status' => $w['o']['status'], 'fetched_at' => strtotime($row['fetched_at'] . ' UTC')];
    }
    return $out;
}

/**
 * Henter prognosen for ringene i $want og lagrer den. $rows oppdateres med det som ble lagret.
 * Bare én forespørsel henter om gangen; holder en annen på, vises det som allerede er lagret.
 */
function conditions_refresh(array $want, array &$rows): void
{
    if (!(int)q("SELECT GET_LOCK('ringqso_forhold', 0)")->fetchColumn()) {
        return;
    }
    try {
        // Ringer med samme posisjon og modus deler ett kall.
        $urls = [];
        $meta = [];
        foreach ($want as $id => $w) {
            $pos = conditions_position($w['o']);
            $url = conditions_url($pos, $w['mode']);
            $i = array_search($url, $urls, true);
            if ($i === false) {
                $i = count($urls);
                $urls[] = $url;
            }
            $meta[$id] = ['i' => $i, 'pos' => $pos];
        }
        $answers = radiovaer_fetch_many($urls, microtime(true) + CONDITIONS_INLINE_S);
        $now = gmdate('Y-m-d H:i:s');
        // Feilet kallet, beholdes en eldre prognose for samme bånd og modus, og det prøves igjen etter CONDITIONS_RETRY.
        $retry = gmdate('Y-m-d H:i:s', time() - CONDITIONS_TTL + CONDITIONS_RETRY);
        foreach ($want as $id => $w) {
            $hours = conditions_from_forecast($answers[$meta[$id]['i']] ?? null, $w['band']);
            $json = $hours === null ? null : json_encode($hours);
            $at = $now;
            if ($json === null) {
                error_log('RingQSO: forhold: fikk ikke prognose fra Radiovær for ring ' . $id);
                $old = $rows[$id] ?? null;
                if ($old && $old['hours'] !== null && $old['band'] === $w['band'] && $old['mode'] === $w['mode']) {
                    $json = $old['hours'];
                    $at = $retry;
                }
            }
            [$lat, $lon] = $meta[$id]['pos'];
            q('INSERT INTO ring_conditions (ring_id, band, mode, lat, lon, hours, fetched_at) VALUES (?, ?, ?, ?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE band = VALUES(band), mode = VALUES(mode), lat = VALUES(lat), lon = VALUES(lon),
               hours = VALUES(hours), fetched_at = VALUES(fetched_at)',
                [$id, $w['band'], $w['mode'], $lat, $lon, $json, $at]);
            $rows[$id] = ['ring_id' => $id, 'band' => $w['band'], 'mode' => $w['mode'], 'hours' => $json, 'fetched_at' => $at];
        }
    } catch (Throwable $e) {
        error_log('RingQSO: forhold: ' . $e->getMessage());
    } finally {
        q("SELECT RELEASE_LOCK('ringqso_forhold')");
    }
}

/** Den korte teksten på ringkortet, f.eks. «Forventet 0–400 km: gode forhold for SSB». */
function conditions_text(array $c): string
{
    $t = ($c['status'] === 'aktiv' ? 'Nå 0–400 km: ' : 'Forventet 0–400 km: ') . mb_strtolower(CONDITIONS_TEXT[$c['rating']] ?? '');
    return $c['mode'] !== 'std' ? $t . ' for ' . strtoupper($c['mode']) : $t;
}

/** Forklaringen som vises når man holder over linjen. */
function conditions_title(array $c): string
{
    $parts = [];
    if ($c['p_open'] !== null) {
        $parts[] = 'Sjanse for at båndet går (minst svakt): ' . $c['p_open'] . ' %.';
    }
    if ($c['muf'] !== null) {
        $parts[] = 'MUF 0–400 km: ' . number_format((float)$c['muf'], 1, ',', '') . ' MHz.';
    }
    $parts[] = 'Prognose fra Radiovær for ringlederens posisjon kl. '
        . (new DateTimeImmutable('@' . $c['time']))->setTimezone(local_tz())->format('H:i') . ', hentet kl. '
        . (new DateTimeImmutable('@' . $c['fetched_at']))->setTimezone(local_tz())->format('H:i') . '.';
    return implode(' ', $parts);
}
