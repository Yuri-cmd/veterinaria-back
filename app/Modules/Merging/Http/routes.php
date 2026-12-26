<?php

use App\Modules\Merging\Http\Controllers\MergeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::post('clients/{client}/merge', [MergeController::class, 'mergeClients'])->middleware('can:clients.client.merge')->name('clients.merge');
    Route::post('patients/{patient}/merge', [MergeController::class, 'mergePatients'])->middleware('can:patients.patient.merge')->name('patients.merge');
    // Ver y deshacer: el controlador exige el permiso de fusión de la entidad (clientes o pacientes).
    Route::get('merges', [MergeController::class, 'index'])->name('merges.index');
    Route::post('merges/{merge}/undo', [MergeController::class, 'undo'])->name('merges.undo');
});
