<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DressController;
use App\Http\Controllers\Admin\RentalController;
use App\Http\Controllers\Admin\PasswordResetController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')->name('authenticate');

    Route::middleware('guest:web')->group(function () {
        Route::get('/forgot-password', [PasswordResetController::class, 'forgot'])->name('password.request');
        Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
        Route::get('/reset-password/{token}', [PasswordResetController::class, 'show'])->name('password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
    });

    Route::middleware(['auth:web', 'borrow.admin', 'borrow.permission'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', [\App\Http\Controllers\Admin\WorkflowDashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard', [\App\Http\Controllers\Admin\WorkflowDashboardController::class, 'index']);

        // Existing inventory controller and views, now protected by admin auth.
        Route::resource('dresses', DressController::class)->except('show');
        Route::resource('categories', \App\Http\Controllers\Admin\CategoryController::class);

        // Smart booking inbox replaces the confusing reservations list.
        Route::get('/rentals', [\App\Http\Controllers\Admin\SmartBookingController::class, 'index'])->name('rentals.index');
        Route::get('/rentals/{rental}/review', [\App\Http\Controllers\Admin\SmartBookingController::class, 'show'])->name('rentals.review');
        Route::post('/rentals/{rental}/review/approve', [\App\Http\Controllers\Admin\SmartBookingController::class, 'approve'])
            ->middleware('throttle:10,1')->name('rentals.review.approve');
        Route::post('/rentals/{rental}/review/assign-unit', [\App\Http\Controllers\Admin\SmartBookingController::class, 'assignUnit'])
            ->middleware('throttle:10,1')->name('rentals.review.assign-unit');
        Route::post('/rentals/{rental}/review/payment', [\App\Http\Controllers\Admin\SmartBookingController::class, 'verifyPayment'])
            ->middleware('throttle:10,1')->name('rentals.review.pay');
        Route::post('/rentals/{rental}/review/cancel', [\App\Http\Controllers\Admin\SmartBookingController::class, 'cancel'])
            ->middleware('throttle:10,1')->name('rentals.review.cancel');
        Route::get('/rentals/{rental}', [RentalController::class, 'show'])->name('rentals.show');
        Route::patch('/rentals/{rental}/status', [RentalController::class, 'updateStatus'])
            ->name('rentals.status');
        Route::post('/rentals/{rental}/payment/verify', [RentalController::class, 'verifyRentalPayment'])
            ->middleware('throttle:10,1')->name('rentals.payment.verify');
        Route::post('/rentals/{rental}/deposit/verify', [RentalController::class, 'verifyDeposit'])
            ->name('rentals.deposit.verify');
        Route::post('/rentals/{rental}/deposit/refund', [RentalController::class, 'refundDeposit'])
            ->name('rentals.deposit.refund');
        Route::post('/rentals/{rental}/sync', [RentalController::class, 'sync'])
            ->middleware('throttle:10,1')->name('rentals.sync');
        require __DIR__.'/admin_operations.php';
    });
});
