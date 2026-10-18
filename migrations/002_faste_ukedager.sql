-- Faste ukedager: en ring gjentas på valgte ukedager, og hver dag blir en egen gjennomføring (ring_sessions).
-- Kjøres automatisk av inc/migrate.php.

CREATE TABLE IF NOT EXISTS ring_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ring_id INT UNSIGNED NOT NULL,
  date DATE NOT NULL,
  start_time TIME NOT NULL,
  status ENUM('planlagt','aktiv','avsluttet') NOT NULL DEFAULT 'planlagt',
  current_participant_id INT UNSIGNED NULL,
  started_at DATETIME NULL,
  ended_at DATETIME NULL,
  UNIQUE KEY (ring_id, date),
  INDEX (date),
  FOREIGN KEY (ring_id) REFERENCES rings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- weekdays er en bitmaske: mandag = 1, tirsdag = 2, ... søndag = 64. 0 betyr at ringen ikke videreføres.
ALTER TABLE rings
  ADD COLUMN weekdays TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER notes,
  ADD COLUMN start_time TIME NULL AFTER weekdays,
  ADD COLUMN valid_from DATE NULL AFTER start_time;

-- Norsk tid for gamle ringer. Uten tidssonetabeller i MySQL brukes sommertid (+2 t) som tilnærming.
UPDATE rings SET
  start_time = TIME(COALESCE(CONVERT_TZ(starts_at, '+00:00', 'Europe/Oslo'), starts_at + INTERVAL 2 HOUR)),
  valid_from = DATE(COALESCE(CONVERT_TZ(starts_at, '+00:00', 'Europe/Oslo'), starts_at + INTERVAL 2 HOUR));
-- Gamle ringer var enkeltdager, så de får ingen faste ukedager. Slå dem på under Mine ringer om de skal fortsette.

-- Hver gammel ring blir én gjennomføring på sin dato, med status og deltakere.
INSERT INTO ring_sessions (ring_id, date, start_time, status, current_participant_id, started_at, ended_at)
  SELECT id, valid_from, start_time, status, current_participant_id, started_at, ended_at FROM rings;

ALTER TABLE participants ADD COLUMN session_id INT UNSIGNED NULL AFTER id;
UPDATE participants p JOIN ring_sessions s ON s.ring_id = p.ring_id SET p.session_id = s.id;
ALTER TABLE participants
  DROP FOREIGN KEY participants_ibfk_1,
  DROP INDEX ring_id,
  DROP COLUMN ring_id,
  MODIFY session_id INT UNSIGNED NOT NULL,
  ADD UNIQUE KEY (session_id, callsign),
  ADD FOREIGN KEY (session_id) REFERENCES ring_sessions(id) ON DELETE CASCADE;

ALTER TABLE rings
  MODIFY start_time TIME NOT NULL,
  MODIFY valid_from DATE NOT NULL,
  DROP INDEX starts_at,
  DROP COLUMN starts_at,
  DROP COLUMN status,
  DROP COLUMN current_participant_id,
  DROP COLUMN started_at,
  DROP COLUMN ended_at;
