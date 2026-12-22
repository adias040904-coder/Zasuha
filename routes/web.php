<?php

use App\Http\Controllers\AnalysisController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/analyses')->name('home');

    Route::get('analyses', [AnalysisController::class, 'index'])->name('analyses.index');
    Route::get('analyses/create', [AnalysisController::class, 'create'])->name('analyses.create');
    Route::post('analyses', [AnalysisController::class, 'store'])->name('analyses.store');
    Route::get('analyses/{analysis}', [AnalysisController::class, 'show'])->name('analyses.show');
    Route::get('analyses/{analysis}/image', [AnalysisController::class, 'image'])->name('analyses.image');
    Route::get('analyses/{analysis}/layer/{index?}', [AnalysisController::class, 'layer'])
        ->whereIn('index', ['vhi', 'vci', 'tci'])->name('analyses.layer');
    Route::delete('analyses/{analysis}', [AnalysisController::class, 'destroy'])->name('analyses.destroy');
});

require __DIR__.'/settings.php';
