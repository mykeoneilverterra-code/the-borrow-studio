<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DressController;
use App\Http\Controllers\Admin\RentalController;
use App\Http\Middleware\EnsureBorrowAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')->name('authenticate');

    Route::middleware([EnsureBorrowAdmin::class, \App\Http\Middleware\EnsureBorrowPermission::class])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard', [DashboardController::class, 'index']);

        // Existing inventory controller and views, now protected by admin auth.
        Route::resource('dresses', DressController::class)->except('show');

        Route::get('/rentals', [RentalController::class, 'index'])->name('rentals.index');
        Route::get('/rentals/{rental}', [RentalController::class, 'show'])->name('rentals.show');
        Route::patch('/rentals/{rental}/status', [RentalController::class, 'updateStatus'])
            ->name('rentals.status');
        Route::post('/rentals/{rental}/deposit/verify', [RentalController::class, 'verifyDeposit'])
            ->name('rentals.deposit.verify');
        Route::post('/rentals/{rental}/deposit/refund', [RentalController::class, 'refundDeposit'])
            ->name('rentals.deposit.refund');
        Route::post('/rentals/{rental}/sync', [RentalController::class, 'sync'])
            ->middleware('throttle:10,1')->name('rentals.sync');
        require __DIR__.'/admin_operations.php';
    });
});
