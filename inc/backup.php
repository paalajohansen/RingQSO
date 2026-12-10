<?php
// Sikkerhetskopi av databasen: én gzip-komprimert SQL-dump per døgn, de siste BACKUP_KEEP beholdes.
// Webhotellet har ikke cron, så første sidevisning etter midnatt (norsk tid) starter kopieringen,
// på samme måte som automatisk avslutning av ringer. Den kjøres etter at svaret er sendt når PHP-FPM
// eller LiteSpeed gjør det mulig, ellers rett før svaret sendes (databasen er liten).
// Kopiene ligger i sikkerhetskopi/ (eller config backup_dir), som er stengt for nettet med .htaccess,
// og lastes ned av administrator på sikkerhetskopi.php. Filnavnet har en tilfeldig del, så det ikke kan gjettes.

const BACKUP_KEEP = 7;
const BACKUP_PATTERN = '/^ringqso-(\d{4}-\d{2}-\d{2})-[0-9a-f]{12}\.sql\.gz$/';
// Tabeller der bare strukturen tas med: innholdet er flyktig (seertellere, innloggingssperre).
const BACKUP_SKIP_DATA = ['ring_viewers', 'site_viewers', 'login_failures'];

function backup_dir(): string
{
    global $CONFIG;
    $dir = rtrim((string)($CONFIG['backup_dir'] ?? ''), '/');
    return $dir !== '' ? $dir : dirname(__DIR__) . '/sikkerhetskopi';
}

/** Lager mappen og sperrer den for nettet hvis det mangler. Gir false hvis mappen ikke kan brukes. */
function backup_prepare_dir(): bool
{
    $dir = backup_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        return false;
    }
    if (!is_file("$dir/.htaccess")) {
        @file_put_contents("$dir/.htaccess", "Require all denied\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
    if (!is_file("$dir/index.html")) {
        @file_put_contents("$dir/index.html", '');
    }
    return is_writable($dir);
}

/** Kopiene som finnes, nyeste først: [['file' => ..., 'date' => 'Y-m-d', 'size' => bytes, 'mtime' => unix]]. */
function backup_list(): array
{
    $out = [];
    foreach (@scandir(backup_dir()) ?: [] as $f) {
        if (preg_match(BACKUP_PATTERN, $f, $m)) {
            $path = backup_dir() . '/' . $f;
            $out[] = ['file' => $f, 'date' => $m[1], 'size' => (int)@filesize($path), 'mtime' => (int)@filemtime($path)];
        }
    }
    usort($out, fn($a, $b) => [$b['date'], $b['mtime']] <=> [$a['date'], $a['mtime']]);
    return $out;
}

/** Full sti til en kopi, eller null hvis navnet ikke er en gyldig kopi som finnes. */
function backup_path(string $file): ?string
{
    if (!preg_match(BACKUP_PATTERN, $file)) {
        return null;
    }
    $path = backup_dir() . '/' . $file;
    return is_file($path) ? $path : null;
}

function backup_status(): array
{
    $s = @json_decode((string)@file_get_contents(backup_dir() . '/status.json'), true);
    return is_array($s) ? $s : [];
}

function backup_set_status(array $changes): void
{
    @file_put_contents(backup_dir() . '/status.json', json_encode($changes + backup_status(), JSON_UNESCAPED_UNICODE));
}

/**
 * Kalles fra db(): finnes det ingen kopi fra i dag (norsk tid), tas en. Sjekken er bare en scandir.
 * Et mislykket forsøk prøves tidligst igjen etter en time, så en feil ikke gjør hver sidevisning treg.
 */
function maybe_daily_backup(): void
{
    global $CONFIG;
    static $done = false;
    if ($done || !empty($CONFIG['backup_off'])) {
        return;
    }
    $done = true;
    $today = today_local();
    foreach (backup_list() as $b) {
        if ($b['date'] === $today) {
            return;
        }
    }
    $s = backup_status();
    $failed = (int)($s['last_ok'] ?? 0) < (int)($s['last_try'] ?? 0);
    if ($failed && time() - (int)$s['last_try'] < 3600) {
        return;
    }
    $run = function (): void {
        try {
            backup_run();
        } catch (Throwable $e) {
            error_log('RingQSO: sikkerhetskopi: ' . $e->getMessage());
        }
    };
    if (!function_exists('fastcgi_finish_request') && !function_exists('litespeed_finish_request')) {
        register_shutdown_function($run);
        return;
    }
    register_shutdown_function(function () use ($run) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        function_exists('fastcgi_finish_request') ? fastcgi_finish_request() : litespeed_finish_request();
        ignore_user_abort(true);
        @set_time_limit(300);
        $run();
    });
}

/**
 * Tar en kopi nå og rydder bort eldre enn de BACKUP_KEEP nyeste. Gir filnavnet.
 * $force = false hopper over hvis en annen forespørsel holder på, eller dagens kopi alt finnes.
 */
function backup_run(bool $force = false): ?string
{
    if (!backup_prepare_dir()) {
        backup_set_status(['last_try' => time(), 'last_error' => 'Mappen ' . backup_dir() . ' kan ikke opprettes eller skrives til.']);
        throw new RuntimeException('mappen ' . backup_dir() . ' kan ikke skrives til');
    }
    $dir = backup_dir();
    $lock = fopen("$dir/.lock", 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return null;
    }
    try {
        $today = today_local();
        if (!$force) {
            foreach (backup_list() as $b) {
                if ($b['date'] === $today) {
                    return null;
                }
            }
        }
        backup_set_status(['last_try' => time()]);
        $file = 'ringqso-' . $today . '-' . bin2hex(random_bytes(6)) . '.sql.gz';
        $tmp = "$dir/.$file.part";
        try {
            backup_dump($tmp);
            if (!rename($tmp, "$dir/$file")) {
                throw new RuntimeException('kunne ikke gi kopien endelig navn');
            }
        } catch (Throwable $e) {
            @unlink($tmp);
            backup_set_status(['last_error' => $e->getMessage()]);
            throw $e;
        }
        foreach (array_slice(backup_list(), BACKUP_KEEP) as $old) {
            @unlink("$dir/{$old['file']}");
        }
        backup_set_status(['last_ok' => time(), 'last_error' => null]);
        return $file;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Skriver hele databasen (struktur og innhold) som SQL til en gzip-fil, klar for import i phpMyAdmin eller mysql. */
function backup_dump(string $path): void
{
    $pdo = db();
    $gz = gzopen($path, 'wb6');
    if (!$gz) {
        throw new RuntimeException('kunne ikke skrive ' . $path);
    }
    $w = function (string $s) use ($gz): void {
        if (gzwrite($gz, $s) === false) {
            throw new RuntimeException('skriving til kopien feilet (full disk?)');
        }
    };
    try {
        $w("-- RingQSO.no sikkerhetskopi " . gmdate('Y-m-d H:i:s') . " UTC\n"
            . "-- Importer med phpMyAdmin eller: gunzip -c fil.sql.gz | mysql databasenavn\n"
            . "SET NAMES utf8mb4;\nSET time_zone = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;\n"
            . "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");
        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        foreach ($tables as [$table]) {
            $qt = '`' . str_replace('`', '``', $table) . '`';
            $create = $pdo->query("SHOW CREATE TABLE $qt")->fetch(PDO::FETCH_NUM)[1];
            $w("DROP TABLE IF EXISTS $qt;\n$create;\n\n");
            if (in_array($table, BACKUP_SKIP_DATA, true)) {
                continue;
            }
            // Binære kolonner skrives som heks, så fila er ren tekst.
            $binary = [];
            foreach ($pdo->query("SHOW COLUMNS FROM $qt")->fetchAll() as $c) {
                $binary[$c['Field']] = (bool)preg_match('/blob|binary/i', $c['Type']);
            }
            $st = $pdo->query("SELECT * FROM $qt");
            $batch = [];
            $cols = null;
            $flush = function () use (&$batch, &$cols, $qt, $w): void {
                if ($batch) {
                    $w("INSERT INTO $qt ($cols) VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            };
            while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                $cols ??= implode(', ', array_map(fn($c) => '`' . str_replace('`', '``', $c) . '`', array_keys($row)));
                $vals = [];
                foreach ($row as $col => $v) {
                    if ($v === null) {
                        $vals[] = 'NULL';
                    } elseif (is_int($v) || is_float($v)) {
                        $vals[] = (string)$v;
                    } elseif (!empty($binary[$col])) {
                        $vals[] = $v === '' ? "''" : '0x' . bin2hex($v);
                    } else {
                        $vals[] = $pdo->quote((string)$v);
                    }
                }
                $batch[] = '(' . implode(', ', $vals) . ')';
                if (count($batch) >= 200) {
                    $flush();
                }
            }
            $flush();
            $w("\n");
        }
        $w("SET FOREIGN_KEY_CHECKS = 1;\n");
    } finally {
        gzclose($gz);
    }
}

function backup_human_size(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1, ',', ' ') . ' kB';
    }
    return number_format($bytes / 1024 / 1024, 1, ',', ' ') . ' MB';
}
