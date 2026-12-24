<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\Auth\Auth;
use App\Services\Data\RouteRepository;
use App\Services\Data\SegmentRepository;

final class PlannerController extends Controller
{
    public function index(Request $request): Response
    {
        $user = Auth::user();
        return $this->view('planner.index', [
            'title'    => 'Plánovač výletů na motorce',
            'index'    => true,
            'settings' => json_decode((string) ($user['settings'] ?? ''), true),
            'savedTrips' => $user ? array_map(static fn (string $t): string => absolute_url('/trasa/' . $t), RouteRepository::savedTokens($user['id'])) : [],
            'segments' => SegmentRepository::count(),
            'mapyKey'  => (string) config('mapy_key'),
            'hasOrs'   => config('ors_key') !== '',
            'avgKmh'   => config('avg_kmh'),
        ]);
    }

    /** Help page: what the planner does, how trips are scored, and the area the data covers. */
    public function help(Request $request): Response
    {
        // Cells of 0.25° that contain any place = the area the OSM extracts cover.
        $cells = Database::pdo()->query(
            'SELECT FLOOR(lat * 4) AS y, FLOOR(lng * 4) AS x FROM mt_pois GROUP BY y, x'
        )->fetchAll(\PDO::FETCH_NUM);
        return $this->view('planner.help', [
            'title'     => 'Nápověda: jak plánovač funguje',
            'index'     => true,
            'canonical' => '/napoveda',
            'segments' => SegmentRepository::count(),
            'cells'    => array_map(static fn ($c) => [(int) $c[0], (int) $c[1]], $cells),
            'mapyKey'  => (string) config('mapy_key'),
        ]);
    }
}
