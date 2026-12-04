<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', function (): JsonResponse {
    return response()->json(['message' => 'API REST de Sistema-Bocatto']);
})->withoutMiddleware('web');
