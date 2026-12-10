<?php
// Kopier til config.php og fyll inn. config.php skal ikke sjekkes inn.
return [
    'db_dsn'  => 'mysql:host=localhost;dbname=ringqso;charset=utf8mb4',
    'db_user' => 'ringqso',
    'db_pass' => 'endre-meg',
    'timezone' => 'Europe/Oslo',
    // NTP-server som klokkene i toppen synkes mot. Tom betyr at serverens egen klokke brukes.
    'ntp_server' => 'no.pool.ntp.org',
    // Sett til true når siden kjører på https, så sesjonscookien bare sendes kryptert.
    'secure_cookies' => true,
    // Avsender for e-post (glemt passord). Bør være en adresse på domenet ditt.
    'mail_from' => 'noreply@ringqso.no',
    // Adressen til siden, brukt i lenker i e-post. Tom betyr at den finnes automatisk.
    'base_url' => 'https://ringqso.no',
    // Hemmelig nøkkel som krypterer brukernes QRZ.com-passord. Sett en lang tilfeldig tekst og ikke endre den senere,
    // ellers må alle legge inn QRZ-passordet på nytt. Tom betyr at en nøkkel avledes av databasepassordet.
    'secret_key' => '',
    // Ringer som har pågått så mange timer, avsluttes automatisk (folk glemmer «Avslutt ringen»). 0 slår det av.
    'auto_end_hours' => 3,
    // Nøkkelen til Radiovær sitt rapport-API (GitHub-secret RADIOVAER_REPORT_TOKEN i Radiovær). Når den er satt, sendes
    // hver Sendt-rapport på HF (160–6 m) til Radiovær straks den er lagret. Tom betyr at ingenting sendes.
    'radiovaer_report_token' => '',
    // Sikkerhetskopi av databasen tas automatisk én gang i døgnet, og de 7 nyeste beholdes (se sikkerhetskopi.php).
    // Tom backup_dir betyr mappen sikkerhetskopi/ ved siden av siden. Ligger den helst utenfor webroten, skriv full sti.
    'backup_dir' => '',
    // true slår av den automatiske kopieringen.
    'backup_off' => false,
];
