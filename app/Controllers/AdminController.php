<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Auth\Auth;
use App\Services\Data\DatasetImport;
use App\Services\Data\Migrator;
use App\Services\Data\SegmentRepository;
use App\Services\Stats\Stats;
use App\Services\Stats\StatsReport;

/** Pages for the site owner only; for everybody else they do not exist. */
final class AdminController extends Controller
{
    public function stats(Request $request): Response
    {
        if ($deny = $this->ownerOnly('/statistiky')) {
            return $deny;
        }
        $period = Stats::period((string) $request->query('obdobi', '30d'));
        return $this->view('admin.stats', [
            'title'  => 'Statistiky',
            'ready'  => Stats::ready(),
            'period' => $period,
            'report' => new StatsReport($period),
        ]);
    }

    public function index(Request $request): Response
    {
        if ($deny = $this->ownerOnly('/sprava')) {
            return $deny;
        }
        return $this->view('admin.index', [
            'title'   => 'Správa',
            'pending' => Migrator::pending(),
            'segments' => SegmentRepository::count(),
            'dataFile' => is_file(DatasetImport::file()) ? (int) filemtime(DatasetImport::file()) : null,
            'checks'  => [
                'PHP ' . PHP_VERSION . ' (potřeba 8.2+)' => PHP_VERSION_ID >= 80200,
                'Kreslení náhledů tras (rozšíření gd)' => function_exists('imagettftext'),
                'Zápis do storage/cache' => is_writable(APP_ROOT . '/storage/cache'),
                'Zápis do storage/sessions' => is_writable(APP_ROOT . '/storage/sessions'),
                'Zápis do storage/logs' => is_writable(APP_ROOT . '/storage/logs'),
                'Databáze zemí pro statistiky (storage/geo)' => is_file(APP_ROOT . '/storage/geo/geoip-country.mmdb'),
                'Klíč openrouteservice' => config('ors_key') !== '',
                'Klíč Mapy.com' => config('mapy_key') !== '',
                'E-maily přes SMTP (bez něj se použije mail() hostingu)' => config('smtp_host') !== '',
            ],
        ]);
    }

    public function migrate(Request $request): Response
    {
        if ($deny = $this->ownerOnly('/sprava')) {
            return $deny;
        }
        if (Csrf::check($request)) {
            try {
                $done = Migrator::run();
                $this->flash($done ? 'Databáze je aktuální. Provedeno: ' . implode(', ', $done) : 'Nebylo co dělat, databáze je aktuální.');
            } catch (\PDOException $e) {
                error_log((string) $e);
                $this->flash('Aktualizace databáze selhala: ' . $e->getMessage(), 'error');
            }
        }
        return Response::redirect(url('/sprava'), 303);
    }

    public function importData(Request $request): Response
    {
        if ($deny = $this->ownerOnly('/sprava')) {
            return $deny;
        }
        if (Csrf::check($request)) {
            // Finish even when the hosting's proxy or the browser gives up waiting.
            ignore_user_abort(true);
            set_time_limit(300);
            Session::close();
            try {
                $n = DatasetImport::run();
                $this->flash(sprintf('Data jsou naimportovaná: %s silnic a %s míst.',
                    number_format($n['mt_road_segments'], 0, ',', ' '), number_format($n['mt_pois'], 0, ',', ' ')));
            } catch (\Throwable $e) {
                error_log((string) $e);
                $this->flash('Import dat selhal, zůstala původní data: ' . mb_substr($e->getMessage(), 0, 300), 'error');
            }
        }
        return Response::redirect(url('/sprava'), 303);
    }

    private function ownerOnly(string $path): ?Response
    {
        if (Auth::user() === null) {
            return $this->toLogin($path);
        }
        return Auth::isOwner() ? null : $this->notFound();
    }
}
