<?php

namespace App\Exports\Concerns;

trait SanitizesSpreadsheetCells
{
    /**
     * Cegah spreadsheet formula injection (=, +, -, @, tab, CR) pada sel teks.
     */
    protected function safeCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '' || $str === '-') {
            return $str;
        }

        if (preg_match('/^[\s\x00-\x1F]*[=+\-@]|^[\t\r]/', $str)) {
            return "'" . $str;
        }

        return $str;
    }
}
