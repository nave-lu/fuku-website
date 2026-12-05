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

# Jede Mail als Datei ablegen
cat > "$DIR/mail-mitschnitt.sh" <<'SH'
#!/bin/sh
cat > "$(dirname "$0")/mails/$(date +%Y%m%d-%H%M%S)-$$.eml"
SH
chmod +x "$DIR/mail-mitschnitt.sh"
SENDMAIL="$DIR/mail-mitschnitt.sh"

# Echter Versand an uns statt ans Restaurant:
#   TEST_MAIL=info@nave.lu tools/testserver.sh neu
# Reservierungen gehen dann an TEST_MAIL statt an info@fuku.lu.
#
# Ohne Passwort (Standard): direkt an den Posteingangs-Server der Domain
# (MX, Port 25). Braucht keine Zugangsdaten, landet aber eher im Spam.
# Mit App-Passwort im Schlüsselbund: über smtp.gmail.com, einmalig anlegen mit
#   security add-generic-password -a info@nave.lu -s fuku-testserver -T /usr/bin/security -w
# Die Bestätigung an den Gast geht an die Adresse im Formular –
# dort also ebenfalls die eigene Adresse eintragen.
if [[ -n "${TEST_MAIL:-}" ]]; then
  MSMTP="$(command -v msmtp)" || { echo "msmtp fehlt: brew install msmtp" >&2; exit 1; }
  if security find-generic-password -a "$TEST_MAIL" -s fuku-testserver >/dev/null 2>&1; then
    KONTO="host ${SMTP_HOST:-smtp.gmail.com}
port 587
auth on
user $TEST_MAIL
passwordeval \"security find-generic-password -a $TEST_MAIL -s fuku-testserver -w\"
from $TEST_MAIL"
    VERSAND="über ${SMTP_HOST:-smtp.gmail.com}"
  else
    MX="$(dig +short MX "${TEST_MAIL#*@}" | sort -n | head -1 | awk '{print $2}' | sed 's/\.$//')"
    [[ -n "$MX" ]] || { echo "Kein Mailserver für ${TEST_MAIL#*@} gefunden" >&2; exit 1; }
    # IPv4 erzwingen: Über IPv6 lehnt Gmail Mails von Heimanschlüssen ab
    MX_IP="$(dig +short A "$MX" | grep -E '^[0-9.]+$' | head -1)"
    KONTO="host ${MX_IP:-$MX}
tls_host_override $MX
port 25
auth off
tls_starttls on
from noreply@fuku.lu"
    VERSAND="direkt an $MX"
  fi
  cat > "$DIR/msmtprc" <<RC
defaults
tls on
tls_trust_file /etc/ssl/cert.pem
logfile $DIR/msmtp.log
domain $(hostname -s 2>/dev/null || echo testserver).local

account test
$KONTO

account default : test
RC
  chmod 600 "$DIR/msmtprc"
  cat > "$DIR/mail-senden.sh" <<SH
#!/bin/sh
# Mitschnitt behalten und zusätzlich wirklich verschicken
tee "$DIR/mails/\$(date +%Y%m%d-%H%M%S)-\$\$.eml" | "$MSMTP" -C "$DIR/msmtprc" -t
SH
  chmod +x "$DIR/mail-senden.sh"
  SENDMAIL="$DIR/mail-senden.sh"
  export FUKU_TEST_EMPFAENGER="$TEST_MAIL"
fi

# Nur aufbauen, nicht starten (z. B. wenn ein anderes Programm den Server startet)
[[ -n "${NUR_BAUEN:-}" ]] && { echo "$DIR"; exit 0; }

export FUKU_TEST_BASIS="http://localhost:$PORT"
echo "Testserver: http://localhost:$PORT  (Design: ${DESIGN:-erstes})"
echo "E-Mails:    $DIR/mails/"
[[ -n "${TEST_MAIL:-}" ]] && echo "Versand:    echt $VERSAND, Reservierungen gehen an $TEST_MAIL (Protokoll: $DIR/msmtp.log)"
exec php -S "localhost:$PORT" -t "$DIR/site" \
  -d sendmail_path="$SENDMAIL" \
  "$DIR/router.php"
