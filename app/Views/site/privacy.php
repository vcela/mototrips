<?php
$layout = 'layouts.app';
$bodyClass = 'page-help';
$description = 'Jaké údaje Moto Trips ukládá, proč, jak dlouho a komu se předávají.';
$jsonLd = ['@type' => 'WebPage', 'name' => 'Soukromí v Moto Trips', 'url' => absolute_url('/soukromi'), 'inLanguage' => 'cs'];
?>
<main id="main" class="help">
    <article class="help__body">
        <p class="help__kicker">Soukromí</p>
        <h1 class="help__title">Co o tobě Moto Trips ví</h1>
        <p class="help__lead">Co nejmíň. Správcem údajů je Ondřej Huk (Andyho cestopisy). Kontakt a obecná pravidla najdeš v <a href="https://www.andyhocestopisy.cz/ochrana-osobnich-udaju">ochraně osobních údajů</a> hlavního webu, tady je to, co je pro Moto Trips jiné.</p>

        <h2>Když jen plánuješ</h2>
        <ul>
            <li>Start, cíl a nastavení trasy se odešlou na server, aby šla trasa spočítat. Souřadnice bodů trasy dostane služba openrouteservice, hledaný text adresy Mapy.com. Tvoje jméno ani IP adresu přitom nedostanou.</li>
            <li>Mapové podklady a fotky míst načítá tvůj prohlížeč přímo z Mapy.com a Wikimedia Commons, ty tedy tvoji IP adresu vidí.</li>
            <li>Vygenerovaná trasa se na serveru drží jeden den, výpočty tras v mezipaměti 7 dní. Nejsou spojené s tebou.</li>
            <li>Poslední zadání a vygenerované trasy, včetně místa startu, si pamatuje tvůj prohlížeč v tomhle zařízení (localStorage), aby na tebe v plánovači počkaly. Nahradí je další výlet a smažou se odhlášením, tlačítkem „Zapomenout nastavení“ v profilu nebo vymazáním dat webu v prohlížeči.</li>
            <li>Kvůli dennímu limitu se počítá počet výpočtů z jednoho připojení. Místo IP adresy se ukládá její otisk.</li>
            <li>Tlačítko „Moje poloha“ se tě na polohu nejdřív zeptá.</li>
        </ul>

        <h2>Když trasu sdílíš</h2>
        <p>Trasa dostane vlastní adresu a uvidí ji každý, kdo ji zná, i s místem startu. Trasy uživatelů bez účtu se zobrazují beze jména. Kdybys chtěl(a) takovou trasu smazat, napiš mi její odkaz.</p>

        <h2>Když máš účet</h2>
        <ul>
            <li>Ukládá se e-mail, otisk hesla, přezdívka, motorka (když ji vyplníš), nastavení plánovače včetně posledního startu, uložené trasy se zápisy, hodnocení míst a hlasy. Potřebuju je k tomu, aby účet fungoval.</li>
            <li>Přezdívku vidí ostatní jen u tras, které dáš do hitparády. Hodnocení míst se zobrazuje jen jako průměr.</li>
            <li>E-mail slouží k přihlášení, potvrzení účtu a obnově hesla. Nic dalšího ti na něj nepošlu.</li>
            <li>Při chybném přihlášení se na jeden den uloží IP adresa a zadaný e-mail, aby nikdo nemohl zkoušet hesla.</li>
            <li>Účet smažeš v profilu, hned a se vším.</li>
        </ul>

        <h2>Cookies</h2>
        <p>Jediná cookie je <code>mt_session</code>. Je nutná pro přihlášení a ochranu formulářů a platí do zavření prohlížeče, nebo 30 dní, když zůstaneš přihlášený(á). Žádné reklamní ani sledovací cookies tu nejsou, proto tu není ani cookie lišta.</p>

        <h2>Statistiky návštěvnosti</h2>
        <p>Měřím si, kolik lidí přijde, odkud a co používají, dvěma nástroji. První je vlastní a běží přímo na serveru tohoto webu, bez cookies a bez ukládání IP adres. Návštěvníka statistiky poznají jen v rámci jednoho dne, podle otisku, který se každý den mění. Ukládá se stránka, odkud návštěva přišla, země, typ zařízení, prohlížeč a jazyk, čas na stránce a použité funkce (třeba „vygenerovaná trasa“ nebo „export GPX“). Podrobnosti se drží 13 měsíců, potom zůstanou jen denní součty. Tyhle údaje se nikomu nepředávají.</p>
        <p>Druhý je Czech Th!s Report na adrese <code>report.czech-this.com</code>, mimo server tohoto webu. Tvůj prohlížeč mu pošle adresu stránky, odkud jsi přišel(a), šířku obrazovky a to, že jsi odeslal(a) formulář (jen jeho název nebo adresu, ne to, co do něj napíšeš). Jako při každém spojení uvidí i tvoji IP adresu a typ prohlížeče. Do prohlížeče nic neukládá. Na stránce pro nastavení nového hesla se nenačítá.</p>
    </article>
</main>
