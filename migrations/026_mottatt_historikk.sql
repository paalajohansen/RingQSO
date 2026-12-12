-- Samme system for Mottatt-rapporter som for Sendt (025): alle rapportene man har mottatt gjennom ringen huskes,
-- med pil opp/ned og liste med sletting, og den beste lagres når ringen avsluttes.
-- field sier om raden er en Sendt- (sent) eller Mottatt-rapport (rcvd). Kolonnen rst_sent heter nå rst.
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE report_history
  CHANGE rst_sent rst VARCHAR(8) NOT NULL,
  ADD COLUMN field ENUM('sent', 'rcvd') NOT NULL DEFAULT 'sent' AFTER owner_key;

-- Mottatt-rapporter som finnes fra før, blir første rapport i listen.
INSERT INTO report_history (participant_id, owner_key, field, rst, given_at)
  SELECT participant_id, owner_key, 'rcvd', rst_rcvd, updated_at FROM reports WHERE rst_rcvd <> '';
