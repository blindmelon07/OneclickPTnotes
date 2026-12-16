<?php

namespace App\Actions\PlanOfCareSheets;

use App\Models\PlanOfCareSheet;
use Barryvdh\DomPDF\Facade\Pdf;

class GeneratePlanOfCareSheetPdf
{
    /**
     * Render the sheet to PDF bytes, on demand rather than stored, since it
     * changes with every edit.
     */
    public function __invoke(PlanOfCareSheet $planOfCareSheet): string
    {
        return Pdf::loadView('pdf.plan-of-care-sheets.document', [
            'sheet' => $planOfCareSheet,
            'data' => $planOfCareSheet->formData(),
        ])->setPaper('letter')->output();
    }
}
