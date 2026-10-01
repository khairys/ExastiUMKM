<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::post('/collect', [DashboardController::class, 'collect'])->name('collect');
Route::get('/collection-runs/status', [DashboardController::class, 'status'])->name('collection-runs.status');
Route::post('/sentiment/reprocess', [DashboardController::class, 'reprocessSentiment'])->name('sentiment.reprocess');
Route::post('/relevance/reprocess', [DashboardController::class, 'reprocessRelevance'])->name('relevance.reprocess');
