#!/usr/bin/env bash
# ------------------------------------------------------------------
# Lokaler Testserver mit PHP – zeigt die Website so, wie sie auf
# fuku.lu laufen wird: dieselben Dateien wie im Upload-Paket, saubere
# URLs und die Reservierung mit dem echten PHP-Code.
#
#   tools/testserver.sh            erstes Design
#   tools/testserver.sh neu        neues Design
#   tools/testserver.sh neu 4390   anderer Port (Vorgabe 4380)
#
# E-Mails werden NICHT verschickt, sondern als .eml-Dateien in
# testserver/mails/ abgelegt (Doppelklick öffnet sie in Apple Mail).
# Eingegangene Reservierungen landen in testserver/site/_reservierungen/.
# „Zur Kasse“ funktioniert lokal nicht – dafür braucht es fuku.lu.
# ------------------------------------------------------------------
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DESIGN="${1:-}"
PORT="${2:-4380}"
DIR="${TESTSERVER_DIR:-$ROOT/testserver}"

command -v php >/dev/null || { echo "PHP fehlt: brew install php" >&2; exit 1; }

mkdir -p "$DIR"
PAKET_ZIEL="$DIR/paket.zip" "$ROOT/tools/paket.sh" $DESIGN >/dev/null
rm -rf "$DIR/site"
mkdir -p "$DIR/site" "$DIR/mails"
unzip -q "$DIR/paket.zip" -d "$DIR/site"

# Wie .htaccess auf dem Server: /bestellen → bestellen.html,
# gesperrter Ordner für Reservierungen.
cat > "$DIR/router.php" <<'PHP'
<?php
$pfad = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$datei = $_SERVER['DOCUMENT_ROOT'] . $pfad;
if (str_starts_with($pfad, '/_reservierungen')) {
    http_response_code(403);
    exit('Gesperrt');
}
if ($pfad === '/' || is_file($datei)) {
    return false;
}
if (is_file($datei . '.html')) {
    header('Content-Type: text/html; charset=utf-8');
    readfile($datei . '.html');
    return true;
}
http_response_code(404);
echo 'Nicht gefunden';
PHP

# Statt zu versenden: jede Mail als Datei ablegen
cat > "$DIR/mail-mitschnitt.sh" <<'SH'
#!/bin/sh
cat > "$(dirname "$0")/mails/$(date +%Y%m%d-%H%M%S)-$$.eml"
SH
chmod +x "$DIR/mail-mitschnitt.sh"

# Nur aufbauen, nicht starten (z. B. wenn ein anderes Programm den Server startet)
[[ -n "${NUR_BAUEN:-}" ]] && { echo "$DIR"; exit 0; }

echo "Testserver: http://localhost:$PORT  (Design: ${DESIGN:-erstes})"
echo "E-Mails:    $DIR/mails/"
exec php -S "localhost:$PORT" -t "$DIR/site" \
  -d sendmail_path="$DIR/mail-mitschnitt.sh" \
  "$DIR/router.php"
