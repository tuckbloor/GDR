<?php
namespace App\Http\Controllers\Api;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
class AuthTokenController {
    public function store(Request $request){$data=$request->validate(['email'=>['required','email'],'password'=>['required','string'],'name'=>['nullable','string','max:100']]);$user=User::where('email',$data['email'])->first();if(!$user||!Hash::check($data['password'],$user->password))return response()->json(['message'=>'Invalid credentials.'],422);$plain='gdr_'.bin2hex(random_bytes(24));$user->accessTokens()->create(['name'=>$data['name']??'CLI','token_hash'=>hash('sha256',$plain)]);return response()->json(['token'=>$plain]);}
}
