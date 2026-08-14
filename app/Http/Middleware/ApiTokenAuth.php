<?php
namespace App\Http\Middleware;
use App\Models\AccessToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
class ApiTokenAuth {
    public function handle(Request $request, Closure $next): Response {
        $plain = $request->bearerToken();
        if (! $plain) return response()->json(['message'=>'Unauthenticated.'],401);
        $token = AccessToken::with('user')->where('token_hash',hash('sha256',$plain))->first();
        if (! $token) return response()->json(['message'=>'Invalid token.'],401);
        $token->forceFill(['last_used_at'=>now()])->save();
        Auth::setUser($token->user);
        $request->setUserResolver(fn()=>$token->user);
        return $next($request);
    }
}
