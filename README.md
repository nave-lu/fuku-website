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
tools/              check-i18n.mjs · check-config.mjs · make-map.py
                    make-qr.py · dev-server.py · paket.sh (Upload-ZIP)

neu/                Neues Design (Arbeitskopie, kommt beim Livegang
                    per tools/paket.sh neu ins Hauptverzeichnis)

.htaccess           Header, saubere URLs und WordPress-Regeln (Apache/LiteSpeed)
_headers            Dasselbe für Netlify / Cloudflare Pages
```

---

## Speisekarte aktualisieren

Gerichte, Preise, Fotos und das Mittagsmenü werden weiterhin **im
WordPress-Backend** gepflegt. Die Website übernimmt Änderungen von selbst,
und zwar vollständig auf dem Server von fuku.lu, ohne GitHub oder andere
fremde Dienste:

- **Automatisch:** Cronjob in Hostinger (hPanel → Erweitert → Cron-Jobs),
  Typ **PHP**, Befehl `public_html/menu-abgleich.php`, alle 15 Minuten.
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

1. `GET /wp-json/wc/store/v1/cart` – holt Nonce und Cart-Token
2. `DELETE /wp-json/wc/store/v1/cart/items` – leert einen alten Serverwarenkorb
3. `POST /wp-json/wc/store/v1/cart/add-item` je Position
4. Weiterleitung auf `/checkout/`

Ab da führt WooCommerce: Lieferung oder Abholung, Zeitfenster, Zahlung und
Bestätigungsmail bleiben unverändert.

**Wichtig für den Livegang:** Die Seite muss unter derselben Domain wie
WordPress laufen (`fuku.lu`). Nur dann gelten Session-Cookie und Nonce. Liegt
WordPress in einem Unterverzeichnis oder auf einer anderen Domain, kann das
Attribut `data-woo-origin` am `<body>` von `bestellen.html` gesetzt werden –
die fremde Domain muss dann CORS mit `credentials` erlauben.

Schlägt die Übertragung fehl, bleibt der Warenkorb erhalten und es erscheint
ein Hinweis mit der Möglichkeit, die Bestellung als vorbereitete E-Mail zu
senden. So geht keine Bestellung verloren.

### Der `/batch`-Endpunkt wird bewusst nicht verwendet

WooCommerce reicht den Nonce-Header nicht an die Teilanfragen von
`/wp-json/wc/store/v1/batch` weiter; jedes `add-item` darin scheitert mit
`401 woocommerce_rest_missing_nonce`. Die Positionen werden deshalb
nacheinander übertragen.

### Kasse im neuen Look

Warenkorb, Anmeldung, Kasse und Kundenkonto bleiben WordPress-Seiten
(Theme Blocksy). Damit sie zur neuen Website passen, gibt es
`wordpress/kasse.css`. Sie ändert nur das Aussehen, keine Funktion:
Farben, Schriften, runde Knöpfe, Karten für Warenkorb, Summen und
Kassenformular, die Anmeldemaske (Plugin Easy Login) und die Kopfleiste.

1. In WordPress **Design → Customizer → Zusätzliches CSS** öffnen.
2. Den kompletten Inhalt von `wordpress/kasse.css` einfügen und
   **Veröffentlichen**. Vorher vorhandenes CSS dort nicht löschen, sondern
   die neue Datei darunter setzen.
3. Die Schriften kommen über `@import url('/assets/fonts/fonts.css')` von
   der neuen Website. Die Datei muss also nach dem Hochladen der neuen Seiten
   eingefügt werden, sonst erscheinen Ersatzschriften.
4. **Menü in der Kopfleiste** (Design → Menüs, Hauptmenü): Einträge auf
   Startseite `/`, Karte & Bestellen `/bestellen`, Reservieren `/reservieren`
   und Kontakt `/kontakt` umstellen. Die alten Einträge („Kommandant“,
   Kategorien-Menü) entfernen. Namen wie „Heim“ oder „Panier“ entstehen,
   weil GTranslate die Menüwörter maschinell übersetzt. Nach dem Umstellen
   das Menü einmal in jeder Sprache ansehen.
5. **Prüfen:** `/cart/` mit einem Artikel, `/my-account/` abgemeldet,
   dann eine Testbestellung bis zur Zahlungsseite und zur
   Bestellbestätigung, jeweils am Computer und am Handy.

Rückgängig machen: den eingefügten Block im Customizer wieder löschen.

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
4. Eine E-Mail geht an `info@fuku.lu` (Antwortadresse ist der Gast), eine
   Eingangsbestätigung an den Gast – in dessen Sprache.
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
Seite keine Konkurrenz macht. **Diese Datei vor dem Umzug auf fuku.lu
ersatzlos löschen**, sonst verschwindet die Website aus Google.

---

## Veröffentlichen

Die Website liegt im selben Hauptverzeichnis wie WordPress. WordPress wird
dafür **nicht** verschoben, die neue `index.html` übernimmt nur die
Startadresse:

| Adresse | Wer antwortet |
| --- | --- |
| `/`, `/bestellen`, `/reservieren`, `/kontakt` | die neuen Seiten |
| `/checkout/`, `/cart/`, `/my-account/`, `/wp-json/`, `/wp-admin/` | WordPress |
| `/?wc-ajax=…`, `/?wc-api=…`, `/?s=…`, POST an `/` | WordPress (Kasse, Zahlungsanbieter, Suche) |
| alle übrigen alten Seiten (`/reservations/` …) | WordPress |

### Schritte

1. **Paket bauen:** `tools/paket.sh` (Design im Hauptverzeichnis) oder
   `tools/paket.sh neu` (neues Design aus `neu/`). Es entsteht
   `fuku-upload.zip` mit genau den Dateien für den Server, einschliesslich der
   versteckten `.htaccess`-Dateien. `robots.txt`, `README.md`, `tools/`,
   `.github/` und die Word-Datei sind bewusst nicht dabei.
2. **Sichern:** WordPress-Backup in hPanel anlegen und die bestehende
   `.htaccess` aus `public_html/` herunterladen.
3. **`.htaccess` vergleichen.** Die Datei aus diesem Projekt enthält den
   Standardblock `# BEGIN WordPress` bereits. Stehen in der alten Datei
   weitere Blöcke (z. B. von Plugins oder Hostinger), diese in die neue
   übernehmen. Fehlt der WordPress-Block, sind Kasse, Store API und Admin
   nicht mehr erreichbar.
4. **Hochladen:** `fuku-upload.zip` im Dateimanager nach `public_html/`
   hochladen und dort entpacken. WordPress bleibt unverändert liegen.
5. **Cronjob für die Speisekarte anlegen** (siehe „Speisekarte aktualisieren“).
6. **CDN-Cache leeren** (hPanel → Website → CDN), sonst sehen Besucher
   noch eine Weile die alte Startseite.
7. **Prüfen:** `fuku.lu/` zeigt die neue Startseite, `fuku.lu/wp-admin/` und
   `fuku.lu/my-account/` die gewohnten WordPress-Seiten, `fuku.lu/menu/`
   leitet auf `/bestellen` weiter. Danach eine Testbestellung bis zur
   Bestätigungsmail durchspielen und anschliessend in WooCommerce stornieren.
8. **Kasse anpassen:** `wordpress/kasse.css` im Customizer einfügen und das
   Menü umstellen (siehe „Kasse im neuen Look“).

Alte WordPress-Adressen leitet die `.htaccess` dauerhaft (301) weiter:
`/menu/`, `/shop/`, `/product/…` und `/product-category/…` → `/bestellen`,
`/reservations/` → `/reservieren`, `/contact/` → `/kontakt`,
`/privacy-policy/` → Datenschutz, `/cookie-policy/` → Cookie-Richtlinie.

Speichert jemand in WordPress die Permalinks neu, erneuert WordPress nur den
Block zwischen `BEGIN WordPress` und `END WordPress`; die Regeln für die neuen
Seiten darüber bleiben stehen.

Die Weiterleitung von `/` an WordPress bei bestimmten Parametern ist wichtig:
WooCommerce schickt während der Kasse Anfragen an `/?wc-ajax=…` und
Zahlungsanbieter melden Zahlungen an `/?wc-api=…`. Würde dort die statische
Startseite antworten, bliebe die Bestellung beim Bezahlen hängen.
Werbe-Parameter wie `?fbclid=` oder `?utm_source=` zeigen weiterhin die neue
Startseite.
