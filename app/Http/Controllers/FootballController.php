<?php
namespace App\Http\Controllers;
use App\Football\ApiError;
use App\Football\League;
use Closure;
use Illuminate\Http\Request;
class FootballController extends Controller
{
    public function control(Request $request)
    {
        throw new ApiError('Ce réglage est réservé à la configuration du serveur.',403);
    }
    public function __invoke(Request $request, string $section)
    {
        return $this->reply(fn (League $league) => match ($section) {
            'matches' => $league->matches(),
            'overview' => $league->overview(),
            'bootstrap' => self::bootstrap($league),
            default => [],
        });
    }

    public static function bootstrap(League $league, bool $manual = false): array
    {
        return ['fixtures' => $league->matches($manual), 'overview' => $league->overview($manual)];
    }

    public function detail(Request $r,string $id) { return $this->reply(fn($l)=>$l->detail((int)$id)); }
    public function matchLineups(Request $r,string $id) { return $this->reply(fn($l)=>$l->matchLineups((int)$id)); }
    public function players(Request $r,string $kind) { return $this->reply(fn($l)=>$l->players($kind)); }
    public function lineup(Request $r,string $id) { $offset = $this->lineupOffset($r); return $this->reply(fn($l)=>$l->lineup((int)$id,$offset)); }
    public function club(Request $r,string $id) { return $this->reply(fn($l)=>(new \App\Football\Clubs($l))->detail((int)$id)); }
    public function player(Request $r,string $club,string $id) { $source = $this->playerSource($r); return $this->reply(fn($l)=>(new \App\Football\Clubs($l))->player((int)$club,(int)$id,false,$source)); }
    public function retro(Request $r,?string $year=null,?string $section=null) { return $this->reply(fn()=>$year===null?(new \App\Football\Retro)->metadata():(new \App\Football\Retro)->get((int)$year,$section)); }

    public function manualAction(Request $request): Closure
    {
        $resource = $request->input('resource');
        if ($resource === null) return fn (League $league) => self::bootstrap($league, true);
        if (!is_string($resource)) throw new ApiError('Données à actualiser invalides.', 422);

        if (preg_match('~^matches/([0-9]{1,10})$~D', $resource, $params)) {
            return fn (League $league) => $league->detail((int) $params[1], true);
        }
        if (preg_match('~^matches/([0-9]{1,10})/lineups$~D', $resource, $params)) {
            return fn (League $league) => $league->matchLineups((int) $params[1], true);
        }
        if (preg_match('~^players/(scorers|assists)$~D', $resource, $params)) {
            return fn (League $league) => $league->players($params[1], true);
        }
        if (preg_match('~^clubs/([0-9]{1,10})$~D', $resource, $params)) {
            return fn (League $league) => (new \App\Football\Clubs($league))->detail((int) $params[1], true);
        }
        if (preg_match('~^clubs/([0-9]{1,10})/lineup$~D', $resource, $params)) {
            $offset = $this->lineupOffset($request);
            return fn (League $league) => $league->lineup((int) $params[1], $offset, true);
        }
        if (preg_match('~^clubs/([0-9]{1,10})/players/([0-9]{1,10})$~D', $resource, $params)) {
            $source = $this->playerSource($request);
            return fn (League $league) => (new \App\Football\Clubs($league))->player((int) $params[1], (int) $params[2], true, $source);
        }
        if (preg_match('~^retro/([0-9]{4})/(standings|matches|scorers|assists)$~D', $resource, $params)) {
            return fn () => (new \App\Football\Retro)->get((int) $params[1], $params[2], true);
        }
        throw new ApiError('Données à actualiser inconnues.', 422);
    }

    private function lineupOffset(Request $request): int
    {
        $offset = $request->input('offset', '0');
        if (!is_string($offset) || !preg_match('/^\d{1,3}$/D', $offset)) {
            throw new ApiError('Position de recherche invalide.', 400);
        }
        return (int) $offset;
    }

    private function playerSource(Request $request): ?string
    {
        return $request->validate(['source'=>['nullable','in:api-football,balldontlie']])['source'] ?? null;
    }

    private function reply(callable $action) {
        $league = new League;
        $data = $action($league);
        return response()->json([...$league->metadata(), ...$data], 200, [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ]);
    }
}
