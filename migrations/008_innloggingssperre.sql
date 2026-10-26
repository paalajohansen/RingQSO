-- Økende ventetid etter feilede innlogginger, per kallesignal og per IP-adresse.
-- Kjøres automatisk av inc/migrate.php.

-- Nøkkelen er f.eks. «login:cs:LA1ABC» eller «login:ip:<hash>». IP-adressen lagres bare som hash.
CREATE TABLE IF NOT EXISTS login_failures (
  throttle_key VARCHAR(100) NOT NULL PRIMARY KEY,
  fails INT UNSIGNED NOT NULL,
  last_fail DATETIME NOT NULL,
  INDEX (last_fail)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
