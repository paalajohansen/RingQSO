-- Avstand i km til deltakerne på ringsiden. Gridlokatoren fylles ut på Min side (NULL = bruk postnummeret
-- i Nkom-lista). Posisjonen til hvert postnummer hentes fra Geonorge og lagres her, så den slås opp bare én gang.
-- lat/lon er NULL når Geonorge ikke fant noen adresser med postnummeret. Kjøres automatisk av inc/migrate.php.

ALTER TABLE users ADD COLUMN locator VARCHAR(8) NULL;

CREATE TABLE IF NOT EXISTS postnr_positions (
  postnr CHAR(4) NOT NULL PRIMARY KEY,
  lat DOUBLE NULL,
  lon DOUBLE NULL,
  fetched_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
