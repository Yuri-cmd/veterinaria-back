<?php

use App\Modules\Documents\Http\Controllers\AttachmentController;
use App\Modules\Documents\Http\Controllers\DocumentController;
use App\Modules\Documents\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

Route::prefix('documents')->name('documents.')->middleware(['auth:sanctum', 'tenant'])->group(function (): void {
    Route::get('attachments', [AttachmentController::class, 'index'])->middleware('can:clinical.encounter.view')->name('attachments.index');
    Route::post('attachments', [AttachmentController::class, 'store'])->middleware('can:clinical.encounter.edit')->name('attachments.store');
    Route::get('attachments/{attachment}/download', [AttachmentController::class, 'download'])->middleware('can:clinical.encounter.view')->name('attachments.download');
    Route::post('attachments/{attachment}/void', [AttachmentController::class, 'void'])->middleware('can:clinical.encounter.edit')->name('attachments.void');

    Route::get('templates', [TemplateController::class, 'index'])->middleware('can:documents.document.create')->name('templates.index');
    Route::post('templates', [TemplateController::class, 'store'])->middleware('can:documents.template.manage')->name('templates.store');
    Route::patch('templates/{template}', [TemplateController::class, 'update'])->middleware('can:documents.template.manage')->name('templates.update');

    Route::put('templates/{template}/branches/{branch}', [TemplateController::class, 'saveForBranch'])->middleware('can:documents.template.manage')->name('templates.branches.save');
    Route::delete('templates/{template}/branches/{branch}', [TemplateController::class, 'useGeneral'])->middleware('can:documents.template.manage')->name('templates.branches.delete');

    Route::get('records', [DocumentController::class, 'index'])->middleware('can:documents.document.create')->name('records.index');
    Route::post('records', [DocumentController::class, 'store'])->middleware('can:documents.document.create')->name('records.store');
    Route::get('records/{document}', [DocumentController::class, 'show'])->middleware('can:documents.document.create')->name('records.show');
    Route::get('records/{document}/pdf', [DocumentController::class, 'pdf'])->middleware('can:documents.document.create')->name('records.pdf');
    Route::patch('records/{document}', [DocumentController::class, 'update'])->middleware('can:documents.document.create')->name('records.update');
    Route::delete('records/{document}', [DocumentController::class, 'destroy'])->middleware('can:documents.document.create')->name('records.destroy');
    Route::post('records/{document}/issue', [DocumentController::class, 'issue'])->middleware('can:documents.document.sign')->name('records.issue');
    Route::post('records/{document}/sign', [DocumentController::class, 'sign'])->middleware('can:documents.document.sign')->name('records.sign');
    Route::post('records/{document}/void', [DocumentController::class, 'void'])->middleware('can:documents.document.void')->name('records.void');
    Route::post('records/{document}/replace', [DocumentController::class, 'replace'])->middleware('can:documents.document.create')->name('records.replace');
});
