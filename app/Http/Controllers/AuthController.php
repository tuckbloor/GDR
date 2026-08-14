<?php
namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
class AuthController {
    public function showLogin(){return view('auth.login');}
    public function showRegister(){return view('auth.register');}
    public function register(Request $request){
        $data=$request->validate(['name'=>['required','string','max:100'],'username'=>['required','string','max:40','regex:/^[A-Za-z0-9._-]+$/','unique:users,username'],'email'=>['required','email','max:255','unique:users,email'],'password'=>['required','confirmed',Password::min(8)]]);
        $user=User::create($data);Auth::login($user);$request->session()->regenerate();return redirect()->route('dashboard');
    }
    public function login(Request $request){$credentials=$request->validate(['email'=>['required','email'],'password'=>['required','string']]);if(!Auth::attempt($credentials,$request->boolean('remember'))){return back()->withErrors(['email'=>'The supplied credentials are incorrect.'])->onlyInput('email');}$request->session()->regenerate();return redirect()->intended(route('dashboard'));}
    public function logout(Request $request){Auth::logout();$request->session()->invalidate();$request->session()->regenerateToken();return redirect()->route('login');}
}
