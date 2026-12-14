<?php

use App\Http\Controllers\MapController;
use Illuminate\Support\Facades\Route;

Route::get('/peta', [MapController::class, 'index'])->name('peta');
