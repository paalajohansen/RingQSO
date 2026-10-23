-- QRT: deltakere som har meldt seg ut av ringen. De blir stående på listen, men hoppes over av «Neste».
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE participants ADD COLUMN qrt_at DATETIME NULL AFTER spoke_at;
