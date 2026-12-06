#!/usr/bin/env bash
# ------------------------------------------------------------------
# Baut fuku-upload.zip – genau die Dateien, die auf den Server gehören,
# mit dem neuen Design aus neu/ und dem Kopfbereich „Fotowand“.
#
#   tools/paket.sh
#
# Ergebnis im Projektordner:
#   fuku-upload.zip            in Hostinger nach public_html/ hochladen
#                              und dort entpacken
#   fuku-htaccess-block.txt    in die bestehende public_html/.htaccess
#                              einfügen, direkt über „# BEGIN WordPress“
#
# Die ZIP enthält KEINE .htaccess für das Hauptverzeichnis: Die Datei
# auf dem Server enthält Regeln von WordPress und LiteSpeed Cache, die
# erhalten bleiben müssen. Unser Block wird deshalb von Hand eingefügt.
#
# Nicht enthalten: robots.txt (sperrt Google aus), README, tools/,
# .github/, Word-Dateien, die Vorschau-Seiten und die Dateien, die nur
# die anderen Kopfbereich-Varianten brauchen (Video, grosse Fotos).
# ------------------------------------------------------------------
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${PAKET_ZIEL:-$ROOT/fuku-upload.zip}"
BLOCK_OUT="$(dirname "$OUT")/fuku-htaccess-block.txt"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

cd "$ROOT"

if [[ $# -gt 0 && "$1" != "neu" ]]; then
  echo "Unbekannte Quelle: $1 – das Paket wird immer aus neu/ gebaut." >&2
  exit 1
fi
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

# Prüfen, bevor etwas gepackt wird
python3 -I tools/check-links.py "$STAGE"
node tools/check-i18n.mjs "$STAGE" > /dev/null
node tools/check-config.mjs "$STAGE" > /dev/null
php -l reservierung.php > /dev/null
php -l reservierung-antwort.php > /dev/null
php -l menu-abgleich.php > /dev/null

rm -f "$OUT"
(cd "$STAGE" && zip -qrX "$OUT" .)
cp wordpress/htaccess-block.txt "$BLOCK_OUT"

echo "✓ $(basename "$OUT") – $(du -h "$OUT" | cut -f1 | tr -d ' '), Kopfbereich Fotowand"
(cd "$STAGE" && find . -maxdepth 1 -mindepth 1 | sed 's|^\./|   |' | sort)
echo "✓ $(basename "$BLOCK_OUT") – in public_html/.htaccess über „# BEGIN WordPress“ einfügen"
