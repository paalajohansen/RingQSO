-- RingQSO.no database. Kjør én gang: mysql -u BRUKER -p DATABASE < schema.sql
-- Alle tidspunkter lagres i UTC.

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  callsign VARCHAR(16) NOT NULL UNIQUE,
  name VARCHAR(80) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_id INT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  freq_mhz DECIMAL(10,4) NOT NULL,
  mode VARCHAR(10) NOT NULL DEFAULT 'SSB',
  notes VARCHAR(500) NOT NULL DEFAULT '',
  starts_at DATETIME NOT NULL,
  status ENUM('planlagt','aktiv','avsluttet') NOT NULL DEFAULT 'planlagt',
  current_participant_id INT UNSIGNED NULL,
  started_at DATETIME NULL,
  ended_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (starts_at),
  FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kallesignaler som eieren har godkjent som ringledere.
CREATE TABLE IF NOT EXISTS ring_leaders (
  ring_id INT UNSIGNED NOT NULL,
  callsign VARCHAR(16) NOT NULL,
  PRIMARY KEY (ring_id, callsign),
  INDEX (callsign),
  FOREIGN KEY (ring_id) REFERENCES rings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS participants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ring_id INT UNSIGNED NOT NULL,
  callsign VARCHAR(16) NOT NULL,
  name VARCHAR(80) NOT NULL DEFAULT '',
  qth VARCHAR(80) NOT NULL DEFAULT '',
  position INT NOT NULL DEFAULT 0,
  added_at DATETIME NOT NULL,
  spoke_at DATETIME NULL,
  UNIQUE KEY (ring_id, callsign),
  FOREIGN KEY (ring_id) REFERENCES rings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rapporter er private: owner_key er "u:<bruker-id>" for innloggede og "g:<token>" for gjester.
CREATE TABLE IF NOT EXISTS reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  participant_id INT UNSIGNED NOT NULL,
  owner_key VARCHAR(70) NOT NULL,
  rst_sent VARCHAR(8) NOT NULL DEFAULT '',
  rst_rcvd VARCHAR(8) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL,
  UNIQUE KEY (participant_id, owner_key),
  FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
