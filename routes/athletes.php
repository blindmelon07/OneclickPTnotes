<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('athletes', 'pages::athletes.index')->name('athletes.index');
    Route::livewire('athletes/board', 'pages::athletes.board')->name('athletes.board');
    Route::livewire('athletes/create', 'pages::athletes.edit')->name('athletes.create');
    Route::livewire('athletes/{athlete}', 'pages::athletes.show')->name('athletes.show');
    Route::livewire('athletes/{athlete}/edit', 'pages::athletes.edit')->name('athletes.edit');
});
