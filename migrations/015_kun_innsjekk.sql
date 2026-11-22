-- «Kun innsjekk»: ringen kjøres ikke som en vanlig ring-QSO, men som innsjekk på en QST-sending.
-- Ringlederens felt for å legge til deltakere får da rapport sendt og mottatt rett ved kallesignalet.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE rings ADD COLUMN checkin_only TINYINT(1) NOT NULL DEFAULT 0 AFTER one_day;
