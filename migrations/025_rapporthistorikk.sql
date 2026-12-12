-- Alle Sendt-rapporter som er gitt gjennom ringen. Rapporten kan endres mange ganger mens ringen går;
-- reports.rst_sent er den siste. Når ringen avsluttes, blir rst_sent den beste herfra (inc/rapport_beste.php).
-- Høyreklikk (langt trykk på mobil) på Sendt-feltet viser listen, og en feilregistrert rapport kan slettes.
-- Kjøres automatisk av inc/migrate.php.

CREATE TABLE IF NOT EXISTS report_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  participant_id INT UNSIGNED NOT NULL,
  owner_key VARCHAR(70) NOT NULL,
  rst_sent VARCHAR(8) NOT NULL,
  given_at DATETIME NOT NULL,
  KEY (participant_id, owner_key),
  FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rapporter som finnes fra før, blir første rapport i listen.
INSERT INTO report_history (participant_id, owner_key, rst_sent, given_at)
  SELECT participant_id, owner_key, rst_sent, updated_at FROM reports WHERE rst_sent <> '';
