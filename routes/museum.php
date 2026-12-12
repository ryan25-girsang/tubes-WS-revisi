<?php

use App\Http\Controllers\MuseumController;
use Illuminate\Support\Facades\Route;

// Route `.ttl` harus didaftarkan lebih dulu. Kalau urutannya dibalik,
// `/museum/museum-negeri-aceh.ttl` akan tertangkap `{slug}` dan menghasilkan 404.
Route::get('/museum/{slug}.ttl', [MuseumController::class, 'turtle'])->name('museum.turtle');

Route::get('/museum/{slug}', [MuseumController::class, 'show'])->name('museum.show');
