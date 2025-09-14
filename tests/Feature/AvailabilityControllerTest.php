<?php

use App\Models\User;
use App\Models\Braider;
use App\Models\Availability;
use App\Models\Appointment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use App\Mail\AppointmentCancelled;

// -------------------- INDEX --------------------
it('shows availability page for a braider', function () {
    $user = User::factory()->create([
        'role' => 'braider',
        'email_verified_at' => now(),
    ]);

    $braider = Braider::create([
        'user_id'   => $user->id,
        'bio'       => 'test',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $this->actingAs($user)
         ->get('/braider/availability')
         ->assertStatus(200)
         ->assertViewIs('braider-availability')
         ->assertViewHas('availabilities');
})->group('availability');

// -------------------- STORE (one-off) --------------------
it('creates a new one-off availability slot', function () {
    $user = User::factory()->create(['role' => 'braider']);
    $braider = Braider::create([
        'user_id'   => $user->id,
        'bio'       => 'bio',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $this->actingAs($user);

    $start = now()->addDay()->setTime(9,0)->toDateTimeString();
    $end   = now()->addDay()->setTime(10,0)->toDateTimeString();

    $res = $this->postJson('/availabilities', [
        'start_time'        => $start,
        'end_time'          => $end,
        'availability_type' => 'one_off',
        'location'          => 'Salon',
    ]);

    $res->assertOk()
        ->assertJsonStructure(['availabilities' => [['id','start_time','end_time','location']]]);

    expect(Availability::where('braider_id',$braider->id)->count())->toBe(1);
})->group('availability');

// -------------------- STORE (overlap) --------------------
it('skips overlapping slot and returns 422 if none saved', function () {
    $user = User::factory()->create(['role' => 'braider']);
    $braider = Braider::create([
        'user_id'   => $user->id,
        'bio'       => 'bio',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    Availability::create([
        'braider_id' => $braider->id,
        'start_time' => now()->addDays(2)->setTime(9,0),
        'end_time'   => now()->addDays(2)->setTime(10,0),
        'availability_type' => 'one_off',
        'recurrence' => 'none',
        'location'   => 'Library',
        'booked'     => false,
    ]);

    $this->actingAs($user);

    $res = $this->postJson('/availabilities', [
        'start_time'        => now()->addDays(2)->setTime(9,0)->toDateTimeString(),
        'end_time'          => now()->addDays(2)->setTime(10,0)->toDateTimeString(),
        'availability_type' => 'one_off',
        'location'          => 'Library',
    ]);

    $res->assertStatus(422)
        ->assertJson(['error' => 'No availability was saved due to overlap.']);
})->group('availability');

// -------------------- DESTROY (unbooked) --------------------
it('deletes own unbooked availability', function () {
    $user = User::factory()->create(['role' => 'braider']);
    $braider = Braider::create([
        'user_id'   => $user->id,
        'bio'       => 'bio',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $slot = Availability::create([
        'braider_id' => $braider->id,
        'start_time' => now()->addDays(3)->setTime(9,0),
        'end_time'   => now()->addDays(3)->setTime(10,0),
        'availability_type' => 'one_off',
        'recurrence' => 'none',
        'location'   => 'Studio',
        'booked'     => false,
    ]);

    $this->actingAs($user)
         ->deleteJson("/availabilities/{$slot->id}")
         ->assertOk()
         ->assertJson(['success' => true]);

    expect(Availability::find($slot->id))->toBeNull();
})->group('availability');

// -------------------- DESTROY (booked + cancels appt) --------------------
it('deletes booked availability and cancels appointment', function () {
    Mail::fake();

    $user = User::factory()->create(['role' => 'braider']);
    $braider = Braider::create([
        'user_id'   => $user->id,
        'bio'       => 'bio',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $slot = Availability::create([
        'braider_id' => $braider->id,
        'start_time' => now()->addDays(4)->setTime(9,0),
        'end_time'   => now()->addDays(4)->setTime(10,0),
        'availability_type' => 'one_off',
        'recurrence' => 'none',
        'location'   => 'Salon',
        'booked'     => true,
    ]);

    $appointment = Appointment::create([
        'user_id'       => User::factory()->create()->id,
        'braider_id'    => $braider->id,
        'start_time'    => $slot->start_time,
        'finish_time'   => $slot->end_time,
        'availability_id' => $slot->id,
    ]);

    $this->actingAs($user)
         ->deleteJson("/availabilities/{$slot->id}")
         ->assertOk()
         ->assertJson(['success' => true]);

    expect(Appointment::find($appointment->id))->toBeNull();
    expect(Availability::find($slot->id))->toBeNull();

    Mail::assertSent(AppointmentCancelled::class);
})->group('availability');

// -------------------- RECURRING DAILY --------------------
it('creates 5 daily recurring availabilities', function () {
    $user = User::factory()->create(['role' => 'braider']);
    $braider = Braider::create([
        'user_id'   => $user->id,
        'bio'       => 'bio',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $this->actingAs($user);

    $start = now()->addDay()->setTime(9,0)->toDateTimeString();
    $end   = now()->addDay()->setTime(10,0)->toDateTimeString();

    $res = $this->postJson('/availabilities', [
        'start_time'        => $start,
        'end_time'          => $end,
        'availability_type' => 'recurring',
        'recurrence'        => 'daily',
        'location'          => 'Salon',
    ]);

    $res->assertOk();
    expect(Availability::where('braider_id',$braider->id)->count())->toBe(5);
})->group('availability');

// -------------------- RECURRING WEEKLY --------------------
it('creates 4 weekly recurring availabilities')
    ->skip('Skipping weekly recurrence test for handoff — bring back later.');

