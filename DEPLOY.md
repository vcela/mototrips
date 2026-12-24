# Moto Trips — nasazení a provoz

## Přehled příkazů

Všechny příkazy jsou jen pro lokální počítač. Na Webglobe se nic nespouští, migrace dělá tlačítko na stránce `/sprava`.

| Co | Příkaz |
|---|---|
| Instalace build nástrojů | `npm install` |
| Build CSS + JS | `npm run build` (nebo `npm run css`, `npm run js`) |
| Migrace DB | `php bin/migrate.php` |
| Uživatel / změna hesla | `php bin/create-user.php email "Jméno" owner` |
| Import dat silnic a míst | `php bin/import-dataset.php [složka]` (výchozí `storage/dataset`) |
| Test generátoru bez API | `php tests/generator_smoke.php` |
| Test účtů, uložených tras a hodnocení | `php tests/accounts_check.php` (vše vrátí zpět) |
| Stažení OSM dat | `cd tools/osm-import && python download_extracts.py` |
| Výpočet zábavných úseků | `python build_dataset.py --out ../../storage/dataset data/*.osm.pbf` |

Zdrojový JS je v `public/assets/js/src/` (`ui.js` na každé stránce, `app.js` plánovač, `trip.js` stránka trasy), minifikovaný výstup o složku výš. `help.js` a `navstevy.js` se nesestavují. Zdroj stylů je `less/`, výstup `public/assets/css/app.css`. Na server jdou jen hotové soubory, Node.js na hostingu není potřeba.

## Konfigurace

- `.env` (server) a `.env.local` (jen tvůj PC, přepisuje `.env`). Vzor: `.env.example`. **Ani jeden nepatří do Gitu.**
- Klíče (jen názvy): `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `ORS_API_KEY`, `MAPY_API_KEY`, `SMTP_USER`, `SMTP_PASS`.
- Ostatní: `APP_ENV`, `APP_DEBUG`, `APP_BASE`, `APP_URL` (s `www`, je v canonical, sdílených odkazech a e-mailech), `HSTS`, `AVG_SPEED_KMH`, `MAIL_FROM`, `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`.
- Klíč Mapy.com je vidět v prohlížeči (mapové dlaždice se načítají přímo). V účtu Mapy.com ho omez na doménu `andyhocestopisy.cz` (a `localhost` pro vývoj).
- Klíč openrouteservice zůstává jen na serveru, volání jdou přes PHP.

## Lokální vývoj (WAMP)

Alias v `C:\wamp64\alias\mototrips.conf` (nebo přes menu WAMP → Apache → Alias directories):

```apache
Alias /mototrips "C:/WWWClaude/mototrips/public"
<Directory "C:/WWWClaude/mototrips/public">
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require local
</Directory>
```

`.env.local`: `APP_BASE=/mototrips`, `APP_URL=http://localhost/mototrips`, `APP_DEBUG=1`, lokální DB údaje.

## Nasazení na WebGlobe (FTP)

Hlavní web má docroot `public/` a jeho `.htaccess` pouští existující složky napřímo, takže `/mototrips` nezasahuje do jeho routeru.

1. **Kód aplikace mimo docroot**, např. `/mototrips-app/`: nahraj `app/`, `config/`, `bin/`, `migrations/`, `storage/` (prázdné složky s `.gitkeep` a `storage/geo/geoip-country.mmdb`), `.env`.
2. **Veřejná část**: obsah `public/` nahraj do `<docroot>/mototrips/`.
3. V `<docroot>/mototrips/` vytvoř `app-root.php` (není v Gitu):
   ```php
   <?php return '/absolutni/cesta/k/mototrips-app';
   ```
4. Složky `storage/logs`, `storage/sessions`, `storage/cache` musí být zapisovatelné pro PHP.
5. Ověř verzi PHP (≥ 8.2) a rozšíření `pdo_mysql`, `curl`, `mbstring`, `json`, `gd` v administraci WebGlobe. Po přihlášení je zkontroluje i stránka `/sprava`.
6. DB: buď samostatná databáze, nebo stejná jako cestopisy (tabulky mají prefix `mt_`). První migraci (`migrations/001_*.sql`) spusť v phpMyAdminu a do `mt_migrations` vlož název souboru. Další spustíš tlačítkem na stránce `/sprava`.
7. Správce: vygeneruj hash lokálně (`php -r "echo password_hash('heslo', PASSWORD_DEFAULT);"`) a vlož řádek do `mt_users` v phpMyAdminu.
8. Data silnic a míst: nahraj `mototrips-data.sql.gz` do `storage/dataset/` a naimportuj tlačítkem na `/sprava` (jak vznikne, viz Aktualizace dat silnic).
9. HSTS zapni (`HSTS=1`) až po ověření, že HTTPS běží.

### Aktualizace aplikace

1. Nahraj změněné soubory z `app/`, `config/`, `migrations/`, `public/`. Nepřepisuj a nemaž na serveru `.env`, `app-root.php` ani obsah `storage/`.
2. Přihlas se jako správce a otevři `/mototrips/sprava`. Čeká-li tam migrace, spusť ji tlačítkem. Do té doby funguje plánovač a přihlášení, ale ne účty a ukládání.

### Vyhledávače

Veřejné jsou plánovač, hitparáda, výhody registrace, nápověda, soukromí a trasy v hitparádě. Účty, správa a trasy sdílené jen odkazem mají `noindex`. Soubor `robots.txt` platí jen v kořeni domény, proto do něj na hlavním webu přidej:

```
Disallow: /mototrips/api/
Sitemap: https://www.andyhocestopisy.cz/mototrips/sitemap.xml
```

## Aktualizace dat silnic (jednou za 1–3 měsíce)

```bash
cd tools/osm-import
pip install -r requirements.txt
python download_extracts.py --refresh            # ~8 GB, bez --refresh stáhne jen to, co chybí
python build_dataset.py --out ../../storage/dataset data/*.osm.pbf
cd ../.. && php bin/import-dataset.php
```

Pokrytí: ČR, Slovensko, Rakousko, Slovinsko, severní Itálie, Švýcarsko, Chorvatsko, Rumunsko, Bavorsko, Bádensko-Württembersko, Sasko, jižní Polsko a francouzské Alpy s Provence. Další stát: přidej extrakt do `download_extracts.py` a doplň text v `app/Views/planner/help.php` (mapa pokrytí se překreslí sama). Zpracování čte 3 extrakty najednou (`--jobs`), na každý počítej až ~3 GB RAM. Mezivýsledky `data/*.edges.pickle` smaž, když ve skriptu změníš filtry nebo váhy zatáček.

**Na Webglobe** (bez příkazové řádky) se přenáší hotový soubor. Vytvoří se lokálně v Git Bash, nahradí obsah obou tabulek a ostatních se nedotkne:

```bash
(echo "TRUNCATE mt_road_segments; TRUNCATE mt_pois;"; mariadb-dump -u root --no-create-info --complete-insert --skip-add-locks --skip-triggers --default-character-set=utf8mb4 mototrips mt_road_segments mt_pois) | gzip -9 > storage/dataset/mototrips-data.sql.gz
```

Nahraj ho přes FTP do `storage/dataset/` ve složce aplikace a na `/sprava` klikni na „Naimportovat data“. Když import selže, zůstanou původní data. Náhradní cesta: import souboru v phpMyAdminu.

## Provoz

- **Limity API:** openrouteservice ~2 000 tras/den (aplikace si hlídá 1 900 v `mt_api_usage`), jedno „Vygeneruj“ ≈ 6–10 tras. Mapy.com Basic 250 000 kreditů/měsíc (dlaždice 1, hledání 4 kredity).
- **Cache:** odpovědi API v `mt_api_cache` (trasy 7 dní, adresy 30 dní), staré záznamy se mažou průběžně.
- **Cron:** není potřeba.
- **Logy:** `storage/logs/php-error.log`.
- **E-maily:** potvrzení adresy a zapomenuté heslo. Když nechodí, vyplň `SMTP_*` v `.env`; důvod chyby je v PHP logu.
- **Účty:** bez potvrzeného e-mailu nejde hodnotit místa, hlasovat ani zveřejňovat a platí limit 30 výpočtů denně, s potvrzeným 100. Správce limit nemá.
- **Statistiky:** tabulky `mt_stat_*`, bez cookies a IP adres. Podrobnosti 13 měsíců, denní součty natrvalo. Návštěvy přihlášeného správce se nepočítají. Databázi zemí `storage/geo/geoip-country.mmdb` (DB-IP Lite) lze jednou za čas vyměnit za novější z db-ip.com.
- **Zálohy:** důležité jsou tabulky `mt_users`, `mt_routes`, `mt_route_votes`, `mt_poi_ratings` a `mt_stat_*` (silnice a místa jdou kdykoli přepočítat z OSM).
- **Přihlášení:** session ve `storage/sessions` (30 dní při „Zůstat přihlášen“), 6 chybných pokusů = blokace na 15 minut.
