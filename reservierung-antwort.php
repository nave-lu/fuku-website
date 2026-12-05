<?php
/**
 * Restaurant Fuku – Reservierung bestätigen oder ablehnen
 * ---------------------------------------------------------------------
 * Die Knöpfe in der Mail ans Restaurant führen hierher (über
 * reservierung.php?r=…&t=…). Der Aufruf allein ändert nichts: Manche
 * Mailprogramme öffnen Links vorab zur Virenprüfung. Entschieden wird erst
 * mit dem Knopf auf dieser Seite (POST). Danach bekommt der Gast eine
 * E-Mail in seiner Sprache.
 *
 * Wird nur von reservierung.php eingebunden, nie direkt aufgerufen.
 */

declare(strict_types=1);

if (!defined('FUKU_RESERVIERUNG')) {
    http_response_code(404);
    exit;
}

const TELEFON_ANZEIGE = '+352 27 93 25 86';

/* =====================================================================
   Seite ausgeben
   ===================================================================== */

function seite(string $titel, string $inhalt, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    }
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<title>' . h($titel) . ' · Restaurant Fuku</title><style>'
        . 'body{margin:0;padding:24px 16px;background:#fbf8f4;color:#17110e;font:16px/1.55 -apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}'
        . 'main{max-width:540px;margin:0 auto;background:#fff;border:1px solid #ece2d5;border-radius:18px;padding:24px}'
        . '.kicker{margin:0 0 4px;color:#d8412a;font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase}'
        . 'h1{margin:0 0 16px;font-size:24px;line-height:1.25}'
        . 'table{border-collapse:collapse;margin:0 0 20px}td{padding:4px 16px 4px 0;vertical-align:top}td:first-child{color:#7d6e65;white-space:nowrap}'
        . 'a{color:#ae2f1c}label{display:block;font-weight:600;margin:0 0 6px}'
        . 'textarea{box-sizing:border-box;width:100%;min-height:96px;padding:10px 12px;border:1px solid #d9cfc4;border-radius:12px;font:inherit}'
        . '.hinweis{color:#7d6e65;font-size:14px;margin:8px 0 20px}'
        . '.knoepfe{display:flex;flex-wrap:wrap;gap:10px}'
        . 'button{flex:1 1 180px;padding:14px 20px;border:0;border-radius:999px;font:inherit;font-weight:700;color:#fff;cursor:pointer}'
        . '.ja{background:#2f7a53}.nein{background:#ae2f1c}.leise{opacity:.55}'
        . '.status{padding:12px 16px;border-radius:12px;margin:0 0 16px;font-weight:600}'
        . '.status--ja{background:#e8f3ec;color:#2f7a53}.status--nein{background:#fdeeea;color:#ae2f1c}.status--info{background:#f5eee5}'
        . '</style></head><body><main>' . $inhalt . '</main></body></html>';
    exit;
}

function fehlerseite(string $text, int $status): void
{
    seite('Link ungültig', '<p class="kicker">Reservierung</p><h1>Das hat nicht geklappt</h1><p>' . h($text) . '</p>', $status);
}

/* =====================================================================
   Anfrage laden und Schlüssel prüfen
   ===================================================================== */

$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
$quelle = $post ? $_POST : $_GET;

$referenz = is_string($quelle['r'] ?? null) ? strtoupper($quelle['r']) : '';
$schluessel = is_string($quelle['t'] ?? null) ? $quelle['t'] : '';

if (preg_match('/^[0-9A-F]{6}$/', $referenz) !== 1 || preg_match('/^[0-9a-f]{32}$/', $schluessel) !== 1) {
    fehlerseite('Dieser Link ist unvollständig. Bitte den Knopf direkt aus der E-Mail verwenden.', 404);
}

$datei = ANFRAGEN_VERZEICHNIS . '/' . $referenz . '.json';
$zeiger = is_file($datei) ? @fopen($datei, 'r+') : false;
if (!$zeiger || !flock($zeiger, LOCK_EX)) {
    fehlerseite('Diese Reservierung gibt es nicht (mehr).', 404);
}

$anfrage = json_decode((string) stream_get_contents($zeiger), true);
if (!is_array($anfrage) || !hash_equals((string) ($anfrage['schluessel'] ?? ''), hash('sha256', $schluessel))) {
    fehlerseite('Diese Reservierung gibt es nicht (mehr).', 404);
}

$zone = new DateTimeZone(ZEITZONE);
$termin = DateTimeImmutable::createFromFormat('Y-m-d H:i', $anfrage['datum'] . ' ' . $anfrage['uhrzeit'], $zone);
$jetzt = new DateTimeImmutable('now', $zone);

$wochentage = [
    'de' => ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'],
    'fr' => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'],
    'en' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
    'nl' => ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'],
];
$sprache = isset($wochentage[$anfrage['sprache'] ?? '']) ? $anfrage['sprache'] : 'de';
$tag = (int) $termin->format('w');
$datumDe = $wochentage['de'][$tag] . ', ' . $termin->format('d.m.Y');
$datumGast = $wochentage[$sprache][$tag] . ', ' . $termin->format('d.m.Y');

$details = '<table>'
    . '<tr><td>Name</td><td>' . h($anfrage['name']) . '</td></tr>'
    . '<tr><td>Telefon</td><td><a href="tel:' . h(preg_replace('/[^+\d]/', '', $anfrage['telefon']) ?? '') . '">' . h($anfrage['telefon']) . '</a></td></tr>'
    . '<tr><td>E-Mail</td><td>' . h($anfrage['email']) . '</td></tr>'
    . ($anfrage['hinweis'] !== '' ? '<tr><td>Anmerkung</td><td>' . nl2br(h($anfrage['hinweis'])) . '</td></tr>' : '')
    . '<tr><td>Sprache</td><td>' . h(strtoupper($sprache)) . '</td></tr>'
    . '<tr><td>Referenz</td><td>' . h($referenz) . '</td></tr>'
    . '</table>';
$kopf = '<p class="kicker">Reservierung</p><h1>' . h($datumDe) . ' · ' . h($anfrage['uhrzeit']) . ' Uhr · '
    . (int) $anfrage['personen'] . ' Pers.</h1>';

/* --- Schon entschieden? --- */

if (($anfrage['status'] ?? 'offen') !== 'offen') {
    $ja = $anfrage['status'] === 'bestaetigt';
    seite(
        'Schon erledigt',
        $kopf . '<p class="status status--' . ($ja ? 'ja' : 'nein') . '">'
            . ($ja ? 'Bestätigt' : 'Abgelehnt') . ' am ' . h((string) ($anfrage['entschieden'] ?? '')) . '. '
            . 'Der Gast hat seine E-Mail bekommen.</p>' . $details
            . '<p class="hinweis">Etwas geändert? Bitte den Gast direkt anrufen oder ihm schreiben.</p>'
    );
}

if ($termin < $jetzt) {
    seite('Vorbei', $kopf . '<p class="status status--info">Der Termin ist schon vorbei.</p>' . $details);
}

/* =====================================================================
   Anzeigen: Formular mit beiden Knöpfen
   ===================================================================== */

if (!$post) {
    $wahl = ($_GET['a'] ?? '') === 'nein' ? 'nein' : 'ja';
    seite(
        $wahl === 'ja' ? 'Bestätigen' : 'Ablehnen',
        $kopf . $details
            . '<form method="post" action="reservierung.php?r=' . h($referenz) . '">'
            . '<input type="hidden" name="r" value="' . h($referenz) . '">'
            . '<input type="hidden" name="t" value="' . h($schluessel) . '">'
            . '<label for="nachricht">Nachricht an den Gast (freiwillig)</label>'
            . '<textarea id="nachricht" name="nachricht" maxlength="1000" placeholder="'
            . ($wahl === 'ja' ? 'z. B. Wir haben Ihnen einen Tisch am Fenster reserviert.' : 'z. B. Leider ausgebucht – um 19:30 Uhr wäre noch ein Tisch frei.')
            . '"></textarea>'
            . '<p class="hinweis">Der Gast bekommt sofort eine E-Mail in seiner Sprache. Die Nachricht wird so mitgeschickt, wie sie hier steht.</p>'
            . '<div class="knoepfe">'
            . '<button class="ja' . ($wahl === 'ja' ? '' : ' leise') . '" name="aktion" value="ja">Reservierung bestätigen</button>'
            . '<button class="nein' . ($wahl === 'nein' ? '' : ' leise') . '" name="aktion" value="nein">Reservierung ablehnen</button>'
            . '</div></form>'
    );
}

/* =====================================================================
   Entscheiden: Gast benachrichtigen und Status speichern
   ===================================================================== */

$aktion = ($_POST['aktion'] ?? '') === 'nein' ? 'nein' : (($_POST['aktion'] ?? '') === 'ja' ? 'ja' : '');
if ($aktion === '') {
    fehlerseite('Bitte einen der beiden Knöpfe verwenden.', 400);
}

$nachricht = is_string($_POST['nachricht'] ?? null) ? $_POST['nachricht'] : '';
$nachricht = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $nachricht) ?? '');
$nachricht = kuerze($nachricht, 1000);

$name = $anfrage['name'];
$uhrzeit = $anfrage['uhrzeit'];
$personen = (int) $anfrage['personen'];
$reservierenUrl = BASIS_URL . '/reservieren';

$nachrichtTitel = [
    'de' => 'Nachricht vom Restaurant:',
    'fr' => 'Message du restaurant :',
    'en' => 'Message from the restaurant:',
    'nl' => 'Bericht van het restaurant:',
][$sprache];
$nachrichtBlock = $nachricht !== '' ? $nachrichtTitel . "\n" . $nachricht . "\n\n" : '';

$gruss = [
    'de' => "Herzliche Grüße\nRestaurant Fuku\n9, Rue de la Gare · L-9420 Vianden\n" . TELEFON_ANZEIGE,
    'fr' => "Cordialement\nRestaurant Fuku\n9, Rue de la Gare · L-9420 Vianden\n" . TELEFON_ANZEIGE,
    'en' => "Kind regards\nRestaurant Fuku\n9, Rue de la Gare · L-9420 Vianden\n" . TELEFON_ANZEIGE,
    'nl' => "Met vriendelijke groet\nRestaurant Fuku\n9, Rue de la Gare · L-9420 Vianden\n" . TELEFON_ANZEIGE,
][$sprache];

if ($aktion === 'ja') {
    $betreff = [
        'de' => 'Ihr Tisch ist bestätigt – Restaurant Fuku',
        'fr' => 'Votre table est confirmée – Restaurant Fuku',
        'en' => 'Your table is confirmed – Restaurant Fuku',
        'nl' => 'Uw tafel is bevestigd – Restaurant Fuku',
    ][$sprache];
    $text = [
        'de' => "Guten Tag {$name},\n\ngerne bestätigen wir Ihre Reservierung:\n\n"
            . "  Datum:    {$datumGast}\n  Uhrzeit:  {$uhrzeit} Uhr\n  Personen: {$personen}\n  Referenz: {$referenz}\n\n"
            . $nachrichtBlock
            . "Wir freuen uns auf Ihren Besuch! Falls etwas dazwischenkommt, antworten Sie einfach auf diese E-Mail "
            . "oder rufen Sie uns an.\n\n",
        'fr' => "Bonjour {$name},\n\nnous avons le plaisir de confirmer votre réservation :\n\n"
            . "  Date :      {$datumGast}\n  Heure :     {$uhrzeit}\n  Personnes : {$personen}\n  Référence : {$referenz}\n\n"
            . $nachrichtBlock
            . "Au plaisir de vous accueillir ! En cas d'empêchement, répondez simplement à cet e-mail "
            . "ou appelez-nous.\n\n",
        'en' => "Hello {$name},\n\nwe are happy to confirm your reservation:\n\n"
            . "  Date:      {$datumGast}\n  Time:      {$uhrzeit}\n  Guests:    {$personen}\n  Reference: {$referenz}\n\n"
            . $nachrichtBlock
            . "We look forward to seeing you! If your plans change, simply reply to this email "
            . "or give us a call.\n\n",
        'nl' => "Beste {$name},\n\ngraag bevestigen wij uw reservering:\n\n"
            . "  Datum:      {$datumGast}\n  Tijd:       {$uhrzeit}\n  Personen:   {$personen}\n  Referentie: {$referenz}\n\n"
            . $nachrichtBlock
            . "We kijken uit naar uw bezoek! Komt er iets tussen, beantwoord dan gewoon deze e-mail "
            . "of bel ons.\n\n",
    ][$sprache] . $gruss;
} else {
    $betreff = [
        'de' => 'Ihre Reservierungsanfrage bei Restaurant Fuku',
        'fr' => 'Votre demande de réservation au Restaurant Fuku',
        'en' => 'Your reservation request at Restaurant Fuku',
        'nl' => 'Uw reserveringsaanvraag bij Restaurant Fuku',
    ][$sprache];
    $text = [
        'de' => "Guten Tag {$name},\n\nleider können wir Ihre Anfrage für {$datumGast} um {$uhrzeit} Uhr "
            . "({$personen} Personen) nicht bestätigen. Das tut uns leid.\n\n"
            . $nachrichtBlock
            . "Gerne können Sie einen anderen Termin anfragen:\n{$reservierenUrl}\n\n"
            . "Oder antworten Sie einfach auf diese E-Mail beziehungsweise rufen Sie uns an.\n\n",
        'fr' => "Bonjour {$name},\n\nnous sommes désolés, mais nous ne pouvons pas confirmer votre demande pour le "
            . "{$datumGast} à {$uhrzeit} ({$personen} personnes).\n\n"
            . $nachrichtBlock
            . "N'hésitez pas à demander une autre date :\n{$reservierenUrl}\n\n"
            . "Vous pouvez aussi répondre à cet e-mail ou nous appeler.\n\n",
        'en' => "Hello {$name},\n\nunfortunately we cannot confirm your request for {$datumGast} at {$uhrzeit} "
            . "({$personen} guests). We are sorry.\n\n"
            . $nachrichtBlock
            . "You are welcome to request another time:\n{$reservierenUrl}\n\n"
            . "Or simply reply to this email or give us a call.\n\n",
        'nl' => "Beste {$name},\n\nhelaas kunnen wij uw aanvraag voor {$datumGast} om {$uhrzeit} "
            . "({$personen} personen) niet bevestigen. Het spijt ons.\n\n"
            . $nachrichtBlock
            . "U kunt graag een ander moment aanvragen:\n{$reservierenUrl}\n\n"
            . "Of beantwoord gewoon deze e-mail of bel ons.\n\n",
    ][$sprache] . $gruss;
}

if (!sendeMail($anfrage['email'], $betreff, $text, EMPFAENGER)) {
    flock($zeiger, LOCK_UN);
    fclose($zeiger);
    seite(
        'Nicht verschickt',
        $kopf . '<p class="status status--nein">Die E-Mail an den Gast konnte nicht verschickt werden. '
            . 'Bitte gleich noch einmal versuchen oder den Gast anrufen.</p>' . $details,
        502
    );
}

$anfrage['status'] = $aktion === 'ja' ? 'bestaetigt' : 'abgelehnt';
$anfrage['entschieden'] = $jetzt->format('d.m.Y \u\m H:i');
$anfrage['nachricht'] = $nachricht;

ftruncate($zeiger, 0);
rewind($zeiger);
fwrite($zeiger, (string) json_encode($anfrage, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
fflush($zeiger);
flock($zeiger, LOCK_UN);
fclose($zeiger);

seite(
    $aktion === 'ja' ? 'Bestätigt' : 'Abgelehnt',
    $kopf . '<p class="status status--' . $aktion . '">'
        . ($aktion === 'ja' ? 'Bestätigt.' : 'Abgelehnt.') . ' ' . h($name) . ' hat soeben eine E-Mail bekommen.</p>'
        . $details
);
