<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AskController;

Route::get('/tanya', [AskController::class, 'index'])->name('ask.index');
