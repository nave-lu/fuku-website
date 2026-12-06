#!/usr/bin/env bash
# ------------------------------------------------------------------
# Baut fuku-upload.zip – genau die Dateien, die auf den Server gehören,
# mit dem neuen Design aus neu/ und dem Kopfbereich „Fotowand“.
#
#   tools/paket.sh            Paket für fuku.lu (Hauptverzeichnis)
#   tools/paket.sh vorschau   Testpaket für fuku.lu/vorschau/
#   tools/paket.sh test       Testpaket für das Hauptverzeichnis einer
#                             leeren Testdomain (z. B. testss.store)
#
# Ergebnis im Projektordner:
#   fuku-upload.zip            in Hostinger nach public_html/ hochladen
#                              und dort entpacken
#   fuku-htaccess-block.txt    in die bestehende public_html/.htaccess
#                              einfügen, direkt über „# BEGIN WordPress“
#
# Vorschau: fuku-vorschau.zip, in public_html/vorschau/ entpacken. Bringt
# eine eigene .htaccess mit (saubere Adressen, nicht in Google) und ändert
# an WordPress und der Startseite nichts. Kasse und Reservierung laufen
# wie später echt, weil die Domain dieselbe ist.
#
# Die ZIP für fuku.lu enthält KEINE .htaccess für das Hauptverzeichnis: Die Datei
# auf dem Server enthält Regeln von WordPress und LiteSpeed Cache, die
# erhalten bleiben müssen. Unser Block wird deshalb von Hand eingefügt.
#
# Nicht enthalten: robots.txt (sperrt Google aus), README, tools/,
# .github/, Word-Dateien, die Vorschau-Seiten und die Dateien, die nur
# die anderen Kopfbereich-Varianten brauchen (Video, grosse Fotos).
# ------------------------------------------------------------------
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
MODUS="live"
case "${1:-}" in
  ""|neu) ;;
  vorschau) MODUS="vorschau" ;;
  test) MODUS="test" ;;
  *) echo "Unbekannt: $1 – erlaubt sind keine Angabe, „vorschau“ oder „test“." >&2; exit 1 ;;
esac
if [[ "$MODUS" == "vorschau" ]]; then
  OUT="${PAKET_ZIEL:-$ROOT/fuku-vorschau.zip}"
elif [[ "$MODUS" == "test" ]]; then
  OUT="${PAKET_ZIEL:-$ROOT/fuku-test.zip}"
else
  OUT="${PAKET_ZIEL:-$ROOT/fuku-upload.zip}"
fi
BLOCK_OUT="$(dirname "$OUT")/fuku-htaccess-block.txt"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

cd "$ROOT"
SRC="neu"

# Seiten – varianten.html ist nur für die Vorschau
for f in "$SRC"/*.html; do
  case "$(basename "$f")" in varianten.html|versionen.html) continue ;; esac
  cp "$f" "$STAGE/"
done
cp -R "$SRC/assets" "$STAGE/assets"

# Kopfbereich festlegen: Vorschau-Teile (Video, erste Website) entfernen,
# Variante „Fotowand“ fest einstellen – ohne Umschalter.
perl -0pi -e 's/[ \t]*<!-- VORSCHAU-START.*?<!-- VORSCHAU-ENDE -->\n//gs' "$STAGE/index.html"
perl -pi -e 's/(<section class="hero hero--v" data-variant="2")>/$1 data-fest>/' "$STAGE/index.html"
if ! grep -q 'data-variant="2" data-fest' "$STAGE/index.html" \
  || grep -q -e 'VORSCHAU-' -e '<video' -e 'hero-original' "$STAGE/index.html"; then
  echo "✗ Kopfbereich in index.html liess sich nicht festlegen – Markierungen prüfen." >&2
  exit 1
fi

# Dateien, die nur die Vorschau braucht
rm -rf "$STAGE/assets/video"
rm -f "$STAGE/assets/img/hero-dampf-3.jpg" "$STAGE"/assets/img/qr-*
find "$STAGE/assets/img/hero" -name '[0-9][0-9].jpg' -delete

# Server-Dateien und Speisekarte
cp reservierung.php reservierung-antwort.php menu-abgleich.php "$STAGE/"
mkdir -p "$STAGE/data" "$STAGE/_reservierungen"
cp data/menu.json "$STAGE/data/"
cp _reservierungen/.htaccess "$STAGE/_reservierungen/"

# Absolute Adressen aus der GitHub-Vorschau zeigen live auf fuku.lu
# (Vorschaubild beim Teilen). Aus …/neu/ wird dabei das Hauptverzeichnis.
find "$STAGE" -maxdepth 1 -name '*.html' -exec \
  sed -i.bak -E 's#https://[a-z0-9-]+\.github\.io/fuku-website/(neu/)?#https://fuku.lu/#g' {} +
find "$STAGE" -name '*.bak' -delete
find "$STAGE" -name '.DS_Store' -delete

# Im Projekt liegen die Seiten in neu/, die Speisekarte eine Ebene höher in
# data/. Im Paket liegt beides nebeneinander: Pfade eine Ebene kürzen, sonst
# findet die Seite in einem Unterordner (z. B. /vorschau/) keine menu.json.
perl -pi -e "s#'\.\./\.\./\.\./data/#'../../data/#g" "$STAGE"/assets/js/*.js
perl -pi -e 's#href="\.\./data/menu\.json"#href="data/menu.json"#' "$STAGE/bestellen.html"
if grep -rq '\.\./data/' "$STAGE"/*.html \
  || grep -q '\.\./\.\./\.\./data/' "$STAGE"/assets/js/*.js \
  || ! grep -q "'\.\./\.\./data/menu\.json'" "$STAGE/assets/js/menu-data.js" \
  || ! grep -q "'\.\./\.\./data/banner\.json'" "$STAGE/assets/js/app.js"; then
  echo "✗ Pfade zu data/ liessen sich nicht anpassen." >&2
  exit 1
fi

if [[ "$MODUS" != "live" ]]; then
  # Nicht in Google: robots-Angabe auf noindex, eigene .htaccess
  for f in "$STAGE"/*.html; do
    perl -0pi -e 's#[ \t]*<meta name="robots"[^>]*>\n##g; s#</head>#    <meta name="robots" content="noindex, nofollow" />\n  </head>#' "$f"
  done
  if [[ "$MODUS" == "test" ]]; then
    cp wordpress/htaccess-test.txt "$STAGE/.htaccess"
  else
    cp wordpress/htaccess-vorschau.txt "$STAGE/.htaccess"
  fi
else
# Sitemap für Google: die neuen Seiten statt der alten WordPress-Liste
HEUTE="$(date +%F)"
{
  echo '<?xml version="1.0" encoding="UTF-8"?>'
  echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
  for seite in index bestellen reservieren kontakt impressum datenschutz cookies; do
    [[ -f "$STAGE/$seite.html" ]] || continue
    adresse="$(grep -o '<link rel="canonical" href="[^"]*"' "$STAGE/$seite.html" | sed 's/.*href="//; s/"$//')"
    echo "  <url><loc>${adresse}</loc><lastmod>${HEUTE}</lastmod></url>"
  done
  echo '</urlset>'
} > "$STAGE/sitemap.xml"
fi

# Prüfen, bevor etwas gepackt wird
python3 -I tools/check-links.py "$STAGE"
node tools/check-i18n.mjs "$STAGE" > /dev/null
node tools/check-config.mjs "$STAGE" > /dev/null
php -l reservierung.php > /dev/null
php -l reservierung-antwort.php > /dev/null
php -l menu-abgleich.php > /dev/null

rm -f "$OUT"
(cd "$STAGE" && zip -qrX "$OUT" .)

echo "✓ $(basename "$OUT") – $(du -h "$OUT" | cut -f1 | tr -d ' '), Kopfbereich Fotowand"
(cd "$STAGE" && find . -maxdepth 1 -mindepth 1 | sed 's|^\./|   |' | sort)
if [[ "$MODUS" == "vorschau" ]]; then
  echo "→ in public_html/vorschau/ hochladen und dort entpacken, dann https://fuku.lu/vorschau/ öffnen"
elif [[ "$MODUS" == "test" ]]; then
  echo "→ auf der Testdomain direkt in public_html/ hochladen und dort entpacken (ohne WordPress)"
else
  cp wordpress/htaccess-block.txt "$BLOCK_OUT"
  echo "✓ $(basename "$BLOCK_OUT") – in public_html/.htaccess über „# BEGIN WordPress“ einfügen"
fi
