<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('guests cannot watch the tutorial', function () {
    $this->get(route('tutorial'))->assertRedirect(route('login'));
    $this->get(route('tutorial.media', 'tutorial.mp4'))->assertRedirect(route('login'));
});

test('every signed-in role can open the tutorial', function (string $role) {
    $user = User::factory()->create()->assignRole($role);

    $this->actingAs($user)
        ->get(route('tutorial'))
        ->assertOk()
        ->assertSee(route('tutorial.media', 'tutorial.mp4'))
        ->assertSee('Using the training board');
})->with(['user', 'staff', User::ROLE_PT_ASSISTANT]);

test('the tutorial files are served with their types', function (string $file, string $type) {
    $this->actingAs(User::factory()->create())
        ->get(route('tutorial.media', $file))
        ->assertOk()
        ->assertHeader('Content-Type', $type);
})->with([
    ['tutorial.mp4', 'video/mp4'],
    ['captions.vtt', 'text/vtt; charset=utf-8'],
    ['poster.jpg', 'image/jpeg'],
]);

test('the video supports jumping to a chapter', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('tutorial.media', 'tutorial.mp4'), ['Range' => 'bytes=1000-1999'])
        ->assertStatus(206)
        ->assertHeader('Content-Length', '1000');
});

test('only the tutorial files can be requested', function () {
    $this->actingAs(User::factory()->create())->get('/tutorial/media/chapters.json')->assertNotFound();
});
