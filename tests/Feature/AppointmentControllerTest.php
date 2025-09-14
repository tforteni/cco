<?php

use App\Models\User;
use App\Models\Braider;
use App\Models\Availability;
use App\Models\Appointment;
use Illuminate\Support\Facades\Mail;
use App\Mail\AppointmentConfirmation;
use App\Mail\BraiderAppointmentConfirmation;
use App\Mail\AppointmentCancelledByClient;

// ---------- Nonexistent slot -> 400 ----------
it('returns 400 when booking a slot that does not exist', function () {
    $member = User::factory()->create(['email_verified_at' => now()]);

    $braiderUser = User::factory()->create(['role' => 'braider', 'email_verified_at' => now()]);
    $braider = Braider::create([
        'user_id'   => $braiderUser->id,
        'bio'       => 'test',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $this->actingAs($member);

    $start = now()->addDay()->setTime(14,0)->toDateTimeString();
    $end   = now()->addDay()->setTime(15,0)->toDateTimeString();

    $this->postJson('/appointments', [
        'user_id'     => $member->id,
        'braider_id'  => $braider->id,
        'start_time'  => $start,
        'finish_time' => $end,
    ])->assertStatus(400)
      ->assertJson(['message' => 'The selected time slot is no longer available.']);
})->group('appointments');

// ---------- Happy-path booking ----------
it('books a matching slot, marks it booked, and sends emails', function () {
    Mail::fake();

    $member = User::factory()->create(['email_verified_at' => now()]);

    $braiderUser = User::factory()->create(['role' => 'braider', 'email_verified_at' => now()]);
    $braider = Braider::create([
        'user_id'   => $braiderUser->id,
        'bio'       => 'test',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $start = now()->addDays(2)->setTime(10,0);
    $end   = now()->addDays(2)->setTime(11,0);

    $slot = Availability::create([
        'braider_id'        => $braider->id,
        'start_time'        => $start,
        'end_time'          => $end,
        'availability_type' => 'one_off',
        'recurrence'        => 'none',
        'location'          => 'Salon',
        'booked'            => false,
    ]);

    $this->actingAs($member);

    $res = $this->postJson('/appointments', [
        'user_id'     => $member->id,
        'braider_id'  => $braider->id,
        'start_time'  => $start->toDateTimeString(),
        'finish_time' => $end->toDateTimeString(),
    ]);

    $res->assertOk()
        ->assertJsonStructure([
            'event_id', 'user_name', 'braider_name', 'start_time', 'finish_time',
        ]);

    $slot->refresh();
    expect($slot->booked)->toBeTruthy();   // ✅ tolerant check
    expect(Appointment::count())->toBe(1);

    Mail::assertSent(AppointmentConfirmation::class);
    Mail::assertSent(BraiderAppointmentConfirmation::class);
})->group('appointments');

// ---------- Owner can cancel ----------
it('owner can cancel appointment, frees slot, and emails braider', function () {
    Mail::fake();

    $owner = User::factory()->create(['email_verified_at' => now()]);
    $braiderUser = User::factory()->create(['role' => 'braider', 'email_verified_at' => now()]);
    $braider = Braider::create([
        'user_id'   => $braiderUser->id,
        'bio'       => 'test',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $slot = Availability::create([
        'braider_id'        => $braider->id,
        'start_time'        => now()->addDays(3)->setTime(9,0),
        'end_time'          => now()->addDays(3)->setTime(10,0),
        'availability_type' => 'one_off',
        'recurrence'        => 'none',
        'location'          => 'Studio',
        'booked'            => true,
    ]);

    $appt = Appointment::create([
        'user_id'        => $owner->id,
        'braider_id'     => $braider->id,
        'start_time'     => $slot->start_time,
        'finish_time'    => $slot->end_time,
        'availability_id'=> $slot->id,
    ]);

    $this->actingAs($owner)
         ->delete("/appointments/{$appt->id}")
         ->assertRedirect('/dashboard');

    expect(Appointment::find($appt->id))->toBeNull();
    $slot->refresh();
    expect($slot->booked)->toBeFalsy();    // ✅ tolerant check

    Mail::assertSent(AppointmentCancelledByClient::class);
})->group('appointments');

// ---------- Non-owner cannot cancel ----------
it('forbids deleting someone else’s appointment (403)', function () {
    $owner    = User::factory()->create(['email_verified_at' => now()]);
    $intruder = User::factory()->create(['email_verified_at' => now()]);

    $braiderUser = User::factory()->create(['role' => 'braider', 'email_verified_at' => now()]);
    $braider = Braider::create([
        'user_id'   => $braiderUser->id,
        'bio'       => 'test',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    $appt = Appointment::create([
        'user_id'     => $owner->id,
        'braider_id'  => $braider->id,
        'start_time'  => now()->addDays(5)->setTime(9,0),
        'finish_time' => now()->addDays(5)->setTime(10,0),
    ]);

    $this->actingAs($intruder)
         ->delete("/appointments/{$appt->id}")
         ->assertStatus(403);
})->group('appointments');

// ---------- (Optional) showBraiderProfile view ----------
it('shows braider profile with JSON events', function () {
    $member = User::factory()->create(['email_verified_at' => now()]);
    $braiderUser = User::factory()->create(['role' => 'braider', 'email_verified_at' => now()]);
    $braider = Braider::create([
        'user_id'   => $braiderUser->id,
        'bio'       => 'test',
        'min_price' => 10,
        'max_price' => 20,
        'headshot'  => 'headshots/test.jpg',
    ]);

    Availability::create([
        'braider_id'        => $braider->id,
        'start_time'        => now()->addDay()->setTime(13,0),
        'end_time'          => now()->addDay()->setTime(14,0),
        'availability_type' => 'one_off',
        'recurrence'        => 'none',
        'location'          => 'Campus',
        'booked'            => false,
    ]);

    $this->actingAs($member);

    $res = $this->get("/braiders/{$braider->id}");
    $res->assertStatus(200)
        ->assertViewIs('braider')
        ->assertViewHas('braider')
        ->assertViewHas('availabilities');
})->group('appointments');
