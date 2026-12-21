<?php

use App\Http\Controllers\BoardController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\GuestSessionController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\LfstatsPlayerController;
use App\Http\Controllers\LineupController;
use App\Http\Controllers\MainCenterController;
use App\Http\Controllers\MatchmakeModeController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\PlayerMatchLockController;
use App\Http\Controllers\PlaySessionController;
use App\Http\Controllers\SelectorController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::post('guest', [GuestSessionController::class, 'store'])
    ->middleware(['guest', 'throttle:6,1'])
    ->name('guest.store');

Route::get('auth/google', [GoogleAuthController::class, 'redirect'])
    ->middleware('guest')
    ->name('google.redirect');
Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');
Route::get('auth/google/confirm', [GoogleAuthController::class, 'confirm'])
    ->middleware('auth')
    ->name('google.confirm');

Route::middleware('auth')->group(function () {
    Route::get('selector', SelectorController::class)->name('selector');
    Route::get('history', HistoryController::class)->name('history');
    Route::put('board', [BoardController::class, 'update'])->name('board.update');
    Route::put('main-center', [MainCenterController::class, 'update'])->name('main-center.update');
    Route::put('matchmake-mode', [MatchmakeModeController::class, 'update'])->name('matchmake-mode.update');

    Route::post('players', [PlayerController::class, 'store'])->name('players.store');
    Route::patch('players/{player}', [PlayerController::class, 'update'])
        ->can('update', 'player')
        ->name('players.update');
    Route::delete('players/{player}', [PlayerController::class, 'destroy'])
        ->can('delete', 'player')
        ->name('players.destroy');
    Route::put('players/{player}/match-lock', [PlayerMatchLockController::class, 'update'])
        ->can('update', 'player')
        ->name('players.match-lock.update');
    Route::delete('players/{player}/match-lock', [PlayerMatchLockController::class, 'destroy'])
        ->can('update', 'player')
        ->name('players.match-lock.destroy');

    Route::get('lfstats/players', [LfstatsPlayerController::class, 'index'])
        ->middleware('throttle:lfstats-search')
        ->name('lfstats.players.index');

    Route::middleware('throttle:lfstats')->group(function () {
        Route::get('lfstats/players/{iplId}', [LfstatsPlayerController::class, 'show'])
            ->where('iplId', '[A-Za-z0-9]+')
            ->name('lfstats.players.show');
        Route::post('lfstats/players', [LfstatsPlayerController::class, 'store'])->name('lfstats.players.store');
        Route::post('players/{player}/refresh', [LfstatsPlayerController::class, 'refresh'])
            ->can('update', 'player')
            ->name('players.refresh');
    });

    Route::post('lineups', [LineupController::class, 'store'])->name('lineups.store');
    Route::delete('lineups/{lineup}', [LineupController::class, 'destroy'])
        ->can('delete', 'lineup')
        ->name('lineups.destroy');

    Route::post('play-sessions', [PlaySessionController::class, 'store'])->name('play-sessions.store');
    Route::post('play-sessions/{playSession}/end', [PlaySessionController::class, 'end'])
        ->can('update', 'playSession')
        ->name('play-sessions.end');
});

require __DIR__.'/settings.php';
