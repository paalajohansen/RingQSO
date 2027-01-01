-- Slettede ringer: når eieren (eller en administrator) sletter en ring, merkes den bare som slettet.
-- Ringen, dagene, deltakerlistene og rapportene blir liggende, men ringen vises ikke noe sted lenger.
-- En administrator kan gjenopprette den eller slette den endelig på slettede_ringer.php (knapp under Brukere).
-- Nummer 030 fordi 027/028 er tatt av KOPA-grenen og 029 av hendelsesloggen.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE rings
  ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL,
  ADD COLUMN deleted_by VARCHAR(20) NULL DEFAULT NULL,
  ADD KEY rings_deleted (deleted_at);
