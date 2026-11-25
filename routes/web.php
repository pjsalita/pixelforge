<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GenerationController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('generations', [GenerationController::class, 'index'])->name('generations.index');
    Route::get('generations/create', [GenerationController::class, 'create'])->name('generations.create');
    Route::post('generations', [GenerationController::class, 'store'])->name('generations.store');
    Route::get('generations/watch', [GenerationController::class, 'watch'])->name('generations.watch');
    Route::get('generations/{generation}', [GenerationController::class, 'show'])->name('generations.show');

    Route::get('credits/buy', [CreditController::class, 'create'])->name('credits.create');
    Route::post('credits/buy', [CreditController::class, 'store'])->name('credits.store');

    Route::get('admin/report', ReportController::class)
        ->middleware(EnsureUserIsAdmin::class)
        ->name('admin.report');
});

require __DIR__.'/settings.php';
