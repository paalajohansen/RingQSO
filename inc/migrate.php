<?php
// Oppdaterer databasen automatisk: kjører filene i migrations/ som ikke er kjørt ennå, i nummerrekkefølge.
// Versjonen lagres i tabellen schema_version, så hver fil kjøres bare én gang.
// En fil som ikke er kjørt, kjøres selv om en fil med høyere nummer allerede er kjørt. Da spiller det ingen rolle
// hvilken rekkefølge to endringer som er laget samtidig (for eksempel 017 og 018), kommer ut på serveren i.
// Det gjelder fra 017. Eldre filer regnes som kjørt når en høyere versjon er kjørt, som før.
const MIGRATE_GAPS_FROM = 17;

/** Versjonene som er kjørt, med eldre versjoner under den høyeste kjørte regnet med. */
function migrate_done(array $versions): array
{
    $max = $versions ? max($versions) : 0;
    for ($v = 1; $v < MIGRATE_GAPS_FROM && $v <= $max; $v++) {
        $versions[] = $v;
    }
    return array_values(array_unique($versions));
}

function migrate(PDO $pdo): void
{
    $files = glob(__DIR__ . '/../migrations/[0-9][0-9][0-9]_*.sql') ?: [];
    sort($files);

    try {
        $done = migrate_done(array_map('intval', $pdo->query('SELECT version FROM schema_version')->fetchAll(PDO::FETCH_COLUMN)));
    } catch (PDOException $e) {
        $done = null; // tabellen finnes ikke ennå
    }
    if ($done !== null && !array_diff(array_map(fn($f) => (int)basename($f), $files), $done)) {
        return;
    }

    // Bare én forespørsel om gangen skal oppdatere databasen.
    if (!(int)$pdo->query("SELECT GET_LOCK('ringqso_migrate', 30)")->fetchColumn()) {
        throw new RuntimeException('Databasen oppdateres akkurat nå. Prøv igjen om litt.');
    }
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS schema_version (version INT UNSIGNED NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB');
        $done = array_map('intval', $pdo->query('SELECT version FROM schema_version')->fetchAll(PDO::FETCH_COLUMN));
        // Databaser laget for hånd med første schema.sql har tabellene, men ingen versjon.
        if (!$done && $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn()) {
            $pdo->exec("INSERT INTO schema_version (version, applied_at) VALUES (1, UTC_TIMESTAMP())");
            $done = [1];
        }
        $done = migrate_done($done);
        foreach ($files as $file) {
            $version = (int)basename($file);
            if (in_array($version, $done, true)) {
                continue;
            }
            $statements = sql_statements((string)file_get_contents($file));
            if (!$statements) {
                // Tom fil: den lastes trolig opp akkurat nå. Ikke registrer den som kjørt; prøv igjen ved neste besøk.
                break;
            }
            try {
                foreach ($statements as $sql) {
                    migrate_exec($pdo, $sql);
                }
            } catch (PDOException $e) {
                // En feilet oppdatering skal ikke ta ned hele siden. Den prøves igjen ved neste besøk,
                // og sider som trenger de nye kolonnene, må tåle at de mangler.
                error_log('RingQSO: databaseoppdatering ' . basename($file) . ' feilet: ' . $e->getMessage());
                $GLOBALS['MIGRATE_ERROR'] = basename($file) . ': ' . $e->getMessage();
                break;
            }
            $pdo->prepare('INSERT INTO schema_version (version, applied_at) VALUES (?, UTC_TIMESTAMP())')->execute([$version]);
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('ringqso_migrate')");
    }
}

/**
 * Kjører én setning. Finnes kolonnen, indeksen eller tabellen allerede (for eksempel etter en oppdatering
 * som stoppet halvveis, eller lagt inn for hånd), regnes setningen som gjort.
 */
function migrate_exec(PDO $pdo, string $sql): void
{
    try {
        $pdo->exec($sql);
    } catch (PDOException $e) {
        $code = (int)($e->errorInfo[1] ?? 0);
        if (!in_array($code, [1050, 1060, 1061], true)) { // tabell, kolonne eller indeks finnes fra før
            throw $e;
        }
    }
}

/** Deler en SQL-fil i enkeltsetninger. Kommentarlinjer fjernes; setninger slutter med semikolon på linjeslutt. */
function sql_statements(string $sql): array
{
    $lines = array_filter(explode("\n", str_replace("\r", '', $sql)), fn($l) => !preg_match('/^\s*--/', $l));
    $parts = preg_split('/;\s*$/m', implode("\n", $lines));
    return array_values(array_filter(array_map('trim', $parts), fn($s) => $s !== ''));
}
