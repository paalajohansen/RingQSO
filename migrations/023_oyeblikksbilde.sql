-- Øyeblikksbilde av avstand, azimut, utstrålingsvinkel (1 hopp, 2 hopp), MUF og QSO-sjanse når ringen avsluttes.
-- Før dette viste en avsluttet ring det samme som en live ring: posisjonene slik de er nå og prognosen fra Radiovær nå.
--
-- ring_sessions.frozen_at: når posisjonene og stasjonene til deltakerne ble låst (NULL = ikke låst ennå).
-- participants.pos_lat/pos_lon: posisjonen til deltakeren da ringen ble avsluttet (gridlokator eller postnummer).
-- participants.station: effekt/antenne deltakeren hadde lagret på båndet da (JSON), til QSO-sjansen.
-- session_propagation: det hver innlogget bruker ser i «Utvid» for en avsluttet ring: avstand og azimut fra brukeren
-- til deltakeren, og svaret fra Radiovær (angle.php) regnet for tidspunktet ringen ble avsluttet.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE ring_sessions ADD COLUMN frozen_at DATETIME NULL;

ALTER TABLE participants
  ADD COLUMN pos_lat DECIMAL(8,5) NULL,
  ADD COLUMN pos_lon DECIMAL(8,5) NULL,
  ADD COLUMN station VARCHAR(160) NULL;

CREATE TABLE IF NOT EXISTS session_propagation (
  participant_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  session_id INT UNSIGNED NOT NULL,
  km INT NULL,
  az SMALLINT NULL,
  data MEDIUMTEXT NULL,
  created_at DATETIME NOT NULL,
  computed_at DATETIME NULL,
  PRIMARY KEY (participant_id, user_id),
  KEY (session_id),
  FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
