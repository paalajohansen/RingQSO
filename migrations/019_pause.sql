-- Pause i en ring med faste dager: ringen planlegges ikke fra pause_from til og med pause_until.
-- pause_from = NULL betyr ingen pause. pause_until = NULL betyr pause til den skrus av igjen.
-- Ringer som allerede er holdt eller har deltakere, røres ikke. Kjøres automatisk av inc/migrate.php.

ALTER TABLE rings ADD COLUMN pause_from DATE NULL DEFAULT NULL AFTER valid_from,
                  ADD COLUMN pause_until DATE NULL DEFAULT NULL AFTER pause_from;
