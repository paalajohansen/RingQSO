-- Frekvens for én dag: ringlederen kan flytte dagens ring litt opp eller ned hvis frekvensen er opptatt.
-- Gjelder bare denne gjennomføringen; ringens faste frekvens (rings.freq_mhz) endres ikke.
-- NULL betyr ringens faste frekvens. Kjøres automatisk av inc/migrate.php.

ALTER TABLE ring_sessions ADD COLUMN freq_mhz DECIMAL(10,4) NULL AFTER start_time;
