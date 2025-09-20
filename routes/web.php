<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RosterController;

Route::get('/', function () {
    return view('welcome');
});

// Roster routes
Route::get('/roster', [RosterController::class, 'index'])->name('roster.index');
Route::post('/roster/generate', [RosterController::class, 'generateRoster'])->name('roster.generate');
