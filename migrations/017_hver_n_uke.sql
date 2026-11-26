-- Hvor ofte en ring med faste ukedager gjentas: hver uke (1), hver 2., 3. eller 4. uke.
-- Uken som «Gjelder fra» (valid_from) ligger i, er første uke ringen holdes; deretter hver n-te uke.
-- Eksisterende ringer får 1, altså hver uke som før. Kjøres automatisk av inc/migrate.php.

ALTER TABLE rings ADD COLUMN every_weeks TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER weekdays;
