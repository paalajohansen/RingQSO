-- Samme endring som 015. Den ble registrert som kjørt uten å bli utført, fordi en sidevisning leste
-- 015-fila mens FTP-opplastingen ennå ikke hadde skrevet innholdet (tom fil). Finnes kolonnen allerede,
-- regnes setningen som gjort. Kjøres automatisk av inc/migrate.php.

ALTER TABLE rings ADD COLUMN checkin_only TINYINT(1) NOT NULL DEFAULT 0 AFTER one_day;
