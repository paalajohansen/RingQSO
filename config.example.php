<?php
// Kopier til config.php og fyll inn. config.php skal ikke sjekkes inn.
return [
    'db_dsn'  => 'mysql:host=localhost;dbname=ringqso;charset=utf8mb4',
    'db_user' => 'ringqso',
    'db_pass' => 'endre-meg',
    'timezone' => 'Europe/Oslo',
    // Sett til true når siden kjører på https, så sesjonscookien bare sendes kryptert.
    'secure_cookies' => true,
];
