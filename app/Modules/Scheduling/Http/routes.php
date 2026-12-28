<?php

use App\Modules\Scheduling\Http\Controllers\AppointmentController;
use App\Modules\Scheduling\Http\Controllers\AppointmentReminderController;
use App\Modules\Scheduling\Http\Controllers\AppointmentServiceController;
use App\Modules\Scheduling\Http\Controllers\AvailabilityController;
use App\Modules\Scheduling\Http\Controllers\ResourceBlockController;
use App\Modules\Scheduling\Http\Controllers\WaitingListController;
use Illuminate\Support\Facades\Route;

Route::prefix('scheduling')->name('scheduling.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('services', [AppointmentServiceController::class, 'index'])->middleware('can:scheduling.appointment.view')->name('services.index');
    Route::post('services', [AppointmentServiceController::class, 'store'])->middleware('can:scheduling.service.manage')->name('services.store');
    Route::put('services/{service}', [AppointmentServiceController::class, 'update'])->middleware('can:scheduling.service.manage')->name('services.update');
    Route::get('resource-blocks', [ResourceBlockController::class, 'index'])->middleware('can:scheduling.appointment.view')->name('resource-blocks.index');
    Route::post('resource-blocks', [ResourceBlockController::class, 'store'])->middleware('can:scheduling.resource_block.manage')->name('resource-blocks.store');
    Route::post('resource-blocks/{block}/remove', [ResourceBlockController::class, 'remove'])->middleware('can:scheduling.resource_block.manage')->name('resource-blocks.remove');
    Route::get('availability', [AvailabilityController::class, 'slots'])->middleware('can:scheduling.appointment.view')->name('availability');
    Route::get('professionals', [AvailabilityController::class, 'professionals'])->middleware('can:scheduling.appointment.view')->name('professionals');
    Route::get('resources', [AvailabilityController::class, 'resources'])->middleware('can:scheduling.appointment.view')->name('resources');
    Route::get('appointments', [AppointmentController::class, 'index'])->middleware('can:scheduling.appointment.view')->name('appointments.index');
    Route::get('appointments/{appointment}', [AppointmentController::class, 'show'])->middleware('can:scheduling.appointment.view')->name('appointments.show');
    Route::post('appointments', [AppointmentController::class, 'store'])->middleware('can:scheduling.appointment.manage')->name('appointments.store');
    Route::post('appointments/{appointment}/transition', [AppointmentController::class, 'transition'])->middleware('can:scheduling.appointment.manage')->name('appointments.transition');
    Route::get('appointments/{appointment}/reminders', [AppointmentReminderController::class, 'index'])->middleware('can:scheduling.appointment.view')->name('appointments.reminders.index');
    Route::post('appointments/{appointment}/reminders', [AppointmentReminderController::class, 'store'])->middleware('can:scheduling.appointment.manage')->name('appointments.reminders.store');
    Route::get('appointments/{appointment}/freed-slot', [WaitingListController::class, 'freedSlot'])->middleware('can:scheduling.appointment.view')->name('appointments.freed-slot');
    Route::post('appointments/{appointment}/series/cancel', [AppointmentController::class, 'cancelSeries'])->middleware('can:scheduling.appointment.manage')->name('appointments.series.cancel');
    Route::post('appointments/{appointment}/series/reschedule', [AppointmentController::class, 'rescheduleSeries'])->middleware('can:scheduling.appointment.manage')->name('appointments.series.reschedule');
    Route::post('appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])->middleware('can:scheduling.appointment.manage')->name('appointments.reschedule');
    Route::get('waiting-list', [WaitingListController::class, 'index'])->middleware('can:scheduling.appointment.view')->name('waiting-list.index');
    Route::post('waiting-list', [WaitingListController::class, 'store'])->middleware('can:scheduling.appointment.manage')->name('waiting-list.store');
    Route::post('waiting-list/{entry}/book', [WaitingListController::class, 'book'])->middleware('can:scheduling.appointment.manage')->name('waiting-list.book');
    Route::post('waiting-list/{entry}/cancel', [WaitingListController::class, 'cancel'])->middleware('can:scheduling.appointment.manage')->name('waiting-list.cancel');
});
