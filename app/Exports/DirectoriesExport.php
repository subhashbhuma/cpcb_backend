<?php

namespace App\Exports;

use App\Models\Directory;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DirectoriesExport extends DefaultValueBinder implements
    FromCollection,
    WithHeadings,
    WithMapping,
    WithColumnFormatting,
    WithCustomValueBinder,
    WithStrictNullComparison,
    ShouldAutoSize,
    WithStyles
{
    /**
     * Columns that must be stored as explicit text so phone numbers,
     * extension numbers, and CPCB IDs never turn into scientific notation.
     */
    private const TEXT_COLUMNS = ['B', 'I', 'J', 'L'];

    public function collection(): Enumerable
    {
        return Directory::with(['division', 'division_order'])
            ->orderBy('order_no', 'ASC')
            ->orderBy('show_order', 'ASC')
            ->orderBy('id', 'ASC')
            ->get();
    }

    public function headings(): array
    {
        return [
            'id',
            'cpcb_no',
            'name',
            'name_hi',
            'designation',
            'designation_hi',
            'division_id',
            'division_name',
            'office_ph_no',
            'mobile_no',
            'email',
            'ext_number',
            'assigned_work',
            'assigned_work_hi',
            'image',
            'order_no',
            'order_title',
            'show_order',
            'is_approved',
            'is_published',
            'remarks',
            'publish_remark',
            'created_by',
            'updated_by',
            'created_at',
            'updated_at',
        ];
    }

    public function map(mixed $directory): array
    {
        return [
            $directory->id,
            $directory->cpcb_no,
            $directory->name,
            $directory->name_hi,
            $directory->designation,
            $directory->designation_hi,
            $directory->division_id,
            $directory->division?->title,
            $directory->office_ph_no,
            $directory->mobile_no,
            $directory->email,
            $directory->ext_number,
            $directory->assigned_work,
            $directory->assigned_work_hi,
            $directory->image,
            $directory->order_no ?? 1,
            $directory->division_order?->title,
            $directory->show_order ?? 1,
            (int) ($directory->is_approved ?? 0),
            (int) ($directory->is_published ?? 0),
            $directory->remarks,
            $directory->publish_remark,
            $directory->created_by,
            $directory->updated_by,
            $directory->created_at ? $directory->created_at->format('Y-m-d H:i:s') : null,
            $directory->updated_at ? $directory->updated_at->format('Y-m-d H:i:s') : null,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'I' => NumberFormat::FORMAT_TEXT,
            'J' => NumberFormat::FORMAT_TEXT,
            'L' => NumberFormat::FORMAT_TEXT,
        ];
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if (in_array($cell->getColumn(), self::TEXT_COLUMNS, true) && $cell->getRow() > 1 && $value !== null) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): ?array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
