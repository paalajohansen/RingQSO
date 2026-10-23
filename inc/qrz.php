<?php
// Oppslag av kallesignal i QRZ.com sin XML-tjeneste, med hver brukers egen QRZ-innlogging.
// Alt skjer på serveren; QRZ-passordet sendes aldri til nettleseren.

const QRZ_URL = 'https://xmldata.qrz.com/xml/current/';
const QRZ_AGENT = 'RingQSO.no';

/** Nøkkel til å kryptere QRZ-passord. Bruker secret_key i config.php, ellers en nøkkel avledet av databasepassordet. */
function qrz_key(): string
{
    global $CONFIG;
    $secret = (string)($CONFIG['secret_key'] ?? '');
    if ($secret === '') {
        $secret = 'ringqso-qrz|' . $CONFIG['db_pass'] . '|' . $CONFIG['db_dsn'];
    }
    return hash('sha256', $secret, true);
}

function qrz_encrypt(string $plain): string
{
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', qrz_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}

function qrz_decrypt(?string $enc): ?string
{
    $raw = base64_decode((string)$enc, true);
    if ($raw === false || strlen($raw) < 29) {
        return null;
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', qrz_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? null : $plain;
}

function qrz_available(): bool
{
    return function_exists('openssl_encrypt') && function_exists('simplexml_load_string');
}

/** Henter QRZ-svar som XML. Kaster RuntimeException hvis QRZ ikke svarer. */
function qrz_request(array $params): SimpleXMLElement
{
    $url = QRZ_URL . '?' . http_build_query($params + ['agent' => QRZ_AGENT]);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_USERAGENT => QRZ_AGENT]);
        $body = curl_exec($ch);
        curl_close($ch);
    } else {
        $body = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 6, 'user_agent' => QRZ_AGENT]]));
    }
    $xml = is_string($body) && $body !== '' ? @simplexml_load_string($body) : false;
    if ($xml === false) {
        throw new RuntimeException('Fikk ikke svar fra QRZ.com.');
    }
    return $xml;
}

/** Logger inn hos QRZ og gir sesjonsnøkkelen. Kaster RuntimeException med QRZ sin feilmelding hvis det ikke går. */
function qrz_login(string $user, string $pass): string
{
    $xml = qrz_request(['username' => $user, 'password' => $pass]);
    $key = (string)($xml->Session->Key ?? '');
    if ($key === '') {
        $err = trim((string)($xml->Session->Error ?? ''));
        throw new RuntimeException($err !== '' ? "QRZ.com: $err" : 'Innloggingen til QRZ.com virket ikke.');
    }
    return $key;
}

/** QRZ-innloggingen til brukeren, eller null hvis den ikke er lagt inn. */
function qrz_account(int $userId): ?array
{
    $row = q('SELECT qrz_user, qrz_pass_enc, qrz_session FROM users WHERE id = ?', [$userId])->fetch();
    return ($row && $row['qrz_user'] !== null && $row['qrz_pass_enc'] !== null) ? $row : null;
}

/**
 * Slår opp kallesignalet med brukerens QRZ-innlogging.
 * Gir ['callsign', 'name', 'qth'], eller null hvis kallesignalet ikke finnes hos QRZ.
 */
function qrz_lookup(int $userId, string $callsign): ?array
{
    $acc = qrz_account($userId);
    if (!$acc) {
        throw new RuntimeException('Du har ikke lagt inn QRZ.com-innlogging på Min side.');
    }
    $session = (string)$acc['qrz_session'];
    // Prøv hele kallesignalet først, deretter den lengste delen (LA1ABC/P → LA1ABC).
    $tries = [$callsign];
    if (str_contains($callsign, '/')) {
        $parts = explode('/', $callsign);
        usort($parts, fn($a, $b) => strlen($b) <=> strlen($a));
        $tries[] = $parts[0];
    }
    foreach ($tries as $cs) {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            if ($session === '') {
                $pass = qrz_decrypt($acc['qrz_pass_enc']);
                if ($pass === null) {
                    throw new RuntimeException('QRZ-passordet kunne ikke leses. Legg det inn på nytt på Min side.');
                }
                $session = qrz_login($acc['qrz_user'], $pass);
                q('UPDATE users SET qrz_session = ? WHERE id = ?', [$session, $userId]);
            }
            $xml = qrz_request(['s' => $session, 'callsign' => $cs]);
            if (isset($xml->Callsign)) {
                return qrz_fields($xml->Callsign, $callsign);
            }
            $err = (string)($xml->Session->Error ?? '');
            if ((string)($xml->Session->Key ?? '') === '') {
                // Sesjonen er utløpt eller ugyldig: logg inn på nytt og prøv igjen.
                if ($attempt === 1) {
                    throw new RuntimeException($err !== '' ? "QRZ.com: $err" : 'Oppslaget hos QRZ.com virket ikke.');
                }
                $session = '';
                continue;
            }
            if (stripos($err, 'not found') !== false) {
                break;
            }
            throw new RuntimeException($err !== '' ? "QRZ.com: $err" : 'Oppslaget hos QRZ.com virket ikke.');
        }
    }
    return null;
}

function qrz_fields(SimpleXMLElement $c, string $callsign): array
{
    $v = fn(string $k) => trim((string)($c->$k ?? ''));
    $name = $v('nickname') !== '' ? $v('nickname') : $v('fname');
    if ($name === '') {
        $name = $v('name');
    }
    $qth = $v('addr2');
    if ($qth === '') {
        $qth = $v('state') !== '' ? $v('state') : $v('country');
    }
    return [
        'callsign' => $callsign,
        'name' => mb_substr($name, 0, 80),
        'qth' => mb_substr($qth, 0, 80),
    ];
}
