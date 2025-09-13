<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\BraiderController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\AppointmentController;
use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use App\Models\User;
use App\Models\Braider;
use App\Models\Specialty;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\BraiderFilterController;
use Illuminate\Http\Request;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\NewPasswordController;

/*
|--------------------------------------------------------------------------
| CCO Web Routes
|--------------------------------------------------------------------------
| This file defines all **browser-facing** (web) routes for Curly Coily Office.
| It’s organized by feature area so new contributors can quickly find what
| they need. Read this top section before adding a route.
|
| 🧭 Structure
|   1) Auth & Password Reset
|   2) Email Verification
|   3) Profile (user + braider)
|   4) Braiders (list, filter, profile)
|   5) Availability (braider-managed)
|   6) Appointments & Reviews
|   7) Static/Informational pages
|
| 🔐 Middleware Legend
|   - auth:           requires logged-in user
|   - verified:       requires verified email
|   - role:braider    requires user role 'braider'
|   - throttle:6,1    rate-limits (6 requests per minute)
|
| 🧱 Conventions
|   - Naming: use dotted names => feature.action (e.g., 'profile.update')
|   - Controllers handle logic; closures only for tiny static pages or JSON stubs
|   - Prefer GET for views, POST for create, PATCH for update, DELETE for destroy
|
| ✅ Before you add a route
|   1) Pick the right group & middleware (see legend).
|   2) Name the route (unique, descriptive).
|   3) Add a 1-line comment describing intent & expected caller (client/braider).
|   4) If adding a new page, create the Blade view under resources/views/.
|   5) Update docs/routes.md if behavior is user-facing.
|
| 🧪 After you add a route
|   - Run: php artisan route:list    (verify method, URI, name, middleware)
|   - If it mutates data, add/extend a Feature test.
|
| 🧹 What not to keep
|   - Commented-out/unused routes
|   - Legacy scaffold
|   - Add a new route — checklist:
|   [ ] Route grouped under correct section & middleware
|   [ ] Descriptive name (feature.action), e.g., appointments.store
|   [ ] 1-line comment explaining purpose & caller
|   [ ] Controller method exists and returns view/JSON as expected
|   [ ] View created (if applicable) in resources/views/feature/*.blade.php
| [ ] Added/updated Feature test covering success + auth/role guard
| [ ] Verified via: php artisan route:list
|
*/


// -----------------------
// Password reset routes
// -----------------------

// Display the "forgot password" form (guest only)
Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])
    ->middleware('guest')
    ->name('password.request');

// Process the "forgot password" form, send reset link (guest only)
Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
    ->middleware('guest')
    ->name('password.email');

// Display the "reset password" form (token in URL) (guest only)
Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
    ->middleware('guest')
    ->name('password.reset');

// Handle the "reset password" submission (guest only)
Route::post('/reset-password', [NewPasswordController::class, 'store'])
    ->middleware('guest')
    ->name('password.update');

// -----------------------
// Profile management routes (auth & verified)
// -----------------------
Route::middleware(['auth', 'verified'])->group(function () {
    // Show profile overview page
    Route::get('/profile', [ProfileController::class, 'index'])->name('profile.index');
    // Show edit profile form
    Route::get('/profile/edit', [ProfileController::class, 'edit'])->name('profile.edit');
    // Show password change form
    Route::get('/profile/password', [ProfileController::class, 'editPassword'])->name('profile.password');
    // Show role change form
    Route::get('/profile/role', [ProfileController::class, 'editRole'])->name('profile.role');
    // Show delete account confirmation
    Route::get('/profile/delete', [ProfileController::class, 'editDelete'])->name('profile.delete');

    // Update profile data
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Update password
    Route::patch('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.updatePassword');
    // Switch role (client/braider)
    Route::patch('/profile/role', [ProfileController::class, 'switchRole'])->name('profile.switchRole');
    // Delete account
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// -----------------------
// Landing page route
// -----------------------
// Show the default "welcome" page. Replace or remove if unused.
Route::get('/', function () {
    return view('welcome');
})->name('welcome');

// -----------------------
// Email verification routes
// -----------------------

// Show the "verify email" notice (auth only)
Route::get('/email/verify', function () {
    return view('auth.verify-email');
})->middleware('auth')->name('verification.notice');

// Handle the actual email verification via signed link
Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
    $request->fulfill();
    return redirect('/dashboard');
})->middleware(['auth', 'signed'])->name('verification.verify');

// Resend verification email (throttled)
Route::post('/email/verification-notification', function (Request $request) {
    $request->user()->sendEmailVerificationNotification();
    return back()->with('status', 'verification-link-sent');
})->middleware(['auth', 'throttle:6,1'])->name('verification.send');

// Include Laravel's default auth routes
require __DIR__.'/auth.php';

// -----------------------
// Braider profile & management
// -----------------------

// Edit braider profile (uses braider-specific view)
Route::get('/braider/profile', [ProfileController::class, 'editBraider'])->name('braider.profile.edit');
// Update a braider field
Route::patch('/braider/profile', [ProfileController::class, 'updateBraiderField'])->name('braider.profile.update');

// Allow braiders to manage their profile via profile page
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile/braider', [ProfileController::class, 'editBraider'])->name('braider.manage');
    Route::patch('/profile/braider', [ProfileController::class, 'updateBraiderField'])->name('braider.update');
});

// Update braider profile (custom route)
Route::patch('/braider/profile/update', [BraiderController::class, 'updateProfile'])->name('braider.updateProfile');

// -----------------------
// Braider listing and filtering
// -----------------------

// List all braiders + specialties (auth & verified)
Route::get('/braiders', function () {
    $braiders = Braider::all();
    $specialties = Specialty::all();
    return view('braiders', compact('braiders', 'specialties'));
})->middleware(['auth', 'verified'])->name('braiders');

// Filter braiders via post submission
Route::post('/braiders/filter', [BraiderFilterController::class, 'filter'])->name('braiders.filter');

// Autocomplete suggestions for specialties (auth & verified)
Route::get('/specialty-suggestions', function (Illuminate\Http\Request $request) {
    $query = $request->query('q');
    $results = Specialty::where('name', 'like', "%$query%")->limit(10)->get();
    return response()->json($results);
})->middleware(['auth', 'verified'])->name('specialties.suggestions');

// Show a single braider profile (auth & verified)
Route::get('/braiders/{braider}', function (Braider $braider) {
    return view('braider', ['braider' => $braider]);
})->middleware(['auth', 'verified'])->name('braider');

// Show braider via controller (no auth required)
Route::get('/braiders/{id}', [BraiderController::class, 'show'])->name('braiders.show');

// Show standalone braider profile page (auth & verified)
Route::get('/braider-profile', function () {
    $braider = Auth::user()->braider;
    return view('braider-profile', ['braider' => $braider]);
})->middleware(['auth', 'verified']);

// -----------------------
// Braider availability (role: braider)
// -----------------------

Route::middleware(['auth', 'verified', 'role:braider'])->group(function () {
    // Show availability management page
    Route::get('/braider/availability', [AvailabilityController::class, 'index'])->name('braider.availability');
    // Create a new availability slot
    Route::post('/availabilities', [AvailabilityController::class, 'store'])->name('availabilities.store');
    // Delete an availability slot
    Route::delete('/availabilities/{id}', [AvailabilityController::class, 'destroy'])->name('availabilities.destroy');
});

// Additional availability routes (redundant; you can keep or refactor for clarity)
Route::get('/braider/availability', [\App\Http\Controllers\AvailabilityController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('braider.availability');

Route::post('/availabilities', [\App\Http\Controllers\AvailabilityController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('braider.availability.store');

Route::delete('/availabilities/{id}', [\App\Http\Controllers\AvailabilityController::class, 'destroy'])
    ->middleware(['auth', 'verified'])
    ->name('braider.availability.destroy');

// -----------------------
// Braider onboarding routes
// -----------------------

// Show complete profile form (auth & verified)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/braider/complete-profile', [BraiderController::class, 'create'])->name('braider.complete-profile');
    // Handle complete profile submission
    Route::post('/braider/complete-profile', [BraiderController::class, 'store'])->name('braider.store-profile');
});

// Update a specific braider field (patch)
Route::patch('/braider/update/{field}', [BraiderController::class, 'update'])->name('braider.update');

// -----------------------
// Calendar and appointment routes
// -----------------------

// Show calendar page (auth & verified)
Route::get('/club-calendar', function () {
    return view('calendar');
})->middleware(['auth', 'verified'])->name('calendar');

// Show braider profile with calendar (auth & verified)
Route::get('/braiders/{braider}', [\App\Http\Controllers\AppointmentController::class, 'showBraiderProfile'])
    ->middleware(['auth', 'verified'])
    ->name('braider.profile');

// Book a new appointment (auth & verified)
Route::post('/appointments', [\App\Http\Controllers\AppointmentController::class, 'store'])
    ->middleware(['auth', 'verified'])
    ->name('appointments.store');

// Review submission routes (auth & verified)
Route::middleware(['auth', 'verified'])->group(function () {
    // Show the review form for a specific appointment
    Route::get('/appointments/{appointment}/review', [ReviewController::class, 'create'])->name('reviews.create');
    // Store the submitted review
    Route::post('/appointments/{appointment}/review', [ReviewController::class, 'store'])->name('reviews.store');
});

// Show the user dashboard (auth & verified)
Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'show'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// Cancel an appointment (DELETE)
Route::delete('/appointments/{id}', [AppointmentController::class, 'destroy'])->name('appointments.destroy');

// -----------------------
// Static/Informational pages
// -----------------------

// Student picks page
Route::get('/studentpicks', function () {
    return view('studentpicks');
})->name('studentpicks');

// Sponsors page
Route::get('/sponsors', function () {
    return view('sponsors');
})->name('sponsors');

// About page
Route::get('/about-coco', function () {
    return view('about-coco');
})->name('about-coco');

// Ambassadors page (auth & verified)
Route::get('/ambassadors', function () {
    return view('ambassadors');
})->middleware(['auth', 'verified'])->name('ambassadors');

// Unauthorized page
Route::get('/unauthorized', function () {
    return view('unauthorized');
})->name('unauthorized');
