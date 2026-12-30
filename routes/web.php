<?php

use App\Http\Controllers\SwaggerController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('swagger.ui');
});

Route::get('/api/docs', [SwaggerController::class, 'ui'])->name('swagger.ui');
Route::get('/api/docs/openapi.json', [SwaggerController::class, 'spec'])->name('swagger.spec');
