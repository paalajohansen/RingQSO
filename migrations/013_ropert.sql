-- Ropert: en innlogget deltaker kan be om ordet for å komme med en kommentar. Tidspunktet lagres her til
-- ringlederen slår ropert av igjen (eller deltakeren får ordet / går QRT). NULL betyr ingen ropert.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE participants ADD COLUMN hand_at DATETIME NULL AFTER qrt_at;
