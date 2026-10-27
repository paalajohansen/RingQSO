-- Administratorer: kan endre, slette og velge ringledere for alle ringer, uten å bli eier av dem.
-- Brukes til å rydde opp, for eksempel ringer som er laget dobbelt. LB7PJ driver siden og er administrator.
-- Flere kan legges til med: UPDATE users SET is_admin = 1 WHERE callsign = '...';
-- Kjøres automatisk av inc/migrate.php.

ALTER TABLE users ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0;

UPDATE users SET is_admin = 1 WHERE callsign = 'LB7PJ';
