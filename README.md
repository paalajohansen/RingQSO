# RingQSO.no

Nettside for radioamatør-ringer: kalender over ringer, deltakerliste med hvem som prater nå, private rapporter og nedlasting av egen logg som ADIF. Samme grafiske uttrykk som Radiovær.

## Funksjoner

- **Faste ringer**: hver ring holdes på ukedagene man krysser av (mandag til søndag). Fjernes alle kryss, videreføres ikke ringen, men tidligere gjennomføringer ligger fortsatt i kalenderen.
- **Mine ringer** viser ringene man eier eller kan lede, med dager, klokkeslett og ringledere, og en Endre-knapp.
- **Forside** med dagens ringer og kommende ringer.
- **Forventede forhold** (migrering 031 `ring_conditions`, `inc/forhold.php`): under frekvens og modus på dagens ringer på forsiden står en linje som «Forventet 0–400 km: gode forhold for SSB» (eller «Nå …» når ringen pågår), med en farget rute som på Radiovær og mer i tooltip (sjanse for at båndet går, MUF). Ratingen er avstandsklassen `nvis` (0–400 km) i Radiovær sin `forecast.php`, for ringens bånd (160–6 m) og modus (SSB/AM/FM → ssb, CW → cw, FT8 → ft8, ellers standardgrensene), regnet for posisjonen til eieren av ringen (gridlokator, ellers Nkom-postnummer; ellers første ringleder; ellers midt i Sør-Norge). Prognosen for de neste 30 timene lagres per ring og hentes på nytt høyst én gang i timen, av den første som åpner forsiden (ingen cron). Ringer med samme posisjon og modus deler ett kall, bare én forespørsel henter om gangen (`GET_LOCK`), og forsiden venter høyst 4 s. Feiler kallet, beholdes den forrige prognosen og det prøves igjen etter 15 minutter. Avsluttede ringer, planlagte ringer som ikke er startet en time etter starttiden, og VHF/UHF får ingen linje og lager ingen kall.
- **Kalender** der man velger en dag og ser ringene den dagen.
- **Ringside** med frekvens, modus, notat, deltakerliste og «prater nå». Oppdateres automatisk hvert 5. sekund.
- **Rapporter** (sendt/mottatt) kan skrives av alle, også uten innlogging. Rapportene er bare synlige for den som skrev dem (innloggede via brukeren, gjester via en egen cookie i nettleseren).
- **ADIF-logg**: når ringen er avsluttet kan hver enkelt laste ned sine egne QSO-er og importere dem i loggeprogrammet.
- **Avsluttede ringer** viser bare kallesignalene til deltakerne.
- **Tidligere ringer** (`rapporter.php`, krever innlogging): avsluttede ringer der man skrev rapporter eller sto på listen, med lenke til ringen og ADIF. Valg av år og «Vis alle». På en avsluttet ring ser innloggede sine egne rapporter (sendt/mottatt), men kan ikke endre dem.
- **Statistikk** per ring, åpen for alle: innsjekkinger og antall ringer i år og i fjor, ulike kallesignal, flest, færrest og gjennomsnittlig antall deltakere, de tre kallesignalene som har vært med flest ganger (i år og totalt), innsjekkinger per måned og en tabell år for år. Bygger bare på deltakerlistene, aldri på rapportene. LA1ABC/P regnes som LA1ABC.
- **Diplomer** (`diplom.php`, knapp på statistikksiden, åpen for alle): skriv et kallesignal og få en oversikt over diplomene det har oppnådd, som kan lastes ned som PDF (A4 liggende). Per ring for første innsjekking og 10, 25, 50, 100, 250, 500 og 1000 innsjekkinger, totalt for 10–2500 innsjekkinger, for 3, 5, 10 og 20 ulike ringer, og for 1.–3. plass blant de mest aktive i en ring et avsluttet år. Bygger bare på deltakerlistene og regnes ut på nytt hver gang (ingen tabell). PDF-en lages uten eksterne biblioteker (`inc/pdf.php`). Grensene står øverst i `inc/diplom.php`.
- **Importer logg**: under **Mine ringer** kan en ringleder laste opp sin ADIF-logg til en av ringene man eier eller er godkjent ringleder for. Bare QSO-er innenfor et valgfritt avvik fra ringens frekvens (standard 5 kHz), på ringens faste ukedager og fra en halvtime før start til ringens varighet (standard 2 timer) blir med. Har loggen bare bånd og ingen frekvens, må båndet stemme. Modusen må også stemme, og en SSB-ring godtar SSB, USB og LSB. Hver QSO blir en innsjekking på riktig dag, og dager som mangler blir opprettet som avsluttede ringer, så de kommer med i statistikken. Kallesignaler som allerede står på listen hoppes over, også med /P o.l. Man ser en forhåndsvisning før noe lagres. RST fra loggen lagres som private rapporter for den som importerte.
- **Glemt passord**: man skriver kallesignalet sitt og får en lenke på e-post som virker i én time og bare én gang. E-post kreves ved registrering, og eksisterende brukere legger den inn på **Min side**, der man også kan bytte passord.
- **Slett bruker**: nederst på **Min side** er en rød knapp som sletter brukeren etter to bekreftelser. Bare brukeren slettes. Ringer, deltakerlister og rapporter blir liggende: ringene brukeren eide, får ingen eier (`owner_id = NULL`, migrering 012), og kallesignalet legges til som godkjent ringleder, så ringen vises og ledes som før.
- **QRZ.com-oppslag**: på **Min side** kan man legge inn sin egen innlogging til QRZ.com. Når en slik ringleder skriver et kallesignal i ringlista, fylles navn og QTH inn automatisk, og feltene kan fortsatt endres før man legger til. Oppslaget gjøres på serveren, og QRZ-passordet lagres kryptert. Ringledere uten QRZ-innlogging får navn og QTH fra kallesignallista til Nkom i stedet (se under).
- **Riktig klokke**: lokal tid og UTC i toppen går etter NTP-tid, ikke maskinens klokke. `tid.php` spør NTP-serveren i `config.php` (`ntp_server`, standard `no.pool.ntp.org`) via SNTP, husker avviket i 15 minutter, og nettleseren retter sin egen klokke etter svaret. Stenger webhotellet for utgående UDP, brukes serverens klokke, som normalt også er NTP-synket. Under klokkene står hvor mange millisekunder brukerens maskin går foran (+) eller etter (−) serveren.
- **API for eksterne tjenester** (`api/v1.php`, migrering 020): JSON-API som lar andre programmer (f.eks. RingSDR) lese ringer, kalender, aktive ringer og deltakerlister, og styre ringer (start, avslutt, sjekk inn, prater, neste, QRT, beskjed osv.). Lesing er åpen som siden. Styring krever en API-nøkkel som brukeren lager på **Min side** (`Authorization: Bearer rq_...` eller `X-API-Key`), og gir de samme rettighetene som brukeren har på siden. Bare SHA-256 av nøkkelen lagres. Handlingene ligger i `inc/ring_actions.php`, felles med ringsiden. Deltakerlistene har avstand (km), azimut og QRV/QRT-status per deltaker, regnet på serveren fra ringlederens posisjon (eller `?from=me`, en annen ringleder eller en gridlokator). Dokumentert i brukermanualen, del 3 (`manual.php#api`).
- **Logg** (`hendelser.php`, bare administrator, knapp på **Admin**, migrering 029 `event_log`): hendelseslogg over det ringledere gjør: ny/endret/slettet ring, start/avslutt/åpne igjen, legg til/slett/flytt deltaker, QRT/QRV, prater og Neste, frekvens, beskjed, navn/QTH og ADIF-import. Viser de siste 100; loggen slettes aldri. Kallesignal og ringnavn lagres som tekst. Logges fra `inc/ring_actions.php` (også API-et), `ring_rediger.php` og `import.php` via `log_event()` i `inc/hendelser.php`. Rapporter og det deltakere gjør på egen rad logges ikke.
- **Slettede ringer** (`slettede_ringer.php`, bare administrator, knapp på **Admin**, migrering 030 `rings.deleted_at`/`deleted_by`): «Slett ringen» på `ring_rediger.php` merker bare ringen som slettet; dager, deltakerlister og rapporter blir liggende. `find_ring()` og alle lister (forside/kalender via `occurrences_range()`, Mine ringer, import, statistikk, rapporter, diplomer, API v1) hopper over slettede ringer. Administrator kan **Gjenopprette** eller **Slette endelig** (vanlig `DELETE`, som tar alt med seg via `ON DELETE CASCADE`). Begge logges i hendelsesloggen. Nye spørringer mot `rings` må ha `deleted_at IS NULL`.
- **Sikkerhetskopi** (`sikkerhetskopi.php`, bare administrator, lenke fra **Admin**): første sidevisning etter midnatt (norsk tid) tar en gzip-komprimert SQL-dump av hele databasen, etter at svaret er sendt når PHP-FPM/LiteSpeed tillater det (ingen cron trengs). Lagres i `sikkerhetskopi/` (sperret med `.htaccess`, eller `backup_dir` i `config.php`) med tilfeldig del i filnavnet; de 7 nyeste beholdes. Seertabellene og innloggingssperren tas med uten innhold. Administrator laster ned eller tar en ekstra kopi med **Ta kopi nå**. `backup_off => true` slår det av. Koden ligger i `inc/backup.php`.
- **Lytt (RingSDR)**: øverst til høyre i ringinformasjonen på ringsiden er en Lytt-knapp som spiller ringen live fra RingSDR (`https://sdr.ringqso.no/<kHz>.mp3`). Vises for ringer mellom 1 og 30 MHz når `status-json.xsl` sier at strømmen er live (sjekkes høyst hvert 30. sekund, fra en time før start), og ellers med «Venter på strømmen …» når ringen startes eller er 5 minutter fra start. Bruker `ringsdr-spiller.js` (fetch + Media Source Extensions, rundt 1 s forsinkelse; uten MSE spilles adressen direkte). Viser status og sekunder bak, stopper når strømmen forsvinner, ringen avsluttes eller frekvensen endres, og bare én ring spilles om gangen, også på tvers av faner. Har ringen flere mottakere (`<kHz>-<kallesignal>.mp3`), åpner en liten ▾-knapp ved Lytt et valg mellom «Auto» (mikseren, beste mottaker) og én mottaker (minst forsinkelse), med SNR fra `status/ringsdr-status.json`; valget huskes. Koden ligger i `assets/lytt.js`.
- **Innlogging** med kallesignal som brukernavn. Innloggede kan lage ringer og lede ringer de har tilgang til.
- **Ringledere**: den som lager ringen kan legge inn en liste med godkjente kallesignaler. Når de logger inn, kan de lede ringen (starte, legge til deltakere, sette hvem som prater, avslutte).
- **Administrator**: brukere med `users.is_admin = 1` (LB7PJ, satt av migrering 010) ser alle ringer under **Mine ringer** og kan endre, slette, lede og velge ringledere for alle, uten å bli eier. Eieren står uendret. Har ringen deltakere, må sletting bekreftes med et eget kryss. Flere administratorer legges til med `UPDATE users SET is_admin = 1 WHERE callsign = '...'`.

## Oppsett

Krever PHP 8.1+ med PDO MySQL, og MySQL 5.7+ eller MariaDB 10.3+.

1. Last opp filene til webserveren.
2. Lag en tom database i webhotellets kontrollpanel.
3. Kopier `config.example.php` til `config.php` og fyll inn databaseoppsettet, avsenderadressen for e-post (`mail_from`) og adressen til siden (`base_url`). Sett gjerne `secret_key` til en lang tilfeldig tekst; den krypterer QRZ.com-passordene. E-post sendes med PHPs `mail()`, som de fleste webhotell støtter.
4. Åpne siden. Tabellene lages automatisk første gang.
5. Bruk https. `.htaccess` stenger tilgang til `inc/`, `migrations/` og `config.php` på Apache.

### Ny kallesignalliste fra Nkom

Oppslaget uten QRZ.com bruker `data/nkom.csv` (kallesignal;navn;qth), laget fra Nkoms Excel-liste over norske kallesignaler. Alle arkene leses, og kolonne A (kallesignal), C (fornavn) og H (poststed) brukes. Når det kommer en ny liste:

```
php tools/nkom_csv.php "Liste over norske kallesignaler 5.10.2026.xlsx"
```

Skriptet skriver `data/nkom.csv` og datoen fra filnavnet til `data/nkom_dato.txt`. Commit begge og push til `main`, så lastes de opp. Ingen databaseendring trengs. `data/.htaccess` hindrer at fila lastes ned direkte.

### Endringer i databasen

Databaseendringer ligger som nummererte filer i `migrations/`. Siden kjører selv de filene som ikke er kjørt ennå, første gang den åpnes etter en opplasting, og husker hvilke som er kjørt i tabellen `schema_version`. Man trenger aldri kjøre SQL for hånd. En database som ble laget for hånd med den gamle `schema.sql`, blir gjenkjent og oppgradert.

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
| `manual.php` | Brukermanual: hvordan siden fungerer, del for lyttere og del for ringledere |
| `kalender.php` | Månedskalender og ringer for valgt dag |
| `kalender.ics.php` | Kalenderabonnement (iCalendar) med alle ringer fra 14 dager tilbake til 120 dager fram |
| `ring.php`, `assets/ring.js` | Ringside med deltakere, rapporter og ringleder-verktøy |
| `api.php` | JSON for live-status, rapporter og ringleder-handlinger på ringsiden |
| `inc/ring_actions.php` | Ringleder- og deltakerhandlingene (start, legg til, prater, QRT osv.), brukt av `api.php` og `api/v1.php` |
| `api/v1.php`, `inc/api_keys.php` | API for eksterne tjenester og API-nøklene fra Min side |
| `logg.php`, `inc/adif.php` | ADIF-nedlasting |
| `rapporter.php` | Tidligere ringer med egne rapporter |
| `ring_rediger.php` | Lage, endre og slette ringer, med ukedager og ringledere |
| `mine.php` | Ringer man eier eller kan lede |
| `import.php` | Import av ADIF-logg til en ring man leder |
| `statistikk.php` | Statistikk for alle ringer og for hver ring |
| `inc/migrate.php`, `migrations/` | Automatisk oppdatering av databasen |
| `logginn.php`, `registrer.php`, `loggut.php`, `min_side.php` | Brukere |
| `glemt.php`, `nytt_passord.php` | Glemt passord med lenke på e-post |
| `qrz.php`, `inc/oppslag.php`, `inc/qrz.php` | Oppslag av navn og QTH (egne felt, QRZ.com, eller Nkom-lista for dem uten QRZ.com), brukt av ringsiden og API-et |
| `inc/nkom.php`, `data/nkom.csv`, `tools/nkom_csv.php` | Kallesignallista fra Nkom og skriptet som lager den fra Excel-fila |
| `inc/bootstrap.php`, `inc/layout.php` | Felles kode og sidemal |
| `assets/style.css` | Stil, hentet fra Radiovær |
