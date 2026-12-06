#!/usr/bin/env python3
"""Prüft alle lokalen Verweise einer Site: Links, Bilder, Anker, Icons,
url() im CSS, Schriften und Asset-Pfade im JavaScript.

    python3 tools/check-links.py neu        # Vorschau-Ordner
    python3 tools/check-links.py <ordner>   # z. B. das gebaute Paket

Ausgabe „keine Probleme“ und Rückgabewert 0, sonst die Liste und 1.
"""
import json
import os
import re
import sys
from html.parser import HTMLParser
from urllib.parse import urlsplit, unquote

REPO = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
SITE = os.path.abspath(sys.argv[1] if len(sys.argv) > 1 else os.path.join(REPO, 'neu'))
EXTERN = ('mailto:', 'tel:', 'javascript:', 'data:', 'https://', 'http://', '//')
problems = []


class Seite(HTMLParser):
    def __init__(self):
        super().__init__()
        self.refs = []  # (tag, wert, zeile)
        self.ids = set()

    def handle_starttag(self, tag, attrs):
        d = dict(attrs)
        if d.get('id'):
            self.ids.add(d['id'])
        for a in ('href', 'src', 'poster', 'action', 'data-src'):
            if d.get(a):
                self.refs.append((tag, d[a], self.getpos()[0]))
        for teil in (d.get('srcset') or '').split(','):
            url = teil.strip().split(' ')[0]
            if url:
                self.refs.append((tag, url, self.getpos()[0]))

    handle_startendtag = handle_starttag


seiten = {}
for name in sorted(os.listdir(SITE)):
    if name.endswith('.html'):
        p = Seite()
        p.feed(open(os.path.join(SITE, name), encoding='utf-8').read())
        seiten[name] = p

# Icons aus dem Sprite in icons.js (Schlüssel des ICONS-Objekts)
icons_js = open(os.path.join(SITE, 'assets/js/icons.js'), encoding='utf-8').read()
block = icons_js[icons_js.index('const ICONS'):]
block = block[: block.index('\n};')]
icon_ids = {'i-' + k for k in re.findall(r"""^\s{2}['"]?([\w-]+)['"]?\s*:""", block, re.M)}

# Anker auf der Bestellseite entstehen erst aus menu.json
menu_json = os.path.join(SITE, 'data/menu.json')
if not os.path.exists(menu_json):
    menu_json = os.path.join(REPO, 'data/menu.json')
menu_ids = {s['id'] for s in json.load(open(menu_json, encoding='utf-8'))['sections']}


def vorhanden(pfad):
    """Datei in der Site – oder (Vorschau) eine Ebene höher im Repository."""
    ziel = os.path.normpath(os.path.join(SITE, pfad.lstrip('/')))
    if os.path.isdir(ziel):
        ziel = os.path.join(ziel, 'index.html')
    if os.path.exists(ziel):
        return ziel
    alt = os.path.normpath(os.path.join(REPO, pfad.lstrip('/').replace('../', '', 1)))
    return alt if os.path.exists(alt) else None


for seite, p in seiten.items():
    for tag, wert, zeile in p.refs:
        if wert.startswith(EXTERN):
            continue
        teile = urlsplit(wert)
        pfad, anker = unquote(teile.path), teile.fragment
        if tag == 'use':
            if anker not in icon_ids:
                problems.append(f'{seite}:{zeile} Icon fehlt: {wert}')
            continue
        if not pfad:
            if anker and anker not in p.ids:
                problems.append(f'{seite}:{zeile} Anker fehlt: {wert}')
            continue
        ziel = vorhanden(pfad)
        if not ziel:
            problems.append(f'{seite}:{zeile} Datei fehlt: {wert}')
            continue
        if anker and ziel.endswith('.html'):
            name = os.path.basename(ziel)
            zp = seiten.get(name)
            dynamisch = name == 'bestellen.html' and (anker in menu_ids or anker.startswith('gericht-'))
            if zp and anker not in zp.ids and not dynamisch:
                problems.append(f'{seite}:{zeile} Anker fehlt im Ziel: {wert}')

# url() in den Stylesheets (eingebettete data:-Grafiken übersprungen)
for wurzel, _, dateien in os.walk(os.path.join(SITE, 'assets')):
    for name in dateien:
        if not name.endswith('.css'):
            continue
        css = open(os.path.join(wurzel, name), encoding='utf-8').read()
        css = re.sub(r"""url\(\s*(["'])data:.*?\1\s*\)""", '', css, flags=re.S)
        for url in re.findall(r"""url\(\s*['"]?([^'")]+)['"]?\s*\)""", css):
            if url.startswith(('data:', 'http', '#')):
                continue
            if not os.path.exists(os.path.normpath(os.path.join(wurzel, urlsplit(url).path))):
                problems.append(f'{name}: url() fehlt {url}')

# Pfade im JavaScript: feste Dateinamen, Fotos der Fotowand und Icons
for name in os.listdir(os.path.join(SITE, 'assets/js')):
    js = open(os.path.join(SITE, 'assets/js', name), encoding='utf-8').read()
    for url in re.findall(r"""['"`]((?:\.\./)*assets/[\w/.-]+\.(?:png|jpe?g|svg|webp|mp4|woff2|json|css|js))""", js):
        if not vorhanden(url):
            problems.append(f'{name}: Datei fehlt {url}')
    if name == 'varianten.js':
        # Die Fotowand braucht die kleinen Fotos (-s.jpg), die anderen
        # Varianten zusätzlich die grossen. Ist die Variante fest
        # (data-fest, im Paket), genügen die kleinen.
        fest = 'data-fest' in open(os.path.join(SITE, 'index.html'), encoding='utf-8').read()
        endungen = ('-s.jpg',) if fest else ('.jpg', '-s.jpg')
        for n in re.findall(r"\{ n: '(\d+)'", js):
            for endung in endungen:
                if not os.path.exists(os.path.join(SITE, f'assets/img/hero/{n}{endung}')):
                    problems.append(f'{name}: Foto fehlt assets/img/hero/{n}{endung}')
    for icon in re.findall(r"""\bicon\(\s*'([\w-]+)'""", js):
        if f'i-{icon}' not in icon_ids:
            problems.append(f'{name}: Icon fehlt i-{icon}')

anzahl = sum(len(p.refs) for p in seiten.values())
if problems:
    print('\n'.join(problems))
    sys.exit(1)
print(f'✓ {len(seiten)} Seiten, {anzahl} Verweise, {len(icon_ids)} Icons – keine Probleme')
