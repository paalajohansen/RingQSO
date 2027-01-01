-- Hendelseslogg: hva ringledere (og eiere/administratorer) gjør med ringene, til siden hendelser.php (bare administratorer).
-- Kallesignal og ringnavn lagres som tekst, så hendelsen står igjen også når brukeren eller ringen er slettet.
-- Loggen slettes aldri; siden viser de siste 100. Nummer 029 fordi 027/028 er tatt av KOPA-grenen.
-- Kjøres automatisk av inc/migrate.php.

CREATE TABLE IF NOT EXISTS event_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL,
  user_id INT UNSIGNED NULL,
  callsign VARCHAR(20) NOT NULL DEFAULT '',
  ring_id INT UNSIGNED NULL,
  ring_name VARCHAR(100) NOT NULL DEFAULT '',
  ring_date DATE NULL,
  event VARCHAR(30) NOT NULL,
  details VARCHAR(500) NOT NULL DEFAULT '',
  KEY event_log_at (at),
  KEY event_log_ring (ring_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
