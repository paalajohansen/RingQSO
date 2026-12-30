<?php
// Brukermanual: hvordan siden fungerer, én del for lyttere, én for ringledere og én om API-et for eksterne tjenester.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/api_keys.php';

// Adressen til API-et for eksterne tjenester, til eksemplene i del 3.
$apiBase = site_url('api/v1.php');

page_head('Brukermanual', 'manual');
?>
  <section class="place">
    <h2>Brukermanual</h2>
    <span class="meta">Slik bruker du RingQSO.no, som lytter og som ringleder</span>
  </section>

  <nav class="panel manual-toc" aria-label="Innhold">
    <div class="panel-head"><h2>Innhold</h2></div>
    <div class="toc-cols pad">
      <div>
        <a class="lbl" href="#slik">Slik fungerer det</a>
        <ul>
          <li><a href="#ringer">Ringer, dager og status</a></li>
          <li><a href="#hvem">Hvem kan gjøre hva</a></li>
        </ul>
      </div>
      <div>
        <a class="lbl" href="#lytter">Del 1: For lyttere og deltakere</a>
        <ul>
          <li><a href="#finn">Finn en ring</a></li>
          <li><a href="#ringsiden">Ringsiden</a></li>
          <li><a href="#bruker">Lag bruker og logg inn</a></li>
          <li><a href="#min-side">Min side</a></li>
          <li><a href="#rapporter">Rapporter og notater</a></li>
          <li><a href="#adif">Last ned loggen (ADIF)</a></li>
          <li><a href="#tidligere">Tidligere ringer</a></li>
          <li><a href="#statistikk">Statistikk</a></li>
          <li><a href="#diplomer">Diplomer</a></li>
          <li><a href="#kopa-statistikk">KOPA-poeng og diplomer</a></li>
        </ul>
      </div>
      <div>
        <a class="lbl" href="#ringleder">Del 2: For ringledere</a>
        <ul>
          <li><a href="#ny-ring">Lag en ring</a></li>
          <li><a href="#endre">Endre, stoppe og slette</a></li>
          <li><a href="#ledere">Godkjente ringledere</a></li>
          <li><a href="#lede">Slik leder du ringen</a></li>
          <li><a href="#kopa">KOPA</a></li>
          <li><a href="#qrz">Navn og QTH fra Nkom og QRZ.com</a></li>
          <li><a href="#import">Importer logg</a></li>
          <li><a href="#admin">Administrator</a></li>
        </ul>
      </div>
      <div>
        <a class="lbl" href="#api">Del 3: API for eksterne tjenester</a>
        <ul>
          <li><a href="#api-nokkel">API-nøkkel og rettigheter</a></li>
          <li><a href="#api-lese">Lese ringer og deltakere</a></li>
          <li><a href="#api-styre">Styre en ring</a></li>
          <li><a href="#api-eksempel">Eksempler</a></li>
        </ul>
      </div>
    </div>
  </nav>

  <article class="manual">

  <section class="panel" id="slik">
    <div class="panel-head"><h2>Slik fungerer det</h2></div>
    <div class="pad prose">
      <p>RingQSO.no er et sted å samle radioamatør-ringer. En <b>ring</b> er en avtalt samling på en fast frekvens og et fast klokkeslett, der en <b>ringleder</b> holder orden på hvem som er med og gir ordet videre etter tur.</p>
      <p>Mens ringen pågår, skriver ringlederen inn kallesignalene som sjekker inn, og markerer hvem som prater. Alle som har ringsiden åpen, ser listen og hvem som har ordet, uten å laste siden på nytt. Er du innlogget, kan du samtidig skrive rapportene du sender og mottar, og når ringen er ferdig, laster du ned dine egne QSO-er som en ADIF-fil til loggeprogrammet ditt.</p>
      <p>Deltakerlistene blir også til statistikk for hver ring: hvor mange som sjekker inn, hvem som er med oftest, og hvordan det har gått år for år.</p>

      <h3 id="ringer">Ringer, dager og status</h3>
      <p>En ring holdes enten på faste ukedager <b>hver uke</b> (eller hver 2., 3. eller 4. uke), eller <b>bare én dag</b>. Hver dag ringen holdes, er en egen gjennomføring med sin egen deltakerliste. En gjennomføring har alltid én av tre statuser:</p>
      <dl class="terms">
        <dt><span class="badge">Planlagt</span></dt><dd>Ringen er satt opp, men har ikke startet ennå.</dd>
        <dt><span class="badge status-aktiv">Pågår</span></dt><dd>Ringlederen har startet ringen. Listen og «Prater nå» oppdateres automatisk hvert 5. sekund.</dd>
        <dt><span class="badge">Avsluttet</span></dt><dd>Ringen er ferdig. Deltakerlisten står med kallesignal, navn og QTH, og loggen kan lastes ned.</dd>
      </dl>
      <p>Alle tider på siden vises i norsk tid. Øverst til høyre ser du lokal tid og UTC, datoen under, og hvor mange som har RingQSO.no åpen akkurat nå. Tidene i ADIF-loggen er alltid i UTC. Klokkene går etter serverens tid, ikke etter klokka på din egen maskin, så de stemmer selv om maskinen din går litt feil. Under klokkene viser «Din klokke» hvor mange millisekunder maskinen din går foran (+) eller etter (−) serveren, med målingens usikkerhet i parentes.</p>

      <h3 id="hvem">Hvem kan gjøre hva</h3>
      <div class="scroll">
        <table class="plist series roles">
          <thead><tr><th></th><th>Gjest</th><th>Innlogget</th><th>Ringleder</th></tr></thead>
          <tbody>
            <tr><th>Se forside, kalender, ringer og statistikk</th><td>Ja</td><td>Ja</td><td>Ja</td></tr>
            <tr><th>Skrive egne notater på ringsiden</th><td>Ja</td><td>Ja</td><td>Ja</td></tr>
            <tr><th>Skrive rapporter (sendt og mottatt)</th><td>Nei</td><td>Ja</td><td>Ja</td></tr>
            <tr><th>Laste ned egen logg som ADIF</th><td>Nei</td><td>Ja</td><td>Ja</td></tr>
            <tr><th>Se egne rapporter fra tidligere ringer</th><td>Nei</td><td>Ja</td><td>Ja</td></tr>
            <tr><th>Be om ordet med ropert på egen rad</th><td>Nei</td><td>Ja</td><td>Ja</td></tr>
            <tr><th>Lage egne ringer</th><td>Nei</td><td>Ja</td><td>Ja</td></tr>
            <tr><th>Lede en ring og føre deltakerlisten</th><td>Nei</td><td>Nei</td><td>Ja</td></tr>
            <tr><th>Importere logg til en ring</th><td>Nei</td><td>Nei</td><td>Ja</td></tr>
          </tbody>
        </table>
      </div>
      <p>Den som lager en ring, er eier og alltid ringleder for den. Eieren kan godkjenne andre kallesignaler som ringledere.</p>
    </div>
  </section>

  <section class="part" id="lytter">
    <span class="lbl">Del 1</span>
    <h2>For lyttere og deltakere</h2>
    <p class="meta">Du som lytter, sjekker inn i ringer eller vil ha QSO-ene i loggen din</p>
  </section>

  <section class="panel" id="finn">
    <div class="panel-head"><h2>Finn en ring</h2></div>
    <div class="pad prose">
      <p><b>I dag</b> (forsiden) viser ringene som holdes i dag, og under dem ringene de neste sju dagene. Et oransje kort betyr at ringen pågår nå.</p>
      <p><b>Kalender</b> viser en måned om gangen. Dager med ringer er farget, og det lille tallet i hjørnet sier hvor mange ringer som holdes den dagen. Dagen i dag har oransje ramme. Trykk på en dag for å se ringene, og bla med pilene til andre måneder.</p>
      <p><b>Abonner i kalender</b> under månedskalenderen legger alle kommende ringer inn i din egen kalender (telefon, Google, Outlook o.l.). Hver oppføring har navnet på ringen, frekvens, modus og lenke til ringen her. Kalenderen din henter endringer av seg selv, så nye, flyttede og pausede ringer oppdateres uten at du gjør noe. <b>Google Kalender</b> og <b>Outlook.com</b> åpner nettkalenderen direkte, ellers kan du kopiere adressen og legge den til som kalender fra Internett. Det kan ta noen timer før endringer vises, avhengig av kalenderprogrammet.</p>
      <p>Trykk på et ringkort for å åpne ringsiden. Du trenger ikke være innlogget for noe av dette.</p>
    </div>
  </section>

  <section class="panel" id="ringsiden">
    <div class="panel-head"><h2>Ringsiden</h2></div>
    <div class="pad prose">
      <p>Øverst står frekvens, modus, dag og klokkeslett, hvilke dager ringen holdes fast, hvem som er ringledere, og en lenke til statistikken for ringen. Ringlederens notat om ringen står under.</p>
      <p>Har ringlederen flyttet ringen til en annen frekvens denne dagen, for eksempel fordi den faste frekvensen var opptatt, står den nye frekvensen øverst, med <b>Flyttet fra</b> og den faste frekvensen under. Den nye frekvensen står også i kalenderen og i loggen du laster ned.</p>
      <p>Har ringlederen en beskjed til alle, for eksempel at ringen flyttes til en annen frekvens, står den i et oransje felt under <b>Beskjed fra ringleder</b>, rett under ringinformasjonen. Beskjeden oppdateres av seg selv og forsvinner når ringen avsluttes.</p>
      <p>Merket ved navnet viser status (Planlagt, Pågår eller Avsluttet) og hvor mange som har akkurat denne ringsiden åpen. Telleren lagrer ingenting om hvem du er.</p>
      <p>Når ringen pågår, vises kallesignalet, navnet og QTH-en til den som har ordet i et eget felt under <b>Prater nå</b>, og raden er markert i deltakerlisten. Siden oppdaterer seg selv, så du kan la den stå åpen ved riggen.</p>
      <p>Deltakere som har gått QRT, er streket over og merket QRT.</p>
      <p>Er du logget inn og står på listen selv, har raden din knappene <b>QRT</b> og <b>Navn/QTH</b>. Med QRT melder du deg av, så Neste hopper over deg, og knappen blir til <b>QRV</b>, som tar deg med igjen. Med Navn/QTH retter du navnet og QTH-en dine. Du kan bare bruke dem på din egen rad, og Navn/QTH finnes også etter at ringen er avsluttet.</p>
      <p>Vil du komme med en kommentar mens ringen pågår, trykker du <b>ropert</b>-ikonet (megafonen) ved kallesignalet ditt. Det blir oransje, og ringlederen ser det blinke på raden din. Andre deltakere ser det ikke. Trykk igjen hvis du vil angre. Ropert slås av når ringlederen trykker på den, når du får ordet, eller hvis du går QRT.</p>
      <p>Trykk på et kallesignal i deltakerlisten for å åpne QRZ.com-siden til stasjonen i en ny fane. Prefiks og suffiks som /P og /M tas bort i lenken. Det samme gjelder kallesignalene på statistikksiden.</p>
      <p>Er du innlogget, står avstanden i km og retningen (azimut, i grader fra nord) fra deg til hver deltaker til høyre for kallesignalet, for eksempel «100 km · 93° az». Retningen er den du skal peke antennen. Den regnes ut fra gridlokatoren som deltakerne har lagt inn på Min side, og ellers fra postnummeret i kallesignallista til Nkom (midt i postnummerområdet). Mangler posisjonen til deg eller deltakeren, står det ingen avstand. Uten gridlokator er avstanden omtrentlig.</p>
      <p>Er du innlogget, har du en knapp <b>Utvid</b> til høyre for overskriften «Deltakere». Den gjør listen bredere og viser egne kolonner for avstand, azimut, utstrålingsvinkel med ett og to hopp og MUF til hver deltaker. Utstrålingsvinkelen er vinkelen over horisonten som signalet bør gå ut med for å nå stasjonen på frekvensen til ringen, og bokstavene etter vinkelen sier hvilket lag i ionosfæren det reflekteres i (E eller F2). Den regnes ut av <a href="https://johansenutvikling.no/radiovaer/" target="_blank" rel="noopener">Radiovær</a> ut fra hvordan ionosfæren er akkurat nå. For en planlagt ring som starter innen tre døgn, regnes den for starttiden, så tallene kan avvike fra kalkulatoren på Radiovær, som regner for nå. Når ringen har startet, regnes de for nå, og tallene til en stasjon hentes på nytt hver gang den blir prater. Teksten under listen og musepekeren over MUF sier hvilket tidspunkt som er brukt. Står det en strek, går det ikke med det antallet hopp, for eksempel fordi frekvensen går rett gjennom ionosfæren. Hold musen over en verdi for å se hvorfor. MUF er den høyeste frekvensen som når fram, og den står i rødt når den er lavere enn frekvensen til ringen. <b>Smal</b> tar listen tilbake. Valget huskes i nettleseren. På en smal skjerm, som en mobil, blir listen bredere enn skjermen, og da kan du dra den sidelengs.</p>
      <p>For en <b>avsluttet ring</b> er tallene et øyeblikksbilde fra da ringen ble avsluttet, lagret på siden, ikke live. Posisjonene og stasjonene (effekt og antenne) til deltakerne låses når ringleder trykker «Avslutt ringen» (eller ringen avsluttes automatisk), og utstrålingsvinkel, MUF og QSO-sjanse hentes fra Radiovær for akkurat det tidspunktet. Endrer noen gridlokatoren eller stasjonen sin senere, endres ikke tallene i ringer som er ferdige. QSO-sjansen (circuit reliability) regner Radiovær bare fra nå og framover, så den hentes og lagres i det ringen avsluttes, for alle deltakerne som er brukere her (det kan ta noen sekunder). Mangler den likevel, prøves det på nytt med prognosen for nå når ringen åpnes innen halvannen time. Senere enn det (for eksempel når ringen avsluttes automatisk) blir QSO-kolonnen tom for den ringen. Vinkler og MUF kan Radiovær regne for de siste tre døgnene, så det som ikke er hentet innen da, blir stående tomt. Ringer som ble avsluttet før dette kom på plass, får posisjonene låst første gang de åpnes. Åpnes ringen igjen, tas et nytt øyeblikksbilde når den avsluttes på nytt.</p>
      <p>Den siste kolonnen, <b>QSO</b>, er sjansen i prosent for å få gjennomført en QSO med deltakeren, også regnet ut av Radiovær. Den tar hensyn til modusen til ringen, din stasjon og motstasjonens stasjon, og er uthevet i petrol fra 70 % og står i rødt under 30 %. Hold musen over prosenten for å se signal/støy mot det modusen krever, prognosen og hvilke stasjoner det er regnet med.</p>
      <p>Stasjonen din velger du i boksen <b>Din stasjon</b>, rett over Ringleder-boksen. Den vises bare når du er innlogget, og bare på ringer opp til og med 4 meter. Der velger du effekt i watt og antenne, enten en av standardantennene (blant annet windom og fullbølge loop) eller <b>Tilpasset</b>, der du skriver forsterkningen i dBi selv. Valgene lagres automatisk for båndet til ringen og fylles ut på alle ringer på samme bånd. Velger du for eksempel EFHW og 1000 W på 80 m, brukes det på alle 80-metersringer til du endrer det. Under <b>Støygulv</b> velger du bakgrunnsstøyen du ser på S-meteret, fra S1 til S9. Les den av med antennen tilkoblet, uten forforsterker eller demper, på en ledig frekvens på båndet (på CW-ringer i CW-filteret). Støygulvet lagres også per bånd og gjør at QSO-sjansen regnes med støyen der du faktisk bor. Står det «Ikke oppgitt», regner Radiovær med vanlig støy i boligstrøk. Har en deltaker lagret sin egen stasjon på samme bånd, regnes den med som motstasjon, også støygulvet. Ellers regnes motstasjonen som 100 W og dipol. I boksen står også gridlokatoren din fra Min side. Har du ikke lagt inn noen der, kan du skrive den inn her. Da lagres den på Min side, og senere endrer du den der. Gridlokatoren endrer ikke QTH i deltakerlisten. Den brukes bare til å beregne bølgeutbredelsen mellom deltakerne.</p>
      <p>Når ringen er avsluttet, blir listen stående med kallesignal, navn og QTH til dem som var med.</p>
    </div>
  </section>

  <section class="panel" id="bruker">
    <div class="panel-head"><h2>Lag bruker og logg inn</h2></div>
    <div class="pad prose">
      <p>For å skrive rapporter og laste ned loggen må du ha en bruker. Trykk <b>Logg inn</b> og deretter <b>Ny bruker? Registrer deg</b>.</p>
      <ul>
        <li><b>Kallesignal</b> er brukernavnet ditt.</li>
        <li><b>Navn</b> er valgfritt.</li>
        <li><b>E-post</b> må fylles inn. Den brukes bare hvis du glemmer passordet, og vises ikke for andre.</li>
        <li><b>Passordet</b> må ha minst 8 tegn.</li>
      </ul>
      <p>Skriver du feil passord, må du vente litt før du kan prøve igjen: først 5 sekunder, så 10, og ventetiden dobles for hvert nytt forsøk, opp til 5 minutter.</p>
      <p><b>Glemt passord?</b> Trykk lenken under innloggingen og skriv kallesignalet ditt. Du får en e-post med en lenke der du velger nytt passord. Lenken virker i én time og bare én gang.</p>
    </div>
  </section>

  <section class="panel" id="min-side">
    <div class="panel-head"><h2>Min side</h2></div>
    <div class="pad prose">
      <p>Når du er innlogget, står kallesignalet ditt i menyen. Trykk på det for å komme til Min side. Der kan du:</p>
      <ul>
        <li>endre navn og e-postadresse under <b>Om deg</b>,</li>
        <li>fylle ut navn og QTH under <b>Navn og QTH i ringene</b>. Da får ringlederne dette i stedet for det som står hos QRZ.com eller Nkom når de skriver kallesignalet ditt, også med /P, /M o.l. Nyttig når du er portabel eller på reise. Tøm feltene når du er hjemme igjen, så brukes vanlig oppslag,</li>
        <li>skrive inn <b>gridlokatoren</b> din (for eksempel JO59jw) i samme boks. Den brukes til å beregne bølgeutbredelsen mellom deg og de andre deltakerne på ringsiden (avstand, retning, utstrålingsvinkel og QSO-sjanse), men endrer ikke QTH-en din i deltakerlisten. Uten gridlokator brukes postnummeret ditt i Nkom-lista,</li>
        <li>bytte passord under <b>Bytt passord</b> (du må skrive det nåværende passordet først),</li>
        <li>koble til din egen QRZ.com-innlogging. Det har bare nytte for ringledere, se <a href="#qrz">Navn og QTH fra Nkom og QRZ.com</a>,</li>
        <li>lage <b>API-nøkler</b>, så andre programmer kan lese og styre ringene for deg, se <a href="#api">API for eksterne tjenester</a>,</li>
        <li>slette brukeren din med den røde knappen under <b>Slett bruker</b>. Du må bekrefte to ganger. Bare selve brukeren slettes (navn, e-post, passord og QRZ.com-innlogging). Ringer, deltakerlister, rapporter og logger blir liggende. Ringer du har laget, kan fortsatt ledes med kallesignalet ditt og av de godkjente ringlederne hvis du registrerer deg på nytt.</li>
      </ul>
      <p>Logg ut med <b>Logg ut</b> i menyen.</p>
    </div>
  </section>

  <section class="panel" id="rapporter">
    <div class="panel-head"><h2>Rapporter og notater</h2></div>
    <div class="pad prose">
      <p>Mens ringen er planlagt eller pågår, har deltakerlisten egne felt på hver rad:</p>
      <dl class="terms">
        <dt>Sendt</dt><dd>Rapporten du ga stasjonen, for eksempel 59.</dd>
        <dt>Mottatt</dt><dd>Rapporten du fikk fra stasjonen.</dd>
        <dt>Notat</dt><dd>Fritt felt for det du vil huske mens ringen pågår.</dd>
      </dl>
      <p>På ringer med modus SSB, AM eller FM blir for eksempel <b>5915</b> skrevet om til <b>59+15</b> og <b>595</b> til <b>59+5</b> når du går ut av feltet eller trykker Enter. Det gjelder 59 fulgt av 5 til 99. På CW, DMR og andre moduser står rapporten som du skrev den, for eksempel 599. Skriver du bare <b>+10</b>, <b>+15</b> og lignende, blir det <b>59+10</b> og <b>59+15</b> på alle moduser. Det samme gjelder bare ett siffer, med eller uten pluss bak: <b>8</b> blir <b>58</b> og <b>9+10</b> blir <b>59+10</b>.</p>
      <p><b>Rapportene</b> krever innlogging. De lagres når du går ut av feltet, og raden blinker kort når det er gjort. Bare du ser rapportene dine, og de blir med i ADIF-loggen din.</p>
      <p>På ringer fra 160 til 6 m sendes rapportene også til <a href="https://johansenutvikling.no/radiovaer/" target="_blank" rel="noopener">Radiovær</a> når du går ut av feltet. <b>Sendt</b> er det du hørte av motstasjonen: da er du mottaker, og ditt støygulv og din antenne er med, sammen med effekten og antennen til motstasjonen. <b>Mottatt</b> er det motstasjonen hørte av deg: da er motstasjonen mottaker, og din effekt og antenne er med som sender. Radiovær bruker rapportene som en måling av forholdene akkurat nå, sammen med posisjonene (gridlokator, ellers postnummeret), båndet, modusen og stasjonene som er lagret i <b>Din stasjon</b>. Radiovær viser ikke kallesignaler eller lokatorer. En rapport sendes bare når begge posisjonene er kjent.</p>
      <p><b>Notatene</b> kan alle bruke, også uten innlogging. De lagres aldri: de finnes bare i nettleserfanen og forsvinner når du lukker eller forlater siden.</p>
      <p><b>Ny rapport underveis.</b> Både Sendt- og Mottatt-rapporten kan endres så mange ganger du vil mens ringen pågår, for eksempel når forholdene endrer seg mellom hver runde. Skriv den nye rapporten over den gamle. Da kommer en liten pil til høyre for feltet: <b>▲</b> betyr at den nye rapporten er bedre enn forrige, <b>▼</b> at den er dårligere. Lesbarheten (R) teller først, så styrken (S), så +dB og til slutt tonen (T) på CW, så 59+10 er bedre enn 59, og 59 er bedre enn 57. Hver ny rapport sendes til Radiovær som før.</p>
      <p><b>Den beste rapporten lagres.</b> Når ringen avsluttes, enten med <b>Avslutt ringen</b> eller automatisk etter tre timer, blir den beste Sendt-rapporten du ga og den beste Mottatt-rapporten du fikk gjennom ringen, stående. Det er dem du ser etterpå, og dem som kommer med i ADIF-loggen. Har du tømt et felt, blir det stående tomt.</p>
      <p><b>Alle rapportene.</b> Høyreklikk på Sendt- eller Mottatt-feltet (langt trykk på mobil og nettbrett), eller trykk på pilen, for å se alle rapportene du har gitt til eller fått fra stasjonen i ringen, med klokkeslett og den nyeste øverst. Den beste er merket <b>Beste</b>. Trykk <b>✕</b> for å slette en rapport du skrev feil. Sletter du den siste, blir rapporten før den gjeldende igjen. Listen finnes bare mens ringen pågår.</p>
      <p>Står du selv på listen (også med /P, /M og lignende), får du ingen rapportfelt på din egen rad, men notatfeltet er der som på de andre radene.</p>
      <p>Når ringen er avsluttet, kan du ikke endre rapportene lenger, men du ser dem fortsatt i kolonnene Sendt og Mottatt på ringsiden så lenge du er innlogget.</p>
    </div>
  </section>

  <section class="panel" id="adif">
    <div class="panel-head"><h2>Last ned loggen (ADIF)</h2></div>
    <div class="pad prose">
      <p>Når ringlederen har avsluttet ringen, dukker <b>Last ned loggen</b> opp nederst på ringsiden. Du må være innlogget. Trykk <b>Last ned ADIF</b> for å få en .adi-fil du kan importere i loggeprogrammet ditt.</p>
      <ul>
        <li>Loggen inneholder alle stasjonene på listen, unntatt deg selv. Rapportene du skrev, kommer med som sendt og mottatt rapport (RST_SENT og RST_RCVD). Stasjoner du ikke skrev rapport for, kommer med med blanke rapportfelt.</li>
        <li>Hver QSO får ringens frekvens, bånd og modus, stasjonens navn og QTH hvis ringlederen skrev det inn, og kallesignalet ditt som egen stasjon.</li>
        <li>Tidspunktet er når stasjonen fikk ordet første gang (eller ble lagt til, hvis den aldri fikk ordet), i UTC.</li>
      </ul>
      <p>Til høyre for ADIF-knappen ligger <b>Last ned deltakerliste</b>. Den gir en tekstfil (.txt) med ringens navn, dato, tid, frekvens og modus øverst, og under den alle på listen i samme rekkefølge som på ringsiden, også deg selv, merket «(deg)». Hver linje har kallesignalet, tidspunktet i norsk tid, rapporten du sendte og rapporten du mottok, og navn og QTH.</p>
    </div>
  </section>

  <section class="panel" id="tidligere">
    <div class="panel-head"><h2>Tidligere ringer</h2></div>
    <div class="pad prose">
      <p>Når du er innlogget, finner du <b>Rapporter</b> i menyen. Den åpner <b>Tidligere aktiviteter</b>, med alle avsluttede ringer og andre aktiviteter der du skrev rapporter eller selv sto på listen, med de nyeste først. Du kan velge år, og <b>Vis alle</b> tar med alle avsluttede ringer på siden.</p>
      <p>Trykk <b>Se rapport</b> for å åpne ringen med deltakerne og rapportene du skrev, eller <b>ADIF</b> for å laste ned loggen igjen. Rapportene er fortsatt bare synlige for deg.</p>
    </div>
  </section>

  <section class="panel" id="statistikk">
    <div class="panel-head"><h2>Statistikk</h2></div>
    <div class="pad prose">
      <p><b>Statistikk</b> i menyen viser først totaltall for alle ringene samlet: QSO-er (innsjekkinger), ringer holdt med snitt per ring, ulike ringer, ulike kallesignaler, rekorden for flest deltakere og travleste ukedag. Under står de fem mest aktive kallesignalene totalt og i år, de som har vært med i flest ulike ringer, flest innsjekkinger denne og forrige måned, rekorden for flest innsjekkinger på én måned, flest ringer på rad (holdte ringer i samme ring uten å stå over) og de fem største ringene. Står flere likt, deler de plassen. Så følger alle ringene med antall ringer og innsjekkinger i år og totalt. Trykk på en ring for å se mer: innsjekkinger og antall ringer i år og i fjor, ulike kallesignaler, flest, færrest og gjennomsnittlig antall deltakere, de tre som har vært med flest ganger i året og totalt, flest ganger denne måneden, flest ganger på én måned og flest ringer på rad, innsjekkinger per måned og en tabell år for år. Trykk på et år for å se det året.</p>
      <p>Statistikken er åpen for alle og bygger bare på deltakerlistene, aldri på rapportene. LA1ABC/P og LA1ABC regnes som samme kallesignal.</p>
      <p><b>RingSDR</b> i menyen viser ringene som strømmes fra RingSDR akkurat nå, én boks per ring med antall lyttere, hvilken mottaker «Auto» bruker og omtrent hvor langt bak lyden ligger. Under står mottakerne, sortert etter SNR, med forsinkelse og lyttere. «I bruk» er mottakeren Auto bruker, «Henger etter» betyr at mottakeren ligger for langt bak til å brukes. Siden oppdateres av seg selv hvert 5. sekund, og playknappen i hver boks spiller ringen.</p>
    </div>
  </section>

  <section class="panel" id="diplomer">
    <div class="panel-head"><h2>Diplomer</h2></div>
    <div class="pad prose">
      <p>Knappen <b>Diplomer</b> øverst på statistikksiden (og på statistikken for hver ring) er åpen for alle. Skriv et kallesignal og trykk <b>Vis diplomer</b>, så får du en oversikt over diplomene det har fått, med dato for når hvert ble oppnådd. <b>Last ned PDF</b> gir diplomet som en PDF i A4 liggende, klar til å skrive ut, og <b>Vis</b> åpner det i nettleseren.</p>
      <p>Det finnes fire slags diplomer:</p>
      <ul>
        <li><b>Per ring</b>: første innsjekking og 10, 25, 50, 100, 250, 500 og 1000 innsjekkinger i samme ring.</li>
        <li><b>Totalt</b>: 10, 25, 50, 100, 250, 500, 1000 og 2500 innsjekkinger i alle ringene til sammen.</li>
        <li><b>Ulike ringer</b>: innsjekking i 3, 5, 10 og 20 forskjellige ringer.</li>
        <li><b>Mest aktive i året</b>: 1., 2. eller 3. plass for flest innsjekkinger i en ring et år, når året er omme. Står flere likt, deler de plassen.</li>
      </ul>
      <p>Oversikten viser også hvor mange innsjekkinger som gjenstår til neste diplom. Diplomene bygger bare på deltakerlistene, som statistikken, og regnes ut på nytt hver gang, så de stemmer selv om en ringleder retter listen i ettertid. LA1ABC/P og LA1ABC regnes som samme kallesignal. Navn og QTH på diplomet hentes fra deltakerlisten.</p>
    </div>
  </section>

  <section class="panel" id="kopa-statistikk">
    <div class="panel-head"><h2>KOPA-poeng og diplomer</h2></div>
    <div class="pad prose">
      <p>Knappen <b>KOPA</b> ved siden av Diplomer på statistikksiden viser poengene fra KOPA-aktivitetene: topplister for radioamatører og rekrutter, og alle tidligere KOPA-aktiviteter. Skriv navnet ditt som rekrutt, eller kallesignalet ditt, for å se poengene dine og laste ned diplomer som PDF. LA1ABC, LA1ABC/P og LA1ABC/M får felles poengsum. Diplomene gis for 100, 1 000, 10 000, 50 000, 100 000, 500 000 og 1 000 000 poeng, og rekrutter får i tillegg diplom for første QSO og for 5, 10, 25, 50 og 100 QSO-er.</p>
    </div>
  </section>

  <section class="part" id="ringleder">
    <span class="lbl">Del 2</span>
    <h2>For ringledere</h2>
    <p class="meta">Du som lager ringer, leder dem og fører deltakerlisten</p>
  </section>

  <section class="panel" id="ny-ring">
    <div class="panel-head"><h2>Lag en ring</h2></div>
    <div class="pad prose">
      <p>Logg inn og gå til <b>Mine ringer</b> → <b>Ny aktivitet</b>. Du kan også velge en dag i kalenderen og trykke <b>Ny aktivitet denne dagen</b>, så er dagen fylt inn for deg. Skal aktiviteten være en KOPA, se <a href="#kopa">KOPA</a>.</p>
      <dl class="terms">
        <dt>Navn</dt><dd>For eksempel «Søndagsringen på 80 m».</dd>
        <dt>Frekvens</dt><dd>I MHz, for eksempel 3,650 eller 145,500. Komma og punktum virker begge, og punktum rettes til komma. Skriver du frekvensen i kHz (3725) eller Hz (3725000), rettes den til MHz (3,725) når det passer med et amatørbånd. Det samme gjelder <a href="#frekvens">Frekvens denne dagen</a>. Ligger frekvensen så nær en båndgrense at signalet kan gå utenfor båndet (for SSB regnes inntil 6 kHz til hver side, FM 8 kHz, CW 0,5 kHz), eller utenfor amatørbåndene, får du en advarsel under feltet. Ringen kan likevel lagres.</dd>
        <dt>Modus</dt><dd>SSB, FM, AM, CW, DMR, D-STAR, C4FM, FT8 eller RTTY.</dd>
        <dt>Holdes</dt><dd><b>Faste dager</b>: kryss av ukedagene, velg under <b>Gjentas</b> om ringen holdes hver uke eller hver 2., 3. eller 4. uke, og velg datoen ringen gjelder fra. Holdes den sjeldnere enn hver uke, er uken «Gjelder fra» ligger i den første, og så hver 2., 3. eller 4. uke etter det. <b>Bare én dag</b>: velg datoen. En engangsring kan ikke legges til en dag som har vært.</dd>
        <dt>Starter kl.</dt><dd>Norsk tid.</dd>
        <dt>Kun innsjekk</dt><dd>For QST-sendinger og lignende der stasjonene bare sjekker inn og får en rapport, uten at det kjøres som en vanlig ring-QSO. Se <a href="#innsjekk">Kun innsjekk</a>.</dd>
        <dt>Notat</dt><dd>Kort beskrivelse som vises på ringkortet og ringsiden (høyst 500 tegn).</dd>
        <dt>Godkjente ringledere</dt><dd>Kallesignaler som kan lede ringen, se <a href="#ledere">Godkjente ringledere</a>.</dd>
      </dl>
      <p>Trykk <b>Opprett aktivitet</b>. Ringen dukker straks opp i kalenderen og under Mine ringer.</p>
    </div>
  </section>

  <section class="panel" id="endre">
    <div class="panel-head"><h2>Endre, stoppe og slette</h2></div>
    <div class="pad prose">
      <p><b>Mine ringer</b> viser ringene du eier eller er godkjent ringleder for, med dager, klokkeslett, ringledere og lenke til neste gang ringen holdes. Knappene på hver rad går til statistikk, import og <b>Endre</b>. Du kommer også til Endre fra ringsiden.</p>
      <ul>
        <li>Endrer du klokkeslettet, gjelder det også kommende dager som ikke er startet.</li>
        <li>Flytter du en engangsring til en annen dag, fjernes den gamle dagen hvis den ikke er startet og ikke har deltakere.</li>
        <li><b>Pause</b>: kryss av for <b>Pause</b> under Endre ring hvis ringen skal ta en pause en periode, for eksempel i sommerferien. Velg dagen pausen starter (tom betyr i dag) og eventuelt siste dag i pausen. Ringen planlegges ikke i pausen og vises ikke i kalenderen de dagene, men ringer som allerede er holdt blir liggende. Har pausen en sluttdato, fortsetter ringen av seg selv dagen etter. Uten sluttdato varer pausen til du fjerner krysset, og ringen vises blekere under Mine ringer så lenge.</li>
        <li><b>Stoppe ringen</b>: fjern alle kryssene for ukedagene og lagre. Ringen holdes ikke lenger, men tidligere ringer blir liggende i kalenderen og statistikken. Stoppede ringer vises blekere under Mine ringer.</li>
        <li><b>Slette ringen</b>: bare eieren (eller en administrator) kan slette. Da forsvinner alle deltakerlister og rapporter for godt. Har ringen hatt innsjekkinger, må du krysse av for at de skal slettes også. Vil du bare stoppe ringen, fjern heller kryssene.</li>
      </ul>
    </div>
  </section>

  <section class="panel" id="ledere">
    <div class="panel-head"><h2>Godkjente ringledere</h2></div>
    <div class="pad prose">
      <p>Eieren skriver inn kallesignalene som skal kunne lede ringen, skilt med komma eller linjeskift, i feltet <b>Godkjente ringledere</b>. Eieren er alltid ringleder selv.</p>
      <p>Når en godkjent ringleder logger inn med kallesignalet sitt, får vedkommende ringleder-panelet på ringsiden og ser ringen under Mine ringer. Kallesignalet trenger ikke være registrert før du legger det inn. Ringledere kan endre ringen, men bare eieren bestemmer hvem som er ringledere, og bare eieren kan slette den.</p>
    </div>
  </section>

  <section class="panel" id="lede">
    <div class="panel-head"><h2>Slik leder du ringen</h2></div>
    <div class="pad prose">
      <p>Åpne ringsiden for riktig dag. Som ringleder får du panelet <b>Ringleder</b> over deltakerlisten.</p>
      <ol class="steps">
        <li><b>Start ringen</b> når dere går i gang. Glemmer du det, starter ringen av seg selv første gang du trykker <b>Prater</b> på en deltaker. En ring kan startes på dagen den holdes, og fra en time før starttid (en ring kl. 00:00 kan altså startes fra kl. 23:00 dagen før). Prøver du på et annet tidspunkt, får du en feilmelding.</li>
        <li><b>Legg til</b> deltakere etter hvert som de sjekker inn: skriv kallesignal, og gjerne navn og QTH, og trykk Legg til (eller Enter). Et kallesignal kan bare stå én gang på listen. Sjekker noen bare inn og ut med en gang, trykker du <b>Inn/ut</b> i stedet: stasjonen legges til som vanlig, men markeres QRT med det samme, slik at Neste hopper over den.</li>
        <li>Gi ordet med <b>Prater</b> på raden til den som skal snakke, eller trykk <b>Neste</b> for å gå til neste på listen. Etter den siste begynner Neste på toppen igjen.</li>
        <li><b>Avslutt ringen</b> når dere er ferdige. Da kan deltakerne laste ned loggen sin. Glemmer du det, avsluttes ringen automatisk 3 timer etter at den ble startet.</li>
      </ol>
      <p>Andre knapper i panelet og på hver rad:</p>
      <dl class="terms">
        <dt>Beskjed</dt><dd>Feltet under ringinformasjonen øverst. Skriv en kort beskjed (høyst 200 tegn), for eksempel «Ringen flyttes til 3,655 på grunn av QRM», og trykk <b>Vis beskjed</b> (eller Enter). Alle som har ringsiden åpen, ser den i løpet av noen sekunder. Skriv en ny tekst for å endre den, og trykk <b>Fjern</b> for å ta den bort. Beskjeden fjernes av seg selv når ringen avsluttes. Bare ringledere og administrator kan skrive beskjed.</dd>
        <dt id="frekvens">Frekvens denne dagen</dt><dd>Feltet under ringinformasjonen øverst. Er den faste frekvensen opptatt, skriver du frekvensen dere flytter til i MHz, for eksempel 3,655, og trykker <b>Bytt frekvens</b> (eller Enter). Alle som har ringsiden åpen, ser den nye frekvensen i løpet av noen sekunder, og den står i kalenderen, i kalenderabonnementet, i API-et og i ADIF-loggen for denne dagen. Ringens faste frekvens endres ikke, så neste gang holdes ringen på den vanlige frekvensen igjen. <b>Tilbake til …</b> setter den faste frekvensen tilbake. Frekvensen kan også rettes etter at ringen er avsluttet, slik at loggen blir riktig. Vil du endre frekvensen for godt, bruker du <b>Endre</b>.</dd>
        <dt>Ingen prater</dt><dd>Fjerner «Prater nå», for eksempel i en pause.</dd>
        <dt id="innsjekk">Kun innsjekk</dt><dd>Er ringen satt til «Kun innsjekk», har panelet <b>Kallesignal</b>, <b>Sendt</b> og <b>Mottatt</b> på første linje, og navn og QTH på linja under. Skriv kallesignalet og rapportene, og trykk Legg til (eller Enter). Rapportene lagres som dine egne, slik at de kommer med i ADIF-loggen. De kan også rettes i deltakerlisten etterpå.</dd>
        <dt>Inn/ut</dt><dd>Står til høyre for Legg til. Legger til stasjonen og markerer den QRT med en gang, for dem som bare melder seg inn og ut. <b>QRV</b> på raden tar den med i ringen likevel.</dd>
        <dt>QRT</dt><dd>Stasjonen har gått av lufta. Den streges over, Neste hopper over den, og den kan ikke få ordet. Knappen blir da til <b>QRV</b>, som tar den med igjen.</dd>
        <dt>Navn/QTH</dt><dd>Står til høyre for QRT. Lar deg rette navn og QTH på deltakeren, for eksempel hvis det som ble hentet fra QRZ.com eller Nkom-lista ikke stemmer, eller hvis noen vil bruke et annet navn eller sender fra et annet sted underveis. Trykk <b>Lagre</b> (eller Enter), eller <b>Avbryt</b> (eller Esc). Endringen følger med i den avsluttede ringen, i rapportene og i ADIF-loggen. Knappen finnes også etter at ringen er avsluttet.</dd>
        <dt>Ropert</dt><dd>Et oransje, blinkende megafon-ikon ved kallesignalet betyr at deltakeren ber om ordet for å komme med en kommentar. Bare ringledere (og administrator) ser det. Trykk på ikonet for å slå det av, eller gi deltakeren ordet med <b>Prater</b>, så slås det av av seg selv.</dd>
        <dt>↑ ↓</dt><dd>Flytter deltakeren opp eller ned i rekkefølgen.</dd>
        <dt>✕</dt><dd>Fjerner deltakeren fra listen.</dd>
        <dt>Åpne igjen</dt><dd>Åpner en avsluttet ring igjen, hvis du avsluttet for tidlig eller den ble avsluttet automatisk. De 3 timene regnes da fra du åpnet den igjen.</dd>
        <dt>Endre</dt><dd>Går til innstillingene for ringen.</dd>
      </dl>
      <p>Som ringleder kan du også skrive dine egne rapporter i listen, akkurat som en vanlig deltaker, og laste ned din egen logg etterpå.</p>
    </div>
  </section>

  <section class="panel" id="kopa">
    <div class="panel-head"><h2>KOPA</h2></div>
    <div class="pad prose">
      <p>KOPA (Kom Og Prøv Amatørradio) er en rekrutteringsaktivitet der en klubbstasjon lar rekrutter prøve seg på radio. Kryss av for <b>KOPA</b> under <b>Ny aktivitet</b>. Da forsvinner faste dager, gjentakelse, pause og Kun innsjekk: en KOPA holdes én dag. Skriv sted (valgfritt) og velg dato, så fylles navnet ut som «KOPA Ekeberg 01.01.26». Navnet kan endres. Notatet blir «Kom Og Prøv Amatørradio. Rekrutteringsaktivitet.» hvis det er tomt. Starter kl. og godkjente ringledere (operatører) fylles ut som før. Aktiviteten ligger på forsiden og i kalenderen som en vanlig ring.</p>
      <p>På aktivitetssiden heter panelet <b>Operatør</b>. Under <b>Din stasjon</b> fyller du ut <b>Klubbkallesignal</b>, <b>Ansvarlig operatør</b> og <b>Rekrutt</b> (navnet på den som kjører nå). Kontaktene logges som i <a href="#innsjekk">Kun innsjekk</a>: kallesignal og rapport, så Legg til. Første kontakt starter aktiviteten. Ansvarlig operatør og rekrutt føres på hver kontakt, til du bytter dem, og forsvinner fra Din stasjon når aktiviteten er avsluttet. Samme kallesignal kan logges mange ganger, én gang for hver rekrutt. Neste, Ingen prater, QRT, ropert og Inn/ut finnes ikke i en KOPA. <b>Avslutt aktiviteten</b> lagrer poengene, og <b>Start igjen</b> åpner den igjen.</p>
      <p>Deltakerlisten har en kolonne <b>Poeng</b> etter kallesignalet og <b>Rekrutt</b> i stedet for notatet. Bare operatørene kan endre rekrutten, også etter at aktiviteten er avsluttet. I ADIF-loggen blir klubbkallesignalet STATION_CALLSIGN, den ansvarlige operatøren ved hver kontakt OPERATOR og kommentaren «Rekrutt: navn». Avsluttede KOPA-aktiviteter vises i kalenderen som andre ringer, med poeng og rekrutt i listen.</p>
      <p>Poeng: hver kontakt gir 1 poeng per 10 km fra klubbstasjonen (minst 1), ganget med 1 for LA1ABC, 2 for /M, 3 for /P og /MM og 4 for /AM. Klubbkallesignalet får 10 000 poeng per aktivitet, og den ansvarlige operatøren 5 000 poeng per påbegynte kvarter fra første loggede kontakt til aktiviteten avsluttes. Bytter dere ansvarlig operatør underveis, får hver tiden fra sine kontakter fram til neste kontakt. KOPA telles ikke med i den vanlige statistikken og diplomene, men har sin egen, se <a href="#kopa-statistikk">KOPA-poeng og diplomer</a>.</p>
    </div>
  </section>

  <section class="panel" id="qrz">
    <div class="panel-head"><h2>Navn og QTH fra Nkom og QRZ.com</h2></div>
    <div class="pad prose">
      <p>Når du har skrevet et kallesignal i Legg til-feltet på ringsiden og går videre til neste felt (med Tab eller ved å klikke), fyller RingQSO.no inn navn og QTH automatisk. Oppslaget gjøres ikke mens du skriver, så det aldri slås opp på et halvferdig kallesignal. Trykker du Enter, Legg til eller Inn/ut rett etter kallesignalet, gjøres oppslaget først, og deltakeren legges til med navn og QTH. Du kan endre dem før du trykker Legg til, og det du har skrevet selv, blir aldri overskrevet. Under feltet står det hvor opplysningene er hentet fra.</p>
      <p><b>Uten QRZ.com</b> hentes navn og QTH fra kallesignallista til Nkom. Den gir fornavnet og poststedet slik de står registrert hos Nkom, og for klubbstasjoner navnet på klubben. Lista oppdateres når Nkom gir ut en ny, og datoen for lista du bruker, står under feltet. Står ikke kallesignalet i lista (for eksempel utenlandske stasjoner), fyller du inn selv.</p>
      <p><b>Med QRZ.com</b>: Har du abonnement på QRZ.com, kan du legge inn brukernavn og passord der under <b>Min side → QRZ.com</b>. Når du så skriver et kallesignal i Legg til-feltet på ringsiden og går videre, hentes navn og QTH fra QRZ.com i stedet, og Nkom-lista brukes ikke. QRZ.com har også utenlandske stasjoner.</p>
      <p>Oppslaget gjøres av RingQSO.no med din egen innlogging, og passordet lagres kryptert. Trykk <b>Fjern QRZ.com</b> for å koble fra, så brukes Nkom-lista igjen.</p>
      <p><b>Deltakerens egne opplysninger går foran</b>: Har deltakeren fylt ut navn og/eller QTH under <b>Min side → Navn og QTH i ringene</b>, brukes det i stedet for QRZ.com og Nkom-lista, for eksempel når deltakeren er portabel. Under feltet står det da «hentet fra Min side til …».</p>
    </div>
  </section>

  <section class="panel" id="import">
    <div class="panel-head"><h2>Importer logg</h2></div>
    <div class="pad prose">
      <p>Har du ført ringer i loggeprogrammet ditt, kan du hente dem inn i RingQSO.no, så de kommer med i statistikken. Gå til <b>Mine ringer → Importer logg</b> (eller Importer på raden til ringen).</p>
      <ol class="steps">
        <li>Velg ringen. Du kan bare importere til ringer du eier eller er godkjent ringleder for.</li>
        <li>Last opp loggen som ADIF-fil (.adi).</li>
        <li>Juster om nødvendig <b>avvik fra frekvensen</b> (standard 5 kHz) og hvor lenge <b>ringen varer</b> (standard 2 timer).</li>
        <li>Trykk <b>Vis forhåndsvisning</b>. Ingenting er lagret ennå. Du ser hvilke dager som får nye innsjekkinger og hva som hoppes over.</li>
        <li>Trykk <b>Lagre</b> når alt ser riktig ut.</li>
      </ol>
      <p>Disse QSO-ene blir med:</p>
      <ul>
        <li>innenfor avviket fra ringens frekvens (har loggen bare bånd, må båndet stemme),</li>
        <li>med samme modus som ringen (en SSB-ring godtar også USB og LSB),</li>
        <li>på ringens faste ukedager, med mindre du krysser av for å ta med andre dager,</li>
        <li>fra en halvtime før ringen starter og så lenge ringen varer.</li>
      </ul>
      <p>Hver QSO blir en innsjekking på riktig dag. Dager som mangler, opprettes som avsluttede ringer. Kallesignaler som allerede står på listen den dagen, hoppes over, også med /P og lignende. RST fra loggen lagres som dine private rapporter.</p>
    </div>
  </section>

  <section class="panel" id="admin">
    <div class="panel-head"><h2>Administrator</h2></div>
    <div class="pad prose">
      <p>En administrator ser alle ringene på siden under Mine ringer, og kan endre, slette, lede og velge ringledere for alle, uten å bli eier. Eieren står uendret. Som ellers må sletting av en ring med innsjekkinger bekreftes med et eget kryss.</p>
      <p>Administratoren har også menyvalget <b>Brukere</b> øverst. Der står alle registrerte brukere med kallesignal, navn, e-post, når de registrerte seg og hvor mange ringer de eier. Søkefeltet filtrerer lista. <b>Slett</b> åpner en egen bekreftelse der du må skrive kallesignalet, og deretter bekrefte en gang til. Som når brukeren sletter seg selv på Min side, slettes bare selve brukeren. Ringer, deltakerlister, rapporter og logger blir liggende. Din egen bruker sletter du på Min side.</p>
      <p>Knappen <b>Gjør til administrator</b> gir en annen bruker administratorrollen, etter en bekreftelse. Trykker du på nytt (da heter knappen <b>Fjern administrator</b>), mister brukeren rollen igjen. Din egen rolle kan du ikke endre selv.</p>
      <p id="sikkerhetskopi"><b>Sikkerhetskopi</b> (knappen øverst på Brukere): hele databasen kopieres automatisk én gang i døgnet, ved første besøk på siden etter midnatt norsk tid. Kopieringen skjer etter at siden er vist, så den som besøker siden, merker ingenting. De 7 nyeste kopiene beholdes, og eldre slettes av seg selv. På siden ser du dato, tidspunkt og størrelse, og <b>Last ned</b> gir deg kopien som en komprimert SQL-fil (<code>.sql.gz</code>) som kan importeres med phpMyAdmin. <b>Ta kopi nå</b> tar en ekstra kopi med en gang, for eksempel rett før en flytting. Kopiene ligger på samme server som siden, i en mappe som ikke kan åpnes fra nettet, så last ned en kopi innimellom og oppbevar den trygt. Den inneholder e-postadresser og passord-hasher.</p>
      <p>Har du spørsmål eller trenger hjelp, ta kontakt med <a href="https://www.qrz.com/db/LB7PJ" rel="noopener">LB7PJ</a>, som drifter RingQSO.no.</p>
    </div>
  </section>


  <section class="part" id="api">
    <span class="lbl">Del 3</span>
    <h2>API for eksterne tjenester</h2>
    <p class="meta">For deg som lager programmer, SDR-oppsett eller andre tjenester som skal lese eller styre ringer</p>
  </section>

  <section class="panel">
    <div class="panel-head"><h2>Om API-et</h2></div>
    <div class="pad prose">
      <p>RingQSO.no har et JSON-API på <code><?= h($apiBase) ?></code>. Stien etter <code>v1.php</code> sier hva du vil ha, for eksempel <code><?= h($apiBase) ?>/rings</code>. Om et program ikke kan sende stier etter filnavnet, virker <code>v1.php?path=rings</code> likt.</p>
      <ul>
        <li>Alle svar er JSON i UTF-8. Feil har en HTTP-statuskode og <code>{"error": "...", "message": "..."}</code>, der <code>message</code> er den samme norske teksten som siden viser.</li>
        <li>Datoer er <code>YYYY-MM-DD</code> i norsk tid. Klokkeslett for når ringen holdes (<code>start_time</code>) er norsk tid, og <code>start</code> har tidssonen med (for eksempel <code>2026-11-29T19:00:00+01:00</code>). Tidspunkter for hva som har skjedd (<code>started_at</code>, <code>added_at</code> osv.) er UTC med <code>Z</code> på slutten.</li>
        <li>Status er <code>planned</code> (planlagt), <code>active</code> (pågår) eller <code>ended</code> (avsluttet).</li>
        <li>Svar på GET har en <code>ETag</code>. Spør du ofte, send den tilbake i <code>If-None-Match</code>, så får du <code>304</code> uten innhold når ingenting er endret. Spør ikke oftere enn hvert 5. sekund, som ringsiden.</li>
        <li>API-et kan brukes fra nettsider på andre domener (CORS er åpent), fordi innloggingen skjer med nøkkel og ikke med cookie.</li>
      </ul>
    </div>
  </section>

  <section class="panel" id="api-nokkel">
    <div class="panel-head"><h2>API-nøkkel og rettigheter</h2></div>
    <div class="pad prose">
      <p>Alt som kan leses på siden uten innlogging, kan leses uten nøkkel. For å styre en ring trenger du en <b>API-nøkkel</b>. Lag den på <a href="min_side.php#api">Min side</a> under <b>API-nøkler</b>: gi den et navn (for eksempel tjenesten den skal brukes i) og trykk <b>Lag nøkkel</b>. Nøkkelen vises bare én gang, så kopier den med en gang. Mister du den, sletter du den og lager en ny. Du kan ha opptil <?= (int)API_KEYS_MAX ?> nøkler, og lista viser når hver av dem sist ble brukt.</p>
      <p>Send nøkkelen i en header i hver forespørsel:</p>
      <pre class="api">Authorization: Bearer rq_...</pre>
      <p>Noen webhotell stopper <code>Authorization</code>-headeren. Da virker <code>X-API-Key: rq_...</code> likt. Nøkkelen skal aldri stå i adressen.</p>
      <p>Nøkkelen kan gjøre akkurat det du selv kan på siden, verken mer eller mindre:</p>
      <ul>
        <li>Som eier eller godkjent ringleder kan du styre ringene du kan lede. En administrator kan styre alle.</li>
        <li>Som deltaker kan du gå QRT og QRV, rette navn og QTH og be om ordet (ropert) på din egen rad, også med /P o.l.</li>
        <li>Rapportene dine er fortsatt private: bare nøkler som tilhører deg, ser dem.</li>
        <li>En ring kan bare startes den dagen den holdes, eller fra en time før starttid, som på siden.</li>
      </ul>
      <p>Behandle nøkkelen som et passord. Slett den på Min side når du ikke trenger den, så kommer ingen inn med den lenger. Sletter du brukeren din, slettes nøklene også. En ugyldig eller slettet nøkkel gir alltid <code>401</code>, også på åpne adresser.</p>
    </div>
  </section>

  <section class="panel" id="api-lese">
    <div class="panel-head"><h2>Lese ringer og deltakere</h2></div>
    <div class="pad prose">
      <table class="api-ref">
        <thead><tr><th>Adresse</th><th>Gir</th></tr></thead>
        <tbody>
          <tr><td>GET /</td><td>Navn og versjon på API-et, serverens klokke (UTC) og om nøkkelen ble godtatt.</td></tr>
          <tr><td>GET /me</td><td>Krever nøkkel. Kallesignalet og navnet ditt, om du er administrator, og id-ene til ringene du kan lede (<code>can_lead_rings</code>).</td></tr>
          <tr><td>GET /rings</td><td>Ringene som holdes igjen, med frekvens, modus, starttid, ukedager (1 = mandag … 7 = søndag), hver n-te uke, pause, ringledere og neste dato. <code>?all=1</code> tar med ringer som ikke holdes lenger. <code>?mine=1</code> (krever nøkkel) gir bare ringene du kan lede.</td></tr>
          <tr><td>GET /rings/{id}</td><td>Én ring.</td></tr>
          <tr><td>GET /rings/{id}/sessions</td><td>Dagene ringen holdes, som standard de neste 8 ukene. <code>?from=</code> og <code>?to=</code> velger periode (høyst <?= (int)API_MAX_DAYS ?> dager).</td></tr>
          <tr><td>GET /sessions</td><td>Alle ringer i perioden, som kalenderen. Standard er i dag og 13 dager fram. <code>?from=</code>, <code>?to=</code> og <code>?status=planned|active|ended</code>.</td></tr>
          <tr><td>GET /today</td><td>Dagens ringer (norsk dato), sortert på klokkeslett, med navn, starttid, frekvens, modus og status. Det enkleste stedet å begynne. <code>freq_mhz</code> er frekvensen den dagen; har ringlederen flyttet ringen, er <code>freq_moved</code> true og den faste frekvensen står i <code>ring_freq_mhz</code>.</td></tr>
          <tr><td>GET /active</td><td>Ringene som pågår nå, hver med hele deltakerlisten (som under).</td></tr>
          <tr><td>GET /lookup/{kallesignal}</td><td>Krever nøkkel. Navn og QTH for kallesignalet, slik du får dem når du skriver det på ringsiden: det deltakeren selv har fylt ut på Min side, ellers fra din QRZ.com-innlogging eller kallesignallista til Nkom. <code>source</code> sier hvor det kom fra (<code>egen</code>, <code>qrz</code> eller <code>nkom</code>).</td></tr>
          <tr><td>GET /rings/{id}/{dato}</td><td>Ringen den dagen med status, frekvensen den dagen (<code>freq_mhz</code>, og <code>freq_moved</code> når ringlederen har flyttet den), beskjed fra ringleder, hvem som prater nå (<code>current</code>), antall seere og deltakerlisten i rekkefølge, med avstand og azimut fra ringlederen (se under). <code>?from=</code> velger hva avstanden regnes fra; det gjelder også /active. Datoen kan være <code>YYYY-MM-DD</code>, <code>today</code> eller <code>next</code> (neste gang ringen holdes, ellers siste gang den ble holdt).</td></tr>
        </tbody>
      </table>
      <p>Hver deltaker har <code>id</code>, <code>callsign</code>, <code>name</code>, <code>qth</code>, <code>position</code>, <code>qrt</code>, <code>status</code> (<code>qrv</code> eller <code>qrt</code>), <code>distance_km</code>, <code>azimuth_deg</code> og når den ble lagt til, sist fikk ordet og gikk QRT. Ropert (<code>hand</code>) er bare med for ringledere og for deltakeren selv, og <code>is_you</code> markerer din egen rad. Med nøkkel får svaret også <code>you</code> med om du kan lede ringen, om den kan startes nå, og dine egne rapporter (sendt/mottatt) per deltaker-id. <code>band</code> er båndet frekvensen den dagen ligger i (for eksempel <code>80m</code>).</p>
      <p><b>Avstand og azimut</b> (krever nøkkel, som på ringsiden der gjester ikke ser avstand): <code>distance_km</code> er avstanden i hele km og <code>azimuth_deg</code> retningen i hele grader fra nord (0–359) langs storsirkelen, regnet på serveren på samme måte som i deltakerlisten. For en avsluttet ring regnes de fra posisjonene deltakerne hadde da ringen ble avsluttet. Som standard regnes de fra <b>ringlederen</b>, det vil si eieren av ringen (eller den første ringlederen hvis ringen ikke har eier). Med <code>?from=</code> velger du noe annet: <code>from=me</code> regner fra deg selv, <code>from=LA1ABC</code> fra en av de andre ringlederne, og <code>from=JP99ab</code> fra en gridlokator. Posisjonen er gridlokatoren fra Min side, ellers midten av postnummeret i Nkom-lista. Er posisjonen ukjent, er feltene <code>null</code>, og de er alltid <code>null</code> for den det regnes fra. <code>distance_from</code> sier hva det er regnet fra (<code>basis</code>: <code>leader</code>, <code>me</code> eller <code>locator</code>, og <code>callsign</code>) med gridlokator og midten av den ruta (<code>locator</code>, <code>lat</code>, <code>lon</code>), eller <code>error</code> med grunnen når det ikke gikk. Utstrålingsvinkel og MUF regnes ikke av RingQSO.no; de kan hentes fra Radiovær-API-et med <code>lat</code>/<code>lon</code>, <code>distance_km</code> og <code>azimuth_deg</code>.</p>
    </div>
  </section>

  <section class="panel" id="api-styre">
    <div class="panel-head"><h2>Styre en ring</h2></div>
    <div class="pad prose">
      <p>Alle handlinger er <code>POST /rings/{id}/{dato}/{handling}</code> med nøkkel. Feltene sendes som JSON (<code>Content-Type: application/json</code>) eller som vanlig skjema. Svaret er <code>{"ok": true, "action": "...", "session": {...}}</code>, der <code>session</code> er ringen slik den er etterpå, akkurat som GET på samme adresse.</p>
      <p>Handlinger på én deltaker trenger enten <code>participant</code> (deltakerens id) eller <code>callsign</code>. Kallesignalet finnes også uten /P o.l., hvis bare én deltaker passer. Passer flere, får du <code>409</code> og må bruke id.</p>
      <table class="api-ref">
        <thead><tr><th>Handling</th><th>Hva den gjør · felter</th></tr></thead>
        <tbody>
          <tr><td>start</td><td>Starter ringen (Start ringen).</td></tr>
          <tr><td>end</td><td>Avslutter ringen og fjerner beskjeden (Avslutt ringen).</td></tr>
          <tr><td>reopen</td><td>Åpner en avsluttet ring igjen.</td></tr>
          <tr><td>add</td><td>Sjekker inn en deltaker nederst på listen. <code>callsign</code>, valgfritt <code>name</code>, <code>qth</code>, og <code>sent</code>/<code>rcvd</code> (lagres som din private rapport). <code>checkout: true</code> legger til og setter QRT med en gang (Inn/ut). Svaret har <code>participant_id</code>. Står kallesignalet allerede på listen, får du <code>409</code>. Med <code>lookup: true</code> fylles navn og QTH du ikke sender, inn på samme måte som på ringsiden.</td></tr>
          <tr><td>remove</td><td>Fjerner deltakeren fra listen.</td></tr>
          <tr><td>speak</td><td>Gir deltakeren ordet (Prater). Starter ringen hvis den ikke er startet.</td></tr>
          <tr><td>next</td><td>Gir ordet til neste deltaker som ikke er QRT (Neste).</td></tr>
          <tr><td>silence</td><td>Ingen prater.</td></tr>
          <tr><td>qrt</td><td>Deltakeren går QRT. <code>on: true</code> setter QRT, <code>on: false</code> setter QRV. Uten <code>on</code> veksler den, som knappen.</td></tr>
          <tr><td>hand</td><td>Ropert. Deltakeren selv kan slå den på (<code>on: true</code>) og av. En ringleder kan bare slå den av (<code>on: false</code>).</td></tr>
          <tr><td>edit</td><td>Retter <code>name</code> og/eller <code>qth</code>. Felt du ikke sender, blir som før. Virker også etter at ringen er avsluttet.</td></tr>
          <tr><td>move</td><td>Flytter deltakeren ett hakk. <code>dir: "up"</code> eller <code>"down"</code>.</td></tr>
          <tr><td>message</td><td>Beskjed fra ringleder til alle som ser ringen. <code>message</code> (høyst 200 tegn). Tom tekst fjerner beskjeden.</td></tr>
          <tr><td>freq</td><td>Frekvensen bare denne dagen, i MHz. <code>freq</code> (tall eller tekst som <code>"3,655"</code>). Tom tekst, eller ringens faste frekvens, setter den tilbake. Ringens faste frekvens endres ikke.</td></tr>
          <tr><td>report</td><td>Lagrer din private rapport til deltakeren. <code>sent</code> og <code>rcvd</code>. Alle med nøkkel kan gjøre dette mens ringen pågår. Hver ny <code>sent</code> og <code>rcvd</code> legges til i listen over rapporter, og den beste av hver lagres når ringen avsluttes.</td></tr>
        </tbody>
      </table>
      <p>Statuskoder: <code>400</code> ugyldig forespørsel eller noe som ikke går akkurat nå (for eksempel feil dag eller deltakeren er QRT), <code>401</code> mangler eller feil nøkkel, <code>403</code> nøkkelen har ikke lov, <code>404</code> fant ikke ringen, dagen eller deltakeren, <code>409</code> kallesignalet står allerede på listen eller passer flere.</p>
    </div>
  </section>

  <section class="panel" id="api-eksempel">
    <div class="panel-head"><h2>Eksempler</h2></div>
    <div class="pad prose">
      <p>Dagens ringer med tid, frekvens og modus:</p>
      <pre class="api">curl <?= h($apiBase) ?>/today</pre>
      <p>Hvilke ringer pågår nå:</p>
      <pre class="api">curl <?= h($apiBase) ?>/active</pre>
      <p>Start dagens ring nummer 12, sjekk inn LA1ABC og gi LA1ABC ordet:</p>
      <pre class="api">KEY=rq_...
curl -X POST -H "Authorization: Bearer $KEY" <?= h($apiBase) ?>/rings/12/today/start
curl -X POST -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
     -d '{"callsign": "LA1ABC", "name": "Ola", "qth": "Hamar"}' \
     <?= h($apiBase) ?>/rings/12/today/add
curl -X POST -H "Authorization: Bearer $KEY" -d callsign=LA1ABC <?= h($apiBase) ?>/rings/12/today/speak</pre>
      <p>Svar fra <code>GET /rings/12/today</code> (forkortet):</p>
      <pre class="api">{
  "ring": {"id": 12, "name": "Søndagsringen", "freq_mhz": 3.65, "mode": "SSB", "start_time": "19:00", ...},
  "date": "2026-11-29",
  "start": "2026-11-29T19:00:00+01:00",
  "status": "active",
  "started_at": "2026-11-29T17:58:03Z",
  "message": "",
  "freq_mhz": 3.655,
  "freq_moved": true,
  "band": "80m",
  "current": {"id": 345, "callsign": "LA1ABC", "name": "Ola", "qth": "Hamar"},
  "participants": [
    {"id": 345, "callsign": "LA1ABC", "name": "Ola", "qth": "Hamar", "position": 1, "qrt": false, "status": "qrv",
     "distance_km": 101, "azimuth_deg": 10,
     "added_at": "2026-11-29T18:01:12Z", "spoke_at": "2026-11-29T18:02:40Z", "qrt_at": null}
  ],
  "distance_from": {"basis": "leader", "callsign": "LB7PJ", "locator": "JO59jv", "lat": 59.896, "lon": 10.792}
}</pre>
    </div>
  </section>

  </article>
<?php
page_foot();
