<?php

use App\Models\User;
use App\Models\Braider;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Utility to conditionally skip tests that need GD.
 */
function skip_if_no_gd() {
    if (! function_exists('imagecreatetruecolor')) {
        test()->markTestSkipped('Skipping image-upload test: GD extension is not installed.');
    }
}

// ---------- create() ----------
it('shows complete-profile page for braider role', function () {
    $user = User::factory()->create([
        'role' => 'braider',
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)
        ->get('/braider/complete-profile')
        ->assertStatus(200)
        ->assertViewIs('braider.complete-profile');
})->group('braider');

it('forbids complete-profile page for non-braider role', function () {
    $user = User::factory()->create(['role' => 'member']);

    $this->actingAs($user)
        ->get('/braider/complete-profile')
        ->assertStatus(403);
})->group('braider');

// ---------- update() (bio only; no files) ----------
it('updates bio field for a braider', function () {
    $user = User::factory()->create(['role' => 'braider']);
    $braider = Braider::create([
        'user_id'   => $user->id,
        'bio'       => 'old bio',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $this->actingAs($user)
        ->patch('/braider/update/bio', ['bio' => 'new bio'])
        ->assertRedirect(route('profile.role'));

    $braider->refresh();
    expect($braider->bio)->toBe('new bio');
})->group('braider');

// ---------- update() (headshot) — skip needs GD installation ----------
it('updates headshot field for a braider (skips if no GD)', function () {
    skip_if_no_gd();
    Storage::fake('public');

    $user = User::factory()->create(['role' => 'braider']);
    $braider = Braider::create([
        'user_id'   => $user->id,
        'bio'       => 'test',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/old.jpg',
    ]);

    $file = UploadedFile::fake()->image('new.jpg');

    $this->actingAs($user)
        ->patch('/braider/update/headshot', ['headshot' => $file])
        ->assertRedirect(route('profile.role'));

    $braider->refresh();
    expect($braider->headshot)->toContain('headshots');
    Storage::disk('public')->assertExists($braider->headshot);
})->group('braider');

// ---------- store() (full profile with images) — skip if no GD ----------
it('creates a complete braider profile with images (skips if no GD)', function () {
    skip_if_no_gd();
    Storage::fake('public');

    $user = User::factory()->create(['role' => 'braider']);
    $this->actingAs($user);

    $files = [
        'headshot'    => UploadedFile::fake()->image('headshot.jpg'),
        'work_image1' => UploadedFile::fake()->image('w1.jpg'),
        'work_image2' => UploadedFile::fake()->image('w2.jpg'),
        'work_image3' => UploadedFile::fake()->image('w3.jpg'),
    ];

    $res = $this->post('/braiders', array_merge($files, [
        'bio'         => 'new bio',
        'min_price'   => 50,
        'max_price'   => 100,
        'specialties' => [], // provide ids if you have seeded specialties
    ]));

    $res->assertRedirect(route('profile.role'));

    $braider = Braider::where('user_id', $user->id)->first();
    expect($braider)->not->toBeNull();
    expect($braider->bio)->toBe('new bio');
    Storage::disk('public')->assertExists($braider->headshot);
})->group('braider');

// ---------- updateProfile() (correct route) ----------
it('updates braider profile partially via updateProfile route', function () {
    $user = User::factory()->create(['role' => 'braider']);
    $braider = Braider::create([
        'user_id'   => $user->id,
        'bio'       => 'old',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $this->actingAs($user)
        ->patch('/braider/profile/update', [   // correct route for BraiderController@updateProfile
            'bio'       => 'updated',
            'min_price' => 30,
        ])
        ->assertRedirect(route('profile.index')); // matches controller

    $braider->refresh();
    expect($braider->bio)->toBe('updated');
    expect($braider->min_price)->toBe(30);
})->group('braider');
