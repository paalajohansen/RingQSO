-- QRZ.com-oppslag: hver bruker kan legge inn sin egen innlogging til QRZ XML-tjenesten.
-- Kjøres automatisk av inc/migrate.php.

-- Passordet lagres kryptert (se inc/qrz.php), siden det må sendes til QRZ ved innlogging.
-- qrz_session er den midlertidige sesjonsnøkkelen fra QRZ, så vi slipper å logge inn ved hvert oppslag.
ALTER TABLE users
  ADD COLUMN qrz_user VARCHAR(40) NULL,
  ADD COLUMN qrz_pass_enc VARCHAR(255) NULL,
  ADD COLUMN qrz_session VARCHAR(64) NULL;
