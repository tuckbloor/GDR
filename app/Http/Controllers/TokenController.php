<?php
namespace App\Http\Controllers;
use App\Models\AccessToken;
use Illuminate\Http\Request;
class TokenController {
    public function index(Request $request){$tokens=$request->user()->accessTokens()->latest()->get();return view('tokens.index',compact('tokens'));}
    public function store(Request $request){$data=$request->validate(['name'=>['required','string','max:100']]);$plain='gdr_'.bin2hex(random_bytes(24));$request->user()->accessTokens()->create(['name'=>$data['name'],'token_hash'=>hash('sha256',$plain)]);return back()->with('new_token',$plain);}
    public function destroy(Request $request,AccessToken $token){abort_unless($token->user_id===$request->user()->id,403);$token->delete();return back();}
}
