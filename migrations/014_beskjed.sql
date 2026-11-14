-- Beskjed fra ringleder: en kort tekst (f.eks. «Ringen flyttes til 3,650») som alle som ser ringen får se
-- mens den pågår. Tømmes når ringen avsluttes, også når den avsluttes automatisk. NULL betyr ingen beskjed.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE ring_sessions ADD COLUMN message VARCHAR(200) NULL AFTER current_participant_id;
