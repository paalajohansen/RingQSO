<?php
// Brukermanual: hvordan siden fungerer, én del for lyttere og én for ringledere.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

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
        </ul>
      </div>
      <div>
        <a class="lbl" href="#ringleder">Del 2: For ringledere</a>
        <ul>
          <li><a href="#ny-ring">Lag en ring</a></li>
          <li><a href="#endre">Endre, stoppe og slette</a></li>
          <li><a href="#ledere">Godkjente ringledere</a></li>
          <li><a href="#lede">Slik leder du ringen</a></li>
          <li><a href="#qrz">Navn og QTH fra Nkom og QRZ.com</a></li>
          <li><a href="#import">Importer logg</a></li>
          <li><a href="#admin">Administrator</a></li>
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
      <p>Har ringlederen en beskjed til alle, for eksempel at ringen flyttes til en annen frekvens, står den i et oransje felt under <b>Beskjed fra ringleder</b>, rett under ringinformasjonen. Beskjeden oppdateres av seg selv og forsvinner når ringen avsluttes.</p>
      <p>Merket ved navnet viser status (Planlagt, Pågår eller Avsluttet) og hvor mange som har akkurat denne ringsiden åpen. Telleren lagrer ingenting om hvem du er.</p>
      <p>Når ringen pågår, vises kallesignalet, navnet og QTH-en til den som har ordet i et eget felt under <b>Prater nå</b>, og raden er markert i deltakerlisten. Siden oppdaterer seg selv, så du kan la den stå åpen ved riggen.</p>
      <p>Deltakere som har gått QRT, er streket over og merket QRT.</p>
      <p>Er du logget inn og står på listen selv, har raden din knappene <b>QRT</b> og <b>Navn/QTH</b>. Med QRT melder du deg av, så Neste hopper over deg, og <b>Tilbake</b> tar deg med igjen. Med Navn/QTH retter du navnet og QTH-en dine. Du kan bare bruke dem på din egen rad, og Navn/QTH finnes også etter at ringen er avsluttet.</p>
      <p>Vil du komme med en kommentar mens ringen pågår, trykker du <b>ropert</b>-ikonet (megafonen) ved kallesignalet ditt. Det blir oransje, og ringlederen ser det blinke på raden din. Andre deltakere ser det ikke. Trykk igjen hvis du vil angre. Ropert slås av når ringlederen trykker på den, når du får ordet, eller hvis du går QRT.</p>
      <p>Trykk på et kallesignal i deltakerlisten for å åpne QRZ.com-siden til stasjonen i en ny fane. Prefiks og suffiks som /P og /M tas bort i lenken. Det samme gjelder kallesignalene på statistikksiden.</p>
      <p>Er du innlogget, står avstanden i km fra deg til hver deltaker til høyre for kallesignalet. Den regnes ut fra gridlokatoren som deltakerne har lagt inn på Min side, og ellers fra postnummeret i kallesignallista til Nkom (midt i postnummerområdet). Mangler posisjonen til deg eller deltakeren, står det ingen avstand. Uten gridlokator er avstanden omtrentlig.</p>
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
        <li>skrive inn <b>gridlokatoren</b> din (for eksempel JO59jw) i samme boks. Den brukes til avstanden i km på ringsiden, både fra deg og til deg for andre. Uten gridlokator brukes postnummeret ditt i Nkom-lista,</li>
        <li>bytte passord under <b>Bytt passord</b> (du må skrive det nåværende passordet først),</li>
        <li>koble til din egen QRZ.com-innlogging. Det har bare nytte for ringledere, se <a href="#qrz">Navn og QTH fra Nkom og QRZ.com</a>,</li>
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
      <p><b>Rapportene</b> krever innlogging. De lagres når du går ut av feltet, og raden blinker kort når det er gjort. Bare du ser rapportene dine, og de blir med i ADIF-loggen din.</p>
      <p><b>Notatene</b> kan alle bruke, også uten innlogging. De lagres aldri: de finnes bare i nettleserfanen og forsvinner når du lukker eller forlater siden.</p>
      <p>Står du selv på listen (også med /P, /M og lignende), får du ingen felt på din egen rad.</p>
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
    </div>
  </section>

  <section class="panel" id="tidligere">
    <div class="panel-head"><h2>Tidligere ringer</h2></div>
    <div class="pad prose">
      <p>Når du er innlogget, finner du <b>Rapporter</b> i menyen. Der står alle avsluttede ringer der du skrev rapporter eller selv sto på listen, med de nyeste først. Du kan velge år, og <b>Vis alle</b> tar med alle avsluttede ringer på siden.</p>
      <p>Trykk <b>Se rapport</b> for å åpne ringen med deltakerne og rapportene du skrev, eller <b>ADIF</b> for å laste ned loggen igjen. Rapportene er fortsatt bare synlige for deg.</p>
    </div>
  </section>

  <section class="panel" id="statistikk">
    <div class="panel-head"><h2>Statistikk</h2></div>
    <div class="pad prose">
      <p><b>Statistikk</b> i menyen viser først totaltall for alle ringene samlet: QSO-er (innsjekkinger), ringer holdt med snitt per ring, ulike ringer, ulike kallesignaler, rekorden for flest deltakere og travleste ukedag. Under står de fem mest aktive kallesignalene totalt og i år, og de som har vært med i flest ulike ringer. Står flere likt, deler de plassen. Så følger alle ringene med antall ringer og innsjekkinger i år og totalt. Trykk på en ring for å se mer: innsjekkinger og antall ringer i år og i fjor, ulike kallesignaler, flest, færrest og gjennomsnittlig antall deltakere, de tre som har vært med flest ganger, innsjekkinger per måned og en tabell år for år. Trykk på et år for å se det året.</p>
      <p>Statistikken er åpen for alle og bygger bare på deltakerlistene, aldri på rapportene. LA1ABC/P og LA1ABC regnes som samme kallesignal.</p>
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
      <p>Logg inn og gå til <b>Mine ringer</b> → <b>Ny ring</b>. Du kan også velge en dag i kalenderen og trykke <b>Ny ring denne dagen</b>, så er dagen fylt inn for deg.</p>
      <dl class="terms">
        <dt>Navn</dt><dd>For eksempel «Søndagsringen på 80 m».</dd>
        <dt>Frekvens</dt><dd>I MHz, for eksempel 3,650 eller 145,500. Komma og punktum virker begge.</dd>
        <dt>Modus</dt><dd>SSB, FM, AM, CW, DMR, D-STAR, C4FM, FT8 eller RTTY.</dd>
        <dt>Holdes</dt><dd><b>Faste dager</b>: kryss av ukedagene, velg under <b>Gjentas</b> om ringen holdes hver uke eller hver 2., 3. eller 4. uke, og velg datoen ringen gjelder fra. Holdes den sjeldnere enn hver uke, er uken «Gjelder fra» ligger i den første, og så hver 2., 3. eller 4. uke etter det. <b>Bare én dag</b>: velg datoen. En engangsring kan ikke legges til en dag som har vært.</dd>
        <dt>Starter kl.</dt><dd>Norsk tid.</dd>
        <dt>Kun innsjekk</dt><dd>For QST-sendinger og lignende der stasjonene bare sjekker inn og får en rapport, uten at det kjøres som en vanlig ring-QSO. Se <a href="#innsjekk">Kun innsjekk</a>.</dd>
        <dt>Notat</dt><dd>Kort beskrivelse som vises på ringkortet og ringsiden (høyst 500 tegn).</dd>
        <dt>Godkjente ringledere</dt><dd>Kallesignaler som kan lede ringen, se <a href="#ledere">Godkjente ringledere</a>.</dd>
      </dl>
      <p>Trykk <b>Opprett ring</b>. Ringen dukker straks opp i kalenderen og under Mine ringer.</p>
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
        <dt>Ingen prater</dt><dd>Fjerner «Prater nå», for eksempel i en pause.</dd>
        <dt id="innsjekk">Kun innsjekk</dt><dd>Er ringen satt til «Kun innsjekk», har panelet <b>Kallesignal</b>, <b>Sendt</b> og <b>Mottatt</b> på første linje, og navn og QTH på linja under. Skriv kallesignalet og rapportene, og trykk Legg til (eller Enter). Rapportene lagres som dine egne, slik at de kommer med i ADIF-loggen. De kan også rettes i deltakerlisten etterpå.</dd>
        <dt>Inn/ut</dt><dd>Står til høyre for Legg til. Legger til stasjonen og markerer den QRT med en gang, for dem som bare melder seg inn og ut. <b>Tilbake</b> på raden tar den med i ringen likevel.</dd>
        <dt>QRT</dt><dd>Stasjonen har gått av lufta. Den streges over, Neste hopper over den, og den kan ikke få ordet. <b>Tilbake</b> tar den med igjen.</dd>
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
      <p>Har du spørsmål eller trenger hjelp, ta kontakt med <a href="https://www.qrz.com/db/LB7PJ" rel="noopener">LB7PJ</a>, som drifter RingQSO.no.</p>
    </div>
  </section>

  </article>
<?php
page_foot();
