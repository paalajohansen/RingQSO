# RingQSO.no

Nettside for radioamatør-ringer: kalender over ringer, deltakerliste med hvem som prater nå, private rapporter og nedlasting av egen logg som ADIF. Samme grafiske uttrykk som Radiovær.

## Funksjoner

- **Forside** med dagens ringer og kommende ringer.
- **Kalender** der man velger en dag og ser ringene den dagen.
- **Ringside** med frekvens, modus, notat, deltakerliste og «prater nå». Oppdateres automatisk hvert 5. sekund.
- **Rapporter** (sendt/mottatt) kan skrives av alle, også uten innlogging. Rapportene er bare synlige for den som skrev dem (innloggede via brukeren, gjester via en egen cookie i nettleseren).
- **ADIF-logg**: når ringen er avsluttet kan hver enkelt laste ned sine egne QSO-er og importere dem i loggeprogrammet.
- **Avsluttede ringer** viser bare kallesignalene til deltakerne.
- **Innlogging** med kallesignal som brukernavn. Innloggede kan lage ringer og lede ringer de har tilgang til.
- **Ringledere**: den som lager ringen kan legge inn en liste med godkjente kallesignaler. Når de logger inn, kan de lede ringen (starte, legge til deltakere, sette hvem som prater, avslutte).

## Oppsett

Krever PHP 8.1+ med PDO MySQL, og MySQL 5.7+ eller MariaDB 10.3+.

1. Last opp filene til webserveren.
2. Lag en database og kjør `schema.sql` i den (for eksempel via phpMyAdmin).
3. Kopier `config.example.php` til `config.php` og fyll inn databaseoppsettet.
4. Bruk https. `.htaccess` stenger tilgang til `inc/`, `config.php` og `schema.sql` på Apache.

Lokalt: `php -S localhost:8080` i mappen.

## Automatisk opplasting

Når `main` endres, laster GitHub opp filene til webserveren med FTP (`.github/workflows/deploy.yml`). Legg inn dette under *Settings → Secrets and variables → Actions* i repoet:

| Navn | Innhold |
| --- | --- |
| `DEPLOY_HOST` | FTP-serveren, f.eks. `ftp.ringqso.no` |
| `DEPLOY_USER` | FTP-brukernavn |
| `DEPLOY_PASSWORD` | FTP-passord |
| `DEPLOY_DIR` | Mappen siden skal ligge i, f.eks. `/public_html` (valgfri) |
| `DEPLOY_PORT` | Valgfri, standard 21 |

`config.php` lastes aldri opp herfra og slettes ikke på serveren. Den legger du inn selv én gang med FTP. Opplastingen kan også startes for hånd under *Actions → deploy → Run workflow*.

## Filer

| Fil | Innhold |
| --- | --- |
| `index.php` | Forside med dagens ringer |
| `kalender.php` | Månedskalender og ringer for valgt dag |
| `ring.php`, `assets/ring.js` | Ringside med deltakere, rapporter og ringleder-verktøy |
| `api.php` | JSON for live-status, rapporter og ringleder-handlinger |
| `logg.php`, `inc/adif.php` | ADIF-nedlasting |
| `ring_rediger.php` | Lage, endre, kopiere og slette ringer |
| `mine.php` | Ringer man eier eller kan lede |
| `logginn.php`, `registrer.php`, `loggut.php` | Brukere |
| `inc/bootstrap.php`, `inc/layout.php` | Felles kode og sidemal |
| `assets/style.css` | Stil, hentet fra Radiovær |
