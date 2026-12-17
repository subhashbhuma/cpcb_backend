<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DirectoriesFormatExport implements FromArray, WithHeadings, WithColumnFormatting, ShouldAutoSize, WithStyles
{
    public function array(): array
    {
        return [
            [],
        ];
    }

    public function headings(): array
    {
        return (new DirectoriesExport())->headings();
    }

    public function columnFormats(): array
    {
        return (new DirectoriesExport())->columnFormats();
    }

    public function styles(Worksheet $sheet): ?array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
