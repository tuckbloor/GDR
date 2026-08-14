<?php
use App\Http\Controllers\AuthController;
use App\Http\Controllers\RepositoryController;
use App\Http\Controllers\TokenController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn()=>auth()->check()?redirect()->route('dashboard'):view('welcome'));
Route::middleware('guest')->group(function(){
    Route::get('/login',[AuthController::class,'showLogin'])->name('login');
    Route::post('/login',[AuthController::class,'login']);
    Route::get('/register',[AuthController::class,'showRegister'])->name('register');
    Route::post('/register',[AuthController::class,'register']);
});
Route::post('/logout',[AuthController::class,'logout'])->middleware('auth')->name('logout');
Route::middleware('auth')->group(function(){
    Route::get('/dashboard',fn()=>view('dashboard'))->name('dashboard');
    Route::get('/repositories',[RepositoryController::class,'index'])->name('repositories.index');
    Route::get('/repositories/create',[RepositoryController::class,'create'])->name('repositories.create');
    Route::post('/repositories',[RepositoryController::class,'store'])->name('repositories.store');
    Route::delete('/{owner}/{repository}',[RepositoryController::class,'destroy'])->name('repositories.destroy');
    Route::get('/settings/tokens',[TokenController::class,'index'])->name('tokens.index');
    Route::post('/settings/tokens',[TokenController::class,'store'])->name('tokens.store');
    Route::delete('/settings/tokens/{token}',[TokenController::class,'destroy'])->name('tokens.destroy');

    Route::get(
        '/{owner}/{repository}/settings',
        [RepositoryController::class, 'settings']
    )->name('repositories.settings');

    Route::post(
        '/{owner}/{repository}/collaborators',
        [RepositoryController::class, 'addCollaborator']
    )->name('repositories.collaborators.store');

    Route::delete(
        '/{owner}/{repository}/collaborators/{user}',
        [RepositoryController::class, 'removeCollaborator']
    )->name('repositories.collaborators.destroy');



});
Route::get('/{owner}/{repository}',[RepositoryController::class,'show'])->name('repositories.show');
Route::get('/{owner}/{repository}/file/{path}',[RepositoryController::class,'file'])->where('path','.*')->name('repositories.file');
