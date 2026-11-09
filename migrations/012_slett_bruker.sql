-- Sletting av bruker fra Min side. Ringene skal bestå når eieren slettes, så owner_id kan være NULL.
-- Min side flytter ringene bort fra brukeren (owner_id = NULL) før brukeren slettes, så den gamle
-- ON DELETE CASCADE på rings.owner_id aldri sletter ringer, deltakerlister eller rapporter.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE rings MODIFY owner_id INT UNSIGNED NULL;
