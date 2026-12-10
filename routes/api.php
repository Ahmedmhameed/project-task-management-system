<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\TaskController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function () {

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware('auth:api');

    Route::apiResource('projects', ProjectController::class)
        ->middleware('auth:api');

    Route::apiResource('tasks', TaskController::class)
        ->middleware('auth:api');

    Route::get('/user', function (Request $request) {
        return $request->user();
    })->middleware('auth:api');

});
