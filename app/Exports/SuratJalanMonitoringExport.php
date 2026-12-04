<?php

namespace App\Exports;

use App\Exports\Sheets\SuratJalanDocumentSheet;
use App\Exports\Sheets\SuratJalanItemsSheet;
use App\Exports\Sheets\SuratJalanSummarySheet;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SuratJalanMonitoringExport implements WithMultipleSheets
{
    public function __construct(private array $payload)
    {
    }

    public function sheets(): array
    {
        return [
            new SuratJalanSummarySheet($this->payload),
            new SuratJalanDocumentSheet($this->payload),
            new SuratJalanItemsSheet($this->payload),
        ];
    }
}
