#!/usr/bin/env bash
# ------------------------------------------------------------------
# Baut fuku-upload.zip – genau die Dateien, die auf den Server gehören.
#
#   tools/paket.sh          Design aus dem Hauptverzeichnis
#   tools/paket.sh neu      neues Design aus neu/ (kommt ins Hauptverzeichnis)
#
# Die ZIP in Hostinger im Dateimanager nach public_html/ hochladen und dort
# entpacken. Versteckte Dateien (.htaccess) sind enthalten – im Finder
# würde man sie beim Hochladen leicht vergessen.
#
# Nicht enthalten: robots.txt (sperrt Google aus), README, tools/,
# .github/, Word-Dateien und die Varianten-Vorschau.
# ------------------------------------------------------------------
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${PAKET_ZIEL:-$ROOT/fuku-upload.zip}"
QUELLE="${1:-}"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

cd "$ROOT"

if [[ "$QUELLE" == "neu" ]]; then
  SRC="neu"
  if grep -q 'varianten\.js' neu/index.html; then
    echo "⚠  neu/index.html enthält noch den Umschalter der Kopfbereich-Varianten."
    echo "   Vor dem Livegang die gewählte Variante festlegen und den Umschalter entfernen."
  fi
elif [[ -z "$QUELLE" ]]; then
  SRC="."
else
  echo "Unbekannte Quelle: $QUELLE (erlaubt: neu)" >&2
  exit 1
fi

# Seiten – varianten.html und versionen.html sind nur für die Vorschau
for f in "$SRC"/*.html; do
  case "$(basename "$f")" in varianten.html|versionen.html) continue ;; esac
  cp "$f" "$STAGE/"
done
cp -R "$SRC/assets" "$STAGE/assets"

# Server-Dateien, Konfiguration und Speisekarte
cp .htaccess reservierung.php reservierung-antwort.php menu-abgleich.php "$STAGE/"
mkdir -p "$STAGE/data" "$STAGE/_reservierungen"
cp data/menu.json "$STAGE/data/"
cp _reservierungen/.htaccess "$STAGE/_reservierungen/"

# Absolute Adressen aus der GitHub-Vorschau zeigen live auf fuku.lu
# (Vorschaubild beim Teilen). Aus …/neu/ wird dabei das Hauptverzeichnis.
find "$STAGE" -maxdepth 1 -name '*.html' -exec \
  sed -i.bak -E 's#https://[a-z0-9-]+\.github\.io/fuku-website/(neu/)?#https://fuku.lu/#g' {} +
find "$STAGE" -name '*.bak' -delete

find "$STAGE" -name '.DS_Store' -delete

rm -f "$OUT"
(cd "$STAGE" && zip -qrX "$OUT" .)

echo "✓ $(basename "$OUT") – Design: ${QUELLE:-Hauptverzeichnis}, $(du -h "$OUT" | cut -f1)"
(cd "$STAGE" && find . -maxdepth 1 -mindepth 1 | sed 's|^\./|   |' | sort)
