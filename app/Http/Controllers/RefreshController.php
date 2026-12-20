<?php
namespace App\Http\Controllers;
use App\Football\ApiClient;
use App\Football\ApiError;
use App\Football\League;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Models\User;
class RefreshController extends Controller
{
    private const COOKIE='l1-refresh-visitor';
    private const LIMIT=10;
    private function key(string $visitor): string { return 'football:manual-clicks:'.now()->utc()->format('Y-m-d').':'.hash('sha256',$visitor); }
    private function allowance(string $visitor): array {
        return ['limit'=>self::LIMIT,'remaining'=>max(0,self::LIMIT-(int)Cache::get($this->key($visitor),0)),'resetAt'=>(int)now()->utc()->addDay()->startOfDay()->getTimestampMs()];
    }
    private function accountAllowance(int $userId): array {
        $used=(int)DB::table('manual_refresh_counts')->where('user_id',$userId)->where('day',now()->utc()->format('Y-m-d'))->value('used');
        return ['limit'=>self::LIMIT,'remaining'=>max(0,self::LIMIT-$used),'scope'=>'user','resetAt'=>(int)now()->utc()->addDay()->startOfDay()->getTimestampMs()];
    }
    public function accountStatus(Request $request) {
        return response()->json(['manualRefresh'=>$this->accountAllowance($request->user()->id)])->header('Cache-Control','no-store');
    }
    public function accountRefresh(Request $request, FootballController $football) {
        if(!$request->isJson()||$request->header('origin')!==$request->getSchemeAndHttpHost()||$request->header('sec-fetch-site')==='cross-site')throw new ApiError('Origine non autorisée.',403);
        if(ApiClient::mode()==='pause')throw new ApiError('Les appels sont temporairement en pause.',409);
        $league=new League;if(!$league->client->key())throw new ApiError('Aucune actualisation réelle en démonstration.',409);
        $action = $football->manualAction($request);
        $userId=$request->user()->id;$day=now()->utc()->format('Y-m-d');
        DB::transaction(function() use($userId,$day) {
            User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $query=DB::table('manual_refresh_counts')->where('user_id',$userId)->where('day',$day);
            $used=(int)$query->value('used');
            if($used>=self::LIMIT)throw new ApiError('Les 10 actualisations de votre compte sont utilisées pour aujourd’hui.',429);
            DB::table('manual_refresh_counts')->updateOrInsert(['user_id'=>$userId,'day'=>$day],['used'=>$used+1]);
        });
        $data = $action($league);
        return response()->json([...$league->metadata(),...$data,'manualRefresh'=>$this->accountAllowance($userId)])->header('Cache-Control','no-store');
    }
    public function status(Request $request) {
        if(config('accounts.enabled'))return response()->json(['manualRefresh'=>null,'requiresAccount'=>true])->header('Cache-Control','no-store');
        $visitor=$request->cookie(self::COOKIE);
        if(!is_string($visitor)||!preg_match('/^[a-f0-9]{64}$/D',$visitor))$visitor=bin2hex(random_bytes(32));
        return response()->json(['manualRefresh'=>$this->allowance($visitor)])
            ->header('Cache-Control','no-store')
            ->cookie(self::COOKIE,$visitor,525600,'/',null,$request->isSecure(),true,false,'lax');
    }
    public function refresh(Request $request, FootballController $football) {
        if(config('accounts.enabled'))throw new ApiError('Connectez-vous pour actualiser manuellement les données.',401);
        if(!$request->isJson() || $request->header('origin')!==$request->getSchemeAndHttpHost() || $request->header('sec-fetch-site')==='cross-site')throw new ApiError('Origine non autorisée.',403);
        $visitor=$request->cookie(self::COOKIE);
        if(!is_string($visitor)||!preg_match('/^[a-f0-9]{64}$/D',$visitor))throw new ApiError('Rechargez la page pour initialiser le compteur.',403);
        if(ApiClient::mode()==='pause')throw new ApiError('Les appels sont temporairement en pause.',409);
        $league=new League;
        if(!$league->client->key())throw new ApiError('Aucune actualisation réelle en démonstration.',409);
        $action = $football->manualAction($request);
        // Un clic accepté compte même si le fournisseur échoue ; le budget API reste distinct.
        $key=$this->key($visitor);
        Cache::lock($key.':lock',5)->block(3,function() use($key) {
            $used=(int)Cache::get($key,0);
            if($used>=self::LIMIT)throw new ApiError('Les 10 actualisations de ce navigateur sont utilisées pour aujourd’hui.',429);
            Cache::put($key,$used+1,now()->utc()->addDay()->startOfDay());
        });
        $data = $action($league);
        return response()->json([...$league->metadata(),...$data,'manualRefresh'=>$this->allowance($visitor)])
            ->header('Cache-Control','no-store');
    }
}
