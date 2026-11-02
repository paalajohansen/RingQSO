<?php
// Oppslag av navn og QTH i kallesignallista fra Nkom, for ringledere som ikke har koblet til QRZ.com.
// Lista ligger i data/nkom.csv (kallesignal;navn;qth) og lages fra Nkoms Excel-fil med tools/nkom_csv.php.
// Ny liste: kjør skriptet på den nye Excel-filen og bytt ut data/nkom.csv. Ingen databaseendring trengs.

const NKOM_FILE = __DIR__ . '/../data/nkom.csv';

/** Datoen Nkom-lista gjelder fra, som tekst (f.eks. «5.10.2026»), eller '' hvis den ikke er kjent. */
function nkom_date(): string
{
    $d = @file_get_contents(__DIR__ . '/../data/nkom_dato.txt');
    return $d === false ? '' : trim($d);
}

function nkom_available(): bool
{
    return is_file(NKOM_FILE) && filesize(NKOM_FILE) > 0;
}

/**
 * Slår opp kallesignalet i Nkom-lista.
 * Gir ['callsign', 'name', 'qth'], eller null hvis kallesignalet ikke står i lista.
 */
function nkom_lookup(string $callsign): ?array
{
    // Prøv hele kallesignalet først, deretter selve kallesignalet uten prefiks og suffiks (LA1ABC/P → LA1ABC).
    $tries = array_values(array_unique([$callsign, base_callsign($callsign)]));
    $fh = @fopen(NKOM_FILE, 'rb');
    if (!$fh) {
        return null;
    }
    $found = [];
    while (($line = fgets($fh)) !== false) {
        foreach ($tries as $i => $cs) {
            if (!isset($found[$i]) && strncmp($line, $cs . ';', strlen($cs) + 1) === 0) {
                $found[$i] = $line;
            }
        }
        if (isset($found[0])) {
            break;
        }
    }
    fclose($fh);
    ksort($found);
    $line = reset($found);
    if ($line === false) {
        return null;
    }
    $f = str_getcsv(rtrim($line, "\r\n"), ';', '"', '');
    return [
        'callsign' => $callsign,
        'name' => mb_substr(trim($f[1] ?? ''), 0, 80),
        'qth' => mb_substr(trim($f[2] ?? ''), 0, 80),
    ];
}
