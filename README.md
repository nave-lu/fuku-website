# Restaurant Fuku – Website

Neue Website für das Restaurant Fuku, 9 Rue de la Gare, L-9420 Vianden.
Statisches HTML/CSS/JavaScript ohne Build-Schritt. Die Speisekarte kommt aus
dem bestehenden WooCommerce, Bestellung und Zahlung laufen weiterhin über den
vorhandenen Kassenbereich.

---

## Aufbau

```
index.html          Startseite
bestellen.html      Speisekarte und Warenkorb
reservieren.html    Tischreservierung
kontakt.html        Kontakt, Anfahrt, Impressum, Datenschutz

reservierung.php    Server-Endpunkt für Reservierungen
reservierung-antwort.php  Seite hinter den Knöpfen Bestätigen/Ablehnen
menu-abgleich.php   Speisekarte aus WooCommerce abgleichen (Cronjob auf dem Server)
_reservierungen/    Sicherungskopien der Reservierungen (nicht öffentlich)

assets/css/         style.css (global) · order.css (Bestellseite)
assets/js/          app.js · i18n.js · icons.js · menu-data.js
                    home.js · order.js · reserve.js · contact.js
assets/fonts/       Selbstgehostete Schriften (Inter, Instrument Serif)
assets/img/         Logo, Kartenbild, QR-Codes

data/menu.json      Erzeugte Speisekarte – nicht von Hand bearbeiten
data/banner.json    Hinweis-Banner, nur auf dem Server (aus WordPress, siehe unten)
tools/              check-i18n.mjs · check-config.mjs · make-map.py
                    make-qr.py · dev-server.py · paket.sh (Upload-ZIP)

neu/                Neues Design (Arbeitskopie, kommt beim Livegang
                    per tools/paket.sh neu ins Hauptverzeichnis)

wordpress/htaccess-block.txt  Regeln für public_html/.htaccess auf fuku.lu
                    (Startseite, saubere URLs, Weiterleitungen, Header)
wordpress/kasse.css Aussehen von Warenkorb, Kasse und Kundenkonto
_headers            Header für Netlify / Cloudflare Pages
```

---

## Speisekarte aktualisieren

Gerichte, Preise, Fotos und das Mittagsmenü werden weiterhin **im
WordPress-Backend** gepflegt. Die Website übernimmt Änderungen von selbst,
und zwar vollständig auf dem Server von fuku.lu, ohne GitHub oder andere
fremde Dienste:

- **Automatisch:** Cronjob in Hostinger, alle 15 Minuten (Anleitung unter
  „Veröffentlichen“, Schritt 6).
- **Sofort:** nach einer Änderung in WooCommerce `https://fuku.lu/menu-abgleich.php`
  im Browser öffnen. Die Seite meldet, ob sich etwas geändert hat. Zum Schutz
  des Servers geht das höchstens alle zwei Minuten.

`menu-abgleich.php` lädt alle Produkte über die WooCommerce Store API, räumt
Namen und Allergenangaben auf, ordnet sie den Kategorien zu, übersetzt die
Gerichtnamen und schreibt `data/menu.json`. Ist die Karte unverändert, bleibt
die Datei unangetastet. Liefert WooCommerce weniger als 50 Gerichte oder
schlägt etwas fehl, bleibt die bisherige Karte stehen.

Was das Skript dabei erledigt:

- trennt die Artikelnummer vom Namen (`H2.Hot Rolls …` → Nummer `H2`)
- entfernt wiederholte Gruppennamen (`N1.Nigiri Saumon` → `Saumon` unter „Nigiri“)
- korrigiert wiederkehrende Tippfehler aus dem Katalog (`chesse` → `cheese` …)
- liest Allergennummern aus der Beschreibung und trennt sie vom Beschreibungstext
- markiert vegetarische, scharfe und beliebte Gerichte für die Filter
- löst variable Produkte in bestellbare Varianten auf
- übernimmt, was in einem Menü steckt, aus der Beschreibung der Variante
- macht aus Varianten mit „Beliebig …“ eine Auswahl (Vorspeise und
  Hauptgericht beim Mittagsmenü)

Rubriken, Tippfehler und das Wörterbuch für die Übersetzung stehen als
Tabellen oben in `menu-abgleich.php`. Gerichte aus einer neuen
WooCommerce-Kategorie erscheinen unter „Weitere“, bis die Kategorie in
`SECTIONS` eingetragen ist.

Lokal (mit installiertem PHP) läuft derselbe Abgleich mit:

```bash
php menu-abgleich.php
```

### Was das Restaurant in WooCommerce selbst steuert

| Wo in WooCommerce | Wirkung auf der Website |
| --- | --- |
| Produkte → Stern ★ („Hervorgehoben“) | Gericht gilt als „Beliebt“: Filter auf der Karte und die vier Empfehlungen auf der Startseite (nur Gerichte mit Foto, möglichst aus verschiedenen Rubriken) |
| Mittagsmenü Sushi → Varianten → Beschreibung | Inhalt von Menü 1, 2, 3 … – eine Zeile je Bestandteil |
| Mittagsmenü warm → Eigenschaften „Entrée au choix“ / „Plat au choix“ | Die Gerichte, zwischen denen der Gast wählt |
| Preis, Foto, Name, Beschreibung | wie bisher |

Solange **kein** Produkt einen Stern hat, gilt die Liste `POPULAR_CODES` in
`menu-abgleich.php`. Sobald das erste Produkt einen Stern bekommt, zählen
nur noch die Sterne.

### Hinweis-Banner (Betriebsferien, geänderte Zeiten …)

Ein rotes Band ganz oben auf allen Seiten. Das Restaurant schaltet es in
WordPress selbst ein und aus:

1. **WP-Admin → Seiten → Erstellen**. Titel zum Beispiel
   `🎄 Betriebsferien vom 17. bis 31. Dezember`. Der Titel steht im Band.
2. Darunter je Sprache einen Absatz, der mit dem Sprachkürzel beginnt.
   Jeder Gast sieht dann nur den Satz in seiner Sprache, auf der Website
   und im Shop:

   ```
   DE: 🎄 Betriebsferien vom 18. bis 31. Dezember 2026 – ab dem 1. Januar 2027 sind wir wieder für Sie da. Frohe Weihnachten!
   FR: 🎄 Congé annuel du 18 au 31 décembre 2026 – réouverture le 1er janvier 2027. Joyeux Noël !
   EN: 🎄 Closed for our annual holiday from 18 to 31 December 2026 – we reopen on 1 January 2027. Merry Christmas!
   NL: 🎄 Jaarlijkse vakantie van 18 tot en met 31 december 2026 – vanaf 1 januari 2027 zijn we er weer. Vrolijk kerstfeest!
   ```

   Fehlt eine Sprache, erscheint der deutsche Satz. Absätze ohne Kürzel
   erscheinen unter „Mehr lesen“. Ganz ohne Kürzel gilt wie bisher: Titel
   im Band, Text unter „Mehr lesen“.
3. Rechts unter **Seite → Link/Permalink** die Adresse auf **`banner`**
   setzen, also `fuku.lu/banner/`, dann **Veröffentlichen**.
4. Spätestens nach 15 Minuten ist das Band da. Sofort geht es mit
   `https://fuku.lu/menu-abgleich.php` im Browser.
5. **Ausschalten:** die Seite auf **Entwurf** stellen oder in den
   **Papierkorb** legen. Auch das wirkt nach höchstens 15 Minuten.
6. Fürs nächste Mal einfach Titel und Text derselben Seite ändern und
   wieder veröffentlichen. Wer das Band wegklickt, sieht es während dieses
   Besuchs nicht mehr; beim nächsten Besuch (Browser oder Tab neu geöffnet)
   oder nach einer Änderung erscheint es wieder.

Technisch: `menu-abgleich.php` liest die Seite über
`/wp-json/wp/v2/pages?slug=banner` und schreibt `data/banner.json`. Die
Domain nimmt es aus dem Ordner (`…/domains/<domain>/public_html`), damit
die Generalprobe auf testss.store ihre eigene Seite liest; erlaubt sind
`fuku.lu` und `testss.store`, sonst gilt fuku.lu. Im Shop zeigt der
Footer-Block aus `wordpress/footer.html` dasselbe Band; die Sprache nimmt
er von GTranslate. Wer es schliesst, sieht es während dieses Besuchs auch
auf der Website nicht mehr (gleicher Speicherplatz `fuku:banner-zu` im
sessionStorage, der beim Schliessen des Tabs verfällt). Die
Website setzt den Text nur als reinen Text ein, nie als HTML. Fehlt die
Datei, erscheint kein Band. Das alte Popup-Plugin (Hustle) zeigt nur die
alte WordPress-Seite und kann nach dem Livegang aus.

Übersetzungen und Konfiguration prüfen:

```bash
node tools/check-i18n.mjs && node tools/check-config.mjs
```

---

## Lokal ansehen

```bash
python3 tools/dev-server.py 4371
```

Dann `http://localhost:4371` öffnen. Die Bestellabgabe funktioniert lokal
**nicht** – dazu muss die Seite auf derselben Domain wie WordPress laufen
(siehe unten). Alles andere lässt sich lokal testen.

---

### Lokal testen mit PHP

Mit installiertem PHP (`brew install php`) läuft die Seite lokal so wie
später auf fuku.lu, einschliesslich Reservierung:

```bash
tools/testserver.sh neu
```

Dann `http://localhost:4380` öffnen (ohne `neu` das erste Design). Mails
werden dabei nicht verschickt, sondern als `.eml`-Dateien in
`testserver/mails/` abgelegt – ein Doppelklick öffnet sie in Apple Mail.

Echt verschicken, aber an uns statt ans Restaurant (`brew install msmtp`):

```bash
TEST_MAIL=info@nave.lu tools/testserver.sh neu
```

Neue Reservierungen gehen dann an `TEST_MAIL` statt an info@fuku.lu.
Ohne weitere Einrichtung liefert der Testserver direkt an den Mailserver
der Empfänger-Domain (Port 25, über IPv4). Das braucht kein Passwort, die
Mails landen aber meist im Spam-Ordner. Zuverlässiger geht es über das
Google-Postfach mit einem App-Passwort (myaccount.google.com/apppasswords,
nur mit Bestätigung in zwei Schritten), einmalig im Schlüsselbund ablegen;
der Befehl fragt danach:

```bash
security add-generic-password -a info@nave.lu -s fuku-testserver -T /usr/bin/security -w
```

Im Formular die eigene Adresse eintragen, dann kommt auch die Bestätigung
an den Gast bei uns an. Auf dem Server ist `TEST_MAIL` nie gesetzt.

---

## Anbindung an WooCommerce

Der Warenkorb wird im Browser aufgebaut und erst beim Klick auf „Zur Kasse“
an WooCommerce übergeben:

1. `GET /wp-json/wc/store/v1/cart` – holt den Nonce. Das passiert schon im
   Hintergrund, sobald das erste Gericht im Warenkorb liegt (bis 10 Minuten
   gültig), damit der Klick nicht darauf warten muss.
2. `POST /wp-json/wc/store/v1/batch` – in **einer** Anfrage: alten
   Serverwarenkorb leeren (`DELETE …/cart/items`) und alle Positionen
   hinzufügen (`POST …/cart/add-item`), höchstens 25 Teile je Anfrage
3. Weiterleitung auf `/checkout/` (ohne Anmeldung zuerst `/my-account/`)

Jede WordPress-Anfrage dauert auf Hostinger etwa eine Sekunde. Früher ging
jede Position einzeln hinüber (6–10 Sekunden bei einer normalen Bestellung),
mit dem Batch sind es etwa 1,5 Sekunden bis zur Weiterleitung.

Ab da führt WooCommerce: Lieferung oder Abholung, Zeitfenster, Zahlung und
Bestätigungsmail bleiben unverändert.

**Ladezeit der Shop-Seiten:** Warenkorb, Kasse und Konto sind WordPress und
brauchen auf Hostinger etwa 1 bis 1,8 Sekunden (rund 75 Dateien, viele
Plugins). Die Seiten der Website laden in etwa 0,5 Sekunden. Der Footer-Block
(`wordpress/footer.html`) lädt in Chrome und Edge die Seiten der Website schon
beim Darüberfahren vor (Speculation Rules), Warenkorb, Kasse und Konto
werden vorab geholt; dadurch wirken die Klicks fast sofort. Mehr Tempo
bringt nur weniger WordPress: unbenutzte Plugins abschalten (Hustle,
OptinMonster, Jetpack-Statistik, Stackable, Copy Protection), das
entscheidet das Restaurant.

**Warenkorb bleibt erhalten:** Nach der Übergabe wird der Warenkorb auf der
Website nicht gelöscht, sondern nur markiert (`fuku:uebergeben`). Wer aus
der Kasse über „Startseite“ oder „Speisekarte“ zurückkommt, findet seine
Gerichte wieder. Erst wenn der Serverwarenkorb leer ist (Bestellung
abgeschlossen), leert sich beim nächsten Besuch auch der Warenkorb der
Website.

**Sprache:** Beim Klick auf „Zur Kasse“ wird die gewählte Sprache an
GTranslate weitergegeben (Cookie `googtrans` und `localStorage`
`__GT_TRANSLATE_LANGS`). Der Shop erscheint dann in derselben Sprache; die
Übersetzung setzt nach ein bis zwei Sekunden ein, weil GTranslate im
Browser über Google übersetzt.

**Wichtig für den Livegang:** Die Seite muss unter derselben Domain wie
WordPress laufen (`fuku.lu`). Nur dann gelten Session-Cookie und Nonce. Liegt
WordPress in einem Unterverzeichnis oder auf einer anderen Domain, kann das
Attribut `data-woo-origin` am `<body>` von `bestellen.html` gesetzt werden –
die fremde Domain muss dann CORS mit `credentials` erlauben.

Schlägt die Übertragung fehl, bleibt der Warenkorb erhalten und es erscheint
ein Hinweis mit der Möglichkeit, die Bestellung als vorbereitete E-Mail zu
senden. So geht keine Bestellung verloren.

### Der `/batch`-Endpunkt braucht den Nonce in jeder Teilanfrage

WooCommerce reicht den Nonce-Header nicht an die Teilanfragen von
`/wp-json/wc/store/v1/batch` weiter; ohne eigenen Header scheitert jedes
`add-item` mit `401 woocommerce_rest_missing_nonce`. Deshalb trägt jede
Teilanfrage `headers: { Nonce }`. Schlägt der Batch trotzdem fehl, überträgt
`order.js` die Positionen wie früher einzeln.

### Kasse im neuen Look

Warenkorb, Anmeldung, Kasse und Kundenkonto bleiben WordPress-Seiten
(Theme Blocksy). Damit sie zur neuen Website passen, gibt es
`wordpress/kasse.css`. Sie ändert nur das Aussehen, keine Funktion:
Farben, Schriften, runde Knöpfe, Karten für Warenkorb, Summen und
Kassenformular, die Anmeldemaske (Plugin Easy Login) und die Kopfleiste.

Eingefügt wird sie unter **Design → Anpassen → Zusätzliches CSS**, das
Menü der Kopfleiste unter **Design → Menüs** – Schritt für Schritt in
„Veröffentlichen“, Schritt 7. Die Schriften kommen über
`@import url('/assets/fonts/fonts.css')` von der neuen Website; das CSS
deshalb erst nach dem Hochladen der neuen Seiten einfügen, sonst erscheinen
Ersatzschriften. Namen wie „Heim“ oder „Panier“ im Menü entstehen, weil
GTranslate die Menüwörter maschinell übersetzt.

Rückgängig machen: den eingefügten Block unter „Zusätzliches CSS“ wieder
löschen.

---

## Tischreservierung

`reservieren.html` zeigt ein Formular, dessen Auswahlfelder direkt aus den
Öffnungszeiten entstehen. Ein Termin, an dem geschlossen ist, lässt sich
gar nicht erst anklicken: Montage tauchen nicht auf, und für heute werden
nur noch Zeiten angeboten, die weit genug in der Zukunft liegen.

Regeln (in `assets/js/app.js` unter `RESERVATION`):

| Wert | Vorgabe | Bedeutung |
| --- | --- | --- |
| `slotMinutes` | 15 | Abstand der wählbaren Uhrzeiten |
| `bufferBeforeClose` | 60 | letzte Reservierung 60 Min. vor Schluss (also 13:30 und 22:00) |
| `minLeadMinutes` | 60 | frühestens eine Stunde im Voraus |
| `maxAdvanceDays` | 90 | wie weit im Voraus reserviert werden kann |
| `maxGuests` | 10 | darüber erscheint ein Hinweis, sich per E-Mail zu melden |

**Diese Werte sind gesetzt, nicht abgestimmt** – bitte einmal prüfen und
anpassen. Jede Änderung muss an beiden Stellen erfolgen: in `app.js` und im
Konstantenblock oben in `reservierung.php`. Danach:

```bash
node tools/check-config.mjs
```

Das Skript vergleicht Öffnungszeiten, Regeln, Zeitzone und Empfängeradresse
in beiden Dateien und meldet Abweichungen. Ohne diesen Abgleich würde das
Formular Zeiten anbieten, die der Server anschliessend ablehnt.

### Was beim Absenden passiert

1. Der Browser prüft die Eingaben und schickt sie als JSON an `reservierung.php`.
2. Der Server prüft **alles noch einmal** – die Prüfung im Browser ist nur
   Bedienkomfort, keine Absicherung.
3. Die Anfrage wird nach `_reservierungen/reservierungen-JJJJ-MM.csv`
   geschrieben, **bevor** die E-Mails rausgehen. Klemmt der Mailversand,
   ist die Reservierung trotzdem festgehalten.
4. Eine E-Mail geht an `info@fuku.lu`. Nur wenn sie rausging, bekommt der
   Gast eine Eingangsbestätigung in seiner Sprache.
5. Der Gast sieht eine Referenznummer.

### Bestätigen oder ablehnen

Die Mail ans Restaurant und die Seite dahinter sind auf **Englisch**
(Wunsch des Restaurants), alle Mails an den Gast in dessen Sprache
(DE, FR, EN, NL – die Sprache, in der er die Website benutzt hat).

Die Mail ans Restaurant hat zwei Knöpfe, **Confirm** und **Decline**.
Sie öffnen eine kleine Seite mit allen Angaben und einem Feld für eine
freiwillige Nachricht an den Gast („Leider ausgebucht – 19:30 wäre frei“).
Erst der Knopf auf dieser Seite entscheidet: Manche Mailprogramme rufen
Links zur Virenprüfung vorab auf, das darf nichts auslösen.

Ein dritter Knopf, **Write to guest**, öffnet eine leere Mail an den Gast.
„Antworten“ auf die Mail ans Restaurant geht bewusst an `info@fuku.lu`
und nicht an den Gast: Die Antwort würde die beiden Knöpfe mitzitieren,
und der Gast könnte seine Reservierung selbst bestätigen. Diese Mail darum
auch nie an Gäste weiterleiten.

Danach bekommt der Gast sofort eine E-Mail in seiner Sprache, Antworten
darauf gehen an `info@fuku.lu`. Ein zweiter Klick zeigt nur noch, wann
entschieden wurde. Jede Anfrage liegt dafür als JSON-Datei in
`_reservierungen/anfragen/`, geschützt mit einem geheimen Schlüssel aus
dem Link (gespeichert wird nur dessen Hash). Die Dateien werden 30 Tage
nach dem spätesten möglichen Termin gelöscht.

Der Versand nutzt `wp_mail()`, sobald WordPress auf demselben Server liegt.
Damit gilt automatisch dieselbe SMTP-Einstellung wie für die bestehenden
WooCommerce-Mails, was für die Zustellrate wichtig ist. Ist WordPress nicht
erreichbar, greift das einfache `mail()` von PHP.

Antwortet der Server gar nicht, verliert der Gast nichts: Es erscheint ein
Hinweis mit einer vorbereiteten E-Mail, die alle Angaben bereits enthält.

### Spamschutz

Ohne CAPTCHA, damit niemand Bilderrätsel lösen muss:

- ein für Menschen unsichtbares Feld, das ausgefüllt zur stillen Verwerfung führt
- Formulare, die in unter drei Sekunden abgeschickt werden, gelten als Bot
- höchstens fünf Anfragen je IP-Adresse und Stunde

### Vor dem Livegang prüfen

- **PHP muss auf dem Server laufen.** Bei WordPress ist das gegeben; lokal
  mit `python3 -m http.server` funktioniert die Reservierung nicht.
- **`ABSENDER` in `reservierung.php`** steht auf `info@fuku.lu`. Das muss
  ein bestehendes Postfach in hPanel sein: Hostinger verschickt über PHP nur
  mit Absendern, die es als Postfach gibt. Am zuverlässigsten (mit DKIM
  signiert) geht es, wenn WordPress per SMTP über dieses Postfach verschickt,
  z. B. mit dem Plugin „WP Mail SMTP“ – das hilft auch den WooCommerce-Mails.
- **Ordner `_reservierungen/` muss gesperrt sein.** Die mitgelieferte
  `.htaccess` erledigt das auf Apache und LiteSpeed. Auf einem Nginx-Server
  muss die Sperre von Hand eingetragen werden – dort liegen personenbezogene
  Daten.
- **Eine echte Testreservierung durchführen** und prüfen, ob beide E-Mails
  ankommen (auch im Spam-Ordner nachsehen).

Das Formular ersetzt die bisherige WPForms-Seite `/reservations/`. Diese
kann nach dem Umstieg in WordPress deaktiviert werden.

---

## Offene Punkte für das Restaurant

Diese Angaben liessen sich aus der alten Website nicht ermitteln:

1. **Telefonnummer** – auf der bisherigen Website war keine hinterlegt.
   Eintragen in `assets/js/app.js` bei `RESTAURANT.phone`. Der Kontaktblock
   erscheint dann automatisch auf allen Seiten.

2. **Impressumsangaben** – in `neu/impressum.html` (und `kontakt.html` unter
   `#impressum`). Eingetragen sind Betreibergesellschaft DA Qiang Sàrl und
   RCS Luxembourg B266500 (aus öffentlichen Registerdaten, gleiche Adresse,
   Restaurantbetrieb seit 2022); vom Geschäftsführer bestätigen lassen.
   Es fehlt noch die Umsatzsteuer-Identifikationsnummer (LU + 8 Ziffern,
   steht auf jeder Rechnung); die Stelle ist im HTML als TODO markiert.
   Den Namen des Geschäftsführers verlangt das luxemburgische Recht im
   Impressum nicht, er steht deshalb nicht dort.

3. **Mittagsmenüs im Backend aufräumen.** Beide Menüs sind online bestellbar:
   Beim warmen Menü wählt der Gast Vorspeise und Hauptgericht, beim
   Sushi-Menü sieht er, was in Menü 1–4 steckt. Im Katalog stehen aber
   Tippfehler, die die Website beim Abgleich korrigiert, die Kasse und die
   Bestellmail jedoch unverändert zeigen: „**Munu** Plats chaud Midi“,
   „**Beignei** de Poulet“, „Soupe **péikinoise**“, „Poulet curry rouge
   **thä**“, „Nouilles **sautée aux** Poulet“. Beim Sushi-Menü sind außerdem
   „Menu 5“ und „Menu 6“ als Eigenschaft angelegt, aber ohne Variante – sie
   erscheinen deshalb nicht.

4. **Fondu Fuku** – die Variante heisst im Backend `1-personne`, die Anzeige
   sagt „4 personnes“. Bestellbar ist das Gericht, die Bezeichnung sollte im
   Backend aber vereinheitlicht werden.

5. **Allergen-Legende prüfen.** Die Nummern der Karte wurden der
   EU-Kennzeichnung (LMIV Anhang II) zugeordnet – 1 Gluten, 2 Krebstiere,
   3 Eier und so weiter. Die Zuordnung passt zu den Gerichten, sollte aber
   von der Küche bestätigt werden. Zu ändern in `assets/js/i18n.js` unter
   `ALLERGENS`.

6. **Fotos.** 152 der 222 Gerichte haben ein Bild. Gerichte ohne Foto zeigen
   ein 福-Zeichen als Platzhalter. Neue Bilder einfach in WordPress hochladen
   und `https://fuku.lu/menu-abgleich.php` öffnen.

---

## Gerichtnamen übersetzen

Die Namen kommen französisch aus WooCommerce. `menu-abgleich.php`
übersetzt sie beim Sync nach Deutsch, Englisch und Niederländisch und legt
das Ergebnis als `t` und `tShort` neben den Originalnamen in `data/menu.json`.
Französisch bleibt unverändert die Originalfassung.

Übersetzt wird **nicht** Wort für Wort, sondern über ein gepflegtes
Wörterbuch aus Wendungen – die längste passende gewinnt:

```
'riz sauté'          → Gebratener Reis
'aux légumes'        → mit Gemüse
'sur plat chauffant' → auf heisser Platte
```

Fachbegriffe (Sushi, Nigiri, Tempura, Udon …) bleiben stehen. Für Namen,
die sich mechanisch nur holprig übersetzen lassen, gibt es `OVERRIDES` mit
der besseren Formulierung.

Neue Gerichte aus WooCommerce werden automatisch mitübersetzt, solange sie
dieselben Bausteine verwenden. Was das Wörterbuch nicht kennt, bleibt
französisch stehen – `menu-abgleich.php` meldet solche Wörter am
Ende, damit sie ergänzt werden können.

Die Suche durchsucht alle Sprachen gleichzeitig: Wer „Lachs" eintippt,
findet auch „Saumon".

---

## Kartenbild erneuern

Die Karte auf der Kontaktseite ist ein Bild im Projekt, kein eingebetteter
Dienst. Dadurch ist sie sofort sichtbar, es geht keine Anfrage an einen
fremden Server, und die Seite bleibt ohne Cookie-Banner. Der Klick führt
nach Google Maps.

```bash
python3 tools/make-map.py
```

Das Skript liest die Koordinaten aus `RESTAURANT.coords` in `app.js`, lädt
die Kacheln von OpenStreetMap, setzt den Marker und schreibt
`assets/img/karte.jpg`. Nötig nur, wenn sich die Adresse ändert.

Die Namensnennung „Kartendaten © OpenStreetMap-Mitwirkende" steht unter der
Karte und muss dort bleiben – sie ist Lizenzbedingung.

---

## QR-Code

Für Aufsteller auf dem Tisch, die Speisekarte oder ein Schaufenster:

```bash
python3 tools/make-qr.py                                      # → fuku.lu
python3 tools/make-qr.py https://beispiel.lu --name vorschau  # anderes Ziel
```

Je Ziel entstehen drei Dateien in `assets/img/`:

| Datei | Wofür |
| --- | --- |
| `qr-<name>.svg` | Druck – verlustfrei auf jede Grösse skalierbar |
| `qr-<name>.png` | Bildschirm, soziale Netzwerke (1200 px) |
| `qr-<name>-karte.png` | fertiger Aufsteller mit Logo, Adresse und Hinweis |

Die Fehlerkorrektur steht auf Stufe H (30 %), damit der Code auch mit
Kratzern oder Fettflecken noch gelesen wird.

**Das Skript prüft sich selbst:** Nach dem Erzeugen liest es den Code wieder
ein und vergleicht ihn mit der Adresse. Stimmt etwas nicht, wird nichts
gespeichert. Erzeugt wird der Code vom QR-Generator, der in macOS eingebaut
ist – dafür braucht es die Xcode-Kommandozeilenwerkzeuge
(`xcode-select --install`).

Für den Druck immer die **SVG-Datei** verwenden. Mindestens 2 cm Kantenlänge,
und den weissen Rand ringsum stehen lassen – ohne ihn finden viele Kameras
den Code nicht.

---

## Sprachen

Deutsch, Französisch, Englisch und Niederländisch. Die Oberfläche ist
vollständig übersetzt, die **Gerichtnamen bleiben französisch** – so stehen
sie auf der Karte, im Restaurant und auf der Rechnung.

Die Sprache richtet sich nach der Browsereinstellung und lässt sich oben
rechts umschalten; die Wahl wird im Browser gemerkt. Preise werden je Sprache
korrekt formatiert (`15,80 €` / `€15.80`).

Neue Texte in `assets/js/i18n.js` in **allen vier** Sprachblöcken ergänzen,
danach `node tools/check-i18n.mjs` ausführen.

---

## Datenschutz

- Schriften sind selbst gehostet, keine Google Fonts, kein CDN
- keine Analyse-, Tracking- oder Werbedienste
- der Warenkorb liegt nur lokal im Browser (`localStorage`)
- die Karte auf der Kontaktseite ist ein Bild vom eigenen Server; erst der Klick öffnet Google Maps
- damit ist kein Cookie-Banner nötig, solange in WordPress nichts Weiteres läuft

Reservierungsdaten sind personenbezogen. Sie liegen in `_reservierungen/`
und in den Postfächern. Für die Aufbewahrung gilt: Was nicht mehr gebraucht
wird, sollte gelöscht werden – die CSV-Dateien sind nach Monaten getrennt,
alte Dateien lassen sich also einfach entfernen.

---

## Vorschau auf GitHub Pages

Zum Abstimmen liegt die Seite unter:

| Fassung | Adresse |
| --- | --- |
| **Übersicht zum Auswählen** | https://nave-lu.github.io/fuku-website/versionen.html |
| Erstes Design | https://nave-lu.github.io/fuku-website/ |
| Neues Design | https://nave-lu.github.io/fuku-website/neu/ |
| Kopfbereich-Varianten | `…/neu/?option=original`, `dampf`, `1` bis `5` (Umschalter unten auf der Seite) |

Lokal mit funktionierender Reservierung: siehe „Lokal testen mit PHP“.

Quelle ist der `main`-Branch dieses Repositories. Jeder `git push` erneuert die
Vorschau nach etwa einer Minute von selbst.

Was dort **nicht** funktioniert, weil GitHub Pages nur statische Dateien
ausliefert und kein PHP ausführt:

- **Das Reservierungsformular sendet nicht.** Es lässt sich vollständig
  bedienen und prüft alle Eingaben; beim Absenden erscheint der Hinweis mit
  der vorbereiteten E-Mail. Das ist dasselbe Verhalten wie später bei einem
  Serverausfall – der Weg ist also mitgetestet, nur eben nicht der Versand.
- **Der Checkout springt zu `fuku.lu`.** Die WooCommerce-Anbindung braucht
  dieselbe Domain.
- **Die Speisekarte gleicht sich nicht mehr ab.** Der Abgleich läuft nur noch
  auf dem Server von fuku.lu; die Vorschau zeigt den Stand der letzten
  `data/menu.json` im Repository.

Das alles funktioniert erst, wenn die Dateien auf dem Hoster von fuku.lu liegen.

`robots.txt` sperrt die Vorschau für Suchmaschinen aus, damit sie der echten
Seite keine Konkurrenz macht. `tools/paket.sh` lässt sie deshalb weg: Sie
darf **nie** auf fuku.lu hochgeladen werden, sonst verschwindet die Website
aus Google.

---

## Veröffentlichen

Die neue Website liegt im selben Ordner wie WordPress (`public_html`).
WordPress wird **nicht** verschoben und nicht verändert, die neuen Seiten
übernehmen nur die Startadresse und ihre eigenen Adressen:

| Adresse | Wer antwortet |
| --- | --- |
| `/`, `/bestellen`, `/reservieren`, `/kontakt`, `/impressum`, `/datenschutz`, `/cookies` | die neuen Seiten |
| `/checkout/`, `/cart/`, `/my-account/`, `/wp-json/`, `/wp-admin/` | WordPress |
| `/?wc-ajax=…`, `/?wc-api=…`, `/?s=…`, POST an `/`, Customizer-Vorschau | WordPress (Kasse, Zahlungsanbieter, Suche) |
| `/menu/`, `/shop/`, `/product/…`, `/reservations/`, `/contact/` … | Weiterleitung (301) auf die neuen Seiten |
| alle übrigen alten Seiten | WordPress |

Dauer: etwa 45 Minuten. Am besten an einem Montag (Ruhetag), dann bestellt
niemand gerade.

> **Tipp:** hPanel für diese Sitzung auf Englisch stellen (Profilbild oben
> rechts → Sprache). Die Bezeichnungen unten stammen aus der englischen
> Oberfläche; die deutschen Namen der Hostinger-Menüs sind nicht überall
> gleich. WordPress-Bezeichnungen stehen auf Deutsch, wie im WP-Admin.

Im **französischen hPanel** (so ist es bei fuku.lu eingestellt, am
6.12.2026 geprüft) heissen die Stellen so. Jede Seite lässt sich auch
direkt über die Adresse öffnen:

| Schritt | Französisch | Direkte Adresse |
| --- | --- | --- |
| 2 Sichern | Sites web → fuku.lu **Gérer le site** → Fichiers → **Sauvegardes** → „Sauvegardes manuelles“ | `hpanel.hostinger.com/websites/fuku.lu/files/backups` |
| 3, 4 Dateien | Fichiers → **Gestionnaire de fichiers** → **Accéder aux fichiers de fuku.lu** (öffnet den „File Browser“ in neuem Tab) | `hpanel.hostinger.com/websites/fuku.lu/files/file-manager` |
| 5 WordPress-Cache leeren | WordPress → **Aperçu** → Abschnitt „Vider le cache“ → **Vider le cache** (ohne Anmeldung im WP-Admin) | `hpanel.hostinger.com/websites/fuku.lu/wordpress/dashboard` |
| 5 CDN leeren | Performances → **CDN** → Zeile fuku.lu → **Vider le cache** | `hpanel.hostinger.com/websites/fuku.lu/performance/cdn` |
| 6 Cronjob | Avancé → **Tâches Cron** → Typ **PHP** → „Commande à exécuter“ → **Enregistrer** | `hpanel.hostinger.com/websites/fuku.lu/advanced/cron-jobs` |

Bei fuku.lu ist `public_html` eine Verknüpfung auf
`domains/fuku.lu/public_html`. Im Cronjob also hinter dem grauen
`/usr/bin/php /home/u…/` eintragen: `domains/fuku.lu/public_html/menu-abgleich.php`.
Sauvegarde manuelle geht nur einmal in 24 Stunden. Steht dort „Vous avez
déjà créé une sauvegarde manuelle“, gibt es schon eine aktuelle. Dann
reicht der Download der `.htaccess`.

### 1. Paket bauen (am Mac, im Projektordner)

```bash
bash tools/paket.sh
```

Es entstehen zwei Dateien im Projektordner:

- `fuku-upload.zip` – die Website (ca. 1,2 MB, 59 Dateien)
- `fuku-htaccess-block.txt` – die Regeln für die `.htaccess` auf dem Server

Das Skript bricht ab, wenn ein Link, eine Übersetzung, die Konfiguration
oder eine PHP-Datei nicht stimmt. Nur weitermachen, wenn am Ende
„✓ fuku-upload.zip“ steht.

### 2. Sichern

1. **hpanel.hostinger.com** → oben **Websites** → bei *fuku.lu* auf
   **Manage** (Website verwalten).
2. Linke Leiste **Files → Backups** → Tab **Manage backups** → Karte
   **Manual backups** → **Create backup** → **Continue**.
   Geht nur ab dem Business-Tarif und höchstens einmal in 24 Stunden.
   Steht dort „Locked“, reicht der nächste Punkt.
3. Linke Leiste **Files → File Manager** → Ordner **`public_html`**
   doppelklicken → Rechtsklick auf **`.htaccess`** → **Download**. Die Datei
   auf dem Mac als `htaccess-alt.txt` aufheben. Damit lässt sich jederzeit
   zurück (siehe „Zurück zum alten Stand“).

Im **File Browser** (siehe Schritt 4, Variante „File Browser“) geht die
Sicherung ohne Download: `.htaccess` anklicken → oben **Copy** → **COPY** →
**Rename all files (create a copy)**. Die Kopie heisst dann `(1).htaccess`:
anklicken → Stift (**Rename**) → `.htaccess-vor-fuku`. Der Punkt am Anfang
ist wichtig, sonst kann jeder die Datei im Browser abrufen.

Den Pfad oben im Dateimanager notieren. Er endet normalerweise auf
`domains/fuku.lu/public_html`, bei älteren Konten direkt auf `public_html`.
Er wird in Schritt 6 gebraucht.

### 3. Regeln in die `.htaccess` einfügen

Zuerst die Regeln, dann die Dateien: So bleibt die alte Startseite stehen,
bis die neuen Dateien da sind, und die Kasse funktioniert in jedem Moment.

1. Im **File Manager** in `public_html` die Datei **`.htaccess`**
   doppelklicken. Der Editor öffnet sich.
2. Die Zeile **`# BEGIN WordPress`** suchen. Den Cursor an den Anfang dieser
   Zeile setzen und einmal **Enter** drücken.
3. In die neue Leerzeile den **ganzen Inhalt** von `fuku-htaccess-block.txt`
   einfügen, von `# BEGIN Fuku` bis `# END Fuku`.
4. Alles andere unverändert lassen: oben die Blöcke von LiteSpeed
   (`# BEGIN LSCACHE` …, `# BEGIN NON_LSCACHE` …), darunter
   `# BEGIN WordPress` … `# END WordPress`.
5. Speichern:
   - **Neuer Dateimanager** (oben rechts ein Knopf **Deploy**): auf
     **Deploy** klicken. Erst dann ist die Änderung aktiv; Cmd+S speichert
     hier nicht. Die Zahl neben „Deploy“ verschwindet danach.
   - **Alter Dateimanager** (kein Deploy-Knopf): Disketten-Symbol **Save**.
6. Kurz prüfen: `https://fuku.lu/` zeigt noch die **alte** Startseite (richtig
   so), `https://fuku.lu/wp-admin/` öffnet WordPress. Kommt „500 Internal
   Server Error“: `.htaccess` wieder öffnen, den Block von `# BEGIN Fuku` bis
   `# END Fuku` löschen, speichern, und den eingefügten Text mit
   `fuku-htaccess-block.txt` vergleichen (meist fehlt beim Kopieren ein
   Stück am Anfang oder Ende).

Im **File Browser**: `.htaccess` doppelklicken, Block einfügen, oben rechts
das Disketten-Symbol (Save). Vorsicht beim Suchen: Der Block selbst nennt
„# BEGIN WordPress“ in einem Kommentar – eingefügt wird über der Zeile, die
nur aus `# BEGIN WordPress` besteht.

Fragt der neue Dateimanager „Keep server version / Replace server version“,
hat LiteSpeed die Datei in der Zwischenzeit selbst geändert: **Keep server
version** wählen und den Block noch einmal einfügen.

### 4. Website hochladen und entpacken

1. Im **File Manager** in `public_html` oben **Upload → Upload files**.
   Prüfen, dass bei „To“ `public_html` steht. `fuku-upload.zip` auswählen.
   Fragt er nach einer vorhandenen Datei: **Replace**. Warten, bis der
   Upload fertig ist, vorher die Seite nicht verlassen.
2. Rechtsklick auf **`fuku-upload.zip`** → **Extract to** → **Here,
   replacing existing files** → **Extract and replace**.
   - Nicht „Here“ allein und nicht „Select folder…“ wählen: Beides legt
     einen Unterordner an.
   - Im alten Dateimanager: Rechtsklick → **Extract**, als Ziel
     `public_html` bzw. `.` angeben und „Overwrite existing files“
     anhaken. Landen die Dateien trotzdem in einem Unterordner
     `fuku-upload`: diesen öffnen, alles markieren, **Move** nach
     `public_html`, den leeren Ordner löschen.
3. Prüfen: In `public_html` liegen jetzt **direkt** `index.html`,
   `bestellen.html`, `reservieren.html`, `kontakt.html`, `impressum.html`,
   `datenschutz.html`, `cookies.html`, `sitemap.xml`, `reservierung.php`,
   `reservierung-antwort.php`, `menu-abgleich.php` und die Ordner `assets`,
   `data`, `_reservierungen` – neben `wp-admin`, `wp-content`, `index.php`
   und `.htaccess` von WordPress.
4. Rechtsklick auf **`fuku-upload.zip`** → **Delete**. Sonst kann jeder die
   ZIP herunterladen.

**Variante „File Browser“** (öffnet sich in einem neuen Tab unter
`srv…-files.hstgr.io`, französisches hPanel: **Fichiers → Gestionnaire de
fichiers → Accéder aux fichiers de fuku.lu**). So auf testss.store erprobt:

1. Ordner **`public_html`** öffnen → oben rechts Pfeil nach oben
   (**Upload**) → `fuku-upload.zip` wählen.
2. ZIP anklicken → oben **Extract**. Das Feld „Choose folder name“ darf
   nicht leer sein: **`fuku-neu`** eintragen, **Overwrite existing files**
   anhaken, mit der Maus auf **EXTRACT** klicken (nicht Enter drücken –
   dabei fehlten einmal Dateien).
3. Ordner `fuku-neu` öffnen und zählen: 7 HTML-Dateien, 3 PHP-Dateien
   (`reservierung.php`, `reservierung-antwort.php`, `menu-abgleich.php`),
   beim Livegang zusätzlich `sitemap.xml`, dazu die Ordner `assets`, `data`,
   `_reservierungen`. Fehlt etwas: Schritt 2 wiederholen.
4. Mit Cmd+A alles markieren.
   - **Erstes Hochladen (Livegang):** alles markiert lassen.
   - **Spätere Updates:** `_reservierungen` und `data` mit Cmd+Klick
     abwählen. In `_reservierungen` liegen die Reservierungen, in `data`
     die Speisekarte und der Banner vom Server.
5. Oben das Pfeil-Symbol (**Move**) → in der Liste **`..`** doppelklicken
   (unten steht dann „/files/public_html/“) → **MOVE** → **Replace all
   files in destination folder**.
6. Aufräumen: Der File Browser behält den alten Ordner als
   **`assets.1234`** (Zahl beliebig). Diesen, den leeren Ordner `fuku-neu`
   und die ZIP markieren → Papierkorb-Symbol → Haken **„Skip trash bin“
   entfernen** → **DELETE**. Dann liegen sie im Papierkorb (links **Trash
   bin**) und lassen sich zurückholen.

Bilder (JPG/PNG) liefert das Hostinger-CDN neu komprimiert aus. Das ist
gewollt, die Bilder sind nur kleiner, nicht kaputt.

Ab jetzt antwortet die neue Startseite. Zwischenspeicher zeigen aber evtl.
noch die alte, darum gleich weiter mit Schritt 5.

### 5. Zwischenspeicher leeren

Wichtig, nicht überspringen: LiteSpeed merkt sich auch die Antwort „Seite
nicht gefunden“ für Adressen, die vor dem Hochladen schon einmal aufgerufen
wurden. Bei der Generalprobe auf testss.store zeigte
`/menu-abgleich.php` deshalb weiter eine WordPress-404-Seite, bis der Cache
geleert war.

In dieser Reihenfolge:

1. **hPanel** → **WordPress → Aperçu** → **Vider le cache** (englisch:
   *WordPress → Overview → Clear cache*). Das leert den LiteSpeed-Cache,
   ohne dass man sich im WP-Admin anmelden muss. Oder im
   **WP-Admin** (`https://fuku.lu/wp-admin/`): oben in der schwarzen Leiste
   mit der Maus auf das **LiteSpeed-Symbol** → **Alle Seiten-Caches leeren**
   (in „Deutsch (Sie)“: **Alles beseitigen**; englisch: *Purge All*).
   Alternativ linkes Menü **LiteSpeed Cache → Toolbox** → Tab
   **Bereinigen** → **Purge All**.
2. **hPanel** → linke Leiste **Performance → CDN** → Abschnitt „CDN
   status“ → **Flush cache**. Wirkt nach wenigen Sekunden.
3. **Privates Fenster** öffnen, `https://fuku.lu/` laden: Die neue Startseite
   mit der Fotowand erscheint. Ist es noch die alte: hPanel → **Advanced →
   Cache Manager** → **Purge all**, danach noch einmal **Flush cache** im CDN.

### 6. Cronjob für die Speisekarte anlegen

Damit Änderungen aus WooCommerce (Preise, Gerichte, Fotos, Mittagsmenü)
von selbst auf die Website kommen.

1. hPanel → linke Leiste **Advanced → Cron Jobs**.
2. Bei „Create a New Cron Job“ als Typ **PHP** wählen.
3. Im Feld **Command to Run** steht vorne grau und fest
   `/usr/bin/php /home/u…/`. Dahinter nur den Rest eintippen:
   - Pfad aus Schritt 2 endet auf `domains/fuku.lu/public_html`:
     `domains/fuku.lu/public_html/menu-abgleich.php`
   - Pfad endet direkt auf `/home/u…/public_html`:
     `public_html/menu-abgleich.php`
   - Endet das graue Feld schon auf `…/domains/fuku.lu/`: nur
     `public_html/menu-abgleich.php`
4. Zeit: **Minute** `*/15` (bzw. „Every 15 minutes“, falls angeboten),
   **Hour**, **Day**, **Month**, **Weekday** jeweils „Every … (*)“.
   **Save**.
5. In der Liste darunter muss in der Spalte „Time“ `*/15 * * * *` stehen.
6. Jetzt einmal von Hand abgleichen: `https://fuku.lu/menu-abgleich.php`
   im Browser öffnen. Die Seite meldet z. B. „Speisekarte ist aktuell“
   oder wie viele Gerichte geschrieben wurden.
7. Nach 15 Minuten in der Liste beim Job **View Output** öffnen. Dort steht
   eine Zeile mit Datum und dem Ergebnis. Steht dort „Could not open input
   file“, stimmt der Pfad nicht: Job löschen (ändern geht nicht) und mit
   der anderen Variante aus Punkt 3 neu anlegen. Sicherer Ausweg: Typ
   **Custom** mit dem vollen Befehl
   `/usr/bin/php /home/uXXXXXXXXX/domains/fuku.lu/public_html/menu-abgleich.php`
   (die u-Nummer steht unter **Files → FTP Accounts**).

### 7. Kasse im neuen Look und Menü (WP-Admin)

So am 7.12.2026 auf testss.store (Kopie von fuku.lu) durchgespielt.

**WP-Admin öffnen:** `/wp-admin/` führt auf eine 404-Seite, weil ein
Sicherheits-Plugin die Anmeldung versteckt. Stattdessen hPanel →
**WordPress → Aperçu** → etwas nach unten scrollen → rechts im Kasten
„Modifier le site web“ → **Admin WordPress**. Hostinger meldet dich direkt
an, ohne Passwort. Der WP-Admin ist auf Englisch.

1. Diese Adresse öffnen – das ist **Appearance → Customize**, gleich mit dem
   Warenkorb in der Vorschau:
   `https://fuku.lu/wp-admin/customize.php?url=https://fuku.lu/cart/`
2. Links ganz unten **Additional CSS**. Das vorhandene CSS (ein paar Zeilen
   für die Footer-Icons) stehen lassen. Den **kompletten Inhalt** von
   `wordpress/kasse.css` **darüber** einfügen, sodass die Zeile `@import …`
   ganz oben steht → oben **Publish**.
3. **Appearance → Menus** → oben **create a new menu** → Name „Fuku neu“,
   bei „Menu location“ **Header Menu 1** und **Mobile Menu** anhaken →
   **Create Menu**. Dann links **Custom Links** aufklappen und nacheinander
   anlegen (URL, Link Text → **Add to Menu**):

   | URL | Link Text | wird auf DE / FR / NL zu |
   | --- | --- | --- |
   | `/` | `Home page` | Startseite / Page d'accueil / Startpagina |
   | `/bestellen` | `Menu & Order` | Speisekarte & Bestellung / Menu et commande / Menukaart & Bestellen |
   | `/reservieren` | `Reservations` | Reservierungen / Réservations / Reserveringen |
   | `/kontakt` | `Contact` | Kontakt / Contact / Contact |

   → **Save Menu**. Das alte „Main Menu“ bleibt unverändert erhalten. Zurück
   geht es, indem man dort die beiden Haken wieder setzt.

   **Die Texte englisch eintragen.** GTranslate übersetzt den Shop aus dem
   Englischen. Deutsche Wörter würden falsch übersetzt: Aus „Cammander“
   wurde so „Kommandant“, aus „Home“ wurde „Heim“.
4. **Kopfleiste in einer Zeile wie auf der Website:** **Appearance →
   Customize → Header**. Im Header-Bild unten:
   - Desktop: aus der oberen und mittleren Zeile Suche, Social-Icons und
     Konto entfernen (Element anklicken → Papierkorb), dann in der
     **unteren Zeile** (Bottom Row) links das Logo, rechts Menü, Warenkorb,
     Konto und Knopf. Nur die untere Zeile bleibt beim Scrollen oben
     stehen (Sticky), deshalb alles dort hinein.
   - Mobil (Symbol Handy unten links): untere Zeile links Logo, rechts
     Warenkorb und Menü-Knopf.
   → **Publish**. Die Sprachflagge von GTranslate blendet `kasse.css` aus;
   die Sprache kommt von der Website mit.
5. Den orangen Knopf oben rechts ändern: wieder **Appearance → Customize**
   → **Header** → im Header-Bild auf den Knopf klicken → Text `Order now`
   (wird „Jetzt bestellen“ / „Commandez maintenant“ / „Bestel nu“), Link
   `/bestellen` → **Publish**.
6. **Footer wie auf der Website:** **Appearance → Widgets** →
   „Footer Widget Area 1“ aufklappen. Die beiden vorhandenen Blöcke
   (Restaurant-Guru-Abzeichen 2023/2024) über die drei Punkte → **Remove**
   entfernen; sie landen unter „Inactive widgets“ und lassen sich von dort
   zurückholen. Dann **+** → Block **Custom HTML** → den kompletten Inhalt von
   `wordpress/footer.html` hineinkopieren → **Update**. Danach
   **Appearance → Customize → Footer**: in der mittleren Zeile nur
   „Widget Area 1“ stehen lassen (Widget Area 2 bis 4 herausziehen) und in
   der unteren Zeile „Copyright“ entfernen → **Publish**. So lädt der Shop
   die alten Guru-Skripte nicht mehr mit. Die Widgets selbst bleiben
   erhalten.
   Achtung: Wird „Footer Widget Area 1“ ganz leer, setzt Blocksy von selbst
   ein Beispiel-Widget „Meet Tasty“ hinein. Dann dieses entfernen und den
   Custom-HTML-Block wieder hineinlegen.
   Der Block bringt auch das rote Hinweis-Band (Betriebsferien) in den Shop,
   aus derselben Quelle wie auf der Website, und baut das **Handy-Menü** wie
   auf der Website: Startseite, Karte & Bestellen, Reservieren, Kontakt,
   darunter **Mein Konto** (angemeldet: Bestellungen, Kontodaten, Adressen,
   Abmelden; sonst „Anmelden oder registrieren“), Sprachwahl und „Jetzt
   bestellen“. Die Texte stehen im Block in allen vier Sprachen; die
   Sprachwahl gilt danach auch auf der Website. Ausserdem zeigt er im
   Kundenkonto die Bestellungen als Karten („Bestellung #…“, Status,
   „Ansehen“) in der Sprache des Gastes und hat ein Sicherheitsnetz für die
   Anmeldung: Bleibt die Anmeldemaske leer (Skript von „Easy Login“ nicht
   gelaufen), lädt die Seite einmal neu.
7. **Weihnachts-Popup aus:** **Hustle → Pop-ups** → beim veröffentlichten
   Popup „Chrismas“ auf das Zahnrad → **Unpublish**. Den Hinweis übernimmt
   ab jetzt das rote Band (siehe „Hinweis-Banner“ oben).
8. Kopfleiste wie auf der Website (Schrift, roter Strich, Einkaufstasche,
   Konto-Symbol, heller Aufklapp-Warenkorb, Handy-Menü), Logo ohne weissen
   Kasten und die Zahlungsarten als Karten kommen allein aus `kasse.css`.
   „Home page“ ist oben am Desktop ausgeblendet, weil das Logo zur
   Startseite führt. Am Handy ersetzt der Footer-Block (Punkt 6) die
   Einträge des WordPress-Menüs durch das Menü der Website.
9. **LiteSpeed Cache → Toolbox → Purge All**, sonst sehen Besucher noch die
   alten Seiten.
10. Danach auf `https://fuku.lu/bestellen` die Sprache wählen, ein Gericht
   in den Warenkorb legen und **Zur Kasse** drücken: Warenkorb und Kasse
   müssen in dieser Sprache erscheinen.

Rückgängig: den eingefügten Block unter „Additional CSS“ wieder löschen,
im Footer-Builder Widget Area 2 bis 4 und Copyright wieder einsetzen,
den Custom-HTML-Block im Footer entfernen und die beiden Guru-Blöcke aus
„Inactive widgets“ zurück in „Footer Widget Area 1“ ziehen, das Popup in
Hustle wieder veröffentlichen, im Header die Elemente wieder wie vorher anordnen (oben Suche, Mitte Logo,
Konto; unten Social-Icons, Menü, Warenkorb, Knopf),
unter **Menus → Manage Locations** wieder „Main Menu“ wählen, Knopftext
zurück auf `Cammander` mit Link `/menu/`.

### 8. E-Mail-Versand prüfen (hPanel)

Reservierungen gehen an `info@fuku.lu` und werden von dort verschickt.

1. hPanel → oben **Emails** → E-Mail-Tarif von *fuku.lu* → **Mailboxes**:
   `info@fuku.lu` muss in der Liste stehen.
2. Im selben Bereich **Domain settings**: MX, SPF, DKIM und DMARC sollen
   als verbunden (grün) angezeigt sein. Fehlt etwas und liegt das DNS bei
   Hostinger: **Connect automatically**.
3. Empfohlen, damit Mails nicht im Spam landen: in WordPress das Plugin
   **WP Mail SMTP** installieren (**Plugins → Installieren**) und dort
   „Other SMTP“ mit `smtp.hostinger.com`, Port 465, SSL, Benutzer
   `info@fuku.lu` einrichten. Das Passwort des Postfachs trägst du selbst
   ein. Die Reservierung nutzt diese Einstellung automatisch, die
   WooCommerce-Mails auch.

### 9. Alles prüfen

Im **privaten Fenster**, am Computer und am Handy:

| Adresse | Erwartet |
| --- | --- |
| `https://fuku.lu/` | neue Startseite mit Fotowand, Sprachwahl DE/FR/EN/NL |
| `https://www.fuku.lu/` | springt auf `https://fuku.lu/` |
| `https://fuku.lu/menu/`, `/shop/` | springt auf `/bestellen` |
| `https://fuku.lu/reservations/`, `/contact/` | springt auf `/reservieren` bzw. `/kontakt` |
| `https://fuku.lu/bestellen/` | springt auf `/bestellen` |
| `https://fuku.lu/wp-admin/`, `/my-account/` | WordPress wie bisher |
| `https://fuku.lu/_reservierungen/` | „Forbidden“ (gesperrt, richtig so) |
| `https://fuku.lu/sitemap.xml` | Liste der neuen Seiten |

Im Terminal am Mac:

```bash
curl -sI https://fuku.lu/ | grep -iE "^(HTTP|cache-control|x-litespeed-cache)"
```

Erwartet: `HTTP/2 200` und `cache-control: no-cache, must-revalidate`,
**keine** Zeile `x-litespeed-cache` (die Startseite ist jetzt eine
statische Datei).

```bash
curl -s -o /dev/null -w "%{content_type}\n" "https://fuku.lu/?wc-ajax=get_refreshed_fragments"
```

Erwartet: `application/json` – die Kasse erreicht WordPress weiterhin.
Steht dort `text/html`, fehlt der `.htaccess`-Block oder steht an der
falschen Stelle.

```bash
curl -sI https://fuku.lu/data/menu.json | grep -iE "^(HTTP|cache-control)"
```

Erwartet: `cache-control: no-cache, must-revalidate` – neue Preise kommen
sofort an. Dasselbe für den Banner:

```bash
curl -sI https://fuku.lu/data/banner.json | grep -iE "^(HTTP|cache-control)"
```

Erwartet: `HTTP/2 200` und `cache-control: no-cache, must-revalidate`.
Steht dort `max-age=604800`, ist noch der alte Block in der `.htaccess`:
die Zeile `<FilesMatch "^menu\.json$">` durch
`<FilesMatch "^(menu|banner)\.json$">` ersetzen. Sonst sehen Besucher einen
geänderten Banner erst nach Tagen.

Dann die beiden echten Abläufe:

- **Testbestellung:** `/bestellen` → ein Gericht in den Warenkorb →
  **Zur Kasse** → anmelden → Abholzeit wählen → bestellen. Die
  Bestellbestätigung muss per Mail kommen. Danach in **WooCommerce →
  Bestellungen** die Bestellung öffnen und auf **Storniert** setzen.
- **Testreservierung:** `/reservieren` → Termin nächste Woche, eigene
  E-Mail-Adresse. `info@fuku.lu` bekommt „New table reservation“ (auch im
  Spam-Ordner nachsehen), du die Eingangsbestätigung. In der Mail ans
  Restaurant **Decline** → Nachricht „Test“ → absenden. Die Absage kommt
  bei dir an.

### 10. Aufräumen in WordPress

- **Seiten** → „Aperçu Nouveau Design“ → **In den Papierkorb**. Die Adresse
  leitet schon auf die Startseite weiter.
- Die alte Reservierungsseite `/reservations/` (WPForms) wird nicht mehr
  erreicht; das Formular-Plugin kann bei Gelegenheit deaktiviert werden.
- Tippfehler im Katalog korrigieren (siehe „Offene Punkte“), danach
  `https://fuku.lu/menu-abgleich.php` öffnen.
- **Anmeldung an der Kasse bleibt Pflicht** (Wunsch des Restaurants).
  Wer bestellt, meldet sich an oder registriert sich; der Warenkorb von
  der Website bleibt dabei erhalten. Unter **WooCommerce → Einstellungen →
  Konten und Datenschutz** das Häkchen **„Bezahlen als Gast“ aktivieren**
  also **nicht** setzen.

### Zurück zum alten Stand

Falls nach dem Livegang etwas Grundlegendes nicht stimmt:

1. **File Manager** → `public_html` → `.htaccess` öffnen, den Block von
   `# BEGIN Fuku` bis `# END Fuku` löschen → **Deploy** (bzw. Save).
   Oder den Inhalt von `htaccess-alt.txt` aus Schritt 2 komplett einsetzen.
2. `index.html` in `public_html` umbenennen (z. B. in `index-neu.html`).
   Dann antwortet unter `/` wieder WordPress.
3. Zwischenspeicher leeren wie in Schritt 5.

Ein Hostinger-Backup aus Schritt 2 lässt sich unter **Files → Backups** →
Tab **Restore and download** zurückspielen. Das überschreibt aber alle
Dateien, und wer die Datenbank mit zurückspielt, verliert auch die
Bestellungen seit dem Backup – nur im Notfall.

### Später: Änderungen an der Website hochladen

1. Änderungen in `neu/` machen. Bei geänderten CSS- oder JS-Dateien die
   Versionsnummer `?v=…` in allen HTML-Dateien hochzählen, sonst
   zeigen Browser bis zu einer Stunde die alte Fassung.
2. `bash tools/paket.sh`, dann Schritt 4 (hochladen, entpacken mit
   „replacing existing files“, ZIP löschen) und Schritt 5 (Zwischenspeicher).
   Im File Browser dabei `_reservierungen` und `data` **nicht** mit
   verschieben (siehe Variante „File Browser“, Punkt 4).
3. Die `.htaccess` muss dafür **nicht** noch einmal angefasst werden.
4. Einzelne Dateien statt der ZIP hochladen? Dann immer **aus der ZIP**
   (nicht direkt aus `neu/` – dort stecken noch die Vorschau-Teile der
   Startseite), **zuerst die JS-Dateien, danach die HTML-Dateien**, und
   am Ende das **CDN leeren** (Schritt 5). Sonst kann das Hostinger-CDN
   unter der neuen Versionsnummer noch eine alte JS-Datei festhalten –
   bei der Generalprobe am 7.12.2026 so passiert.

Änderungen an Gerichten, Preisen und Fotos macht das Restaurant weiter in
WooCommerce. Sie erscheinen nach spätestens 15 Minuten, sofort nach Aufruf
von `https://fuku.lu/menu-abgleich.php`.

### Hintergrund zu den Regeln

Speichert jemand in WordPress die Permalinks neu (**Einstellungen →
Permalinks → Änderungen speichern**), erneuert WordPress nur den Block
zwischen `BEGIN WordPress` und `END WordPress`; LiteSpeed erneuert nur
seine eigenen Blöcke. Der Block `BEGIN Fuku` bleibt stehen.

Die Weiterleitung von `/` an WordPress bei bestimmten Parametern ist
wichtig: WooCommerce schickt während der Kasse Anfragen an `/?wc-ajax=…`,
Zahlungsanbieter melden Zahlungen an `/?wc-api=…`. Würde dort die
statische Startseite antworten, bliebe die Bestellung beim Bezahlen hängen.
Werbe-Parameter wie `?fbclid=` oder `?utm_source=` zeigen weiterhin die
neue Startseite.

`robots.txt` aus dem Projekt ist **nicht** im Paket: Sie sperrt nur die
Vorschau auf GitHub Pages für Suchmaschinen. Auf fuku.lu liefert WordPress
(AIOSEO) weiter seine eigene. Die `sitemap.xml` aus dem Paket ersetzt die
von AIOSEO unter derselben Adresse und listet die neuen Seiten.
