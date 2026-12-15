<?php
namespace App\Http\Controllers;
use App\Football\ApiError;
use App\Football\League;
use Illuminate\Http\Request;
class FootballController extends Controller
{
    public function control(Request $request)
    {
        throw new ApiError('Ce réglage est réservé à la configuration du serveur.',403);
    }
    public function __invoke(Request $request, string $section)
    {
        return $this->reply(fn (League $league, bool $manual) => match ($section) {
            'matches' => $league->matches($manual),
            'overview' => $league->overview($manual),
            'bootstrap' => [
                'fixtures' => $league->matches($manual),
                'overview' => $league->overview($manual),
            ],
            default => [],
        }, $request);
    }

    public function detail(Request $r,string $id) { return $this->reply(fn($l,$m)=>$l->detail((int)$id,$m),$r); }
    public function matchLineups(Request $r,string $id) { return $this->reply(fn($l,$m)=>$l->matchLineups((int)$id,$m),$r); }
    public function players(Request $r,string $kind) { return $this->reply(fn($l,$m)=>$l->players($kind,$m),$r); }
    public function lineup(Request $r,string $id) {
        $offset=$r->query('offset','0');
        if(!is_string($offset)||!preg_match('/^\d{1,3}$/',$offset))throw new ApiError('Position de recherche invalide.',400);
        return $this->reply(fn($l,$m)=>$l->lineup((int)$id,(int)$offset,$m),$r);
    }
    public function club(Request $r,string $id) { return $this->reply(fn($l,$m)=>(new \App\Football\Clubs($l))->detail((int)$id,$m),$r); }
    public function player(Request $r,string $club,string $id) { $data=$r->validate(['source'=>['nullable','in:api-football,balldontlie']]);return $this->reply(fn($l,$m)=>(new \App\Football\Clubs($l))->player((int)$club,(int)$id,$m,$data['source']??null),$r); }
    public function retro(Request $r,?string $year=null,?string $section=null) { return $this->reply(fn($l,$m)=>$year===null?(new \App\Football\Retro)->metadata():(new \App\Football\Retro)->get((int)$year,$section,$m),$r); }
    private function reply(callable $action,Request $r) {
        $league=new League;$data=$action($league,$r->header('x-l1-manual-refresh')==='1');
        return response()->json([...$league->metadata(), ...$data], 200, [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ]);
    }
}
