<?php

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('guest unknown page renders the 404 error page instead of a secondary 500', function () {
    // The custom 404 view extends the bootstrap layout, whose sidebar
    // footer dereferenced Auth::user()->roles without a null check, so a
    // guest hitting an unknown URL got a 500 instead of a 404.
    $this->get('/no-such-page-xyz')->assertNotFound();
});

test('guest unknown reports sub-path renders 404 not 500', function () {
    $this->get('/reports/1')->assertNotFound();
});

test('authenticated unknown page renders 404', function () {
    $this->seed(RolePermissionSeeder::class);
    $admin = User::whereHas('roles', fn ($q) => $q->where('name', 'system_admin'))->first();

    $this->actingAs($admin)->get('/no-such-page-xyz')->assertNotFound();
});
