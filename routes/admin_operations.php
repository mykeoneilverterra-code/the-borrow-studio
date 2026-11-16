<?php

use App\Http\Controllers\Admin\StudioController;
use Illuminate\Support\Facades\Route;

// Loaded inside the existing authenticated admin route group.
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
    Route::get('/staff', 'staff')->name('staff.index');
    Route::post('/staff', 'createStaff')->name('staff.store');
    Route::patch('/staff/{user}', 'updateStaff')->name('staff.update');
    Route::get('/audit', 'audit')->name('audit');
    Route::post('/rentals/{rental}/sync', 'retrySync')->middleware('throttle:10,1')->name('sync');
});
