-- Engangsring: en ring som bare holdes én dag (valid_from), i stedet for faste ukedager.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE rings ADD COLUMN one_day TINYINT(1) NOT NULL DEFAULT 0 AFTER weekdays;
