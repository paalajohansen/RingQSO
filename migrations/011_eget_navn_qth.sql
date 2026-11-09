-- Eget navn og QTH på Min side. Når de er fylt ut, brukes de i stedet for oppslag i QRZ.com og Nkom-lista
-- når en ringleder skriver brukerens kallesignal (også med /P o.l.). Nyttig ved portabel drift eller på reise.
-- NULL eller tomt felt betyr vanlig oppslag. Kjøres automatisk av inc/migrate.php.

ALTER TABLE users
  ADD COLUMN own_name VARCHAR(80) NULL,
  ADD COLUMN own_qth VARCHAR(80) NULL;
