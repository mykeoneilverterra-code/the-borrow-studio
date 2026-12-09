<?php

use App\Http\Controllers\Admin\StudioController;
use App\Http\Controllers\Admin\RentalExtensionController;
use Illuminate\Support\Facades\Route;

// Loaded inside the existing authenticated admin route group.
Route::get('/studio/model-photos', [\App\Http\Controllers\Admin\ModelPhotoController::class, 'index'])->name('studio.model-photos');
Route::post('/studio/model-photos/{dress}/upload', [\App\Http\Controllers\Admin\ModelPhotoController::class, 'upload'])->name('studio.model-photos.upload');
Route::post('/studio/model-photos/{dress}/stage-draft', [\App\Http\Controllers\Admin\ModelPhotoController::class, 'stageDraft'])->name('studio.model-photos.stage-draft');
Route::post('/studio/model-photos/{dress}/decision', [\App\Http\Controllers\Admin\ModelPhotoController::class, 'decision'])->name('studio.model-photos.decision');
Route::prefix('studio')->name('studio.')->controller(StudioController::class)->group(function () {
    Route::get('/calendar', 'calendar')->name('calendar');
    Route::get('/payments', 'payments')->name('payments');
    Route::get('/deliveries', 'deliveries')->name('deliveries');
    Route::post('/deliveries/{rental}/dispatch', 'dispatch')->name('fulfillment.dispatch');
    Route::post('/deliveries/{rental}/deliver', 'deliver')->name('fulfillment.deliver');
    Route::post('/deliveries/{rental}/return', 'receiveReturn')->name('fulfillment.return');
    Route::get('/units', 'units')->name('units');
    Route::post('/units', 'storeUnit')->name('units.store');
    Route::patch('/units/{unit}', 'updateUnit')->name('units.update');
    Route::get('/customers', 'customers')->name('customers');
    Route::get('/notifications', 'notifications')->name('notifications');
    Route::get('/reports', 'reports')->name('reports');
    Route::get('/settings', 'settings')->name('settings');
    Route::patch('/settings', 'saveSettings')->name('settings.update');
    Route::post('/settings/sheets-check', 'checkSheets')->middleware('throttle:5,1')->name('settings.sheets-check');
    Route::get('/staff', 'staff')->name('staff.index');
    Route::post('/staff', 'createStaff')->name('staff.store');
    Route::patch('/staff/{user}', 'updateStaff')->name('staff.update');
    Route::get('/audit', 'audit')->name('audit');
    Route::post('/rentals/{rental}/sync', 'retrySync')->middleware('throttle:10,1')->name('sync');
});

// Kept inside authenticated admin group (see routes/admin.php).
Route::get('/studio/extensions', [RentalExtensionController::class, 'index'])->name('studio.extensions');
Route::post('/studio/extensions/{extension}/approve', [RentalExtensionController::class, 'approve'])->middleware('throttle:10,1')->name('studio.extensions.approve');
Route::post('/studio/extensions/{extension}/reject', [RentalExtensionController::class, 'reject'])->middleware('throttle:10,1')->name('studio.extensions.reject');
