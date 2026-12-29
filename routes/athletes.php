<?php

use App\Models\Athlete;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// No login: the athlete opens this from the private link staff send them.
Route::livewire('athlete-form/{token}', 'pages::athletes.profile-link')
    ->middleware('throttle:60,1')
    ->name('athletes.profile-link');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('athletes', 'pages::athletes.index')->name('athletes.index');
    Route::livewire('athletes/board', 'pages::athletes.board')->name('athletes.board');
    Route::livewire('athletes/coaches', 'pages::athletes.coaches')->name('athletes.coaches');
    Route::livewire('athletes/create', 'pages::athletes.edit')->name('athletes.create');
    Route::livewire('athletes/{athlete}', 'pages::athletes.show')->name('athletes.show');
    Route::livewire('athletes/{athlete}/edit', 'pages::athletes.edit')->name('athletes.edit');

    // Served as a file rather than streamed so phones can seek through the video.
    Route::get('athletes/{athlete}/media/{slot}', function (Athlete $athlete, string $slot) {
        abort_unless(auth()->user()->can('athletes.manage'), 403);

        $path = $athlete->{Athlete::MEDIA[$slot]};

        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->whereIn('slot', array_keys(Athlete::MEDIA))->name('athletes.media');
});
