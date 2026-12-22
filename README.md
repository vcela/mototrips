# Moto Trips

Plánovač zábavných výletů na motorce od [Andyho cestopisů](https://andyhocestopisy.cz/). Na mapě vygeneruje **okruh** nebo trasu **z A do B** podle času nebo kilometrů a dává přednost silnicím se zatáčkami, kopci a výhledy. Trasu jde poslat do Google Maps, Waze, stáhnout jako GPX nebo sdílet odkazem s vlastním náhledem.

S účtem si jezdec trasy ukládá, odškrtává projeté, nechá si vygenerovat další návrhy, hodnotí místa a dává trasy do hitparády. Správce má navíc `/statistiky` (návštěvnost a používání, bez cookies) a `/sprava` (migrace databáze a kontrola serveru).

Běží na `andyhocestopisy.cz/mototrips`.

## Jak to funguje

1. **Offline data** (`tools/osm-import`): Python skript projde OpenStreetMap pro ČR a okolní země (seznam v DEPLOY.md), spočítá „zatáčkovost“ silnic (poloměr zatáček, podíl v obcích) a vybere zábavné úseky a zajímavá místa (rozhledny, vyhlídky, hrady, sedla…). Výsledek se nahraje do MySQL.
2. **Generátor** (`app/Services/Generator`): kolem startu (nebo mezi A a B) vybere nejlepší úseky, poskládá z nich několik kandidátů a nechá je propojit přes [openrouteservice](https://openrouteservice.org/).
3. **Zatáčkometr** (`app/Services/Scoring`): každou trasu ohodnotí 0–100 podle zatáček, převýšení, míst po cestě a klidu (bez opakování a hlavních tahů). Vrátí 3 nejlepší odlišné varianty.

## Stack

- PHP 8.2+ (vlastní lehké MVC, PDO), MariaDB/MySQL
- LESS (BEM) → CSS, vanilla JS, [Leaflet](https://leafletjs.com/) (lokálně v `public/assets/vendor`)
- Mapové podklady a hledání adres: [Mapy.com REST API](https://developer.mapy.com/)
- Routování: openrouteservice (výměnné přes `RoutingProvider`)
- Data silnic a míst: © přispěvatelé OpenStreetMap (ODbL)

## Struktura

```
app/            Core (router, view, session…), Controllers, Services, Views
bin/            CLI: migrate.php, create-user.php, import-dataset.php
config/         config.php (čte .env), routes.php
less/           tokens.less (barvy, písma, rozměry), components/*.less
migrations/     SQL schéma
public/         docroot: index.php, .htaccess, assets/
storage/        logy, sessions, cache, dataset, geo (databáze zemí pro statistiky)
tests/          generator_smoke.php (generátor s falešným routerem), accounts_check.php (účty, trasy, hlasy, hodnocení)
tools/osm-import/  zpracování OSM dat (Python)
```

## Lokální spuštění (WAMP)

1. `composer dump-autoload` (volitelné, bez Composeru funguje vestavěný autoloader).
2. Zkopíruj `.env.example` na `.env.local` a vyplň DB a API klíče, `APP_BASE=/mototrips`, `APP_DEBUG=1`.
3. Ve WAMP přidej alias `/mototrips` → `C:/WWWClaude/mototrips/public` (viz DEPLOY.md).
4. `php bin/migrate.php` a `php bin/create-user.php tvuj@email.cz "Andy" owner`.
5. Data silnic: `php bin/import-dataset.php` (CSV ze `storage/dataset`, viz DEPLOY.md).
6. `npm install` a `npm run build` po změně LESS nebo JS.

Podrobnosti k nasazení a provozu: [DEPLOY.md](DEPLOY.md).

## Licence

Copyright © 2026 Ondřej Huk. Kód je pod licencí [GNU AGPL v3](LICENSE): smíš ho používat i měnit, ale když upravenou verzi šíříš nebo provozuješ na webu, musíš jejím uživatelům nabídnout zdrojový kód pod stejnou licencí.

Části třetích stran mají vlastní licence:

- Leaflet: BSD 2-Clause ([text](public/assets/vendor/leaflet/LICENSE))
- písma Montserrat, Montserrat Alternates, Lora a Caveat: SIL OFL 1.1 ([text](public/assets/fonts/OFL.txt))
- data silnic a míst z OpenStreetMap: ODbL (nejsou součástí repozitáře)
- databáze zemí DB-IP Lite: CC BY 4.0 (není součástí repozitáře)
