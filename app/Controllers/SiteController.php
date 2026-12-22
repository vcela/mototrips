<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\Data\RouteRepository;
use App\Services\Data\SegmentRepository;

/** Public pages around the planner, sitemap and llms.txt. */
final class SiteController extends Controller
{
    public function benefits(Request $request): Response
    {
        return $this->view('site.benefits', ['title' => 'Co ti přinese registrace', 'index' => true, 'canonical' => '/co-prinese-registrace']);
    }

    public function chart(Request $request): Response
    {
        $sort = isset(RouteRepository::SORTS[$request->query('razeni', '')]) ? $request->query('razeni') : 'oblibene';
        return $this->view('site.chart', [
            'title'     => 'Hitparáda tras na motorku',
            'index'     => true,
            'canonical' => '/hitparada',
            'sort'      => $sort,
            'trips'     => RouteRepository::chart($sort),
        ]);
    }

    public function privacy(Request $request): Response
    {
        return $this->view('site.privacy', ['title' => 'Soukromí', 'index' => true, 'canonical' => '/soukromi']);
    }

    public function sitemap(Request $request): Response
    {
        $urls = '';
        foreach (['/', '/hitparada', '/co-prinese-registrace', '/napoveda', '/soukromi'] as $path) {
            $urls .= '<url><loc>' . e(absolute_url($path)) . "</loc></url>\n";
        }
        foreach (RouteRepository::chart('nove', 1000) as $t) {
            $urls .= '<url><loc>' . e(absolute_url('/trasa/' . $t['share_token'])) . '</loc><lastmod>' . date('Y-m-d', strtotime($t['updated_at'])) . "</lastmod></url>\n";
        }
        return new Response('<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n" . $urls . '</urlset>', 200,
            ['Content-Type' => 'application/xml; charset=utf-8']);
    }

    public function llms(Request $request): Response
    {
        $n = number_format(SegmentRepository::count(), 0, ',', ' ');
        $u = absolute_url(...);
        return new Response(<<<TXT
            # Moto Trips

            > Plánovač zábavných výletů na motorce v češtině, zdarma a bez registrace. Vytvoří okruh nebo trasu z A do B podle času nebo kilometrů a dává přednost silnicím se zatáčkami, kopci a výhledy. Autor: Ondřej „Andy“ Huk, Andyho cestopisy.

            Trasy vznikají z $n předem spočítaných zatáčkovitých úseků z dat OpenStreetMap. Každá trasa má skóre zábavy 0 až 100 složené ze zatáček, kopců, zajímavých míst a klidu. Trasu jde otevřít v Google Maps a Waze nebo stáhnout jako GPX.

            ## Stránky

            - [Plánovač]({$u('/')}): mapa a generátor okruhů a tras z A do B
            - [Hitparáda tras]({$u('/hitparada')}): trasy, které zveřejnili uživatelé, podle oblíbenosti a skóre zábavy
            - [Co přinese registrace]({$u('/co-prinese-registrace')}): ukládání tras, další návrhy, odškrtávání projetých, hodnocení míst
            - [Nápověda]({$u('/napoveda')}): jak se silnice vybírají, jak se trasy hodnotí a jakou oblast data pokrývají
            - [Soukromí]({$u('/soukromi')}): jaké údaje se ukládají

            TXT, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }
}
