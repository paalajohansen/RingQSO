-- Glemt passord: e-post på brukerne og engangslenker for å velge nytt passord.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE users ADD COLUMN email VARCHAR(190) NULL AFTER name;

-- Bare en hash av lenken lagres, så en kopi av databasen ikke gir noen tilgang.
CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  created_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  INDEX (user_id, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
