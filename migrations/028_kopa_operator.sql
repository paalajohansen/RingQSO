-- KOPA: ansvarlig operatør på hver kontakt, som rekrutten. Det kan være flere ansvarlige operatører i løpet av en aktivitet,
-- så den som står i «Din stasjon» når kontakten logges, føres på kontakten (OPERATOR i ADIF og operatørpoengene).
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE participants ADD COLUMN kopa_operator VARCHAR(16) NULL AFTER kopa_recruit;

-- Kontakter som er logget før dette, får den ansvarlige operatøren som står på dagen.
UPDATE participants p JOIN ring_sessions s ON s.id = p.session_id
  SET p.kopa_operator = s.kopa_operator
  WHERE p.kopa_operator IS NULL AND s.kopa_operator IS NOT NULL;
