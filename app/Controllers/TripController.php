<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Services\Auth\Auth;
use App\Services\Data\PoiRatings;
use App\Services\Data\RouteRepository;
use App\Services\Export\ShareImage;
use App\Services\Geo\Polyline;

/** Saved trips: my list and the page of one trip (/trasa/{token}) for its owner and for anybody with the link. */
final class TripController extends Controller
{
    public function mine(Request $request): Response
    {
        $user = Auth::user();
        if ($user === null) {
            return $this->toLogin('/moje-trasy');
        }
        $filter = in_array($request->query('stav'), ['projete', 'neprojete'], true) ? $request->query('stav') : 'vse';
        return $this->view('trips.mine', [
            'title'  => 'Moje trasy',
            'trips'  => RouteRepository::forUser($user['id'], $filter),
            'totals' => RouteRepository::totals($user['id']),
            'filter' => $filter,
        ]);
    }

    public function show(Request $request, array $params): Response
    {
        $trip = RouteRepository::byToken($params['token']);
        if ($trip === null) {
            return $this->notFound();
        }
        $user = Auth::user();
        $osm = array_column($trip['data']['pois'] ?? [], 'osm_id');
        return $this->view('trips.show', [
            'title'     => $trip['name'],
            'index'     => (bool) $trip['is_public'],
            'canonical' => '/trasa/' . $trip['share_token'],
            'trip'      => $trip,
            'isMine'    => $user !== null && $trip['user_id'] === $user['id'],
            'voted'     => $user !== null && RouteRepository::hasVoted($trip['id'], $user['id']),
            'ratings'   => PoiRatings::summary($osm, $user['id'] ?? null),
            'mapyKey'   => (string) config('mapy_key'),
        ]);
    }

    /** Every form on the trip page and in my trips; "akce" says which one. */
    public function act(Request $request, array $params): Response
    {
        $trip = RouteRepository::byToken($params['token']);
        if ($trip === null) {
            return $this->notFound();
        }
        $page = '/trasa/' . $trip['share_token'];
        $user = Auth::user();
        if ($user === null) {
            return $this->toLogin($page);
        }
        $filter = $request->input('zpet');
        $back = match ($filter) {
            'vse' => '/moje-trasy',
            'projete', 'neprojete' => '/moje-trasy?stav=' . $filter,
            default => $page,
        };
        if (!Csrf::check($request)) {
            $this->flash('Platnost formuláře vypršela, zkus to znovu.', 'error');
            return Response::redirect(url($back), 303);
        }
        $mine = $trip['user_id'] === $user['id'];
        $action = (string) $request->input('akce', '');

        if ($action === 'hlas' && $trip['is_public'] && !$mine) {
            if ($user['verified']) {
                RouteRepository::toggleVote($trip['id'], $user['id']);
            } else {
                $this->flash('Hlasovat můžeš, až potvrdíš svůj e-mail.', 'error');
            }
        } elseif ($action === 'kopie' && !$mine) {
            if (RouteRepository::countFor($user['id']) >= RouteRepository::MAX_PER_USER) {
                $this->flash('Máš uložených ' . RouteRepository::MAX_PER_USER . ' tras, nejdřív nějakou smaž.', 'error');
            } else {
                $back = '/trasa/' . RouteRepository::copy($trip, $user['id']);
                $this->flash('Trasa je uložená v tvých trasách.');
            }
        } elseif ($action === 'skryt' && $user['role'] === 'owner') {
            RouteRepository::setPublic($trip['id'], false);
            $this->flash('Trasa v hitparádě už není.');
        } elseif ($mine) {
            $back = $this->ownerAction($action, $request, $trip, $user, $back);
        }
        return Response::redirect(url($back), 303);
    }

    private function ownerAction(string $action, Request $request, array $trip, array $user, string $back): string
    {
        switch ($action) {
            case 'projeto':
                RouteRepository::setRidden($trip['id'], $trip['ridden_at'] === null);
                break;
            case 'ulozit':
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->input('ridden_at', ''));
                $rating = (int) $request->input('rating', 0);
                $notes = (string) $request->input('notes', '');
                RouteRepository::update($trip['id'], [
                    'name'      => AccountController::line($request->input('name', ''), 120) ?: $trip['name'],
                    'notes'     => mb_substr(trim(mb_convert_encoding($notes, 'UTF-8', 'UTF-8')), 0, 5000),
                    'ridden_at' => $date && $date <= new \DateTimeImmutable('today') && $date->format('Y') > 1950 ? $date->format('Y-m-d') : null,
                    'rating'    => $rating >= 1 && $rating <= 5 ? $rating : null,
                ]);
                $this->flash('Uloženo.');
                break;
            case 'zverejnit':
                if (!$trip['is_public'] && !$user['verified']) {
                    $this->flash('Do hitparády můžeš trasu dát, až potvrdíš svůj e-mail.', 'error');
                    break;
                }
                RouteRepository::setPublic($trip['id'], !$trip['is_public']);
                $this->flash($trip['is_public'] ? 'Trasa v hitparádě už není.' : 'Trasa je v hitparádě. Díky!');
                break;
            case 'smazat':
                RouteRepository::delete($trip['id']);
                $this->flash('Trasa je smazaná.');
                return $back === '/trasa/' . $trip['share_token'] ? '/moje-trasy' : $back;
        }
        return $back;
    }

    public function gpx(Request $request, array $params): Response
    {
        $trip = RouteRepository::byToken($params['token']);
        if ($trip === null) {
            return $this->notFound();
        }
        $x = static fn (string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $points = '';
        foreach (Polyline::decode($trip['geometry']) as [$lat, $lng]) {
            $points .= sprintf('<trkpt lat="%.6F" lon="%.6F"/>', $lat, $lng);
        }
        $body = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<gpx version="1.1" creator="Moto Trips" xmlns="http://www.topografix.com/GPX/1/1"><metadata><name>' . $x($trip['name']) . '</name></metadata>'
            . '<trk><name>' . $x($trip['name']) . '</name><trkseg>' . $points . '</trkseg></trk></gpx>';
        return new Response($body, 200, [
            'Content-Type'        => 'application/gpx+xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="moto-trips-' . round($trip['distance_m'] / 1000) . 'km-' . substr($trip['share_token'], 0, 6) . '.gpx"',
            'X-Robots-Tag'        => 'noindex',
        ]);
    }

    public function image(Request $request, array $params): Response
    {
        $trip = RouteRepository::byToken($params['token']);
        $png = $trip === null ? null : ShareImage::png($trip);
        if ($png === null) {
            return Response::redirect(url('/assets/img/share-1200x630.png'));
        }
        return new Response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400', 'X-Robots-Tag' => 'noindex']);
    }
}
