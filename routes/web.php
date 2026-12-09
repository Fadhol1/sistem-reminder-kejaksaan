<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\PerkaraController;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.post');
    Route::redirect('/register', '/login');
});

Route::get('/download-aplikasi', [AuthController::class, 'downloadApp'])
    ->middleware('throttle:15,1')
    ->name('app.download');

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Profil / Autentikasi User Sendiri
    Route::get('/profile', [\App\Http\Controllers\ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [\App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');

    // Modul Global Reminder & Timeline
    Route::get('/reminders', [\App\Http\Controllers\ReminderController::class, 'index'])->name('reminders.index');
    Route::get('/timelines', [\App\Http\Controllers\TimelineController::class, 'index'])->name('timelines.index');

    // Modul Manajemen User
    Route::resource('users', \App\Http\Controllers\UserController::class);
    Route::patch(
        '/users/{user}/toggle-status',
        [\App\Http\Controllers\UserController::class, 'toggleStatus']
    )->name('users.toggleStatus');

    // Modul Publikasi / Berita
    Route::resource('berita', \App\Http\Controllers\BeritaController::class)->parameters(['berita' => 'id']);

    // Modul Perkara
    Route::get('/perkara', [PerkaraController::class, 'index'])->name('perkara.index');
    Route::get('/perkara/create', [PerkaraController::class, 'create'])->name('perkara.create');
    Route::post('/perkara', [PerkaraController::class, 'store'])->name('perkara.store');
    Route::get('/perkara/{id}', [PerkaraController::class, 'show'])->name('perkara.show');
    Route::get('/perkara/{id}/edit', [PerkaraController::class, 'edit'])->name('perkara.edit');
    Route::put('/perkara/{id}', [PerkaraController::class, 'update'])->name('perkara.update');
    Route::delete('/perkara/{id}', [PerkaraController::class, 'destroy'])->name('perkara.destroy');
    Route::post('/perkara/{id}/perkembangan', [PerkaraController::class, 'catatPerkembangan'])->name('perkara.catatPerkembangan');
    Route::post('/perkara/{id}/undo-perkembangan', [PerkaraController::class, 'undoPerkembangan'])->name('perkara.undoPerkembangan');
    Route::post('/perkara/{id}/dev-simulate', [PerkaraController::class, 'devSimulateTime'])->name('perkara.devSimulate');
    // Modul Tentang Aplikasi & Developer
    Route::get('/tentang', function () {
        return view('tentang');
    })->name('tentang');
});