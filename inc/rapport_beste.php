<?php
// Beste rapport gjennom ringen. Sendt- og Mottatt-rapporten kan endres mange ganger mens ringen går, og hver av dem
// lagres i report_history (migrering 025/026). reports har den siste; når ringen avsluttes, blir den beste stående.
// Samme poengregning som rstScore() i assets/ring.js.

/**
 * Poeng for en rapport, høyere er bedre. Tåler 57, 59, 599, 59+10, 59+10DB, 5/9 og 59++.
 * Rekkefølge: R (lesbarhet), så S (styrke), så +dB, så T (tone). Gir null for noe som ikke ser ut som en rapport.
 */
function rst_score(string $rst): ?int
{
    $v = preg_replace('/[\s\/]/', '', strtoupper($rst));
    if (!preg_match('/^([1-5])([0-9])([1-9])?(?:\+(\d{1,2}))?/', $v, $m)) {
        return null;
    }
    $t = isset($m[3]) && $m[3] !== '' ? (int)$m[3] : 0;
    $plus = isset($m[4]) && $m[4] !== '' ? (int)$m[4] : 0;
    return (int)$m[1] * 10000 + (int)$m[2] * 1000 + $plus * 10 + $t;
}

/** Den beste av rapportene, eldste først. Ved likt teller den første; noe som ikke kan tolkes, taper mot en ekte rapport. */
function rst_best_of(array $list): string
{
    $best = '';
    $bestScore = null;
    foreach ($list as $rst) {
        $rst = (string)$rst;
        if ($rst === '') continue;
        $score = rst_score($rst);
        if ($best === '' || ($score !== null && ($bestScore === null || $score > $bestScore))) {
            $best = $rst;
            $bestScore = $score;
        }
    }
    return $best;
}

/** Feltet i reports for en rapporttype: sent → rst_sent, rcvd → rst_rcvd. */
function report_column(string $field): string
{
    return $field === 'rcvd' ? 'rst_rcvd' : 'rst_sent';
}

/** Legg til en ny Sendt- eller Mottatt-rapport ($field sent/rcvd) i listen, hvis den er forskjellig fra den siste. */
function report_history_add(int $pid, string $owner, string $field, string $rst): void
{
    if ($rst === '') return;
    $last = q('SELECT rst FROM report_history WHERE participant_id = ? AND owner_key = ? AND field = ? ORDER BY id DESC LIMIT 1', [$pid, $owner, $field])->fetchColumn();
    if ($last === $rst) return;
    q('INSERT INTO report_history (participant_id, owner_key, field, rst, given_at) VALUES (?, ?, ?, ?, ?)', [$pid, $owner, $field, $rst, now_utc()]);
}

/**
 * Slett én feilregistrert rapport fra listen. Var det den siste, blir rapporten før den gjeldende (eller tom),
 * i Sendt eller Mottatt etter hva den slettede var.
 */
function report_history_delete(int $pid, string $owner, int $hid): void
{
    $field = q('SELECT field FROM report_history WHERE id = ? AND participant_id = ? AND owner_key = ?', [$hid, $pid, $owner])->fetchColumn();
    if ($field === false) return;
    q('DELETE FROM report_history WHERE id = ?', [$hid]);
    $last = (string)q('SELECT rst FROM report_history WHERE participant_id = ? AND owner_key = ? AND field = ? ORDER BY id DESC LIMIT 1', [$pid, $owner, $field])->fetchColumn();
    q('UPDATE reports SET ' . report_column($field) . ' = ?, updated_at = ? WHERE participant_id = ? AND owner_key = ?', [$last, now_utc(), $pid, $owner]);
}

/** Listene for én bruker i én gjennomføring: [participant_id => ['sent' => [[id, rst, at], ...], 'rcvd' => [...]]], eldste først. */
function report_history_for(int $sid, string $owner): array
{
    $out = [];
    try {
        foreach (q('SELECT h.id, h.participant_id, h.field, h.rst, h.given_at FROM report_history h JOIN participants p ON p.id = h.participant_id
                    WHERE p.session_id = ? AND h.owner_key = ? ORDER BY h.id', [$sid, $owner]) as $h) {
            $out[$h['participant_id']] ??= ['sent' => [], 'rcvd' => []];
            $out[$h['participant_id']][$h['field']][] = ['id' => (int)$h['id'], 'rst' => $h['rst'], 'at' => $h['given_at'] . 'Z'];
        }
    } catch (PDOException $e) {
        // Migreringene 025/026 ikke kjørt: ingen liste.
    }
    return $out;
}

/**
 * Når ringene avsluttes: Sendt- og Mottatt-rapporten blir den beste som ble gitt og mottatt gjennom ringen.
 * Kalles fra «Avslutt ringen» og fra end_forgotten_sessions(). ADIF-loggen bruker deretter de lagrede.
 */
function reports_keep_best(array $sessionIds): void
{
    $ids = array_values(array_filter(array_map('intval', $sessionIds)));
    if (!$ids) return;
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $lists = [];
        foreach (q("SELECT h.participant_id, h.owner_key, h.field, h.rst FROM report_history h JOIN participants p ON p.id = h.participant_id
                    WHERE p.session_id IN ($in) ORDER BY h.id", $ids) as $h) {
            $lists[$h['field'] . "\n" . $h['participant_id'] . "\n" . $h['owner_key']][] = $h['rst'];
        }
        foreach ($lists as $k => $list) {
            [$field, $pid, $owner] = explode("\n", $k, 3);
            $col = report_column($field);
            // Et tømt felt betyr ingen rapport, og blir stående tomt.
            q("UPDATE reports SET $col = ? WHERE participant_id = ? AND owner_key = ? AND $col <> ''", [rst_best_of($list), (int)$pid, $owner]);
        }
    } catch (PDOException $e) {
        error_log('reports_keep_best: ' . $e->getMessage());
    }
}
