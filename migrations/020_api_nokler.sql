-- API-nøkler for eksterne tjenester (api/v1.php). Brukeren lager og sletter dem på Min side.
-- Selve nøkkelen vises bare én gang; her lagres bare SHA-256 av den (token_hash) og de første tegnene (prefix),
-- så brukeren kjenner den igjen. Nøkkelen gir de samme rettighetene som brukeren har på siden.
-- Slettes brukeren, slettes nøklene. Kjøres automatisk av inc/migrate.php.

CREATE TABLE IF NOT EXISTS api_keys (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(60) NOT NULL DEFAULT '',
  token_hash CHAR(64) NOT NULL,
  prefix VARCHAR(12) NOT NULL,
  created_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  UNIQUE KEY (token_hash),
  INDEX (user_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
