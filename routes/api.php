<?php

use App\Http\Controllers\Api\AuthTokenController;
use App\Http\Controllers\Api\RepositoryController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/token', [AuthTokenController::class, 'store']);

Route::middleware('gdr.token')->group(function () {
    Route::get('/me', [RepositoryController::class, 'me']);
    Route::get('/repositories', [RepositoryController::class, 'index']);
    Route::post('/repositories', [RepositoryController::class, 'store']);
    Route::get('/repositories/{owner}/{repository}', [RepositoryController::class, 'show']);

    Route::post(
        '/repositories/{owner}/{repository}/objects/missing',
        [RepositoryController::class, 'missingObjects']
    );

    Route::post(
        '/repositories/{owner}/{repository}/objects',
        [RepositoryController::class, 'storeObjects']
    );

    Route::put(
        '/repositories/{owner}/{repository}/objects/{hash}',
        [RepositoryController::class, 'storeObject']
    );

    Route::get(
        '/repositories/{owner}/{repository}/objects/{hash}',
        [RepositoryController::class, 'getObject']
    );

    Route::put(
        '/repositories/{owner}/{repository}/objects/{hash}/chunks/{index}',
        [RepositoryController::class, 'storeObjectChunk']
    );

    Route::post(
        '/repositories/{owner}/{repository}/objects/{hash}/complete',
        [RepositoryController::class, 'completeObjectUpload']
    );

    Route::post(
        '/repositories/{owner}/{repository}/push',
        [RepositoryController::class, 'push']
    );

    Route::post(
        '/repositories/{owner}/{repository}/branches/delete',
        [RepositoryController::class, 'deleteBranch']
    );

    Route::get(
        '/repositories/{owner}/{repository}/snapshot',
        [RepositoryController::class, 'snapshot']
    );

    Route::post(
        '/repositories/{owner}/{repository}/tags',
        [RepositoryController::class, 'storeTag']
    );
});
