<?php
// Gjør Nkoms Excel-liste over norske kallesignaler om til data/nkom.csv, som RingQSO.no slår opp i.
//
// Bruk (på egen maskin, ikke på serveren):
//   php tools/nkom_csv.php "Liste over norske kallesignaler 5.10.2026.xlsx"
//
// Alle arkene i filen leses. Fra hver rad brukes kolonne A (kallesignal), C (fornavn), G (postnummer) og H (poststed).
// Postnummeret brukes til å regne ut avstanden til deltakerne på ringsiden (bare norske, fire sifre).
// Mangler fornavn og kolonne B heter «Organisasjon» (klubbkallesignaler), brukes organisasjonsnavnet.
// Står det en dato i filnavnet, lagres den i data/nkom_dato.txt.
// Poststedet skrives om fra STORE BOKSTAVER til vanlig skrift (NY-ÅLESUND → Ny-Ålesund).
// Krever PHP med zip- og xml-støtte.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if ($argc < 2) {
    fwrite(STDERR, "Bruk: php tools/nkom_csv.php <nkom-liste.xlsx> [utfil.csv]\n");
    exit(1);
}
$in = $argv[1];
$out = $argv[2] ?? __DIR__ . '/../data/nkom.csv';

$zip = new ZipArchive();
if ($zip->open($in) !== true) {
    fwrite(STDERR, "Fant ikke eller kunne ikke åpne $in som Excel-fil.\n");
    exit(1);
}

// Delte tekster: Excel lagrer de fleste tekstceller som et nummer inn i denne lista.
$shared = [];
if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
    $sst = simplexml_load_string($xml);
    foreach ($sst->si as $si) {
        if (isset($si->t)) {
            $shared[] = (string)$si->t;
        } else {
            $s = '';
            foreach ($si->r as $r) $s .= (string)$r->t;
            $shared[] = $s;
        }
    }
}

// Arkene i rekkefølgen de har i arbeidsboka.
$rels = [];
$relXml = simplexml_load_string($zip->getFromName('xl/_rels/workbook.xml.rels'));
foreach ($relXml->Relationship as $r) {
    $rels[(string)$r['Id']] = ltrim(preg_replace('#^/?xl/#', '', (string)$r['Target']), '/');
}
$wb = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
$sheets = [];
foreach ($wb->sheets->sheet as $s) {
    $id = (string)$s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
    if (isset($rels[$id])) $sheets[(string)$s['name']] = 'xl/' . $rels[$id];
}

function cell_value(SimpleXMLElement $c, array $shared): string
{
    $t = (string)$c['t'];
    if ($t === 's') return $shared[(int)$c->v] ?? '';
    if ($t === 'inlineStr') return (string)($c->is->t ?? '');
    return (string)($c->v ?? '');
}

function nice_place(string $s): string
{
    $s = mb_convert_case(mb_strtolower(trim(preg_replace('/\s+/', ' ', $s))), MB_CASE_TITLE);
    // Små ord midt i stedsnavn: «Mo I Rana» → «Mo i Rana».
    return preg_replace_callback('/(?<=\s)(I|På|Og|Ved)(?=\s)/u', fn($m) => mb_strtolower($m[1]), $s);
}

$rows = [];
foreach ($sheets as $name => $path) {
    $xml = $zip->getFromName($path);
    if ($xml === false) continue;
    $ws = simplexml_load_string($xml);
    $header = null;
    $count = 0;
    foreach ($ws->sheetData->row as $row) {
        $cols = [];
        foreach ($row->c as $c) {
            $cols[preg_replace('/\d+/', '', (string)$c['r'])] = trim(cell_value($c, $shared));
        }
        if ($header === null) {
            $header = $cols;
            continue;
        }
        $cs = strtoupper(preg_replace('/\s+/', '', $cols['A'] ?? ''));
        if (!preg_match('#^[A-Z0-9]+(/[A-Z0-9]+)*$#', $cs) || !preg_match('/[0-9]/', $cs) || !preg_match('/[A-Z]/', $cs)) continue;
        $navn = preg_replace('/\s+/', ' ', $cols['C'] ?? '');
        if ($navn === '' && strcasecmp($header['B'] ?? '', 'Organisasjon') === 0) {
            $navn = preg_replace('/\s+/', ' ', $cols['B'] ?? '');
        }
        $qth = nice_place($cols['H'] ?? '');
        // Excel kan ha lagret postnummeret som tall, så 0150 er blitt 150. Bare norske postnumre tas med.
        $postnr = preg_replace('/\s+/', '', $cols['G'] ?? '');
        $land = $cols['I'] ?? '';
        if (preg_match('/^\d{3,4}$/', $postnr) && ($land === '' || strcasecmp($land, 'Norge') === 0)) {
            $postnr = str_pad($postnr, 4, '0', STR_PAD_LEFT);
        } else {
            $postnr = '';
        }
        if ($navn === '' && $qth === '' && $postnr === '') continue;
        $rows[$cs] ??= [$cs, $navn, $qth, $postnr];
        $count++;
    }
    fwrite(STDERR, "Arket «{$name}»: $count kallesignaler.\n");
}
$zip->close();

if (count($rows) < 100) {
    fwrite(STDERR, "Fant bare " . count($rows) . " kallesignaler. Er det riktig fil? Ingenting er skrevet.\n");
    exit(1);
}
ksort($rows, SORT_STRING);
$fh = fopen($out . '.tmp', 'wb');
fputcsv($fh, ['kallesignal', 'navn', 'qth', 'postnr'], ';', '"', '');
foreach ($rows as $r) fputcsv($fh, $r, ';', '"', '');
fclose($fh);
rename($out . '.tmp', $out);

// Datoen lista gjelder fra, hentes fra filnavnet («… 5.10.2026.xlsx») og vises i hjelpeteksten på ringsiden.
if (preg_match('/(\d{1,2})\.(\d{1,2})\.(\d{4})/', basename($in), $m)) {
    file_put_contents(dirname($out) . '/nkom_dato.txt', sprintf("%d.%d.%d\n", $m[1], $m[2], $m[3]));
}
fwrite(STDERR, 'Skrev ' . count($rows) . " kallesignaler til $out\n");
