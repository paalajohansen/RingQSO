-- Egen stasjon per bånd: effekt og antenne som brukeren velger i boksen «Din stasjon» på ringsiden.
-- Lagres automatisk når valget endres, og fylles ut på alle ringer på samme bånd etterpå.
-- antenna er en nøkkel fra STATION_ANTENNAS i inc/stasjon.php, eller 'tilpasset' med egen gain_dbi.
-- Brukes til sannsynligheten for vellykket QSO (QSO-sjanse) fra Radiovær. Kjøres automatisk av inc/migrate.php.

CREATE TABLE IF NOT EXISTS user_stations (
  user_id INT UNSIGNED NOT NULL,
  band VARCHAR(8) NOT NULL,
  power_w SMALLINT UNSIGNED NOT NULL,
  antenna VARCHAR(20) NOT NULL,
  gain_dbi DECIMAL(4,1) NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, band),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
