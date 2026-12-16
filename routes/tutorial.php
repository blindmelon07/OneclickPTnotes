<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('tutorial', 'pages::tutorial')->name('tutorial');

    // Served through the app so only signed-in staff can watch, and so the
    // player can seek: the local PHP server ignores range requests on static files.
    Route::get('tutorial/media/{file}', fn (string $file) => response()->file(resource_path("tutorial/{$file}"), [
        'Content-Type' => match (pathinfo($file, PATHINFO_EXTENSION)) {
            'mp4' => 'video/mp4',
            'vtt' => 'text/vtt; charset=utf-8',
            default => 'image/jpeg',
        },
        'Cache-Control' => 'private, max-age=86400',
    ]))
        ->whereIn('file', ['tutorial.mp4', 'captions.vtt', 'poster.jpg'])
        ->name('tutorial.media');
});
