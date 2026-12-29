<?php

use App\Models\HomeHealthAgency;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('the agencies page does not show a referred by field', function () {
    $admin = User::factory()->create()->assignRole('admin');
    $agency = HomeHealthAgency::factory()->create();

    $this->actingAs($admin)
        ->get(route('home-health-agencies.index'))
        ->assertOk()
        ->assertSee($agency->name)
        ->assertDontSee('Referred by');
});

test('admins can create and edit an agency', function () {
    $admin = User::factory()->create()->assignRole('admin');

    $component = Livewire::actingAs($admin)
        ->test('pages::home-health-agencies.index')
        ->call('create')
        ->set('name', 'Sunrise Home Health')
        ->set('phone', '555-123-4567')
        ->call('save')
        ->assertHasNoErrors();

    $agency = HomeHealthAgency::sole();
    expect($agency->name)->toBe('Sunrise Home Health');

    $component->call('edit', $agency->id)
        ->assertSet('phone', '555-123-4567')
        ->set('name', 'Sunset Home Health')
        ->call('save')
        ->assertHasNoErrors();

    expect($agency->fresh()->name)->toBe('Sunset Home Health');
});
