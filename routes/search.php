<?php

use App\Http\Controllers\SearchController;
use Illuminate\Support\Facades\Route;

Route::get('/cari', [SearchController::class, 'index'])->name('search.index');
