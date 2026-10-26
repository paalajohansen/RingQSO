-- Aktive: hvem som har en side på RingQSO.no åpen akkurat nå, for telleren øverst på alle sider.
-- Hver nettleserfane har en tilfeldig nøkkel som ikke knyttes til bruker eller IP. Gamle rader slettes fortløpende.
-- Kjøres automatisk av inc/migrate.php.

CREATE TABLE site_viewers (
  viewer CHAR(32) NOT NULL PRIMARY KEY,
  seen_at DATETIME NOT NULL,
  KEY seen_at (seen_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
