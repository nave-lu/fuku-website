<?php
/**
 * Restaurant Fuku – Endpunkt für Tischreservierungen
 * ---------------------------------------------------------------------
 * Nimmt das Formular von reservieren.html entgegen, prüft die Angaben
 * noch einmal serverseitig, schickt eine E-Mail ans Restaurant und eine
 * Eingangsbestätigung an den Gast. Zusätzlich wird jede Anfrage in eine
 * CSV-Datei geschrieben, damit nichts verloren geht, falls der Mailversand
 * einmal klemmt.
 *
 * Versand läuft über wp_mail(), sofern WordPress auf demselben Server
 * liegt – dann gilt automatisch dieselbe (funktionierende) Mail- bzw.
 * SMTP-Konfiguration wie für die bestehenden WooCommerce-Mails.
 */

declare(strict_types=1);

// Warnungen und Hinweise nie in die Antwort schreiben: Sie stünden vor dem
// JSON, der Browser könnte die Antwort nicht lesen und der Gast sähe einen
// Fehler, obwohl alles gespeichert wurde. Ins Fehlerprotokoll gehen sie weiter.
ini_set('display_errors', '0');

/* =====================================================================
   Einstellungen
   ===================================================================== */

/**
 * Empfängeradresse für neue Reservierungen.
 *
 * FUKU_TEST_EMPFAENGER setzt nur tools/testserver.sh (TEST_MAIL=…), damit
 * Testreservierungen an uns statt ans Restaurant gehen. Auf dem Server
 * gibt es die Variable nicht.
 */
define('EMPFAENGER', getenv('FUKU_TEST_EMPFAENGER') ?: 'info@fuku.lu');

/**
 * Absenderadresse. Muss ein bestehendes Postfach der Domain sein: Hostinger
 * verschickt sonst nicht, und fremde Adressen landen im Spam. info@fuku.lu
 * gibt es schon, und Antworten von Gästen kommen dort direkt an.
 */
const ABSENDER = 'info@fuku.lu';

const RESTAURANT_NAME = 'Restaurant Fuku';
const ZEITZONE = 'Europe/Luxembourg';

/**
 * Öffnungszeiten in Minuten ab Mitternacht, Index = Wochentag (0 = Sonntag).
 *
 * ACHTUNG: Muss mit RESTAURANT.hours in assets/js/app.js übereinstimmen.
 * Prüfen mit:  node tools/check-config.mjs
 */
const OEFFNUNGSZEITEN = [
    0 => [[690, 870], [1050, 1350]],
    1 => [],
    2 => [[690, 870], [1050, 1350]],
    3 => [[690, 870], [1050, 1350]],
    4 => [[690, 870], [1050, 1350]],
    5 => [[690, 870], [1050, 1350]],
    6 => [[690, 870], [1050, 1350]],
];

/** Reservierungsregeln – müssen mit RESERVATION in app.js übereinstimmen. */
const RASTER_MINUTEN      = 15;  // Abstand der wählbaren Uhrzeiten
const PUFFER_VOR_SCHLUSS  = 60;  // letzte Reservierung so viele Minuten vor Schluss
const VORLAUF_MINUTEN     = 60;  // frühestens so viele Minuten im Voraus
const MAX_TAGE_IM_VORAUS  = 90;
const MAX_PERSONEN        = 10;  // grössere Gruppen bitte per E-Mail

/** Ablage der Sicherungskopie. Muss vom Web aus gesperrt sein (.htaccess). */
const LOG_VERZEICHNIS = __DIR__ . '/_reservierungen';

/** Offene Anfragen für Bestätigen/Ablehnen, eine JSON-Datei je Referenz. */
const ANFRAGEN_VERZEICHNIS = LOG_VERZEICHNIS . '/anfragen';

/** Anfragen werden so viele Tage nach dem Termin gelöscht. */
const ANFRAGEN_AUFBEWAHREN_TAGE = 30;

/**
 * Adresse der Website für die Knöpfe in der Mail ans Restaurant.
 * Liegt die Seite in einem Unterordner (Vorschau unter fuku.lu/vorschau/),
 * zeigen die Links dorthin. Die Domain bleibt fest, damit niemand über
 * einen gefälschten Host-Kopf fremde Links in die Mails bringt.
 * FUKU_TEST_BASIS setzt nur tools/testserver.sh (http://localhost:…).
 */
$ordner = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
$ordner = preg_match('#^(/[a-z0-9_-]+)+$#', $ordner) === 1 ? $ordner : '';
// Nur bekannte Domains übernehmen; testss.store ist die Testdomain.
$domain = strtolower(preg_replace('/^www\./i', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) ?? '');
$domain = in_array($domain, ['fuku.lu', 'testss.store'], true) ? $domain : 'fuku.lu';
define('BASIS_URL', rtrim(getenv('FUKU_TEST_BASIS') ?: 'https://' . $domain . $ordner, '/'));
/** In der Vorschau steht „[Vorschau]“ vor dem Betreff der Mail ans Restaurant. */
define('VORSCHAU', $ordner !== '' || $domain !== 'fuku.lu');
unset($ordner, $domain);

/** Höchstens so viele Anfragen je IP-Adresse und Stunde. */
const LIMIT_PRO_STUNDE = 5;

/* =====================================================================
   Antworthilfen
   ===================================================================== */

/**
 * Beendet die Anfrage mit einer JSON-Antwort.
 *
 * Die Kopfzeilen werden bewusst erst hier gesetzt: Wird zwischendurch
 * WordPress geladen, schickt es eigene Header – unsere sollen gewinnen.
 *
 * Rückgabetyp `void` statt `never`, damit das Skript auch auf PHP 7.4
 * läuft; beendet wird ohnehin per exit.
 *
 * @param array<string,mixed> $daten
 */
function antworte(int $status, array $daten): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        http_response_code($status);
    }
    echo json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fehler(string $code, int $status = 400): void
{
    antworte($status, ['ok' => false, 'error' => $code]);
}

/* Kürzen und Zählen funktionieren auch ohne mbstring-Erweiterung. */
function kuerze(string $wert, int $laenge): string
{
    return function_exists('mb_substr') ? mb_substr($wert, 0, $laenge) : substr($wert, 0, $laenge);
}

function laenge(string $wert): int
{
    return function_exists('mb_strlen') ? mb_strlen($wert) : strlen($wert);
}

/* =====================================================================
   Versand
   ===================================================================== */

/**
 * Verschickt eine Mail, als reinen Text oder – mit $html – als HTML mit
 * Textfassung für Mailprogramme ohne HTML.
 *
 * Bevorzugt wp_mail(): Damit gilt dieselbe SMTP-Einstellung wie für die
 * bestehenden WordPress- und WooCommerce-Mails, was die Zustellrate
 * deutlich verbessert. Ist WordPress nicht erreichbar, greift mail().
 */
function sendeMail(string $an, string $betreff, string $text, string $antwortAn = '', string $html = ''): bool
{
    $kopf = ['From: ' . sprintf('%s <%s>', RESTAURANT_NAME, ABSENDER)];
    if ($antwortAn !== '') {
        $kopf[] = 'Reply-To: ' . $antwortAn;
    }

    if (function_exists('wp_mail')) {
        if ($html === '') {
            $kopf[] = 'Content-Type: text/plain; charset=UTF-8';
            return (bool) wp_mail($an, $betreff, $text, $kopf);
        }
        // Textfassung über PHPMailer anhängen, nur für diese eine Mail.
        $textfassung = static function ($mailer) use ($text): void {
            $mailer->AltBody = $text;
        };
        $kopf[] = 'Content-Type: text/html; charset=UTF-8';
        add_action('phpmailer_init', $textfassung);
        $ok = (bool) wp_mail($an, $betreff, $html, $kopf);
        remove_action('phpmailer_init', $textfassung);
        return $ok;
    }

    // mail() übernimmt Kopfzeilen unverändert: Umlaute im Namen kodieren
    $kopf = array_map(
        static fn (string $zeile): string => preg_replace_callback(
            '/^(From|Reply-To): (.*[^\x20-\x7E].*) <([^>]+)>$/u',
            static fn (array $m): string => sprintf('%s: =?UTF-8?B?%s?= <%s>', $m[1], base64_encode($m[2]), $m[3]),
            $zeile,
        ) ?? $zeile,
        $kopf,
    );

    $kopf[] = 'MIME-Version: 1.0';
    if ($html === '') {
        $kopf[] = 'Content-Type: text/plain; charset=UTF-8';
        $kopf[] = 'Content-Transfer-Encoding: base64';
        $koerper = chunk_split(base64_encode($text));
    } else {
        $grenze = 'fuku-' . bin2hex(random_bytes(8));
        $kopf[] = 'Content-Type: multipart/alternative; boundary="' . $grenze . '"';
        $teil = static function (string $typ, string $inhalt) use ($grenze): string {
            return "--{$grenze}\r\nContent-Type: {$typ}; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($inhalt)) . "\r\n";
        };
        $koerper = $teil('text/plain', $text) . $teil('text/html', $html) . "--{$grenze}--\r\n";
    }

    return mail(
        $an,
        '=?UTF-8?B?' . base64_encode($betreff) . '?=',
        $koerper,
        implode("\r\n", $kopf)
    );
}

/** Datum so, wie man es in der Sprache des Gastes schreibt. */
function datumFuer(DateTimeImmutable $termin, string $sprache): string
{
    $tage = [
        'de' => ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'],
        'fr' => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'],
        'en' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
        'nl' => ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'],
    ];
    $monate = [
        'de' => ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'],
        'fr' => ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'],
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        'nl' => ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'],
    ];
    $sprache = isset($tage[$sprache]) ? $sprache : 'de';
    $tag = $tage[$sprache][(int) $termin->format('w')];
    $rest = $termin->format('j') . ($sprache === 'de' ? '. ' : ' ') . $monate[$sprache][(int) $termin->format('n') - 1] . ' ' . $termin->format('Y');
    // Komma nach dem Wochentag nur im Deutschen und Englischen üblich
    return in_array($sprache, ['de', 'en'], true) ? $tag . ', ' . $rest : $tag . ' ' . $rest;
}

/** Für HTML-Mails und die Antwortseite. */
function h(string $wert): string
{
    return htmlspecialchars($wert, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/*
 * WordPress laden, falls es neben dieser Datei liegt – dann steht
 * wp_mail() mit der dort eingerichteten SMTP-Konfiguration bereit.
 * Die Ausgabe wird verworfen, damit nichts die Antwort verunreinigt
 * (Leerzeichen, BOM oder Meldungen aus Plugins). Muss auf oberster Ebene
 * stehen: WordPress erwartet seine Variablen global.
 */
foreach ([__DIR__ . '/wp-load.php', dirname(__DIR__) . '/wp-load.php'] as $pfad) {
    if (is_readable($pfad)) {
        ob_start();
        try {
            require_once $pfad;
        } catch (Throwable $e) {
            // Ohne WordPress geht es mit mail() weiter.
        }
        ob_end_clean();
        break;
    }
}

/* =====================================================================
   Knöpfe aus der Mail ans Restaurant: Bestätigen oder Ablehnen
   ===================================================================== */

if (isset($_GET['r'])) {
    define('FUKU_RESERVIERUNG', true);
    require __DIR__ . '/reservierung-antwort.php';
    exit;
}

/* =====================================================================
   Anfrage einlesen
   ===================================================================== */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    fehler('method_not_allowed', 405);
}

$roh = file_get_contents('php://input') ?: '';
if (strlen($roh) > 20000) {
    fehler('payload_too_large', 413);
}

$eingabe = json_decode($roh, true);
if (!is_array($eingabe)) {
    fehler('invalid_json');
}

/**
 * Holt ein Feld als getrimmten String. Zeilenumbrüche bleiben nur, wo sie
 * hingehören (Hinweis); Name und Telefon stehen in Betreffzeilen und CSV.
 */
function feld(array $quelle, string $name, int $maxLaenge = 200, bool $mehrzeilig = false): string
{
    $wert = $quelle[$name] ?? '';
    if (!is_scalar($wert)) {
        return '';
    }
    // Steuerzeichen entfernen – schützt die Kopfzeilen der E-Mail.
    $sauber = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $wert);
    if (!$mehrzeilig && $sauber !== null) {
        $sauber = preg_replace('/[\t\r\n]+/u', ' ', $sauber);
    }
    // Bei ungültigem UTF-8 liefert preg_replace null – dann verwerfen.
    return kuerze(trim($sauber ?? ''), $maxLaenge);
}

/* =====================================================================
   Spamschutz
   ===================================================================== */

// 1. Honigtopf: ein für Menschen unsichtbares Feld, das leer bleiben muss.
if (feld($eingabe, 'website') !== '') {
    // Bots gegenüber keinen Hinweis geben, dass sie erkannt wurden.
    antworte(200, ['ok' => true]);
}

// 2. Ausfüllzeit: unter drei Sekunden war kein Mensch am Werk.
$dauer = (int) ($eingabe['elapsed'] ?? 0);
if ($dauer > 0 && $dauer < 3) {
    antworte(200, ['ok' => true]);
}

// 3. Einfache Begrenzung je IP-Adresse.
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
if (!is_dir(LOG_VERZEICHNIS)) {
    @mkdir(LOG_VERZEICHNIS, 0750, true);
}

$zaehlerDatei = LOG_VERZEICHNIS . '/rate-' . hash('sha256', $ip . date('YmdH')) . '.txt';
$anzahl = (int) @file_get_contents($zaehlerDatei);
if ($anzahl >= LIMIT_PRO_STUNDE) {
    fehler('rate_limited', 429);
}
@file_put_contents($zaehlerDatei, (string) ($anzahl + 1), LOCK_EX);

/* =====================================================================
   Felder prüfen
   ===================================================================== */

$name     = feld($eingabe, 'name', 120);
$email    = feld($eingabe, 'email', 160);
$telefon  = feld($eingabe, 'phone', 40);
$datum    = feld($eingabe, 'date', 10);
$uhrzeit  = feld($eingabe, 'time', 5);
$personen = (int) ($eingabe['guests'] ?? 0);
$hinweis  = feld($eingabe, 'notes', 1000, true);
$sprache  = in_array($eingabe['lang'] ?? '', ['de', 'fr', 'en', 'nl'], true)
    ? (string) $eingabe['lang']
    : 'de';

$fehlerFelder = [];

if (laenge($name) < 2) {
    $fehlerFelder[] = 'name';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $fehlerFelder[] = 'email';
}
// Telefonnummer bewusst grosszügig prüfen: international sehr verschieden.
if (preg_match('/^[+()\/.\s\d-]{6,}$/', $telefon) !== 1) {
    $fehlerFelder[] = 'phone';
}
if ($personen < 1 || $personen > MAX_PERSONEN) {
    $fehlerFelder[] = 'guests';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) !== 1) {
    $fehlerFelder[] = 'date';
}
if (preg_match('/^\d{2}:\d{2}$/', $uhrzeit) !== 1) {
    $fehlerFelder[] = 'time';
}

if ($fehlerFelder !== []) {
    antworte(422, ['ok' => false, 'error' => 'invalid_fields', 'fields' => $fehlerFelder]);
}

/* =====================================================================
   Termin gegen die Öffnungszeiten prüfen

   Das geschieht bewusst noch einmal auf dem Server: die Prüfung im
   Browser ist Bedienkomfort, keine Absicherung.
   ===================================================================== */

$zone  = new DateTimeZone(ZEITZONE);
$jetzt = new DateTimeImmutable('now', $zone);

$termin = DateTimeImmutable::createFromFormat('Y-m-d H:i', $datum . ' ' . $uhrzeit, $zone);
// Auch die Uhrzeit muss genau so wieder herauskommen: „12:75“ würde PHP
// sonst still zu 13:15 machen.
if (!$termin || $termin->format('Y-m-d') !== $datum || $termin->format('H:i') !== $uhrzeit) {
    fehler('invalid_datetime');
}

// Nicht in der Vergangenheit und mit etwas Vorlauf.
if ($termin < $jetzt->modify('+' . VORLAUF_MINUTEN . ' minutes')) {
    fehler('too_soon');
}

// Nach Kalendertagen wie im Formular: Der letzte angebotene Tag gilt
// ganz, nicht nur bis zur aktuellen Uhrzeit.
if ($termin->format('Y-m-d') > $jetzt->modify('+' . MAX_TAGE_IM_VORAUS . ' days')->format('Y-m-d')) {
    fehler('too_far');
}

$wochentag = (int) $termin->format('w');
$minuten   = ((int) $termin->format('G')) * 60 + (int) $termin->format('i');

if ($minuten % RASTER_MINUTEN !== 0) {
    fehler('invalid_slot');
}

$passt = false;
foreach (OEFFNUNGSZEITEN[$wochentag] ?? [] as [$von, $bis]) {
    if ($minuten >= $von && $minuten <= $bis - PUFFER_VOR_SCHLUSS) {
        $passt = true;
        break;
    }
}

if (!$passt) {
    fehler('closed');
}

/* =====================================================================
   E-Mails zusammenstellen
   ===================================================================== */

$datumLang  = datumFuer($termin, $sprache);
// Die Mail ans Restaurant ist auf Englisch (Wunsch des Restaurants).
$datumTeam  = $termin->format('l, j F Y');
$spracheTeam = ['de' => 'German', 'fr' => 'French', 'en' => 'English', 'nl' => 'Dutch'][$sprache];
do {
    $referenz = strtoupper(bin2hex(random_bytes(3)));
} while (file_exists(ANFRAGEN_VERZEICHNIS . '/' . $referenz . '.json'));

/* --- Mail ans Restaurant ------------------------------------------- */

// Geheimer Schlüssel für die Knöpfe. Gespeichert wird nur sein Hash.
$schluessel = bin2hex(random_bytes(16));
$link = BASIS_URL . '/reservierung.php?r=' . $referenz . '&t=' . $schluessel;
$linkJa = $link . '&a=ja';
$linkNein = $link . '&a=nein';

$hinweisTeam = $hinweis !== '' ? $hinweis : '–';

$betreffGast = [
    'de' => 'Ihre Reservierungsanfrage bei Restaurant Fuku',
    'fr' => 'Votre demande de réservation au Restaurant Fuku',
    'en' => 'Your reservation request at Restaurant Fuku',
    'nl' => 'Uw reserveringsaanvraag bij Restaurant Fuku',
][$sprache];

// Die Mail ans Restaurant enthält die Knöpfe. Ein „Antworten“ an den Gast
// würde sie mitzitieren, und der Gast könnte sich selbst bestätigen. Darum
// geht „Antworten“ an info@fuku.lu, und an den Gast schreibt man über einen
// eigenen Knopf mit leerer Mail.
$linkGast = 'mailto:' . str_replace('%40', '@', rawurlencode($email))
    . '?subject=' . rawurlencode('Re: ' . $betreffGast);

$betreffTeam = (VORSCHAU ? '[Vorschau] ' : '')
    . sprintf('Reservation %s · %s · %d %s (%s)', $termin->format('D j M'), $uhrzeit, $personen, $personen === 1 ? 'guest' : 'guests', $referenz);

$textTeam = <<<TEXT
New table reservation from the website

Reference:  {$referenz}
Date:       {$datumTeam}
Time:       {$uhrzeit}
Guests:     {$personen}

Name:       {$name}
Email:      {$email}
Phone:      {$telefon}
Language:   {$spracheTeam}

Note:
{$hinweisTeam}

Confirm:    {$linkJa}
Decline:    {$linkNein}

The guest then automatically receives an email in their language ({$spracheTeam}).

Write to the guest: {$email}
Please write a new email and do not forward this one:
it contains the confirm and decline links.
TEXT;

$zeile = static function (string $titel, string $wert): string {
    return '<tr><td style="padding:4px 16px 4px 0;color:#7d6e65;white-space:nowrap;vertical-align:top">' . h($titel)
        . '</td><td style="padding:4px 0;color:#17110e">' . $wert . '</td></tr>';
};
$knopf = static function (string $url, string $text, string $farbe): string {
    return '<a href="' . h($url) . '" style="display:inline-block;margin:0 8px 8px 0;padding:13px 26px;border-radius:999px;'
        . 'background:' . $farbe . ';color:#ffffff;font-weight:bold;font-size:16px;text-decoration:none">' . h($text) . '</a>';
};
$htmlTeam = '<!doctype html><html lang="en"><body style="margin:0;padding:24px;background:#fbf8f4;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.5;color:#17110e">'
    . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #ece2d5;border-radius:16px;padding:24px">'
    . '<p style="margin:0 0 4px;color:#d8412a;font-size:13px;font-weight:bold;letter-spacing:.06em;text-transform:uppercase">New table reservation</p>'
    . '<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3">' . h($datumTeam) . ' · ' . h($uhrzeit) . ' · ' . $personen . ($personen === 1 ? ' guest' : ' guests') . '</h1>'
    . '<table role="presentation" style="border-collapse:collapse;margin:0 0 20px">'
    . $zeile('Name', h($name))
    . $zeile('Phone', '<a href="tel:' . h(preg_replace('/[^+\d]/', '', $telefon) ?? '') . '" style="color:#ae2f1c">' . h($telefon) . '</a>')
    . $zeile('Email', '<a href="mailto:' . h($email) . '" style="color:#ae2f1c">' . h($email) . '</a>')
    . $zeile('Language', h($spracheTeam))
    . ($hinweis !== '' ? $zeile('Note', nl2br(h($hinweis))) : '')
    . $zeile('Reference', h($referenz))
    . '</table>'
    . $knopf($linkJa, 'Confirm', '#2f7a53')
    . $knopf($linkNein, 'Decline', '#ae2f1c')
    . $knopf($linkGast, 'Write to guest', '#7d6e65')
    . '<p style="margin:12px 0 0;color:#7d6e65;font-size:13px">The guest then automatically receives an email in their language (' . h($spracheTeam) . '). '
    . 'To write to the guest, use “Write to guest” – please do not forward this email, it contains the confirm and decline links.</p>'
    . '</div></body></html>';

/* --- Eingangsbestätigung an den Gast -------------------------------- */

$textGast = [
    'de' => <<<TEXT
Guten Tag {$name},

vielen Dank für Ihre Anfrage. Wir haben sie erhalten:

  Datum:    {$datumLang}
  Uhrzeit:  {$uhrzeit} Uhr
  Personen: {$personen}
  Referenz: {$referenz}

Bitte beachten Sie: Dies ist eine Eingangsbestätigung, noch keine
Zusage. Wir melden uns kurzfristig bei Ihnen und bestätigen den Tisch.

Herzliche Grüße
Restaurant Fuku
9, Rue de la Gare · L-9420 Vianden
TEXT,
    'fr' => <<<TEXT
Bonjour {$name},

merci pour votre demande. Nous l'avons bien reçue :

  Date :      {$datumLang}
  Heure :     {$uhrzeit}
  Personnes : {$personen}
  Référence : {$referenz}

Attention : ceci est un accusé de réception, pas encore une
confirmation. Nous revenons vers vous très rapidement.

Cordialement
Restaurant Fuku
9, Rue de la Gare · L-9420 Vianden
TEXT,
    'en' => <<<TEXT
Hello {$name},

thank you for your request. We have received it:

  Date:      {$datumLang}
  Time:      {$uhrzeit}
  Guests:    {$personen}
  Reference: {$referenz}

Please note: this is a confirmation of receipt, not yet a confirmed
booking. We will get back to you shortly.

Kind regards
Restaurant Fuku
9, Rue de la Gare · L-9420 Vianden
TEXT,
    'nl' => <<<TEXT
Beste {$name},

hartelijk dank voor uw aanvraag. Wij hebben deze ontvangen:

  Datum:      {$datumLang}
  Tijd:       {$uhrzeit}
  Personen:   {$personen}
  Referentie: {$referenz}

Let op: dit is een ontvangstbevestiging, nog geen definitieve
reservering. We nemen zo snel mogelijk contact met u op.

Met vriendelijke groet
Restaurant Fuku
9, Rue de la Gare · L-9420 Vianden
TEXT,
][$sprache];

/* --- Sicherungskopie zuerst: sie darf nie an einem Mailfehler scheitern --- */

$logDatei = LOG_VERZEICHNIS . '/reservierungen-' . $jetzt->format('Y-m') . '.csv';
$neu      = !file_exists($logDatei);

/**
 * Excel liest Zellen, die mit = + - @ beginnen, als Formel: Telefonnummern
 * wie „+352 …“ erschienen als Fehler, und ein Name wie „=HYPERLINK(…)“
 * würde ausgeführt. Ein vorangestelltes Hochkomma macht daraus Text.
 */
function alsText(string $wert): string
{
    return preg_match('/^[=+\-@\t\r]/', $wert) === 1 ? "'" . $wert : $wert;
}

if ($zeiger = @fopen($logDatei, 'a')) {
    if (flock($zeiger, LOCK_EX)) {
        if ($neu) {
            fputcsv($zeiger, ['Eingang', 'Referenz', 'Datum', 'Uhrzeit', 'Personen', 'Name', 'E-Mail', 'Telefon', 'Sprache', 'Anmerkung'], ',', '"', '');
        }
        fputcsv($zeiger, [
            $jetzt->format('Y-m-d H:i:s'),
            $referenz,
            $datum,
            $uhrzeit,
            $personen,
            alsText($name),
            alsText($email),
            alsText($telefon),
            $sprache,
            alsText($hinweis),
        ], ',', '"', '');
        flock($zeiger, LOCK_UN);
    }
    fclose($zeiger);
}

/* --- Anfrage für Bestätigen/Ablehnen ablegen --- */

if (!is_dir(ANFRAGEN_VERZEICHNIS)) {
    @mkdir(ANFRAGEN_VERZEICHNIS, 0750, true);
}
@file_put_contents(ANFRAGEN_VERZEICHNIS . '/' . $referenz . '.json', json_encode([
    'referenz'  => $referenz,
    'schluessel' => hash('sha256', $schluessel),
    'eingang'   => $jetzt->format('Y-m-d H:i:s'),
    'datum'     => $datum,
    'uhrzeit'   => $uhrzeit,
    'personen'  => $personen,
    'name'      => $name,
    'email'     => $email,
    'telefon'   => $telefon,
    'sprache'   => $sprache,
    'hinweis'   => $hinweis,
    'status'    => 'offen',
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);

// Aufräumen: Anfragen, deren Termin lange vorbei ist
foreach (glob(ANFRAGEN_VERZEICHNIS . '/*.json') ?: [] as $alt) {
    if (filemtime($alt) < time() - (MAX_TAGE_IM_VORAUS + ANFRAGEN_AUFBEWAHREN_TAGE) * 86400) {
        @unlink($alt);
    }
}

// Zähler der Begrenzung gelten nur für die laufende Stunde
foreach (glob(LOG_VERZEICHNIS . '/rate-*.txt') ?: [] as $alt) {
    if (filemtime($alt) < time() - 2 * 3600) {
        @unlink($alt);
    }
}

$anTeam = sendeMail(EMPFAENGER, $betreffTeam, $textTeam, '', $htmlTeam);

// Ohne Mail ans Restaurant bekommt der Gast eine Fehlermeldung – dann
// darf er auch keine Eingangsbestätigung erhalten.
if (!$anTeam) {
    fehler('mail_failed', 502);
}

// Die Bestätigung an den Gast ist Beiwerk – ihr Scheitern darf die
// Reservierung nicht als fehlgeschlagen erscheinen lassen.
@sendeMail($email, $betreffGast, $textGast);

antworte(200, ['ok' => true, 'reference' => $referenz]);
