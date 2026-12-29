-- KOPA (Kom Og Prøv Amatørradio): en rekrutteringsaktivitet der en klubbstasjon logger kontakter for rekrutter.
-- rings.kopa: aktiviteten er en KOPA (én dag, logging som «Kun innsjekk», egne poeng og egen statistikk).
-- ring_sessions.kopa_club/kopa_operator/kopa_recruit: klubbkallesignal, ansvarlig operatør og rekrutten som kjører nå,
-- fra boksen «Din stasjon». Rekrutten stemples på hver kontakt som logges (participants.kopa_recruit).
-- participants.kopa_km: avstanden fra klubbstasjonen til kontakten, til poengene (NULL = ikke kjent ennå).
-- Samme kallesignal kan stå flere ganger på listen i en KOPA (én gang per rekrutt). Den unike nøkkelen på
-- (session_id, callsign) fjernes av kopa_allow_duplicates() i inc/kopa.php, fordi navnet på den kan variere.
-- kopa_scores: poengene som lagres når en KOPA avsluttes, per kallesignal (uten /P o.l.) og per rekrutt.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE rings ADD COLUMN kopa TINYINT(1) NOT NULL DEFAULT 0 AFTER checkin_only;

ALTER TABLE ring_sessions
  ADD COLUMN kopa_club VARCHAR(16) NULL,
  ADD COLUMN kopa_operator VARCHAR(16) NULL,
  ADD COLUMN kopa_recruit VARCHAR(80) NULL;

ALTER TABLE participants
  ADD COLUMN kopa_recruit VARCHAR(80) NULL,
  ADD COLUMN kopa_km INT NULL;

ALTER TABLE participants ADD INDEX participants_session_call (session_id, callsign);

CREATE TABLE IF NOT EXISTS kopa_scores (
  session_id INT UNSIGNED NOT NULL,
  kind ENUM('call', 'recruit') NOT NULL,
  who VARCHAR(80) NOT NULL,
  role ENUM('kontakt', 'klubb', 'operator', 'rekrutt') NOT NULL,
  contacts INT NOT NULL DEFAULT 0,
  points INT NOT NULL DEFAULT 0,
  PRIMARY KEY (session_id, kind, who, role),
  KEY (kind, who),
  FOREIGN KEY (session_id) REFERENCES ring_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
