<?php

use App\Http\Controllers\ReadingController;
use Illuminate\Support\Facades\Route;

Route::post('/readings', [ReadingController::class, 'store'])->middleware('throttle:120,1');
Route::get('/latest', [ReadingController::class, 'latest'])->middleware('throttle:120,1');
Route::get('/history', [ReadingController::class, 'history'])->middleware('throttle:60,1');
