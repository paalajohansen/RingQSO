<?php
// Økende ventetid etter feilede forsøk: 2. feil gir 5 sekunder, 3. gir 10, så dobling opp til 5 minutter.
// Telles per kallesignal og per IP-adresse. Kallesignalets teller nullstilles ved vellykket innlogging,
// og alle tellere glemmes etter en time uten feil. IP-telleren nullstilles ikke ved innlogging, så ingen
// kan logge inn på sin egen bruker innimellom for å prøve videre på andres.

const THROTTLE_FIRST_DELAY = 5;
const THROTTLE_MAX_DELAY = 300;
const THROTTLE_FORGET_SECONDS = 3600;
// Flere kan dele IP-adresse (klubb, mobilnett), så IP-en får noen ekstra forsøk før ventetiden starter.
const THROTTLE_IP_FREE = 3;

function throttle_delay(int $fails): int
{
    if ($fails < 2) {
        return 0;
    }
    return min(THROTTLE_MAX_DELAY, THROTTLE_FIRST_DELAY * 2 ** min($fails - 2, 10));
}

/** Nøklene for et forsøk: én for kallesignalet (hvis oppgitt) og én for IP-adressen. */
function throttle_keys(string $action, ?string $callsign): array
{
    $keys = ['ip' => $action . ':ip:' . hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? ''))];
    if ($callsign !== null && $callsign !== '') {
        $keys['cs'] = $action . ':cs:' . substr($callsign, 0, 60);
    }
    return $keys;
}

/** Sekunder som gjenstår før et nytt forsøk er lov, 0 hvis det er lov nå. */
function throttle_wait(array $keys): int
{
    $wait = 0;
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    $rows = q("SELECT throttle_key, fails, last_fail FROM login_failures WHERE throttle_key IN ($placeholders)", array_values($keys))->fetchAll();
    foreach ($rows as $r) {
        $fails = (int)$r['fails'];
        if ($r['throttle_key'] === ($keys['ip'] ?? null)) {
            $fails -= THROTTLE_IP_FREE;
        }
        $until = strtotime($r['last_fail'] . ' UTC') + throttle_delay($fails);
        $wait = max($wait, $until - time());
    }
    return $wait;
}

function throttle_fail(array $keys): void
{
    $now = now_utc();
    $forget = gmdate('Y-m-d H:i:s', time() - THROTTLE_FORGET_SECONDS);
    foreach ($keys as $key) {
        q('INSERT INTO login_failures (throttle_key, fails, last_fail) VALUES (?, 1, ?)
           ON DUPLICATE KEY UPDATE fails = IF(last_fail < ?, 1, fails + 1), last_fail = ?',
            [$key, $now, $forget, $now]);
    }
    // Rydd bort gamle tellere, så tabellen holder seg liten.
    q('DELETE FROM login_failures WHERE last_fail < ?', [gmdate('Y-m-d H:i:s', time() - 86400)]);
}

function throttle_reset(array $keys): void
{
    $placeholders = implode(',', array_fill(0, count($keys), '?'));
    q("DELETE FROM login_failures WHERE throttle_key IN ($placeholders)", array_values($keys));
}

function throttle_message(int $wait): string
{
    $text = $wait >= 90
        ? 'ca. ' . (int)ceil($wait / 60) . ' minutter'
        : $wait . ' ' . ($wait === 1 ? 'sekund' : 'sekunder');
    return "For mange feilede forsøk. Vent $text før du prøver igjen.";
}
