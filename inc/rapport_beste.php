<?php
// Beste rapport gjennom ringen. Sendt-rapporten kan endres mange ganger mens ringen går, og hver av dem lagres i
// report_history (migrering 025). reports.rst_sent er den siste; når ringen avsluttes, blir den beste stående.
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

/** Legg til en ny Sendt-rapport i listen, hvis den er forskjellig fra den siste. */
function report_history_add(int $pid, string $owner, string $sent): void
{
    if ($sent === '') return;
    $last = q('SELECT rst_sent FROM report_history WHERE participant_id = ? AND owner_key = ? ORDER BY id DESC LIMIT 1', [$pid, $owner])->fetchColumn();
    if ($last === $sent) return;
    q('INSERT INTO report_history (participant_id, owner_key, rst_sent, given_at) VALUES (?, ?, ?, ?)', [$pid, $owner, $sent, now_utc()]);
}

/**
 * Slett én feilregistrert rapport fra listen. Var det den siste, blir rapporten før den gjeldende (eller tom).
 * Gir den nye gjeldende Sendt-rapporten.
 */
function report_history_delete(int $pid, string $owner, int $hid): string
{
    q('DELETE FROM report_history WHERE id = ? AND participant_id = ? AND owner_key = ?', [$hid, $pid, $owner]);
    $last = (string)q('SELECT rst_sent FROM report_history WHERE participant_id = ? AND owner_key = ? ORDER BY id DESC LIMIT 1', [$pid, $owner])->fetchColumn();
    q('UPDATE reports SET rst_sent = ?, updated_at = ? WHERE participant_id = ? AND owner_key = ?', [$last, now_utc(), $pid, $owner]);
    return $last;
}

/** Listene for én bruker i én gjennomføring: [participant_id => [[id, rst, at], ...]], eldste først. */
function report_history_for(int $sid, string $owner): array
{
    $out = [];
    try {
        foreach (q('SELECT h.id, h.participant_id, h.rst_sent, h.given_at FROM report_history h JOIN participants p ON p.id = h.participant_id
                    WHERE p.session_id = ? AND h.owner_key = ? ORDER BY h.id', [$sid, $owner]) as $h) {
            $out[$h['participant_id']][] = ['id' => (int)$h['id'], 'rst' => $h['rst_sent'], 'at' => $h['given_at'] . 'Z'];
        }
    } catch (PDOException $e) {
        // Migrering 025 ikke kjørt: ingen liste.
    }
    return $out;
}

/**
 * Når ringene avsluttes: Sendt-rapporten blir den beste som ble gitt. Kalles fra «Avslutt ringen» og fra
 * end_forgotten_sessions().
 */
function reports_keep_best(array $sessionIds): void
{
    $ids = array_values(array_filter(array_map('intval', $sessionIds)));
    if (!$ids) return;
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $lists = [];
        foreach (q("SELECT h.participant_id, h.owner_key, h.rst_sent FROM report_history h JOIN participants p ON p.id = h.participant_id
                    WHERE p.session_id IN ($in) ORDER BY h.id", $ids) as $h) {
            $lists[$h['participant_id'] . "\n" . $h['owner_key']][] = $h['rst_sent'];
        }
        foreach ($lists as $k => $list) {
            [$pid, $owner] = explode("\n", $k, 2);
            // Et tømt felt betyr ingen rapport, og blir stående tomt.
            q("UPDATE reports SET rst_sent = ? WHERE participant_id = ? AND owner_key = ? AND rst_sent <> ''", [rst_best_of($list), (int)$pid, $owner]);
        }
    } catch (PDOException $e) {
        error_log('reports_keep_best: ' . $e->getMessage());
    }
}
