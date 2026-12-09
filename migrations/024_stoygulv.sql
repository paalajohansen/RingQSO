-- Støygulv (bakgrunnsstøy) per bånd i «Din stasjon»: S-meterverdien brukeren leser av, S1–S9. NULL = ikke oppgitt,
-- da regner Radiovær med boligstrøk. Sendes som smeter (og to_smeter for motstasjonen) til Radiovær.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE user_stations ADD COLUMN smeter TINYINT UNSIGNED NULL AFTER gain_dbi;
