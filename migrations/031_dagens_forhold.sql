-- Forventede forhold på kort hold (0–400 km) for dagens ringer på forsiden.
-- Prognosen hentes fra Radiovær (forecast.php) høyst én gang i timen per ring, regnet for ringlederens posisjon,
-- ringens bånd og modus, og lagres her. Da lager ikke hver visning av forsiden nye kall til Radiovær.
-- hours: JSON-liste med ett steg per time for båndet: [{"t": "2027-01-01T19:00:00Z", "r": 2, "po": 79, "muf": 4.3}, ...].
-- NULL betyr at siste forsøk feilet (prøves igjen etter en stund).
-- Nummer 031 fordi 027/028 er tatt av KOPA-grenen.
-- Kjøres automatisk av inc/migrate.php.

CREATE TABLE IF NOT EXISTS ring_conditions (
  ring_id INT UNSIGNED NOT NULL PRIMARY KEY,
  band VARCHAR(8) NOT NULL,
  mode VARCHAR(8) NOT NULL,
  lat DECIMAL(8,5) NOT NULL,
  lon DECIMAL(8,5) NOT NULL,
  hours TEXT NULL,
  fetched_at DATETIME NOT NULL,
  FOREIGN KEY (ring_id) REFERENCES rings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
