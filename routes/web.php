<?php

use App\Http\Controllers\Admin\DressController as AdminDressController;
use App\Http\Controllers\Admin\RentalController as AdminRentalController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\PayMongoWebhookController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use App\Http\Controllers\StorefrontController;
use App\Http\Middleware\LocalOnly;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontController::class, 'index'])->name('home');
Route::get('/dresses/{dress:slug}', [StorefrontController::class, 'show'])->name('dresses.show');
Route::post('/booking', [BookingController::class, 'store'])->middleware('throttle:8,1')->name('booking.store');
Route::get('/booking/received', [BookingController::class, 'received'])->name('booking.received'); // Legacy receipt for old bookings
Route::get('/booking/payment/{rental:reference}', [BookingController::class, 'paymentStatus'])
    ->middleware('signed')->name('booking.payment.status');
// PayMongo sends server-to-server POSTs, never a browser CSRF token.
Route::post('/webhooks/paymongo', PayMongoWebhookController::class)
    ->withoutMiddleware([ValidateCsrfToken::class])
    ->middleware('throttle:90,1')
    ->name('webhooks.paymongo');

// Demo tools available only in local development. Add real authentication before launch.

// All administrator routes are session-authenticated.
require __DIR__.'/admin.php';
