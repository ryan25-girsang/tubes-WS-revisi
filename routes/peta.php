<?php

use App\Http\Controllers\PetaController;
use Illuminate\Support\Facades\Route;

Route::get('/peta', [PetaController::class, 'index'])->name('peta.index');
