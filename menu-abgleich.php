<?php
/**
 * Restaurant Fuku – Speisekarte aus WooCommerce abgleichen
 * ---------------------------------------------------------------------
 * Holt alle Produkte über die WooCommerce Store API, räumt Namen und
 * Allergenangaben auf, übersetzt die Gerichtnamen, ordnet sie den
 * Rubriken zu und schreibt data/menu.json. Die Website liest nur diese
 * Datei. WooCommerce bleibt die einzige Stelle, an der Gerichte, Preise,
 * Fotos und das Mittagsmenü gepflegt werden.
 *
 * Läuft vollständig auf dem Server von fuku.lu, ohne fremde Dienste.
 *
 * Automatisch – Cronjob in Hostinger (hPanel → Advanced → Cron Jobs):
 *   Typ PHP, alle 15 Minuten, Befehl  domains/fuku.lu/public_html/menu-abgleich.php
 *   (bei älteren Konten  public_html/menu-abgleich.php – siehe README)
 *
 * Sofort – nach einer Änderung in WooCommerce im Browser öffnen:
 *   https://fuku.lu/menu-abgleich.php
 *   (höchstens alle zwei Minuten; zeigt das Ergebnis als Text an)
 *
 * Geschrieben wird nur, wenn sich etwas geändert hat und die neue Karte
 * mindestens MINDEST_GERICHTE Gerichte enthält. Bei jedem Fehler bleibt
 * die bisherige Karte unverändert stehen.
 *
 * Wörterbuch und Rubriken stehen weiter unten:
 *   SECTIONS        Rubriken der Karte und ihre WooCommerce-Kategorien
 *   TYPOS           wiederkehrende Tippfehler aus dem Katalog
 *   NAME_OVERRIDES  einzelne Gerichtnamen, die von Hand korrigiert sind
 *   PHRASES         Übersetzung der Gerichtnamen (längste Wendung gewinnt)
 *   OVERRIDES       ganze Gerichtnamen mit besserer Übersetzung
 */

declare(strict_types=1);

const API = 'https://fuku.lu/wp-json/wc/store/v1';
const ZIEL = __DIR__ . '/data/menu.json';

/**
 * Hinweis-Banner (z. B. Betriebsferien): eine WordPress-Seite mit der
 * Adresse /banner/. Veröffentlicht → Banner oben auf allen Seiten,
 * Entwurf oder Papierkorb → kein Banner.
 */
// Das Banner kommt aus dem WordPress derselben Domain: auf der Generalprobe
// (testss.store) aus deren Seite „banner“, sonst von fuku.lu. Die Domain wird
// aus dem Ordner abgelesen (Hostinger: …/domains/<domain>/public_html).
const BANNER_DOMAINS = ['fuku.lu', 'testss.store'];
define('BANNER_API', 'https://' . (
    preg_match('~/domains/([^/]+)/public_html~', __DIR__, $m) && in_array($m[1], BANNER_DOMAINS, true) ? $m[1] : 'fuku.lu'
) . '/wp-json/wp/v2/pages?slug=banner&_fields=id,title,content,modified_gmt');
const BANNER_ZIEL = __DIR__ . '/data/banner.json';

/** Gesperrter Ordner (siehe .htaccess) für die Sperrdatei. */
const INTERN = __DIR__ . '/_reservierungen';

/** Schutz gegen eine halb leere Karte, falls WooCommerce Unsinn liefert. */
const MINDEST_GERICHTE = 50;

/** Mindestabstand zwischen zwei Abgleichen über den Browser, in Sekunden. */
const BROWSER_ABSTAND = 120;

/**
 * Leerraum wie \s in JavaScript. PHP kennt in \s ohne Unicode-Modus nur
 * ASCII-Leerzeichen; Namen aus WooCommerce enthalten aber gelegentlich
 * geschützte Leerzeichen.
 */
const WS = '\s\x{a0}\x{1680}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}\x{feff}';

const SECTIONS = [
    [
        'id' => 'midi',
        'claim' => 1,
        'icon' => 'sun',
        'label' => ['fr' => 'Menu Midi', 'de' => 'Mittagsmenü', 'en' => 'Lunch Menu', 'nl' => 'Lunchmenu'],
        'groups' => [['slugs' => ['menu-midi']]],
    ],
    [
        'id' => 'entrees',
        'claim' => 2,
        'icon' => 'bowl',
        'label' => ['fr' => 'Entrées', 'de' => 'Vorspeisen', 'en' => 'Starters', 'nl' => 'Voorgerechten'],
        'groups' => [
            [
                'slugs' => ['entree'],
                'label' => ['fr' => 'Entrées', 'de' => 'Vorspeisen', 'en' => 'Starters', 'nl' => 'Voorgerechten'],
            ],
            [
                'slugs' => ['entree-a-la-vapeur'],
                'label' => ['fr' => 'À la vapeur', 'de' => 'Gedämpft', 'en' => 'Steamed', 'nl' => 'Gestoomd'],
            ],
        ],
    ],
    [
        'id' => 'soupes',
        'claim' => 2,
        'icon' => 'soup',
        'label' => ['fr' => 'Soupes', 'de' => 'Suppen', 'en' => 'Soups', 'nl' => 'Soepen'],
        'groups' => [['slugs' => ['soupe']]],
    ],
    [
        'id' => 'salades',
        'claim' => 2,
        'icon' => 'leaf',
        'label' => ['fr' => 'Salades', 'de' => 'Salate', 'en' => 'Salads', 'nl' => 'Salades'],
        'groups' => [['slugs' => ['salade']]],
    ],
    [
        'id' => 'sushi',
        'claim' => 2,
        'icon' => 'sushi',
        'label' => ['fr' => 'Sushi', 'de' => 'Sushi', 'en' => 'Sushi', 'nl' => 'Sushi'],
        'groups' => [
            [
                'slugs' => ['plateaux'],
                'label' => ['fr' => 'Plateaux', 'de' => 'Sushi-Platten', 'en' => 'Platters', 'nl' => 'Schotels'],
            ],
            [
                'slugs' => ['nigiri'],
                'label' => ['fr' => 'Nigiri', 'de' => 'Nigiri', 'en' => 'Nigiri', 'nl' => 'Nigiri'],
            ],
            [
                'slugs' => ['sashimi'],
                'label' => ['fr' => 'Sashimi', 'de' => 'Sashimi', 'en' => 'Sashimi', 'nl' => 'Sashimi'],
            ],
            [
                'slugs' => ['tataki'],
                'label' => ['fr' => 'Tataki', 'de' => 'Tataki', 'en' => 'Tataki', 'nl' => 'Tataki'],
            ],
            [
                'slugs' => ['tartare'],
                'label' => ['fr' => 'Tartare', 'de' => 'Tatar', 'en' => 'Tartare', 'nl' => 'Tartaar'],
            ],
            [
                'slugs' => ['chirashi'],
                'label' => ['fr' => 'Chirashi', 'de' => 'Chirashi', 'en' => 'Chirashi', 'nl' => 'Chirashi'],
            ],
            [
                'slugs' => ['maki-rolls'],
                'label' => ['fr' => 'Maki rolls', 'de' => 'Maki Rolls', 'en' => 'Maki rolls', 'nl' => 'Maki rolls'],
            ],
            [
                'slugs' => ['california-rolls'],
                'label' => [
                    'fr' => 'California rolls',
                    'de' => 'California Rolls',
                    'en' => 'California rolls',
                    'nl' => 'California rolls',
                ],
            ],
            [
                'slugs' => ['spring-rolls'],
                'label' => [
                    'fr' => 'Spring rolls',
                    'de' => 'Spring Rolls',
                    'en' => 'Spring rolls',
                    'nl' => 'Spring rolls',
                ],
            ],
            [
                'slugs' => ['soya-rolls'],
                'label' => ['fr' => 'Soya rolls', 'de' => 'Soya Rolls', 'en' => 'Soya rolls', 'nl' => 'Soya rolls'],
            ],
            [
                'slugs' => ['saumon-roll'],
                'label' => [
                    'fr' => 'Saumon rolls',
                    'de' => 'Lachs Rolls',
                    'en' => 'Salmon rolls',
                    'nl' => 'Zalm rolls',
                ],
            ],
            [
                'slugs' => ['big-rolls'],
                'label' => ['fr' => 'Big rolls', 'de' => 'Big Rolls', 'en' => 'Big rolls', 'nl' => 'Big rolls'],
            ],
            [
                'slugs' => ['hot-rolls'],
                'label' => ['fr' => 'Hot rolls', 'de' => 'Hot Rolls', 'en' => 'Hot rolls', 'nl' => 'Hot rolls'],
            ],
            [
                'slugs' => ['uramaki-rolls'],
                'label' => ['fr' => 'Uramaki', 'de' => 'Uramaki', 'en' => 'Uramaki', 'nl' => 'Uramaki'],
            ],
            [
                'slugs' => ['temaki'],
                'label' => ['fr' => 'Temaki', 'de' => 'Temaki', 'en' => 'Temaki', 'nl' => 'Temaki'],
            ],
            [
                'slugs' => ['special-rolls'],
                'label' => [
                    'fr' => 'Spécial rolls',
                    'de' => 'Special Rolls',
                    'en' => 'Special rolls',
                    'nl' => 'Special rolls',
                ],
            ],
        ],
    ],
    [
        'id' => 'chauds',
        'claim' => 5,
        'icon' => 'wok',
        'label' => [
            'fr' => 'Plats chinois',
            'de' => 'Warme Gerichte',
            'en' => 'Wok Dishes',
            'nl' => 'Wokgerechten',
        ],
        'groups' => [
            [
                'slugs' => ['poulet'],
                'label' => ['fr' => 'Poulet', 'de' => 'Hähnchen', 'en' => 'Chicken', 'nl' => 'Kip'],
            ],
            [
                'slugs' => ['boeuf'],
                'label' => ['fr' => 'Bœuf', 'de' => 'Rind', 'en' => 'Beef', 'nl' => 'Rund'],
            ],
            [
                'slugs' => ['canard'],
                'label' => ['fr' => 'Canard', 'de' => 'Ente', 'en' => 'Duck', 'nl' => 'Eend'],
            ],
            [
                'slugs' => ['scampis'],
                'label' => ['fr' => 'Scampis', 'de' => 'Scampi', 'en' => 'Prawns', 'nl' => 'Scampi'],
            ],
            [
                'slugs' => ['poisson'],
                'label' => ['fr' => 'Poisson', 'de' => 'Fisch', 'en' => 'Fish', 'nl' => 'Vis'],
            ],
            [
                'slugs' => ['vegetarien'],
                'label' => [
                    'fr' => 'Légumes & tofu',
                    'de' => 'Gemüse & Tofu',
                    'en' => 'Vegetables & tofu',
                    'nl' => 'Groenten & tofu',
                ],
            ],
        ],
    ],
    [
        'id' => 'thai',
        'claim' => 3,
        'icon' => 'chili',
        'label' => [
            'fr' => 'Plats thaïlandais',
            'de' => 'Thai-Gerichte',
            'en' => 'Thai Dishes',
            'nl' => 'Thaise gerechten',
        ],
        'groups' => [['slugs' => ['plats-thailandais']]],
    ],
    [
        'id' => 'riz',
        'claim' => 4,
        'icon' => 'noodles',
        'label' => [
            'fr' => 'Riz & nouilles',
            'de' => 'Reis & Nudeln',
            'en' => 'Rice & Noodles',
            'nl' => 'Rijst & noedels',
        ],
        'groups' => [
            [
                'slugs' => ['riz-nouilles-et-udon'],
                'label' => [
                    'fr' => 'Riz, nouilles & udon',
                    'de' => 'Reis, Nudeln & Udon',
                    'en' => 'Rice, noodles & udon',
                    'nl' => 'Rijst, noedels & udon',
                ],
            ],
            [
                'slugs' => ['vermicelles'],
                'label' => [
                    'fr' => 'Vermicelles',
                    'de' => 'Glasnudeln',
                    'en' => 'Vermicelli',
                    'nl' => 'Vermicelli',
                ],
            ],
        ],
    ],
    [
        'id' => 'fondue',
        'claim' => 6,
        'icon' => 'pot',
        'label' => ['fr' => 'Fondue', 'de' => 'Fondue', 'en' => 'Fondue', 'nl' => 'Fondue'],
        'groups' => [['slugs' => ['fondu-chinois']]],
    ],
    [
        'id' => 'boissons',
        'claim' => 6,
        'icon' => 'glass',
        'label' => ['fr' => 'Boissons', 'de' => 'Getränke', 'en' => 'Drinks', 'nl' => 'Dranken'],
        'groups' => [
            [
                'slugs' => ['boissons'],
                'label' => ['fr' => 'Softs', 'de' => 'Alkoholfrei', 'en' => 'Soft drinks', 'nl' => 'Frisdrank'],
            ],
            [
                'slugs' => ['bierres', 'alcohol'],
                'label' => ['fr' => 'Bières', 'de' => 'Biere', 'en' => 'Beers', 'nl' => 'Bieren'],
            ],
        ],
    ],
];

const NAME_OVERRIDES = [
    66 => 'Calamars à l’ail et poivre',
    3010 => 'Poulet caramélisé, sauce aigre-douce',
    7568 => 'Poulet, sauce coréenne',
    7575 => 'Aubergines caramélisées, sauce aigre-douce',
    7576 => 'Vermicelle sauté aux légumes, sauce coréenne',
    7577 => 'Vermicelle sauté aux légumes',
    7580 => 'Vermicelle sautées spécial',
];

const ALLERGEN_OVERRIDES = [1054 => ['1A', '2', '3', '11']];

const POPULAR_CODES = ['H2', '23', '45', '48', 'P3', 'SP7', 'CH3'];

const PHRASES = [
    'riz sauté' => ['de' => 'Gebratener Reis', 'en' => 'Fried rice', 'nl' => 'Gebakken rijst'],
    'nouilles sautées' => ['de' => 'Gebratene Nudeln', 'en' => 'Fried noodles', 'nl' => 'Gebakken noedels'],
    'nouilles sauté' => ['de' => 'Gebratene Nudeln', 'en' => 'Fried noodles', 'nl' => 'Gebakken noedels'],
    'udon sautées' => ['de' => 'Gebratene Udon', 'en' => 'Fried udon', 'nl' => 'Gebakken udon'],
    'udon sauté' => ['de' => 'Gebratene Udon', 'en' => 'Fried udon', 'nl' => 'Gebakken udon'],
    'vermicelle sautées' => ['de' => 'Gebratene Glasnudeln', 'en' => 'Fried vermicelli', 'nl' => 'Gebakken vermicelli'],
    'vermicelle sauté' => ['de' => 'Gebratene Glasnudeln', 'en' => 'Fried vermicelli', 'nl' => 'Gebakken vermicelli'],
    'légumes sauté' => ['de' => 'Gebratenes Gemüse', 'en' => 'Fried vegetables', 'nl' => 'Gebakken groenten'],
    'aux champignons chinois' => [
        'de' => 'mit chinesischen Pilzen',
        'en' => 'with Chinese mushrooms',
        'nl' => 'met Chinese paddenstoelen',
    ],
    'avec sauce korea' => ['de' => 'in koreanischer Sauce', 'en' => 'in Korean sauce', 'nl' => 'in Koreaanse saus'],
    'aux curry rouge thäi' => ['de' => 'in rotem Thai-Curry', 'en' => 'in red Thai curry', 'nl' => 'in rode Thaise curry'],
    'poulet curry rouge thäi' => [
        'de' => 'Hähnchen in rotem Thai-Curry',
        'en' => 'Chicken in red Thai curry',
        'nl' => 'Kip in rode Thaise curry',
    ],
    'bœuf curry rouge thäi' => [
        'de' => 'Rind in rotem Thai-Curry',
        'en' => 'Beef in red Thai curry',
        'nl' => 'Rund in rode Thaise curry',
    ],
    'scampis curry rouge thäi' => [
        'de' => 'Scampi in rotem Thai-Curry',
        'en' => 'Prawns in red Thai curry',
        'nl' => 'Scampi in rode Thaise curry',
    ],
    'canard curry rouge thäi' => [
        'de' => 'Ente in rotem Thai-Curry',
        'en' => 'Duck in red Thai curry',
        'nl' => 'Eend in rode Thaise curry',
    ],
    'tofu curry rouge thäi' => [
        'de' => 'Tofu in rotem Thai-Curry',
        'en' => 'Tofu in red Thai curry',
        'nl' => 'Tofu in rode Thaise curry',
    ],
    'poulet curry' => ['de' => 'Hähnchen-Curry', 'en' => 'Chicken curry', 'nl' => 'Kipcurry'],
    'bœuf curry' => ['de' => 'Rind-Curry', 'en' => 'Beef curry', 'nl' => 'Rundcurry'],
    'scampis curry' => ['de' => 'Scampi-Curry', 'en' => 'Prawn curry', 'nl' => 'Scampicurry'],
    'sur plat chauffant' => ['de' => 'auf heißer Platte', 'en' => 'on a sizzling plate', 'nl' => 'op een hete plaat'],
    'à la sauce aigre-douce piquant' => [
        'de' => 'in scharfer süß-saurer Sauce',
        'en' => 'in spicy sweet & sour sauce',
        'nl' => 'in pittige zoetzure saus',
    ],
    'à la sauce aigre-douce' => ['de' => 'in süß-saurer Sauce', 'en' => 'in sweet & sour sauce', 'nl' => 'in zoetzure saus'],
    'avec sauce aigre-douce' => ['de' => 'in süß-saurer Sauce', 'en' => 'in sweet & sour sauce', 'nl' => 'in zoetzure saus'],
    'sauce aigre-douce' => ['de' => 'süß-saure Sauce', 'en' => 'sweet & sour sauce', 'nl' => 'zoetzure saus'],
    'à la sauce cacahuète' => ['de' => 'in Erdnusssauce', 'en' => 'in peanut sauce', 'nl' => 'in pindasaus'],
    'a la sauce cacahuète' => ['de' => 'in Erdnusssauce', 'en' => 'in peanut sauce', 'nl' => 'in pindasaus'],
    'à la sauce l’orange' => ['de' => 'in Orangensauce', 'en' => 'in orange sauce', 'nl' => 'in sinaasappelsaus'],
    'sauce coréenne' => ['de' => 'koreanische Sauce', 'en' => 'Korean sauce', 'nl' => 'Koreaanse saus'],
    'sauce korea' => ['de' => 'koreanische Sauce', 'en' => 'Korean sauce', 'nl' => 'Koreaanse saus'],
    'à l’ail et au poivre' => [
        'de' => 'mit Knoblauch und Pfeffer',
        'en' => 'with garlic and pepper',
        'nl' => 'met knoflook en peper',
    ],
    'à l’ail et poivre' => [
        'de' => 'mit Knoblauch und Pfeffer',
        'en' => 'with garlic and pepper',
        'nl' => 'met knoflook en peper',
    ],
    'l’ail et poivre' => [
        'de' => 'mit Knoblauch und Pfeffer',
        'en' => 'with garlic and pepper',
        'nl' => 'met knoflook en peper',
    ],
    'à l’ail' => ['de' => 'mit Knoblauch', 'en' => 'with garlic', 'nl' => 'met knoflook'],
    'épicé du sichuan' => [
        'de' => 'scharf nach Sichuan-Art',
        'en' => 'Sichuan style, spicy',
        'nl' => 'pittig op Sichuan-wijze',
    ],
    'à la cantonaise' => ['de' => 'nach kantonesischer Art', 'en' => 'Cantonese style', 'nl' => 'op Kantonese wijze'],
    'curry rouge thäi' => ['de' => 'in rotem Thai-Curry', 'en' => 'in red Thai curry', 'nl' => 'in rode Thaise curry'],
    'basilic thäi' => ['de' => 'mit Thai-Basilikum', 'en' => 'with Thai basil', 'nl' => 'met Thaise basilicum'],
    'trois délices' => ['de' => 'Drei Köstlichkeiten', 'en' => 'Three delights', 'nl' => 'Drie lekkernijen'],
    'impérial kung pao' => ['de' => 'Kung Pao', 'en' => 'Kung Pao', 'nl' => 'Kung Pao'],
    'poivre noir' => ['de' => 'schwarzer Pfeffer', 'en' => 'black pepper', 'nl' => 'zwarte peper'],
    'champignons chinois' => ['de' => 'chinesische Pilze', 'en' => 'Chinese mushrooms', 'nl' => 'Chinese paddenstoelen'],
    'sauce champignon' => ['de' => 'Pilzsauce', 'en' => 'mushroom sauce', 'nl' => 'paddenstoelensaus'],
    'anguille fumée' => ['de' => 'Räucheraal', 'en' => 'Smoked eel', 'nl' => 'Gerookte paling'],
    'mi-cuit' => ['de' => 'angebraten', 'en' => 'seared', 'nl' => 'aangebraden'],
    'entrée au choix' => ['de' => 'Vorspeise nach Wahl', 'en' => 'Starter of your choice', 'nl' => 'Voorgerecht naar keuze'],
    'plat au choix' => [
        'de' => 'Hauptgericht nach Wahl',
        'en' => 'Main course of your choice',
        'nl' => 'Hoofdgerecht naar keuze',
    ],
    'croquette printemps' => ['de' => 'Frühlingsrollen', 'en' => 'Spring rolls', 'nl' => 'Loempia’s'],
    'minis croquette' => ['de' => 'Mini-Kroketten', 'en' => 'Mini croquettes', 'nl' => 'Mini-kroketten'],
    'assortiment d’entrée' => ['de' => 'Vorspeisenplatte', 'en' => 'Starter selection', 'nl' => 'Voorgerechtenschotel'],
    'assortiment de vapeur' => ['de' => 'Dim-Sum-Auswahl', 'en' => 'Steamed selection', 'nl' => 'Gestoomde selectie'],
    'cuisses de grenouilles' => ['de' => 'Froschschenkel', 'en' => 'Frog legs', 'nl' => 'Kikkerbilletjes'],
    'cuisse de grenouilles' => ['de' => 'Froschschenkel', 'en' => 'Frog legs', 'nl' => 'Kikkerbilletjes'],
    'brochettes de poulet' => ['de' => 'Hähnchenspieße', 'en' => 'Chicken skewers', 'nl' => 'Kipspiesjes'],
    'brochettes de scampis' => ['de' => 'Scampi-Spieße', 'en' => 'Prawn skewers', 'nl' => 'Scampispiesjes'],
    'beignet de poulet' => ['de' => 'Hähnchen im Teigmantel', 'en' => 'Battered chicken', 'nl' => 'Kip in beslag'],
    'filet de dorade' => ['de' => 'Doradenfilet', 'en' => 'Sea bream fillet', 'nl' => 'Doradefilet'],
    'nems au porc' => [
        'de' => 'Frühlingsrollen mit Schweinefleisch',
        'en' => 'Pork spring rolls',
        'nl' => 'Loempia’s met varkensvlees',
    ],
    'raviolis aux crevette' => ['de' => 'Teigtaschen mit Garnelen', 'en' => 'Prawn dumplings', 'nl' => 'Dumplings met garnalen'],
    'soupe raviolis chinois' => [
        'de' => 'Suppe mit chinesischen Teigtaschen',
        'en' => 'Chinese dumpling soup',
        'nl' => 'Chinese dumplingsoep',
    ],
    'soupe thaïlandaise' => ['de' => 'Thailändische Suppe', 'en' => 'Thai soup', 'nl' => 'Thaise soep'],
    'soupe pékinois' => ['de' => 'Peking-Suppe', 'en' => 'Peking soup', 'nl' => 'Pekingsoep'],
    'soupe pékinoise' => ['de' => 'Peking-Suppe', 'en' => 'Peking soup', 'nl' => 'Pekingsoep'],
    'soupe poulet' => ['de' => 'Hähnchensuppe', 'en' => 'Chicken soup', 'nl' => 'Kippensoep'],
    'soupe mais et crabe' => ['de' => 'Mais-Krabben-Suppe', 'en' => 'Sweetcorn and crab soup', 'nl' => 'Maïs-krabsoep'],
    'soupe miso' => ['de' => 'Misosuppe', 'en' => 'Miso soup', 'nl' => 'Misosoep'],
    'salade de crevette' => ['de' => 'Garnelensalat', 'en' => 'Prawn salad', 'nl' => 'Garnalensalade'],
    'salade de poulet' => ['de' => 'Hähnchensalat', 'en' => 'Chicken salad', 'nl' => 'Kipsalade'],
    'salade de crabe' => ['de' => 'Krabbensalat', 'en' => 'Crab salad', 'nl' => 'Krabsalade'],
    'salade de soja' => ['de' => 'Sojasprossensalat', 'en' => 'Soy bean salad', 'nl' => 'Sojasalade'],
    'salade wakamé' => ['de' => 'Wakame-Salat', 'en' => 'Wakame salad', 'nl' => 'Wakamesalade'],
    'marmite tofu et légumes' => ['de' => 'Tofu-Gemüse-Topf', 'en' => 'Tofu and vegetable pot', 'nl' => 'Tofu-groentepot'],
    'gyoza chinois' => ['de' => 'Chinesische Gyoza', 'en' => 'Chinese gyoza', 'nl' => 'Chinese gyoza'],
    'gyoza japonais' => ['de' => 'Japanische Gyoza', 'en' => 'Japanese gyoza', 'nl' => 'Japanse gyoza'],
    'menu plats chaud midi' => [
        'de' => 'Mittagsmenü warme Küche',
        'en' => 'Lunch menu, hot dishes',
        'nl' => 'Lunchmenu warme gerechten',
    ],
    'menu sushi midi' => ['de' => 'Mittagsmenü Sushi', 'en' => 'Lunch menu, sushi', 'nl' => 'Lunchmenu sushi'],
    'fondu fuku' => ['de' => 'Fuku-Fondue', 'en' => 'Fuku fondue', 'nl' => 'Fuku-fondue'],
    'bière chinoise' => ['de' => 'Chinesisches Bier', 'en' => 'Chinese beer', 'nl' => 'Chinees bier'],
    'bière japonaise' => ['de' => 'Japanisches Bier', 'en' => 'Japanese beer', 'nl' => 'Japans bier'],
    'aux' => ['de' => 'mit', 'en' => 'with', 'nl' => 'met'],
    'au' => ['de' => 'mit', 'en' => 'with', 'nl' => 'met'],
    'avec' => ['de' => 'mit', 'en' => 'with', 'nl' => 'met'],
    'et' => ['de' => 'und', 'en' => 'and', 'nl' => 'en'],
    'à la' => ['de' => 'mit', 'en' => 'with', 'nl' => 'met'],
    'a la' => ['de' => 'mit', 'en' => 'with', 'nl' => 'met'],
    'de' => ['de' => 'mit', 'en' => 'with', 'nl' => 'met'],
    'poulet' => ['de' => 'Hähnchen', 'en' => 'chicken', 'nl' => 'kip'],
    'bœuf' => ['de' => 'Rind', 'en' => 'beef', 'nl' => 'rund'],
    'canard' => ['de' => 'Ente', 'en' => 'duck', 'nl' => 'eend'],
    'porc' => ['de' => 'Schweinefleisch', 'en' => 'pork', 'nl' => 'varkensvlees'],
    'scampis' => ['de' => 'Scampi', 'en' => 'prawns', 'nl' => 'scampi'],
    'gambas' => ['de' => 'Gambas', 'en' => 'king prawns', 'nl' => 'gamba’s'],
    'crevettes' => ['de' => 'Garnelen', 'en' => 'prawns', 'nl' => 'garnalen'],
    'crevette' => ['de' => 'Garnele', 'en' => 'prawn', 'nl' => 'garnaal'],
    'crabe' => ['de' => 'Krabbe', 'en' => 'crab', 'nl' => 'krab'],
    'saumon' => ['de' => 'Lachs', 'en' => 'salmon', 'nl' => 'zalm'],
    'thon' => ['de' => 'Thunfisch', 'en' => 'tuna', 'nl' => 'tonijn'],
    'tuna' => ['de' => 'Thunfisch', 'en' => 'tuna', 'nl' => 'tonijn'],
    'anguille' => ['de' => 'Aal', 'en' => 'eel', 'nl' => 'paling'],
    'dorade' => ['de' => 'Dorade', 'en' => 'sea bream', 'nl' => 'dorade'],
    'calamars' => ['de' => 'Tintenfisch', 'en' => 'squid', 'nl' => 'inktvis'],
    'entrecote' => ['de' => 'Entrecôte', 'en' => 'Entrecôte', 'nl' => 'Entrecote'],
    'surimi' => ['de' => 'Surimi', 'en' => 'surimi', 'nl' => 'surimi'],
    'omelette' => ['de' => 'Omelett', 'en' => 'omelette', 'nl' => 'omelet'],
    'oeuf' => ['de' => 'Ei', 'en' => 'egg', 'nl' => 'ei'],
    'tofu' => ['de' => 'Tofu', 'en' => 'tofu', 'nl' => 'tofu'],
    'légumes' => ['de' => 'Gemüse', 'en' => 'vegetables', 'nl' => 'groenten'],
    'avocat' => ['de' => 'Avocado', 'en' => 'avocado', 'nl' => 'avocado'],
    'concombre' => ['de' => 'Gurke', 'en' => 'cucumber', 'nl' => 'komkommer'],
    'mangue' => ['de' => 'Mango', 'en' => 'mango', 'nl' => 'mango'],
    'ananas' => ['de' => 'Ananas', 'en' => 'pineapple', 'nl' => 'ananas'],
    'fraise' => ['de' => 'Erdbeere', 'en' => 'strawberry', 'nl' => 'aardbei'],
    'banane' => ['de' => 'Banane', 'en' => 'banana', 'nl' => 'banaan'],
    'pommes' => ['de' => 'Apfel', 'en' => 'apple', 'nl' => 'appel'],
    'oignons' => ['de' => 'Zwiebeln', 'en' => 'onions', 'nl' => 'uien'],
    'champignons' => ['de' => 'Pilze', 'en' => 'mushrooms', 'nl' => 'paddenstoelen'],
    'aubergines' => ['de' => 'Auberginen', 'en' => 'aubergines', 'nl' => 'aubergines'],
    'soja' => ['de' => 'Soja', 'en' => 'soy', 'nl' => 'soja'],
    'wakamé' => ['de' => 'Wakame', 'en' => 'Wakame', 'nl' => 'Wakame'],
    'cheese' => ['de' => 'Frischkäse', 'en' => 'cream cheese', 'nl' => 'roomkaas'],
    'fromage' => ['de' => 'Frischkäse', 'en' => 'cream cheese', 'nl' => 'roomkaas'],
    'cacahuète' => ['de' => 'Erdnuss', 'en' => 'Peanut', 'nl' => 'Pinda'],
    'riz' => ['de' => 'Reis', 'en' => 'rice', 'nl' => 'rijst'],
    'nouilles' => ['de' => 'Nudeln', 'en' => 'noodles', 'nl' => 'noedels'],
    'vermicelles' => ['de' => 'Glasnudeln', 'en' => 'vermicelli', 'nl' => 'vermicelli'],
    'vermicelle' => ['de' => 'Glasnudeln', 'en' => 'vermicelli', 'nl' => 'vermicelli'],
    'raviolis' => ['de' => 'Teigtaschen', 'en' => 'dumplings', 'nl' => 'dumplings'],
    'croquette' => ['de' => 'Krokette', 'en' => 'croquette', 'nl' => 'kroket'],
    'samosas' => ['de' => 'Samosas', 'en' => 'Samosas', 'nl' => 'Samosa’s'],
    'brochettes' => ['de' => 'Spieße', 'en' => 'skewers', 'nl' => 'spiesjes'],
    'filet' => ['de' => 'Filet', 'en' => 'fillet', 'nl' => 'filet'],
    'marmite' => ['de' => 'Topf', 'en' => 'hot pot', 'nl' => 'pot'],
    'assortiment' => ['de' => 'Auswahl', 'en' => 'selection', 'nl' => 'selectie'],
    'soupe' => ['de' => 'Suppe', 'en' => 'soup', 'nl' => 'soep'],
    'salade' => ['de' => 'Salat', 'en' => 'salad', 'nl' => 'salade'],
    'plateau' => ['de' => 'Platte', 'en' => 'platter', 'nl' => 'schotel'],
    'pièces' => ['de' => 'Stück', 'en' => 'pieces', 'nl' => 'stuks'],
    'bière' => ['de' => 'Bier', 'en' => 'beer', 'nl' => 'bier'],
    'ail' => ['de' => 'Knoblauch', 'en' => 'garlic', 'nl' => 'knoflook'],
    'poivre' => ['de' => 'Pfeffer', 'en' => 'pepper', 'nl' => 'peper'],
    'sauce' => ['de' => 'Sauce', 'en' => 'sauce', 'nl' => 'saus'],
    'curry' => ['de' => 'Curry', 'en' => 'curry', 'nl' => 'curry'],
    'basilic' => ['de' => 'Basilikum', 'en' => 'basil', 'nl' => 'basilicum'],
    'mais' => ['de' => 'Mais', 'en' => 'sweetcorn', 'nl' => 'maïs'],
    'végétarien' => ['de' => 'Vegetarisch', 'en' => 'Vegetarian', 'nl' => 'Vegetarisch'],
    'vegetarian' => ['de' => 'vegetarisch', 'en' => 'vegetarian', 'nl' => 'vegetarisch'],
    'personne' => ['de' => 'Person', 'en' => 'person', 'nl' => 'persoon'],
    'vége' => ['de' => 'Vegetarisch', 'en' => 'Vegetarian', 'nl' => 'Vegetarisch'],
    'caramélisées' => ['de' => 'karamellisiert', 'en' => 'caramelised', 'nl' => 'gekarameliseerd'],
    'caramélisé' => ['de' => 'karamellisiert', 'en' => 'caramelised', 'nl' => 'gekarameliseerd'],
    'piquant' => ['de' => 'scharf', 'en' => 'spicy', 'nl' => 'pittig'],
    'spicy' => ['de' => 'scharf', 'en' => 'spicy', 'nl' => 'pittig'],
    'épicé' => ['de' => 'scharf', 'en' => 'spicy', 'nl' => 'pittig'],
    'fumée' => ['de' => 'geräuchert', 'en' => 'smoked', 'nl' => 'gerookt'],
    'frits' => ['de' => 'frittiert', 'en' => 'fried', 'nl' => 'gefrituurd'],
    'grille' => ['de' => 'gegrillt', 'en' => 'grilled', 'nl' => 'gegrild'],
    'cuit' => ['de' => 'gegart', 'en' => 'cooked', 'nl' => 'gegaard'],
    'sautées' => ['de' => 'gebraten', 'en' => 'fried', 'nl' => 'gebakken'],
    'sauté' => ['de' => 'gebraten', 'en' => 'fried', 'nl' => 'gebakken'],
    'vapeur' => ['de' => 'gedämpft', 'en' => 'steamed', 'nl' => 'gestoomd'],
    'chinois' => ['de' => 'chinesisch', 'en' => 'Chinese', 'nl' => 'Chinees'],
    'chinoise' => ['de' => 'chinesisch', 'en' => 'Chinese', 'nl' => 'Chinees'],
    'japonais' => ['de' => 'japanisch', 'en' => 'Japanese', 'nl' => 'Japans'],
    'japonaise' => ['de' => 'japanisch', 'en' => 'Japanese', 'nl' => 'Japans'],
    'pékinois' => ['de' => 'Peking-Art', 'en' => 'Peking style', 'nl' => 'Pekingstijl'],
    'spécial' => ['de' => 'Spezial', 'en' => 'Special', 'nl' => 'Speciaal'],
    'rouge' => ['de' => 'rot', 'en' => 'red', 'nl' => 'rood'],
    'noir' => ['de' => 'schwarz', 'en' => 'black', 'nl' => 'zwart'],
    'minis' => ['de' => 'Mini', 'en' => 'Mini', 'nl' => 'Mini'],
    'printemps' => ['de' => 'Frühling', 'en' => 'Spring', 'nl' => 'Lente'],
    'midi' => ['de' => 'Mittag', 'en' => 'Lunch', 'nl' => 'Lunch'],
    'menu' => ['de' => 'Menü', 'en' => 'Menu', 'nl' => 'Menu'],
];

const KEEP = [
    'sushi',
    'nigiri',
    'sashimi',
    'tataki',
    'tartare',
    'chirashi',
    'maki',
    'uramaki',
    'temaki',
    'california',
    'spring',
    'soya',
    'big',
    'hot',
    'special',
    'rolls',
    'roll',
    'rollen',
    'gyoza',
    'yakitori',
    'edamame',
    'tempura',
    'udon',
    'miso',
    'wasabi',
    'xiao',
    'long',
    'bao',
    'shao',
    'mai',
    'tamago',
    'rainbow',
    'king',
    'queen',
    'kadif',
    'kung',
    'pao',
    'mix',
    'coca-cola',
    'fanta',
    'sprite',
    'spezi',
    'qingdao',
    'asahi',
    'fuku',
    'classic',
    'zero',
    'thäi',
    'sichuan',
    'korea',
    'impérial',
    'fondu',
    'entrée',
];

const OVERRIDES = [
    'Filet de dorade caramélisé' => [
        'de' => 'Karamellisiertes Doradenfilet',
        'en' => 'Caramelised sea bream fillet',
        'nl' => 'Gekarameliseerde doradefilet',
    ],
    'Filet de dorade à l’ail et au poivre' => [
        'de' => 'Doradenfilet mit Knoblauch und Pfeffer',
        'en' => 'Sea bream fillet with garlic and pepper',
        'nl' => 'Doradefilet met knoflook en peper',
    ],
    'Beignet de poulet à la sauce aigre-douce' => [
        'de' => 'Hähnchen im Teigmantel, süß-sauer',
        'en' => 'Battered chicken in sweet & sour sauce',
        'nl' => 'Kip in beslag, zoetzuur',
    ],
    'Entrecote grille avec sauce champignon sur plat chauffant avec oeuf' => [
        'de' => 'Gegrilltes Entrecôte mit Pilzsauce und Ei, auf heißer Platte',
        'en' => 'Grilled entrecôte with mushroom sauce and egg, on a sizzling plate',
        'nl' => 'Gegrilde entrecote met paddenstoelensaus en ei, op een hete plaat',
    ],
    'Gambas à l’ail aux vermicelles' => [
        'de' => 'Gambas mit Knoblauch auf Glasnudeln',
        'en' => 'King prawns with garlic on vermicelli',
        'nl' => 'Gamba’s met knoflook op vermicelli',
    ],
    'Aubergines caramélisées, sauce aigre-douce' => [
        'de' => 'Karamellisierte Auberginen in süß-saurer Sauce',
        'en' => 'Caramelised aubergines in sweet & sour sauce',
        'nl' => 'Gekarameliseerde aubergines in zoetzure saus',
    ],
    'Poulet impérial Kung Pao' => ['de' => 'Hähnchen Kung Pao', 'en' => 'Kung Pao chicken', 'nl' => 'Kung Pao kip'],
    'Bœuf aux poivre noir' => [
        'de' => 'Rind mit schwarzem Pfeffer',
        'en' => 'Beef with black pepper',
        'nl' => 'Rund met zwarte peper',
    ],
    'Thon cuit avec pommes' => [
        'de' => 'Gegarter Thunfisch mit Apfel',
        'en' => 'Cooked tuna with apple',
        'nl' => 'Gegaarde tonijn met appel',
    ],
    'Canard pékinois' => ['de' => 'Peking-Ente', 'en' => 'Peking duck', 'nl' => 'Pekingeend'],
    'Special Rolls Mi-Cuit roll' => ['de' => 'Special Rolls Mi-Cuit', 'en' => 'Special Rolls Mi-Cuit', 'nl' => 'Special Rolls Mi-Cuit'],
    'Special Rolls spicy tuna roll' => [
        'de' => 'Special Rolls Spicy Tuna',
        'en' => 'Special Rolls Spicy Tuna',
        'nl' => 'Special Rolls Spicy Tuna',
    ],
    'Special Rolls Vége King roll' => [
        'de' => 'Special Rolls Vege King',
        'en' => 'Special Rolls Vege King',
        'nl' => 'Special Rolls Vege King',
    ],
    'Special Rolls Bœuf kadif roll' => [
        'de' => 'Special Rolls Rind Kadif',
        'en' => 'Special Rolls Beef Kadif',
        'nl' => 'Special Rolls Rund Kadif',
    ],
    'Curry samosas' => ['de' => 'Curry-Samosas', 'en' => 'Curry samosas', 'nl' => 'Currysamosa’s'],
    'Poulet caramélisé' => ['de' => 'Karamellisiertes Hähnchen', 'en' => 'Caramelised chicken', 'nl' => 'Gekarameliseerde kip'],
    'Poulet caramélisé, sauce aigre-douce' => [
        'de' => 'Karamellisiertes Hähnchen, süß-sauer',
        'en' => 'Caramelised chicken, sweet & sour',
        'nl' => 'Gekarameliseerde kip, zoetzuur',
    ],
    'Bœuf caramélisé avec sauce aigre-douce' => [
        'de' => 'Karamellisiertes Rind in süß-saurer Sauce',
        'en' => 'Caramelised beef in sweet & sour sauce',
        'nl' => 'Gekarameliseerd rund in zoetzure saus',
    ],
    'Udon sauté aux légumes avec sauce korea' => [
        'de' => 'Gebratene Udon mit Gemüse in koreanischer Sauce',
        'en' => 'Fried udon with vegetables in Korean sauce',
        'nl' => 'Gebakken udon met groenten in Koreaanse saus',
    ],
    'Vermicelle sauté aux légumes, sauce coréenne' => [
        'de' => 'Gebratene Glasnudeln mit Gemüse in koreanischer Sauce',
        'en' => 'Fried vermicelli with vegetables in Korean sauce',
        'nl' => 'Gebakken vermicelli met groenten in Koreaanse saus',
    ],
    'Poulet, sauce coréenne' => [
        'de' => 'Hähnchen in koreanischer Sauce',
        'en' => 'Chicken in Korean sauce',
        'nl' => 'Kip in Koreaanse saus',
    ],
    'Udon sautées Canard' => [
        'de' => 'Gebratene Udon mit Ente',
        'en' => 'Fried udon with duck',
        'nl' => 'Gebakken udon met eend',
    ],
    'Vermicelle sautées Canard' => [
        'de' => 'Gebratene Glasnudeln mit Ente',
        'en' => 'Fried vermicelli with duck',
        'nl' => 'Gebakken vermicelli met eend',
    ],
    'Scampis frits' => ['de' => 'Frittierte Scampi', 'en' => 'Fried prawns', 'nl' => 'Gefrituurde scampi'],
    'Légumes sauté' => ['de' => 'Gebratenes Gemüse', 'en' => 'Fried vegetables', 'nl' => 'Gebakken groenten'],
];


/** Häufige Tippfehler aus dem WooCommerce-Katalog. */
const TYPOS = [
    ['~(*UTF)chesse~i', 'cheese'],
    ['~(*UTF)\bsautees\b~i', 'sautées'],
    ['~(*UTF)\bsaute\b~i', 'sauté'],
    ['~(*UTF)\bcaramalis~i', 'caramélis'],
    ['~(*UTF)\bcaramalise\b~i', 'caramélisé'],
    ['~(*UTF)\bpaulet\b~i', 'poulet'],
    ['~(*UTF)\bpoulrt\b~i', 'poulet'],
    ['~(*UTF)\bcrabes?\b~i', 'crabe'],
    ['~(*UTF)\bcarbes?\b~i', 'crabe'],
    ['~(*UTF)\bthan\b~i', 'thon'],
    ['~(*UTF)\bnigri\b~i', 'Nigiri'],
    ['~(*UTF)\bdprade\b~i', 'dorade'],
    ['~(*UTF)\bgrenouiles\b~i', 'grenouilles'],
    ['~(*UTF)\bgrenouiles?\b~i', 'grenouilles'],
    ['~(*UTF)\bpiquand\b~i', 'piquant'],
    ['~(*UTF)\bsplcy\b~i', 'spicy'],
    ['~(*UTF)\bteamaki\b~i', 'Temaki'],
    ['~(*UTF)\brolle\b~i', 'roll'],
    ['~(*UTF)\bmunu\b~i', 'Menu'],
    ['~(*UTF)\bvege\b~i', 'Végé'],
    ['~(*UTF)\bbeignei\b~i', 'Beignet'],
    ['~(*UTF)\bpéikinoise\b~i', 'pékinoise'],
    ['~(*UTF)\bthä(?![a-zà-ÿ])~i', 'thäi'],
    ['~(*UTF)\bsautée aux poulet\b~i', 'sautées au poulet'],
    // „cheese8p“ → „cheese 8p“
    ['~(*UTF)([a-zà-ÿ])(\d+p)\b~', '$1 $2'],
    ['~(*UTF)´~', '’'],
    ['~(*UTF)`~', '’'],
    ["~(*UTF)'~", '’'],
    ['~(*UTF)\bBoeuf\b~', 'Bœuf'],
    ['~(*UTF)\bboeuf\b~', 'bœuf'],
];

/** Gruppennamen, die im Gerichtnamen wiederholt werden („Nigiri Saumon“ unter „Nigiri“). */
const REDUNDANT_PREFIX = [
    '~(*UTF)^(hot[' . WS . ']*rolls?)[' . WS . ']+~i',
    '~(*UTF)^(big[' . WS . ']*rolls?)[' . WS . ']+~i',
    '~(*UTF)^(spring[' . WS . ']*rolls?)[' . WS . ']+~i',
    '~(*UTF)^(soya[' . WS . ']*rolls?)[' . WS . ']+~i',
    '~(*UTF)^(maki[' . WS . ']*rolls?)[' . WS . ']+~i',
    '~(*UTF)^(special[' . WS . ']*rolls?|spécial[' . WS . ']*rolls?)[' . WS . ']+~i',
    '~(*UTF)^(uramaki)[' . WS . ']+~i',
    '~(*UTF)^(temaki)[' . WS . ']+~i',
    '~(*UTF)^(nigiri)[' . WS . ']+~i',
    '~(*UTF)^(sashimi)[' . WS . ']+~i',
    '~(*UTF)^(tataki)[' . WS . ']+~i',
    '~(*UTF)^(tartare)[' . WS . ']+~i',
    '~(*UTF)^(chirashi)[' . WS . ']+~i',
    '~(*UTF)^(california)[' . WS . ']+~i',
    '~(*UTF)^(saumon[' . WS . ']*roll)[' . WS . ']+~i',
];

/** Schärfe-Kennzeichnung anhand des Gerichtnamens. */
const SPICY_RE = '~(*UTF)piquant|spicy|sichuan|épicé|epice|curry rouge|kung pao|basilic thä?i~i';

/*
 * Vegetarisch-Kennzeichnung. In WooCommerce steckt nur ein Teil der
 * vegetarischen Gerichte in der Kategorie „Végétarien“. Zusätzlich gilt:
 *  – der Name sagt es ausdrücklich (California Végétarien, Vége King roll …)
 *  – der Name nennt nur pflanzliche Zutaten oder Käse (Maki Avocat cheese,
 *    Gyoza aux légumes, Edamame) und nichts aus VEG_NEIN.
 * VEG_NEIN schliesst auch aus, was oft versteckt Fisch oder Fleisch enthält
 * (Currypaste, Miso-Brühe, Tempura) oder dessen Füllung der Name nicht nennt
 * (Spezialrollen, Menüs, Platten). Im Zweifel bleibt ein Gericht unmarkiert.
 */
const VEG_JA_RE = '~(*UTF)v[ée]g[ée]tarien|\\bv[ée]g[ée]\\b|vegan~i';
const VEG_ZUTAT_RE = '~(*UTF)avocat|concombre|mangue|l[ée]gume|edamame|banane|fromage|cheese~i';
const VEG_NEIN_RE = '~(*UTF)saumon|thon|crevette|scampi|poulet|b(œ|oe)uf|canard|porc|anguille|surimi|crabe|'
    . 'poisson|calamar|seiche|grenouille|tempura|miso|curry|thä?i|sp[ée]cial|menu|plateau|sashimi|chirashi~i';

function istVegetarisch(string $name, array $cats): bool
{
    if (in_array('vegetarien', $cats, true)) {
        return true;
    }
    if (preg_match(VEG_JA_RE, $name) === 1) {
        return true;
    }
    return preg_match(VEG_ZUTAT_RE, $name) === 1 && preg_match(VEG_NEIN_RE, $name) !== 1;
}

const LANGS = ['de', 'en', 'nl'];

/* ==================================================================
   Aufruf: Kommandozeile (Cronjob) oder Browser
   ================================================================== */

$imBrowser = PHP_SAPI !== 'cli';
if ($imBrowser) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    set_time_limit(180);
}

if (!is_dir(INTERN)) {
    @mkdir(INTERN, 0755, true);
}
$sperrdatei = INTERN . '/menu-abgleich.lock';

if ($imBrowser && is_file($sperrdatei) && time() - (int) filemtime($sperrdatei) < BROWSER_ABSTAND) {
    $warte = BROWSER_ABSTAND - (time() - (int) filemtime($sperrdatei));
    echo "Die Karte wurde gerade erst abgeglichen. Bitte in {$warte} Sekunden noch einmal laden.\n";
    exit;
}

$sperre = @fopen($sperrdatei, 'c');
if ($sperre === false || !flock($sperre, LOCK_EX | LOCK_NB)) {
    echo "Ein Abgleich läuft gerade schon.\n";
    exit;
}

$unbekannt = [];

try {
    // Der Banner hängt nicht an der Karte: auch wenn WooCommerce gerade
    // klemmt, soll ein Ferienhinweis erscheinen oder verschwinden.
    try {
        $bannerMeldung = bannerAbgleichen();
        if ($bannerMeldung !== null) {
            echo date('c') . " $bannerMeldung\n";
        }
    } catch (Throwable $e) {
        $bannerText = date('c') . ' Banner NICHT aktualisiert: ' . $e->getMessage() . "\n";
        $imBrowser ? print($bannerText) : fwrite(STDERR, $bannerText);
    }

    $meldung = abgleichen($unbekannt);
    touch($sperrdatei);
    // Unverändert: still bleiben, damit der Cronjob keine Ausgabe erzeugt.
    if ($meldung !== null) {
        echo date('c') . " $meldung\n";
        if ($unbekannt) {
            ksort($unbekannt);
            echo '  Ohne Übersetzung (bleiben französisch): ' . implode(', ', array_keys($unbekannt)) . "\n";
        }
    } elseif ($imBrowser) {
        echo "Speisekarte ist aktuell – keine Änderung in WooCommerce.\n";
    }
} catch (Throwable $e) {
    touch($sperrdatei);
    $text = date('c') . ' Speisekarte NICHT aktualisiert: ' . $e->getMessage() . "\n";
    if ($imBrowser) {
        http_response_code(502);
        echo $text;
    } else {
        fwrite(STDERR, $text);
        exit(1);
    }
} finally {
    flock($sperre, LOCK_UN);
    fclose($sperre);
}

/* ==================================================================
   Abgleich
   ================================================================== */

/** Gibt eine Meldung zurück, wenn geschrieben wurde, sonst null. */
function abgleichen(array &$unbekannt): ?string
{
    $raw = alleProdukte();
    $featured = [];
    foreach (holeJson(API . '/products?featured=true&per_page=100')[1] as $p) {
        $featured[$p['id']] = true;
    }
    $isPopular = fn (array $p, string $code): bool => $featured
        ? isset($featured[$p['id']])
        : in_array($code, POPULAR_CODES, true);

    $variants = [];
    foreach ($raw as $product) {
        if (($product['type'] ?? '') === 'variable') {
            $variants[$product['id']] = resolveVariants($product, $unbekannt);
        }
    }

    $dishes = [];
    foreach ($raw as $p) {
        ['code' => $code, 'title' => $title] = parseName($p['name'] ?? '');
        $desc = parseDescription(firstTruthy($p['short_description'] ?? '', $p['description'] ?? ''), (int) $p['id']);
        $overridden = nimm(NAME_OVERRIDES, $p['id']);
        $fullTitle = $overridden !== null ? fixTypos($overridden) : $title;
        $cats = array_map(fn ($c) => $c['slug'], $p['categories'] ?? []);
        $choices = $variants[$p['id']] ?? null;
        $short = shortTitle($fullTitle);

        $dish = [
            'id' => $p['id'],
            'code' => $code,
            'name' => $fullTitle,
            'short' => $short,
            't' => translateDish($fullTitle, $unbekannt),
            'tShort' => translateDish($short, $unbekannt),
            'price' => preis($p['prices']),
            'description' => $desc['description'],
            'allergens' => $desc['allergens'],
        ];
        if ($choices !== null) {
            $dish['choices'] = $choices;
        }
        $dish += [
            'orderable' => ($p['type'] ?? '') !== 'variable' || count($choices ?? []) > 0,
            'image' => firstTruthy($p['images'][0]['src'] ?? ''),
            'thumb' => firstTruthy($p['images'][0]['thumbnail'] ?? ''),
            'cats' => $cats,
            'veg' => istVegetarisch($fullTitle, $cats),
            'spicy' => preg_match(SPICY_RE, $fullTitle) === 1,
            'popular' => $isPopular($p, $code),
            'inStock' => ($p['is_in_stock'] ?? null) !== false,
            'purchasable' => ($p['is_purchasable'] ?? null) !== false,
        ];
        $dishes[] = $dish;
    }

    // Gerichte den Rubriken zuordnen – jedes Gericht genau einmal.
    // Spezifische Rubriken (kleiner `claim`) greifen zuerst zu.
    $used = [];
    $claimed = [];
    $byClaim = SECTIONS;
    usort($byClaim, fn ($a, $b) => ($a['claim'] ?? 9) <=> ($b['claim'] ?? 9));
    foreach ($byClaim as $section) {
        $claimed[$section['id']] = [];
        foreach ($section['groups'] as $group) {
            $list = array_values(array_filter(
                $dishes,
                fn ($d) => !isset($used[$d['id']]) && array_intersect($group['slugs'], $d['cats']),
            ));
            usort($list, 'sortDishes');
            foreach ($list as $d) {
                $used[$d['id']] = true;
            }
            $claimed[$section['id']][] = $list;
        }
    }

    $ohneCats = fn (array $d): array => array_diff_key($d, ['cats' => 0]);
    $sections = [];
    foreach (SECTIONS as $section) {
        $groups = [];
        foreach ($section['groups'] as $i => $group) {
            $items = array_map($ohneCats, $claimed[$section['id']][$i]);
            if ($items) {
                $groups[] = ['label' => $group['label'] ?? null, 'items' => $items];
            }
        }
        if ($groups) {
            $sections[] = ['id' => $section['id'], 'icon' => $section['icon'], 'label' => $section['label'], 'groups' => $groups];
        }
    }

    $orphans = array_values(array_filter($dishes, fn ($d) => !isset($used[$d['id']])));
    if ($orphans) {
        usort($orphans, 'sortDishes');
        $sections[] = [
            'id' => 'autres',
            'icon' => 'bowl',
            'label' => ['fr' => 'Autres', 'de' => 'Weitere', 'en' => 'More', 'nl' => 'Overige'],
            'groups' => [['label' => null, 'items' => array_map($ohneCats, $orphans)]],
        ];
    }

    $count = 0;
    foreach ($sections as $s) {
        foreach ($s['groups'] as $g) {
            $count += count($g['items']);
        }
    }
    if ($count < MINDEST_GERICHTE) {
        throw new RuntimeException("nur $count Gerichte erhalten – bisherige Karte bleibt stehen");
    }

    // Unverändert? Dann bleibt die Datei, wie sie ist.
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;
    $vorher = is_file(ZIEL) ? json_decode((string) file_get_contents(ZIEL), true) : null;
    if (is_array($vorher) && ($vorher['count'] ?? null) === $count
        && json_encode($vorher['sections'] ?? null, $flags) === json_encode($sections, $flags)) {
        return null;
    }

    $out = [
        'generatedAt' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z'),
        'currency' => 'EUR',
        'count' => $count,
        'sections' => $sections,
    ];

    if (!is_dir(dirname(ZIEL)) && !mkdir(dirname(ZIEL), 0755, true)) {
        throw new RuntimeException('Ordner data/ fehlt und lässt sich nicht anlegen');
    }
    // Erst daneben schreiben, dann umbenennen: Besucher sehen nie eine halbe Datei.
    $temp = ZIEL . '.neu';
    if (file_put_contents($temp, json_encode($out, $flags) . "\n", LOCK_EX) === false || !rename($temp, ZIEL)) {
        @unlink($temp);
        throw new RuntimeException('data/menu.json lässt sich nicht schreiben');
    }

    return sprintf('Speisekarte aktualisiert: %d Gerichte in %d Rubriken', $count, count($sections));
}

/* ==================================================================
   Hinweis-Banner
   ================================================================== */

/** WordPress-HTML → reiner Text (Absätze bleiben getrennt). */
function bannerText(string $html): string
{
    $html = preg_replace('~<(script|style|template)\b.*?</\1\s*>~is', '', $html) ?? '';
    $html = preg_replace('~<\s*br\s*/?>|</\s*(p|div|li|h[1-6]|blockquote)\s*>~i', "\n", $html) ?? '';
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return str_replace("\u{a0}", ' ', $text);
}

/** Schreibt data/banner.json. Gibt eine Meldung zurück, wenn sich etwas geändert hat. */
function bannerAbgleichen(): ?string
{
    [, $seiten] = holeJson(BANNER_API);
    $seite = $seiten[0] ?? null;

    $banner = ['aktiv' => false];
    if (is_array($seite)) {
        $titel = trim(preg_replace('~\s+~u', ' ', bannerText((string) ($seite['title']['rendered'] ?? ''))) ?? '');
        $absaetze = [];
        foreach (explode("\n", bannerText((string) ($seite['content']['rendered'] ?? ''))) as $zeile) {
            $zeile = trim(preg_replace('~[ \t]+~u', ' ', $zeile) ?? '');
            if ($zeile !== '') {
                $absaetze[] = mb_substr($zeile, 0, 600);
            }
        }
        if ($titel !== '' || $absaetze) {
            $banner = [
                'aktiv' => true,
                'id' => (int) ($seite['id'] ?? 0),
                'stand' => (string) ($seite['modified_gmt'] ?? ''),
                'titel' => mb_substr($titel, 0, 160),
                'absaetze' => array_slice($absaetze, 0, 12),
            ];
        }
    }

    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
    $json = json_encode($banner, $flags) . "\n";
    if (is_file(BANNER_ZIEL) && file_get_contents(BANNER_ZIEL) === $json) {
        return null;
    }
    if (!is_dir(dirname(BANNER_ZIEL)) && !mkdir(dirname(BANNER_ZIEL), 0755, true)) {
        throw new RuntimeException('Ordner data/ fehlt und lässt sich nicht anlegen');
    }
    $temp = BANNER_ZIEL . '.neu';
    if (file_put_contents($temp, $json, LOCK_EX) === false || !rename($temp, BANNER_ZIEL)) {
        @unlink($temp);
        throw new RuntimeException('data/banner.json lässt sich nicht schreiben');
    }
    return $banner['aktiv'] ? 'Banner eingeschaltet: ' . ($banner['titel'] ?: '(ohne Titel)') : 'Banner ausgeschaltet';
}

/* ==================================================================
   Abruf
   ================================================================== */

/** GET mit JSON-Antwort. Gibt [Kopfzeilen, Daten] zurück. */
function holeJson(string $url): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP-Erweiterung cURL fehlt');
    }
    $kopf = [];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 40,
        CURLOPT_USERAGENT => 'fuku-menu-abgleich',
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_HEADERFUNCTION => function ($ch, string $zeile) use (&$kopf): int {
            $teile = explode(':', $zeile, 2);
            if (count($teile) === 2) {
                $kopf[strtolower(trim($teile[0]))] = trim($teile[1]);
            }
            return strlen($zeile);
        },
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $fehler = curl_error($ch);

    if (!is_string($body) || $status !== 200) {
        throw new RuntimeException("Store API antwortet mit $status" . ($fehler ? " ($fehler)" : '') . " auf $url");
    }
    $daten = json_decode($body, true);
    if (!is_array($daten)) {
        throw new RuntimeException("keine gültige Antwort von $url");
    }
    return [$kopf, $daten];
}

function alleProdukte(): array
{
    $items = [];
    for ($page = 1; $page <= 20; $page++) {
        [$kopf, $batch] = holeJson(API . "/products?per_page=100&page=$page");
        array_push($items, ...$batch);
        if ($page >= (int) ($kopf['x-wp-totalpages'] ?? 1)) {
            break;
        }
    }
    return $items;
}

function preis(?array $prices): int|float|null
{
    if (!$prices) {
        return null;
    }
    return (int) $prices['price'] / 10 ** (int) $prices['currency_minor_unit'];
}

/** Name mit Übersetzungen – dieselbe Form wie bei den Gerichten. */
function named(string $raw, array &$unbekannt): array
{
    $name = tidy($raw);
    return ['name' => $name, 't' => translateDish($name, $unbekannt)];
}

/**
 * Variable Produkte (Mittagsmenüs, Fondue) brauchen beim Bestellen eine
 * konkrete Variante. Jede Variante wird zu einer bestellbaren Option mit
 * eigener ID und eigenem Preis.
 */
function resolveVariants(array $product, array &$unbekannt): array
{
    $detail = holeJson(API . '/products/' . $product['id'])[1];

    // Slug → Anzeigename je Attribut
    $termNames = [];
    foreach ($detail['attributes'] ?? [] as $attr) {
        foreach ($attr['terms'] ?? [] as $term) {
            $termNames[$attr['name'] . '|' . $term['slug']] = $term['name'];
        }
    }
    $termName = fn (array $a, string $sonst): string => firstTruthy($termNames[$a['name'] . '|' . $a['value']] ?? '', $sonst);

    $fixed = [];
    $open = [];

    foreach ($detail['variations'] ?? [] as $variation) {
        $attrs = $variation['attributes'] ?? [];
        if (!$attrs) {
            continue;
        }
        $info = holeJson(API . '/products/' . $variation['id'])[1];
        $leer = fn ($a) => ($a['value'] ?? '') === '' || $a['value'] === null;

        // Variante mit „Beliebig …“: Der Gast wählt selbst, etwa Vorspeise und
        // Hauptgericht beim Mittagsmenü.
        if (array_filter($attrs, $leer)) {
            $pick = [];
            foreach (array_filter($attrs, $leer) as $a) {
                $terms = [];
                foreach ($detail['attributes'] ?? [] as $d) {
                    if ($d['name'] === $a['name']) {
                        $terms = $d['terms'] ?? [];
                        break;
                    }
                }
                $pick[] = ['attribute' => $a['name']] + named($a['name'], $unbekannt) + [
                    'options' => array_map(fn ($term) => ['value' => $term['slug']] + named($term['name'], $unbekannt), $terms),
                ];
            }
            $alleHabenOptionen = !array_filter($pick, fn ($g) => !$g['options']);
            if ($alleHabenOptionen) {
                $label = implode(' · ', array_map(
                    fn ($a) => $termName($a, $a['value']),
                    array_values(array_filter($attrs, fn ($a) => !$leer($a))),
                ));
                $open[] = [
                    'id' => $variation['id'],
                    'label' => $label,
                    't' => translateDish($label, $unbekannt),
                    'price' => preis($info['prices'] ?? null),
                    'pick' => $pick,
                ];
            }
            continue;
        }

        $label = implode(' · ', array_map(fn ($a) => $termName($a, str_replace('-', ' ', $a['value'])), $attrs));
        // Was im Menü steckt, steht in der Beschreibung der Variante – eine Zeile je Bestandteil.
        $items = [];
        foreach (explode("\n", tidy($info['description'] ?? '')) as $zeile) {
            $zeile = jsTrim($zeile);
            if ($zeile !== '') {
                $items[] = named($zeile, $unbekannt);
            }
        }
        $option = [
            'id' => $variation['id'],
            'label' => $label,
            't' => translateDish($label, $unbekannt),
            'price' => preis($info['prices'] ?? null),
        ];
        if ($items) {
            $option['items'] = $items;
        }
        $fixed[] = $option;
    }

    // Feste Varianten haben Vorrang; eine freie Auswahl gibt es nur, wenn
    // das Produkt ausschliesslich daraus besteht.
    return $fixed ?: array_slice($open, 0, 1);
}

/* ==================================================================
   Textbereinigung
   ================================================================== */

/** Wert aus einer Tabelle oder null, wenn der Schlüssel fehlt. */
function nimm(array $tabelle, int|string $schluessel): mixed
{
    return array_key_exists($schluessel, $tabelle) ? $tabelle[$schluessel] : null;
}

/** Erster Wert, der in JavaScript als „wahr“ gälte (nicht leer). */
function firstTruthy(mixed ...$werte): mixed
{
    foreach ($werte as $w) {
        if ($w !== '' && $w !== null && $w !== false && $w !== 0) {
            return $w;
        }
    }
    return end($werte);
}

function jsTrim(string $s): string
{
    return preg_replace('~(*UTF)^[' . WS . ']+|[' . WS . ']+$~D', '', $s);
}

function ucFirst8(string $s): string
{
    return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

function stripTags(string $s): string
{
    $s = preg_replace('~<br\s*/?>~i', "\n", $s);
    $s = preg_replace('~</(p|div|li)>~i', "\n", $s);
    $s = preg_replace('~<[^>]*>~', '', $s);
    foreach ([['&nbsp;', ' '], ['&amp;', '&'], ['&#8217;', '’'], ['&rsquo;', '’'], ['&#8211;', '–'], ['&ndash;', '–'], ['&eacute;', 'é'], ['&quot;', '"']] as [$von, $zu]) {
        $s = str_replace($von, $zu, $s);
    }
    return $s;
}

function fixTypos(string $s): string
{
    foreach (TYPOS as [$re, $zu]) {
        $s = preg_replace($re, $zu, $s);
    }
    return $s;
}

function tidy(string $s): string
{
    $s = preg_replace('~[ \t]+~', ' ', fixTypos(stripTags($s)));
    return jsTrim(preg_replace('~\n{2,}~', "\n", $s));
}

/** Zerlegt "1,4,11" oder "311" in gültige Allergencodes 1–14. */
function splitAllergenToken(string $token): array
{
    $t = jsTrim(mb_strtoupper($token));
    if ($t === '') {
        return [];
    }
    if (preg_match('~^\d{1,2}[A-C]?$~D', $t) && (int) preg_replace('~[A-C]~', '', $t, 1) <= 14) {
        return [$t];
    }
    // Zusammengeschriebene Ziffern greedy in gültige Zahlen zerlegen.
    $out = [];
    $chars = mb_str_split($t);
    $i = 0;
    while ($i < count($chars)) {
        $two = implode('', array_slice($chars, $i, 2));
        if (preg_match('~^\d\d$~D', $two) && (int) $two >= 10 && (int) $two <= 14) {
            $out[] = $two;
            $i += 2;
        } elseif (preg_match('~^\d$~D', $chars[$i])) {
            $out[] = $chars[$i];
            $i += 1;
        } else {
            $i += 1;
        }
    }
    return $out;
}

/** Trennt Allergenangaben vom restlichen Beschreibungstext. */
function parseDescription(string $raw, int $id): array
{
    $text = tidy($raw);
    $allergens = [];
    $kept = [];
    $sammle = function (string $teil) use (&$allergens): void {
        foreach (preg_split('~(*UTF)[,.;' . WS . ']+~', $teil, -1, PREG_SPLIT_NO_EMPTY) as $tok) {
            foreach (splitAllergenToken($tok) as $c) {
                $allergens[$c] = true;
            }
        }
    };

    foreach (explode("\n", $text) as $line) {
        if (preg_match('~(*UTF)^[' . WS . ']*(?:a?llerg\w*|allergie)[' . WS . ']*[:' . WS . '][' . WS . ']*(.+)$~iD', $line, $m)) {
            $sammle($m[1]);
            continue;
        }
        // Zeilen, die nur aus Codes bestehen (z. B. "1A").
        if (preg_match('~(*UTF)^[' . WS . ']*\d{1,2}[A-C]?([' . WS . ']*[,.][' . WS . ']*\d{1,2}[A-C]?)*[' . WS . ']*$~iD', $line)) {
            $sammle($line);
            continue;
        }
        if (jsTrim($line) !== '') {
            $kept[] = jsTrim($line);
        }
    }

    $list = nimm(ALLERGEN_OVERRIDES, $id) ?? array_map('strval', array_keys($allergens));
    usort($list, fn ($a, $b) => ((int) $a <=> (int) $b) ?: strcmp($a, $b));
    return ['description' => implode("\n", $kept), 'allergens' => $list];
}

/** Zieht die Artikelnummer ("H2", "108", "40A") aus dem Produktnamen. */
function parseName(string $rawName): array
{
    $name = tidy($rawName);
    if (preg_match('~(*UTF)^([A-Z]{1,3}[' . WS . ']?\d{1,3}[A-Z]?|\d{1,3}[A-Z]?)[' . WS . ']*[.·:][' . WS . ']*(.+)$~D', $name, $m)) {
        return ['code' => mb_strtoupper(preg_replace('~(*UTF)[' . WS . ']+~', '', $m[1])), 'title' => jsTrim($m[2])];
    }
    // "PLATEAU 5 24 pièces" → Code P5
    if (preg_match('~(*UTF)^PLATEAU[' . WS . ']*(\d+)[' . WS . ']*(.*)$~iD', $name, $m)) {
        return ['code' => 'P' . $m[1], 'title' => 'Plateau ' . $m[1] . ($m[2] !== '' ? ' · ' . jsTrim($m[2]) : '')];
    }
    return ['code' => '', 'title' => $name];
}

function shortTitle(string $title): string
{
    foreach (REDUNDANT_PREFIX as $re) {
        $next = preg_replace($re, '', $title, 1);
        if ($next !== $title && mb_strlen(jsTrim($next)) > 2) {
            return ucFirst8($next);
        }
    }
    return $title;
}

/** Sortiert nach numerischer Artikelnummer, Gerichte ohne Nummer zuletzt. */
function sortDishes(array $a, array $b): int
{
    static $collator = null;
    if ($collator === null && class_exists('Collator')) {
        $collator = new Collator('fr');
    }
    $vergleiche = fn (string $x, string $y): int => $collator ? (int) $collator->compare($x, $y) : strcmp($x, $y);

    $da = preg_replace('~\D~', '', $a['code']);
    $db = preg_replace('~\D~', '', $b['code']);
    if ($da === '' && $db === '') {
        return $vergleiche($a['name'], $b['name']);
    }
    if ($da === '') {
        return 1;
    }
    if ($db === '') {
        return -1;
    }
    return ((int) $da <=> (int) $db) ?: $vergleiche($a['code'], $b['code']);
}

/* ==================================================================
   Übersetzung der Gerichtnamen
   ================================================================== */

function translateDish(string $name, array &$unbekannt): array
{
    if (($direkt = nimm(OVERRIDES, $name)) !== null) {
        return $direkt;
    }

    // Mengenangaben wie „5p“ oder „12p“ hängen wir unverändert wieder an.
    $portion = preg_match('~(*UTF)[' . WS . '](\d+[' . WS . ']?p)$~iD', $name, $m) ? $m : null;
    $core = $portion ? mb_substr($name, 0, mb_strlen($name) - mb_strlen($portion[0])) : $name;
    $suffix = $portion ? ' ' . $portion[1] : '';

    if (($byCore = nimm(OVERRIDES, $core)) !== null) {
        $out = [];
        foreach (LANGS as $l) {
            $out[$l] = $byCore[$l] . $suffix;
        }
        return $out;
    }

    $out = [];
    foreach (LANGS as $l) {
        $out[$l] = translateTo($core, $l, $unbekannt) . $suffix;
    }
    return $out;
}

/** Greedy: an jeder Stelle die längste bekannte Wendung ersetzen. */
function translateTo(string $text, string $lang, array &$unbekannt): string
{
    static $sorted = null;
    if ($sorted === null) {
        $sorted = array_map('strval', array_keys(PHRASES));
        usort($sorted, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    }

    $words = preg_split('~(*UTF)[' . WS . ']+~', $text, -1, PREG_SPLIT_NO_EMPTY);
    $parts = [];
    $i = 0;
    $n = count($words);

    while ($i < $n) {
        $hit = null;
        foreach ($sorted as $phrase) {
            $len = count(explode(' ', $phrase));
            if ($i + $len > $n) {
                continue;
            }
            $candidate = mb_strtolower(implode(' ', array_slice($words, $i, $len)));
            if (str_ends_with($candidate, ',')) {
                $candidate = substr($candidate, 0, -1);
            }
            if ($candidate === $phrase) {
                $hit = [$phrase, $len];
                break;
            }
        }

        if ($hit) {
            [$phrase, $len] = $hit;
            $comma = str_ends_with($words[$i + $len - 1], ',') ? ',' : '';
            $parts[] = PHRASES[$phrase][$lang] . $comma;
            $i += $len;
            continue;
        }

        $word = $words[$i];
        $bare = preg_replace('~(*UTF)[,·]$~D', '', mb_strtolower($word));
        if (!in_array($bare, KEEP, true) && preg_match('~(*UTF)[a-zà-ÿœ]~i', $bare) && !preg_match('~^\d~', $bare)) {
            $unbekannt[$bare] = true;
        }
        $parts[] = $word;
        $i += 1;
    }

    $out = implode(' ', $parts);

    // „Special Rolls Mango roll“ – das angehängte roll ist überflüssig.
    if (preg_match('~rolls~i', $out)) {
        $out = preg_replace('~(*UTF)[' . WS . ']roll$~iD', '', $out);
    }
    // Im Deutschen und Niederländischen sind Substantive gross.
    if ($lang !== 'en') {
        $out = preg_replace('~\broll(s?)\b~', 'Roll$1', $out);
    }

    $out = preg_replace('~(*UTF)[' . WS . ']+~', ' ', $out);
    $out = preg_replace('~(*UTF)[' . WS . ']+,~', ',', $out);
    $out = preg_replace('~(*UTF)[' . WS . ']+·[' . WS . ']+~', ' · ', $out);
    return ucFirst8(jsTrim($out));
}
