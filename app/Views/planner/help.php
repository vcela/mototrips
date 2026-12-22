<?php
/** @var int $segments @var list<array{0:int,1:int}> $cells @var string $mapyKey */
$layout = 'layouts.app';
$bodyClass = 'page-help';
$description = 'Jak funguje Moto Trips: odkud bere zábavné silnice, jak vybírá a hodnotí trasy a jakou oblast pokrývá.';
$styles = [asset('vendor/leaflet/leaflet.css')];
$scripts = ['vendor/leaflet/leaflet.js', 'js/help.js'];
$jsonLd = ['@type' => 'TechArticle', 'headline' => 'Jak Moto Trips funguje', 'url' => absolute_url('/napoveda'), 'inLanguage' => 'cs', 'description' => $description,
    'author' => ['@type' => 'Person', 'name' => 'Ondřej Huk', 'url' => 'https://www.andyhocestopisy.cz/']];
$fmt = static fn (int $n) => number_format($n, 0, ',', ' ');
?>
<main id="main" class="help">
    <article class="help__body">
        <p class="help__kicker">Nápověda</p>
        <h1 class="help__title">Jak Moto Trips funguje</h1>
        <p class="help__lead">Moto Trips naplánuje výlet na motorce tak, aby vedl po silnicích, které baví: se zatáčkami, kopci a výhledy, a ne po nejrychlejší cestě. Zadáš start (u trasy z A do B i cíl) a kolik máš času nebo kilometrů, ostatní spočítá.</p>
        <p><a class="btn btn--accent btn--small" href="<?= e(url('/')) ?>">Zpátky na plánovač</a></p>

        <h2>Kde to funguje</h2>
        <p>Data teď pokrývají <strong>Česko, Slovensko, Rakousko, Slovinsko, Švýcarsko, Chorvatsko a Rumunsko</strong>, severní Itálii s Dolomity, francouzské Alpy a Provence, Bavorsko, Bádensko-Württembersko se Schwarzwaldem, Sasko a jižní Polsko. Žlutě je vyznačená oblast, kde jsou silnice i zajímavá místa.</p>
        <div class="help__map" id="coverage-map" role="img" aria-label="Mapa pokrytí: Česko, Slovensko, Alpy, jižní Německo, jižní Polsko, Chorvatsko a Rumunsko"
             data-cells="<?= e((string) json_encode($cells)) ?>" data-mapy-key="<?= e($mapyKey) ?>"></div>

        <h2>Odkud se berou zábavné silnice</h2>
        <p>Základem jsou otevřená mapová data <a href="https://www.openstreetmap.org/" target="_blank" rel="noopener">OpenStreetMap</a>. Projdu všechny silnice 1. až 3. třídy a menší asfaltky a u každé spočítám, jak moc se kroutí: z tvaru silnice se pozná poloměr každé zatáčky a ostré zatáčky se počítají víc než mírné oblouky. Šotolina, soukromé cesty a úseky přes obce se vyřadí.</p>
        <p>Navazující zatáčkovité kusy se slepí do souvislých úseků. Teď jich je <?= e($fmt($segments)) ?>. Na mapě je vidíš barevně: <span class="help__swatch help__swatch--low"></span> modrá = pár zatáček, <span class="help__swatch help__swatch--mid"></span> oranžová = hodně, <span class="help__swatch help__swatch--high"></span> červená = serpentiny. Data se aktualizují jednou za pár měsíců.</p>

        <h2>Jak vzniká trasa</h2>
        <ul>
            <li><strong>Okruh:</strong> kolem startu se najdou nejlepší zábavné úseky v takové vzdálenosti, aby okruh odpovídal zadanému času nebo kilometrům. Poskládá se z nich několik různých okruhů (na různé strany a v obou směrech).</li>
            <li><strong>Z A do B:</strong> zábavné úseky se hledají v pásu mezi startem a cílem. Čím víc času dáš, tím větší zajížďku si trasa může dovolit. Vzniknou varianty přes úseky kdekoli po cestě, spíš vlevo a spíš vpravo.</li>
            <li>Úseky propojí služba <a href="https://openrouteservice.org/" target="_blank" rel="noopener">openrouteservice</a> po skutečných silnicích, s tím, čemu se chceš vyhnout (dálnice, placené úseky, přívozy).</li>
            <li>Každá varianta se ohodnotí a ukážou se až 3 nejlepší, které se navzájem dost liší.</li>
            <li>U trasy z A do B je vždycky i <strong>klasická trasa</strong> (nejrychlejší cesta) a u každé varianty vidíš, kolik kilometrů a minut stojí navíc.</li>
            <li>Když žádná varianta v zadané délce nemá aspoň 80 bodů, zkusí se i delší trasy (1,5× a 2×) a nejkratší z nich, která 80 bodů má, se přidá jako <strong>„Delší, ale zábavnější“</strong>.</li>
        </ul>

        <h2>Jak se trasy hodnotí</h2>
        <p>Každá trasa dostane skóre 0 až 100 složené ze čtyř částí. Ty vidíš i jako pruhy na kartě varianty:</p>
        <dl class="help__parts">
            <dt>Zatáčky</dt><dd>kolik trasy vede zatáčkami, ostré se počítají víc (základní váha 45 %)</dd>
            <dt>Kopce</dt><dd>stoupání a klesání na kilometr (20 %)</dd>
            <dt>Místa</dt><dd>rozhledny, vyhlídky, hrady, zříceniny, vodopády a další místa do 1,5 km od trasy (15 %)</dd>
            <dt>Klid</dt><dd>trasa nejede tam a zpět po stejné silnici a nevede po rychlých hlavních tazích (20 %)</dd>
        </dl>
        <p>Posuvníky Zatáčky, Kopce a Výhledy a místa mění, jak moc se která část počítá. Na pořadí variant má vliv i to, jak přesně trasa sedí na zadaný čas nebo kilometry. Odchylka do 12 % nevadí.</p>
        <p>Čas jízdy je odhad: počítá s průměrem 50 km/h po okreskách, a když openrouteservice vychází pomaleji, vezme se jeho čas s malou rezervou. Přestávky v tom nejsou.</p>

        <h2>Zajímavá místa</h2>
        <p>Rozhledny, vyhlídky, hrady, zříceniny, horská sedla, vodopády, přehrady, vrcholy a motorkářské zastávky jsou taky z OpenStreetMap. Zobrazíš je vrstvou „Zajímavá místa“ vpravo nahoře, u vygenerované trasy jsou v seznamu „po cestě a kousek vedle“.</p>
        <ul>
            <li>Klikni na místo a můžeš ho <strong>přidat do trasy</strong>. Trasa se přepočítá přes něj, zařadí se tam, kde přidá nejmenší zajížďku, a nikdy doprostřed zábavného úseku.</li>
            <li>Odkazy <strong>Mapy.com</strong> a <strong>Google Maps</strong> otevřou detail místa s fotkami a hodnocením.</li>
            <li>U známějších míst se v bublině ukáže fotka z <a href="https://commons.wikimedia.org/" target="_blank" rel="noopener">Wikimedia Commons</a> se jménem autora a licencí.</li>
        </ul>

        <h2>Jak trasu dostat do mobilu</h2>
        <ul>
            <li><strong>Google Maps:</strong> trasa jde jako odkaz s průjezdními body uprostřed zábavných úseků, aby je Google nemohl objet. Google zvládne nejvíc 9 bodů, delší trasy jsou proto rozdělené i na etapy.</li>
            <li><strong>Waze</strong> umí jen jeden cíl, takže se jede bod po bodu.</li>
            <li><strong>GPX</strong> je jediný formát, který přenese trasu přesně (Mapy.com, OsmAnd, Kurviger, Calimoto, Garmin a další).</li>
        </ul>
        <p>Google Maps i Waze si trasu přepočítají po svém, takže se od návrhu může kousek lišit.</p>

        <h2>Přihlášení a limity</h2>
        <p>Plánovač jde používat bez přihlášení. Aby nikdo nevyčerpal limity mapových služeb, má každý návštěvník na den 30 výpočtů tras a přidání míst, s účtem a potvrzeným e-mailem 100.</p>
        <p>S účtem si navíc trasy uložíš, odškrtneš projeté, necháš si vygenerovat další návrhy, můžeš hodnotit místa a dávat trasy do <a href="<?= e(url('/hitparada')) ?>">hitparády</a>. Víc je na stránce <a href="<?= e(url('/co-prinese-registrace')) ?>">Co přinese registrace</a>.</p>

        <h2>Sdílení</h2>
        <p>U vybrané trasy klikni na „Sdílet“. Dostane vlastní stránku s mapou, kterou pošleš na Facebook, WhatsApp, X nebo kamkoli jako odkaz. Kdo má odkaz, uvidí celou trasu i s místem startu. Účet na to nepotřebuješ.</p>

        <p class="help__credits">Silnice a místa © přispěvatelé <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> (ODbL), mapové podklady © Seznam.cz a.s. a další, trasy openrouteservice, fotky Wikimedia Commons.</p>
    </article>
</main>
