<?php

use App\Actions\PlanOfCareSheets\GeneratePlanOfCareSheetPdf;
use App\Models\PlanOfCareSheet;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('plan-of-care-sheets', 'pages::plan-of-care-sheets.index')->name('plan-of-care-sheets.index');
    Route::livewire('plan-of-care-sheets/create', 'pages::plan-of-care-sheets.edit')->name('plan-of-care-sheets.create');
    Route::livewire('plan-of-care-sheets/{planOfCareSheet}', 'pages::plan-of-care-sheets.show')->name('plan-of-care-sheets.show');
    Route::livewire('plan-of-care-sheets/{planOfCareSheet}/edit', 'pages::plan-of-care-sheets.edit')->name('plan-of-care-sheets.edit');

    Route::get('plan-of-care-sheets/{planOfCareSheet}/pdf', function (PlanOfCareSheet $planOfCareSheet) {
        abort_unless(auth()->user()->can('notes.manage'), 403);

        $filename = sprintf('plan-of-care-%s.pdf', Str::slug($planOfCareSheet->patient_name));

        return response((new GeneratePlanOfCareSheetPdf)($planOfCareSheet), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('%s; filename="%s"', request()->boolean('download') ? 'attachment' : 'inline', $filename),
        ]);
    })->name('plan-of-care-sheets.pdf');
});
