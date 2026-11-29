<?php
// API-nøkler for eksterne tjenester (migrering 020). Brukeren lager dem på Min side og bruker dem i api/v1.php.
// Nøkkelen gir de samme rettighetene som brukeren har på siden: en ringleder kan styre ringene sine, en administrator alle.
// Bare SHA-256 av nøkkelen lagres, så den kan ikke leses ut av databasen. Mister man den, lager man en ny.

const API_KEY_PREFIX = 'rq_';
const API_KEYS_MAX = 10;
// Lengste periode man kan be om på én gang i api/v1.php (/sessions).
const API_MAX_DAYS = 400;

/** Om tabellen api_keys finnes (migrering 020 er kjørt). */
function api_keys_ready(): bool
{
    static $ok = null;
    return $ok ??= (bool)q("SHOW TABLES LIKE 'api_keys'")->fetchColumn();
}

/** Lager en ny nøkkel for brukeren og gir selve nøkkelen. Den vises bare denne ene gangen. */
function api_key_create(int $userId, string $name): string
{
    $token = API_KEY_PREFIX . bin2hex(random_bytes(24));
    q('INSERT INTO api_keys (user_id, name, token_hash, prefix, created_at) VALUES (?, ?, ?, ?, ?)',
        [$userId, mb_substr(trim($name), 0, 60), hash('sha256', $token), substr($token, 0, 9), now_utc()]);
    return $token;
}

/** Nøklene til brukeren, nyeste først (uten selve nøkkelen). */
function api_keys_for(int $userId): array
{
    return q('SELECT id, name, prefix, created_at, last_used_at FROM api_keys WHERE user_id = ? ORDER BY created_at DESC, id DESC', [$userId])->fetchAll();
}

function api_key_delete(int $userId, int $id): void
{
    q('DELETE FROM api_keys WHERE id = ? AND user_id = ?', [$id, $userId]);
}

/** Brukeren som eier nøkkelen, eller null hvis nøkkelen ikke finnes. Husker når nøkkelen sist ble brukt. */
function api_key_user(string $token): ?array
{
    if (!str_starts_with($token, API_KEY_PREFIX) || strlen($token) > 100 || !api_keys_ready()) {
        return null;
    }
    $row = q('SELECT k.id AS key_id, k.last_used_at, u.id, u.callsign, u.name, u.is_admin
              FROM api_keys k JOIN users u ON u.id = k.user_id WHERE k.token_hash = ?', [hash('sha256', $token)])->fetch();
    if (!$row) {
        return null;
    }
    // Skriv bare til databasen når det er mer enn et minutt siden sist, så en tjeneste som spør ofte, ikke gir en skriving per kall.
    if ($row['last_used_at'] === null || strtotime($row['last_used_at'] . ' UTC') < time() - 60) {
        q('UPDATE api_keys SET last_used_at = ? WHERE id = ?', [now_utc(), $row['key_id']]);
    }
    return ['id' => $row['id'], 'callsign' => $row['callsign'], 'name' => $row['name'], 'is_admin' => $row['is_admin']];
}
