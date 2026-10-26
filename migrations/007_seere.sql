-- Seere: hvem som har ringsiden åpen akkurat nå, for telleren på ringsiden.
-- Hver nettleserfane har en tilfeldig nøkkel som ikke knyttes til bruker eller IP. Gamle rader slettes fortløpende.
-- Kjøres automatisk av inc/migrate.php.

CREATE TABLE ring_viewers (
  ring_id INT UNSIGNED NOT NULL,
  date DATE NOT NULL,
  viewer CHAR(32) NOT NULL,
  seen_at DATETIME NOT NULL,
  PRIMARY KEY (ring_id, date, viewer),
  KEY seen_at (seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
