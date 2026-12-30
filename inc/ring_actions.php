<?php
// Handlingene på en ring en gitt dag (start, avslutt, legg til deltaker, prater, QRT osv.).
// Brukes både av ringsiden (api.php) og av API-et for eksterne tjenester (api/v1.php), så reglene for
// hvem som kan gjøre hva, bare finnes ett sted.

/** Feil som skal vises for brukeren, med HTTP-statuskode. */
final class RingActionError extends RuntimeException
{
}

function action_fail(string $msg, int $code = 400): never
{
    throw new RingActionError($msg, $code);
}

/** Handlinger en innlogget deltaker kan gjøre på sin egen rad uten å være ringleder. */
const SELF_ACTIONS = ['qrt', 'edit', 'hand'];

/** Alle handlinger som finnes. */
const RING_ACTIONS = ['report', 'start', 'end', 'reopen', 'add', 'remove', 'speak', 'next', 'qrt', 'hand', 'edit', 'message', 'freq', 'silence', 'move', 'kopa', 'recruit'];

/**
 * Rydder en rapport slik den lagres. Bare «+10», «+15» osv. betyr 59+10, 59+15 (som fmtRst i assets/ring.js,
 * i tilfelle rapporten kommer fra et annet sted). Bare ett siffer, med eller uten pluss bak, får 5 foran: «8» blir 58, «9+10» blir 59+10.
 */
function report_clean($v): string
{
    return mb_substr(preg_replace(['/^\+\s*(\d{1,2})$/', '/^([1-9])\s*(?:\+\s*(\d{0,2}))?$/'], ['59+$1', '5$1'],
        preg_replace('/^([1-9])\s*\+\s*(\d{0,2})$/', '5$1+$2', strtoupper(trim((string)$v)))), 0, 8);
}

/**
 * Sender nye eller rettede rapporter videre til Radiovær: Sendt er det brukeren hørte av motstasjonen,
 * Mottatt det motstasjonen hørte av brukeren. $before er raden fra reports før endringen (tom for en ny deltaker).
 * Gir statusen per rapport (api.php: radiovaer), eller null hvis ingenting skulle sendes.
 */
function radiovaer_report_send_new(array $ring, array $occ, array $user, array $participant, string $sent, string $rcvd, array $before): ?array
{
    require_once __DIR__ . '/radiovaer_rapport.php';
    $status = [];
    foreach (['sent' => [$sent, 'rst_sent', false], 'rcvd' => [$rcvd, 'rst_rcvd', true]] as $k => [$val, $col, $received]) {
        if ($val !== '' && $val !== ($before[$col] ?? false)) {
            $status[$k] = radiovaer_report_handle($ring, $occ, $user, $participant, $val, $before[$col] ?? false, $received);
        }
    }
    return $status ?: null;
}

/**
 * Utfører en handling på gjennomføringen $occ av $ring som $user.
 * $in er feltene fra skjemaet: pid, callsign, name, qth, qrt, sent, rcvd, message, freq, dir.
 * Gir gjennomføringen slik den er etterpå (null hvis den fortsatt bare er planlagt).
 * Kaster RingActionError med en norsk melding hvis handlingen ikke er lov eller ikke går.
 */
function ring_action(array $ring, array $occ, ?array $user, string $action, array $in): ?array
{
    $leader = can_lead($ring, $user);
    $ended = $occ['status'] === 'avsluttet';
    $pid = (int)($in['pid'] ?? 0);
    $participant = ($pid && $occ['id']) ? q('SELECT * FROM participants WHERE id = ? AND session_id = ?', [$pid, $occ['id']])->fetch() : null;

    if ($action === 'report') {
        if (!$user) action_fail('Logg inn for å skrive rapporter.', 403);
        if ($ended) action_fail('Ringen er avsluttet.');
        if (!$participant) action_fail('Fant ikke deltakeren.', 404);
        $sent = report_clean($in['sent'] ?? '');
        $rcvd = report_clean($in['rcvd'] ?? '');
        $before = q('SELECT rst_sent, rst_rcvd FROM reports WHERE participant_id = ? AND owner_key = ?', [$pid, 'u:' . $user['id']])->fetch();
        q('INSERT INTO reports (participant_id, owner_key, rst_sent, rst_rcvd, updated_at) VALUES (?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE rst_sent = VALUES(rst_sent), rst_rcvd = VALUES(rst_rcvd), updated_at = VALUES(updated_at)',
            [$pid, 'u:' . $user['id'], $sent, $rcvd, now_utc()]);
        // Hver ny Sendt- og Mottatt-rapport huskes, så den beste kan lagres når ringen avsluttes (inc/rapport_beste.php).
        require_once __DIR__ . '/rapport_beste.php';
        report_history_add($pid, 'u:' . $user['id'], 'sent', $sent);
        report_history_add($pid, 'u:' . $user['id'], 'rcvd', $rcvd);
        // Nye eller rettede rapporter går videre til Radiovær: Sendt er det brukeren hørte av motstasjonen,
        // Mottatt det motstasjonen hørte av brukeren. Statusen gis tilbake i svaret (api.php: radiovaer).
        $GLOBALS['RADIOVAER_REPORT_STATUS'] = radiovaer_report_send_new($ring, $occ, $user, $participant, $sent, $rcvd, $before ?: []);
        return $occ;
    }

    if (!in_array($action, RING_ACTIONS, true)) action_fail('Ukjent handling.');

    // En innlogget deltaker kan selv gå QRT (og tilbake), rette navn/QTH og slå på ropert på sin egen rad, men ikke på andres.
    $self = $user && $participant && base_callsign($participant['callsign']) === base_callsign($user['callsign']);
    if (!$leader && !($self && in_array($action, SELF_ACTIONS, true))) action_fail('Bare ringledere kan gjøre dette.', 403);
    // En ring kan bare startes på dagen den holdes, eller fra en time før starttid (se can_start_now()).
    if (($action === 'start' && $occ['status'] !== 'aktiv') || ($action === 'speak' && $occ['status'] === 'planlagt')) {
        if (!can_start_now($occ)) action_fail(wrong_day_message($occ));
    }
    require_once __DIR__ . '/kopa.php';
    $kopa = is_kopa($ring);
    // En KOPA er en loggeaktivitet: ingen prater, neste, QRT eller ropert.
    if ($kopa && in_array($action, ['speak', 'next', 'silence', 'qrt', 'hand'], true)) action_fail('Det brukes ikke i en KOPA.');
    $occ = ensure_session($ring, $occ);
    $sid = (int)$occ['id'];

    switch ($action) {
        case 'start':
            q("UPDATE ring_sessions SET status = 'aktiv', started_at = COALESCE(started_at, ?), ended_at = NULL WHERE id = ?", [now_utc(), $sid]);
            break;
        case 'end':
            // Beskjeden fra ringlederen gjelder bare mens ringen går, så den tømmes.
            q("UPDATE ring_sessions SET status = 'avsluttet', ended_at = ?, current_participant_id = NULL, message = NULL WHERE id = ?", [now_utc(), $sid]);
            break;
        case 'reopen':
            // Starttiden flyttes til nå, ellers blir en ring som ble avsluttet automatisk etter 3 timer, avsluttet igjen med en gang.
            q("UPDATE ring_sessions SET status = 'aktiv', started_at = ?, ended_at = NULL WHERE id = ?", [now_utc(), $sid]);
            break;
        case 'add':
            if ($ended) action_fail('Ringen er avsluttet.');
            $cs = normalize_callsign((string)($in['callsign'] ?? ''));
            if (!valid_callsign($cs)) action_fail('Skriv et gyldig kallesignal.');
            $pos = (int)q('SELECT COALESCE(MAX(position), 0) + 1 FROM participants WHERE session_id = ?', [$sid])->fetchColumn();
            // I en KOPA kan samme kallesignal logges mange ganger (én gang per rekrutt). Ellers bare én gang.
            if ($kopa) {
                kopa_allow_duplicates();
            } elseif (q('SELECT 1 FROM participants WHERE session_id = ? AND callsign = ?', [$sid, $cs])->fetchColumn()) {
                action_fail("$cs står allerede på listen.", 409);
            }
            // Første loggede kontakt starter en KOPA, hvis det er dagen den holdes.
            if ($kopa && $occ['status'] === 'planlagt' && can_start_now($occ)) {
                q("UPDATE ring_sessions SET status = 'aktiv', started_at = COALESCE(started_at, ?), ended_at = NULL WHERE id = ?", [now_utc(), $sid]);
            }
            try {
                // «Inn/ut» (qrt=1): legges til og markeres QRT med en gang.
                $now = now_utc();
                q('INSERT INTO participants (session_id, callsign, name, qth, position, added_at, qrt_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [
                    $sid, $cs,
                    mb_substr(trim((string)($in['name'] ?? '')), 0, 80),
                    mb_substr(trim((string)($in['qth'] ?? '')), 0, 80),
                    $pos, $now,
                    !empty($in['qrt']) ? $now : null,
                ]);
                $newPid = (int)db()->lastInsertId();
                if ($kopa) {
                    // Rekrutten som kjører nå (fra «Din stasjon»), og avstanden fra klubbstasjonen til poengene.
                    q('UPDATE participants SET kopa_recruit = ?, kopa_operator = ? WHERE id = ?', [$occ['kopa_recruit'] ?? null, $occ['kopa_operator'] ?? null, $newPid]);
                    kopa_fill_km($occ, $user);
                }
            } catch (PDOException $e) {
                if ($e->errorInfo[1] === 1062) action_fail("$cs står allerede på listen.", 409);
                throw $e;
            }
            // Kun innsjekk: rapporten ringlederen skrev ved kallesignalet, lagres som ringlederens egen (private) rapport.
            // Den går også til Radiovær, akkurat som en rapport skrevet i listen etterpå.
            $sent = report_clean($in['sent'] ?? '');
            $rcvd = report_clean($in['rcvd'] ?? '');
            if (($sent !== '' || $rcvd !== '') && $user) {
                q('INSERT INTO reports (participant_id, owner_key, rst_sent, rst_rcvd, updated_at) VALUES (?, ?, ?, ?, ?)',
                    [$newPid, 'u:' . $user['id'], $sent, $rcvd, $now]);
                require_once __DIR__ . '/rapport_beste.php';
                report_history_add($newPid, 'u:' . $user['id'], 'sent', $sent);
                report_history_add($newPid, 'u:' . $user['id'], 'rcvd', $rcvd);
                $newRow = q('SELECT * FROM participants WHERE id = ?', [$newPid])->fetch();
                $GLOBALS['RADIOVAER_REPORT_STATUS'] = radiovaer_report_send_new($ring, $occ, $user, $newRow, $sent, $rcvd, []);
            }
            $occ['added_participant_id'] = $newPid;
            break;
        case 'remove':
            if (!$participant) action_fail('Fant ikke deltakeren.', 404);
            q('UPDATE ring_sessions SET current_participant_id = NULL WHERE id = ? AND current_participant_id = ?', [$sid, $pid]);
            q('DELETE FROM participants WHERE id = ?', [$pid]);
            break;
        case 'speak':
            if ($ended) action_fail('Ringen er avsluttet.');
            if (!$participant) action_fail('Fant ikke deltakeren.', 404);
            if ($participant['qrt_at'] !== null) action_fail($participant['callsign'] . ' er QRT.');
            // Det er lett å glemme «Start ringen», så den startes når noen får ordet.
            if ($occ['status'] === 'planlagt') {
                q("UPDATE ring_sessions SET status = 'aktiv', started_at = COALESCE(started_at, ?), ended_at = NULL WHERE id = ?", [now_utc(), $sid]);
            }
            set_speaker($sid, $pid);
            break;
        case 'next':
            if ($ended) action_fail('Ringen er avsluttet.');
            // Neste deltaker etter den som prater nå, men hopp over dem som er QRT.
            $list = q('SELECT id, qrt_at IS NOT NULL AS qrt FROM participants WHERE session_id = ? ORDER BY position, id', [$sid])->fetchAll(PDO::FETCH_KEY_PAIR);
            if (!$list) action_fail('Deltakerlisten er tom.');
            $ids = array_keys($list);
            $i = array_search($occ['current_participant_id'], $ids);
            $start = $i === false ? 0 : $i + 1;
            $nextId = null;
            for ($n = 0; $n < count($ids); $n++) {
                $id = $ids[($start + $n) % count($ids)];
                if (!$list[$id]) { $nextId = (int)$id; break; }
            }
            if ($nextId === null) action_fail('Alle deltakerne er QRT.');
            set_speaker($sid, $nextId);
            break;
        case 'qrt':
            if ($ended) action_fail('Ringen er avsluttet.');
            if (!$participant) action_fail('Fant ikke deltakeren.', 404);
            // Uten «on» veksler knappen mellom QRT og tilbake. Med on=1/0 settes den til det (for API-et).
            $toQrt = array_key_exists('on', $in) && $in['on'] !== null && $in['on'] !== '' ? (bool)$in['on'] : $participant['qrt_at'] === null;
            if ($toQrt && $participant['qrt_at'] === null) {
                q('UPDATE participants SET qrt_at = ?, hand_at = NULL WHERE id = ?', [now_utc(), $pid]);
                q('UPDATE ring_sessions SET current_participant_id = NULL WHERE id = ? AND current_participant_id = ?', [$sid, $pid]);
            } elseif (!$toQrt && $participant['qrt_at'] !== null) {
                q('UPDATE participants SET qrt_at = NULL WHERE id = ?', [$pid]);
            }
            break;
        case 'hand':
            // Ropert: deltakeren ber om ordet på sin egen rad og kan angre selv. Ringlederen kan bare slå den av,
            // for andre kan ikke be om ordet på vegne av en deltaker.
            if ($ended) action_fail('Ringen er avsluttet.');
            if (!$participant) action_fail('Fant ikke deltakeren.', 404);
            $toHand = array_key_exists('on', $in) && $in['on'] !== null && $in['on'] !== '' ? (bool)$in['on'] : $participant['hand_at'] === null;
            if (!$toHand) {
                if ($participant['hand_at'] !== null) {
                    q('UPDATE participants SET hand_at = NULL WHERE id = ?', [$pid]);
                }
            } elseif ($participant['hand_at'] !== null) {
                // allerede på
            } elseif (!$self) {
                if (array_key_exists('on', $in)) action_fail('Bare deltakeren selv kan be om ordet.', 403);
                // knappen hos ringlederen gjør ingenting når ropert allerede er av
            } elseif ($participant['qrt_at'] !== null) {
                action_fail('Du er QRT. Trykk QRV først.');
            } else {
                q('UPDATE participants SET hand_at = ? WHERE id = ?', [now_utc(), $pid]);
            }
            break;
        case 'edit':
            // Ringlederen (eller deltakeren selv) kan rette navn og QTH, også etter at ringen er avsluttet. Det følger med i loggen og rapportene.
            if (!$participant) action_fail('Fant ikke deltakeren.', 404);
            q('UPDATE participants SET name = ?, qth = ? WHERE id = ?', [
                mb_substr(trim((string)($in['name'] ?? $participant['name'])), 0, 80),
                mb_substr(trim((string)($in['qth'] ?? $participant['qth'])), 0, 80),
                $pid,
            ]);
            break;
        case 'message':
            // Beskjed fra ringlederen til alle som ser ringen, f.eks. at ringen flyttes til en annen frekvens.
            // Tom tekst fjerner beskjeden.
            if ($ended) action_fail('Ringen er avsluttet.');
            $msg = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['message'] ?? ''))), 0, 200);
            q('UPDATE ring_sessions SET message = ? WHERE id = ?', [$msg === '' ? null : $msg, $sid]);
            break;
        case 'freq':
            // Frekvensen bare denne dagen, f.eks. når den faste frekvensen er opptatt og ringen må flyttes litt opp eller ned.
            // Ringens faste frekvens endres ikke. Tom tekst (eller den faste frekvensen) setter den tilbake.
            // Kan også rettes etter at ringen er avsluttet, så loggen får riktig frekvens.
            $text = trim((string)($in['freq'] ?? $in['freq_mhz'] ?? ''));
            $freq = $text === '' ? null : parse_freq($text);
            if ($text !== '' && $freq === null) action_fail('Skriv frekvensen i MHz, for eksempel 3,655 eller 145,500.');
            if ($freq !== null && abs($freq - (float)$ring['freq_mhz']) < 1e-6) $freq = null;
            q('UPDATE ring_sessions SET freq_mhz = ? WHERE id = ?', [$freq, $sid]);
            break;
        case 'kopa':
            // Klubbkallesignal, ansvarlig operatør og rekrutten som kjører nå («Din stasjon» i en KOPA).
            // Bare feltene som er sendt, endres. Kan rettes etter at aktiviteten er avsluttet; poengene regnes da på nytt.
            if (!$kopa) action_fail('Dette gjelder bare KOPA.');
            $set = [];
            foreach (['club' => 'kopa_club', 'operator' => 'kopa_operator'] as $k => $col) {
                if (!array_key_exists($k, $in)) continue;
                $v = normalize_callsign((string)$in[$k]);
                if ($v !== '' && !valid_callsign($v)) action_fail('«' . $v . '» ser ikke ut som et kallesignal.');
                $set[$col] = $v === '' ? null : $v;
            }
            if (array_key_exists('recruit', $in)) {
                $v = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$in['recruit'])), 0, 80);
                $set['kopa_recruit'] = $v === '' ? null : $v;
            }
            foreach ($set as $col => $v) {
                q("UPDATE ring_sessions SET $col = ? WHERE id = ?", [$v, $sid]);
            }
            if (array_key_exists('kopa_club', $set) || array_key_exists('kopa_operator', $set)) {
                kopa_fill_km(find_session((int)$ring['id'], $occ['date']), $user, true);
            }
            break;
        case 'recruit':
            // Navnet på rekrutten ved én kontakt. Bare ringledere (operatører), også etter at aktiviteten er avsluttet.
            if (!$kopa) action_fail('Dette gjelder bare KOPA.');
            if (!$participant) action_fail('Fant ikke deltakeren.', 404);
            $v = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in['recruit'] ?? ''))), 0, 80);
            q('UPDATE participants SET kopa_recruit = ? WHERE id = ?', [$v === '' ? null : $v, $pid]);
            break;
        case 'silence':
            q('UPDATE ring_sessions SET current_participant_id = NULL WHERE id = ?', [$sid]);
            break;
        case 'move':
            if (!$participant) action_fail('Fant ikke deltakeren.', 404);
            $list = q('SELECT id FROM participants WHERE session_id = ? ORDER BY position, id', [$sid])->fetchAll(PDO::FETCH_COLUMN);
            $i = array_search($pid, array_map('intval', $list), true);
            $j = $i + (($in['dir'] ?? '') === 'up' ? -1 : 1);
            if ($i !== false && $j >= 0 && $j < count($list)) {
                [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
                foreach ($list as $n => $id) {
                    q('UPDATE participants SET position = ? WHERE id = ?', [$n + 1, $id]);
                }
            }
            break;
    }
    $added = $occ['added_participant_id'] ?? null;
    $occ = find_session((int)$ring['id'], $occ['date']);
    // Øyeblikksbildet av avstand, vinkler, MUF og QSO-sjanse tas når ringen avsluttes, og forkastes hvis den åpnes igjen.
    require_once __DIR__ . '/propagasjon.php';
    if ($action === 'end') {
        // Den beste Sendt- og Mottatt-rapporten gjennom ringen er den som lagres.
        require_once __DIR__ . '/rapport_beste.php';
        reports_keep_best([(int)$occ['id']]);
        if ($kopa) {
            // Avstandene som fortsatt mangler, prøves én gang til før poengene lagres.
            kopa_fill_km($occ, $user);
            kopa_store_scores([(int)$occ['id']]);
        }
        snapshot_on_end($ring, $occ);
    } elseif ($occ['status'] !== 'avsluttet' && !empty($occ['frozen_at'])) {
        snapshot_unfreeze((int)$occ['id']);
    }
    if ($kopa && $action !== 'end') {
        // Åpnes aktiviteten igjen, fjernes poengene til den avsluttes på nytt. Rettes noe etterpå, regnes de ut på nytt.
        kopa_store_scores([(int)$occ['id']]);
    }
    if ($added !== null) {
        $occ['added_participant_id'] = $added;
    }
    return $occ;
}

function set_speaker(int $sessionId, int $pid): void
{
    q('UPDATE ring_sessions SET current_participant_id = ? WHERE id = ?', [$pid, $sessionId]);
    // Den som får ordet, trenger ikke ropert lenger.
    q('UPDATE participants SET spoke_at = COALESCE(spoke_at, ?), hand_at = NULL WHERE id = ?', [now_utc(), $pid]);
}
