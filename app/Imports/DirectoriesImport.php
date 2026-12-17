<?php

namespace App\Imports;

use App\Models\Directory;
use App\Models\Division;
use App\Models\DivisionOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class DirectoriesImport implements ToCollection, WithHeadingRow, SkipsEmptyRows
{
    protected int $updatedCount = 0;
    protected int $insertedCount = 0;
    protected int $skippedCount = 0;

    /** @var array<int, string> */
    protected array $errors = [];

    /** @var array<int, int> */
    protected array $divisionsById = [];

    /** @var array<string, int> */
    protected array $divisionsByTitle = [];

    /** @var array<string, int> */
    protected array $divisionOrdersByTitle = [];

    /** @var array<int, int> */
    protected array $maxShowOrderByGroup = [];

    public function __construct()
    {
        $divisions = Division::query()->select('id', 'title', 'title_hi')->get();
        foreach ($divisions as $division) {
            $id = (int) $division->id;
            $this->divisionsById[$id] = $id;

            if (!empty($division->title)) {
                $this->divisionsByTitle[$this->normalizeLookupKey($division->title)] = $id;
            }
            if (!empty($division->title_hi)) {
                $this->divisionsByTitle[$this->normalizeLookupKey($division->title_hi)] = $id;
            }
        }

        $divisionOrders = DivisionOrder::query()->select('order_no', 'title', 'title_hi')->get();
        foreach ($divisionOrders as $divisionOrder) {
            $orderNo = (int) $divisionOrder->order_no;
            if (!empty($divisionOrder->title)) {
                $this->divisionOrdersByTitle[$this->normalizeLookupKey($divisionOrder->title)] = $orderNo;
            }
            if (!empty($divisionOrder->title_hi)) {
                $this->divisionOrdersByTitle[$this->normalizeLookupKey($divisionOrder->title_hi)] = $orderNo;
            }
        }

        $groupMaxes = Directory::query()
            ->selectRaw('order_no, COALESCE(MAX(show_order), 0) as max_show_order')
            ->whereNull('deleted_at')
            ->groupBy('order_no')
            ->get();

        foreach ($groupMaxes as $group) {
            $this->maxShowOrderByGroup[(int) $group->order_no] = (int) $group->max_show_order;
        }
    }

    public function collection(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }

        $firstRow = $rows->first();
        $firstRowArray = is_array($firstRow) ? $firstRow : $firstRow->toArray();
        if (
            !array_key_exists('name', $firstRowArray)
            && !array_key_exists('id', $firstRowArray)
            && !array_key_exists('cpcb_no', $firstRowArray)
        ) {
            throw new InvalidArgumentException(
                'Invalid Excel columns. Please export the current directory data or download the blank template and try again.'
            );
        }

        DB::transaction(function () use ($rows) {
            foreach ($rows as $index => $rowCollection) {
                $row = is_array($rowCollection) ? $rowCollection : $rowCollection->toArray();
                $excelRowNumber = $index + 2; // Heading row is row 1

                if ($this->isEffectivelyEmptyRow($row)) {
                    continue;
                }

                try {
                    $rawId = $this->cleanScalar($row['id'] ?? null);
                    if ($rawId !== null) {
                        $this->updateExistingRecord($row, $rawId, $excelRowNumber);
                    } else {
                        $this->createNewRecord($row, $excelRowNumber);
                    }
                } catch (\Throwable $e) {
                    Log::error('Error importing Directory row ' . $excelRowNumber . ': ' . $e->getMessage(), [
                        'row' => $row,
                    ]);
                    $this->recordSkip($excelRowNumber, $e->getMessage());
                }
            }
        });

        Cache::forget('last_updated_directories');
    }

    protected function updateExistingRecord(array $row, string $rawId, int $excelRowNumber): void
    {
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            $this->recordSkip($excelRowNumber, "Invalid ID '{$rawId}'.");
            return;
        }

        $directory = Directory::query()->find((int) $rawId);
        if (!$directory) {
            $this->recordSkip($excelRowNumber, "Directory ID {$rawId} not found.");
            return;
        }

        $payload = $this->buildPayload($row, $directory, $excelRowNumber);
        if ($payload === null) {
            return;
        }

        $payload['updated_by'] = Auth::id() ?? $directory->updated_by ?? 1;
        $directory->update($payload);
        $this->updatedCount++;
    }

    protected function createNewRecord(array $row, int $excelRowNumber): void
    {
        $payload = $this->buildPayload($row, null, $excelRowNumber);
        if ($payload === null) {
            return;
        }

        $userId = Auth::id() ?? 1;
        $payload['created_by'] = $userId;
        $payload['updated_by'] = $userId;

        Directory::create($payload);
        $this->insertedCount++;
    }

    /**
     * Build and validate a normalized attribute array for insert or update.
     */
    protected function buildPayload(array $row, ?Directory $existing, int $excelRowNumber): ?array
    {
        $name = array_key_exists('name', $row)
            ? $this->sanitizeText($row['name'], 255, 'name', $excelRowNumber)
            : $existing?->name;

        if ($name === false) {
            return null;
        }

        if ($name === null) {
            if ($existing) {
                $name = $existing->name;
            } else {
                $this->recordSkip($excelRowNumber, 'Name is required.');
                return null;
            }
        }

        $nameHi = array_key_exists('name_hi', $row)
            ? $this->sanitizeText($row['name_hi'], 255, 'name_hi', $excelRowNumber)
            : $existing?->name_hi;
        if ($nameHi === false) {
            return null;
        }

        $cpcbNo = array_key_exists('cpcb_no', $row)
            ? $this->sanitizeText($row['cpcb_no'], 30, 'cpcb_no', $excelRowNumber)
            : $existing?->cpcb_no;
        if ($cpcbNo === false) {
            return null;
        }

        $designation = array_key_exists('designation', $row)
            ? $this->sanitizeText($row['designation'], 255, 'designation', $excelRowNumber)
            : $existing?->designation;
        if ($designation === false) {
            return null;
        }

        $designationHi = array_key_exists('designation_hi', $row)
            ? $this->sanitizeText($row['designation_hi'], 255, 'designation_hi', $excelRowNumber)
            : $existing?->designation_hi;
        if ($designationHi === false) {
            return null;
        }

        $divisionResolution = $this->resolveDivisionId($row, $existing, $excelRowNumber);
        if (!$divisionResolution['valid']) {
            return null;
        }

        $officePhNo = array_key_exists('office_ph_no', $row)
            ? $this->sanitizeText($row['office_ph_no'], 20, 'office_ph_no', $excelRowNumber)
            : $existing?->office_ph_no;
        if ($officePhNo === false) {
            return null;
        }

        $mobileNo = array_key_exists('mobile_no', $row)
            ? $this->sanitizeText($row['mobile_no'], 20, 'mobile_no', $excelRowNumber)
            : $existing?->mobile_no;
        if ($mobileNo === false) {
            return null;
        }

        $email = array_key_exists('email', $row)
            ? $this->sanitizeText($row['email'], 255, 'email', $excelRowNumber)
            : $existing?->email;
        if ($email === false) {
            return null;
        }

        $extNumber = array_key_exists('ext_number', $row)
            ? $this->sanitizeText($row['ext_number'], 20, 'ext_number', $excelRowNumber)
            : $existing?->ext_number;
        if ($extNumber === false) {
            return null;
        }

        $assignedWork = array_key_exists('assigned_work', $row)
            ? $this->sanitizeText($row['assigned_work'], 255, 'assigned_work', $excelRowNumber)
            : $existing?->assigned_work;
        if ($assignedWork === false) {
            return null;
        }

        $assignedWorkHi = array_key_exists('assigned_work_hi', $row)
            ? $this->sanitizeText($row['assigned_work_hi'], 255, 'assigned_work_hi', $excelRowNumber)
            : $existing?->assigned_work_hi;
        if ($assignedWorkHi === false) {
            return null;
        }

        $image = $existing?->image;
        if (array_key_exists('image', $row)) {
            $parsedImage = $this->sanitizeText($row['image'], 255, 'image', $excelRowNumber);
            if ($parsedImage === false) {
                return null;
            }
            if ($parsedImage !== null) {
                $image = basename($parsedImage);
            }
        }

        $orderResolution = $this->resolveOrderNo($row, $existing, $excelRowNumber);
        if (!$orderResolution['valid']) {
            return null;
        }
        $orderNo = $orderResolution['value'];

        $showOrderResolution = $this->resolveShowOrder($row, $existing, $orderNo, $excelRowNumber);
        if (!$showOrderResolution['valid']) {
            return null;
        }
        $showOrder = $showOrderResolution['value'];

        $isApproved = $this->resolveApprovalStatus($row, $existing, $excelRowNumber);
        if ($isApproved === false) {
            return null;
        }

        $isPublished = $this->resolvePublishStatus($row, $existing, $excelRowNumber);
        if ($isPublished === false) {
            return null;
        }

        $remarks = array_key_exists('remarks', $row)
            ? $this->sanitizeText($row['remarks'], null, 'remarks', $excelRowNumber)
            : $existing?->remarks;
        if ($remarks === false) {
            return null;
        }

        $publishRemark = array_key_exists('publish_remark', $row)
            ? $this->sanitizeText($row['publish_remark'], null, 'publish_remark', $excelRowNumber)
            : $existing?->publish_remark;
        if ($publishRemark === false) {
            return null;
        }

        return [
            'cpcb_no' => $cpcbNo,
            'name' => $name,
            'name_hi' => $nameHi,
            'designation' => $designation,
            'designation_hi' => $designationHi,
            'division_id' => $divisionResolution['value'],
            'office_ph_no' => $officePhNo,
            'mobile_no' => $mobileNo,
            'email' => $email,
            'ext_number' => $extNumber,
            'assigned_work' => $assignedWork,
            'assigned_work_hi' => $assignedWorkHi,
            'image' => $image,
            'order_no' => $orderNo,
            'show_order' => $showOrder,
            'is_approved' => $isApproved,
            'is_published' => $isPublished,
            'remarks' => $remarks,
            'publish_remark' => $publishRemark,
        ];
    }

    protected function resolveDivisionId(array $row, ?Directory $existing, int $excelRowNumber): array
    {
        $hasDivisionId = array_key_exists('division_id', $row);
        $hasDivisionName = array_key_exists('division_name', $row);

        if (!$hasDivisionId && !$hasDivisionName) {
            return ['valid' => true, 'value' => $existing?->division_id];
        }

        $rawDivisionId = $hasDivisionId ? $this->cleanScalar($row['division_id']) : null;
        if ($rawDivisionId !== null) {
            if (!ctype_digit($rawDivisionId) || !isset($this->divisionsById[(int) $rawDivisionId])) {
                $this->recordSkip($excelRowNumber, "Division ID '{$rawDivisionId}' does not exist.");
                return ['valid' => false, 'value' => null];
            }
            return ['valid' => true, 'value' => (int) $rawDivisionId];
        }

        $rawDivisionName = $hasDivisionName ? $this->cleanScalar($row['division_name']) : null;
        if ($rawDivisionName !== null) {
            $lookup = $this->normalizeLookupKey($rawDivisionName);
            if (!isset($this->divisionsByTitle[$lookup])) {
                $this->recordSkip($excelRowNumber, "Division '{$rawDivisionName}' not found.");
                return ['valid' => false, 'value' => null];
            }
            return ['valid' => true, 'value' => $this->divisionsByTitle[$lookup]];
        }

        return ['valid' => true, 'value' => null];
    }

    protected function resolveOrderNo(array $row, ?Directory $existing, int $excelRowNumber): array
    {
        $hasOrderNo = array_key_exists('order_no', $row);
        $hasOrderTitle = array_key_exists('order_title', $row);

        if (!$hasOrderNo && !$hasOrderTitle) {
            return ['valid' => true, 'value' => $existing?->order_no ?? 1];
        }

        $rawOrderNo = $hasOrderNo ? $this->cleanScalar($row['order_no']) : null;
        if ($rawOrderNo !== null) {
            if (!preg_match('/^-?\d+$/', $rawOrderNo)) {
                $this->recordSkip($excelRowNumber, "Order No '{$rawOrderNo}' must be a valid integer.");
                return ['valid' => false, 'value' => null];
            }
            return ['valid' => true, 'value' => (int) $rawOrderNo];
        }

        $rawOrderTitle = $hasOrderTitle ? $this->cleanScalar($row['order_title']) : null;
        if ($rawOrderTitle !== null) {
            $lookup = $this->normalizeLookupKey($rawOrderTitle);
            if (!isset($this->divisionOrdersByTitle[$lookup])) {
                $this->recordSkip($excelRowNumber, "Division Order '{$rawOrderTitle}' not found.");
                return ['valid' => false, 'value' => null];
            }
            return ['valid' => true, 'value' => $this->divisionOrdersByTitle[$lookup]];
        }

        return ['valid' => true, 'value' => $existing?->order_no ?? 1];
    }

    protected function resolveShowOrder(array $row, ?Directory $existing, int $orderNo, int $excelRowNumber): array
    {
        if (!array_key_exists('show_order', $row)) {
            if ($existing) {
                return ['valid' => true, 'value' => (int) $existing->show_order];
            }
            $next = ($this->maxShowOrderByGroup[$orderNo] ?? 0) + 1;
            $this->maxShowOrderByGroup[$orderNo] = $next;
            return ['valid' => true, 'value' => $next];
        }

        $rawShowOrder = $this->cleanScalar($row['show_order']);
        if ($rawShowOrder === null) {
            if ($existing) {
                return ['valid' => true, 'value' => (int) $existing->show_order];
            }
            $next = ($this->maxShowOrderByGroup[$orderNo] ?? 0) + 1;
            $this->maxShowOrderByGroup[$orderNo] = $next;
            return ['valid' => true, 'value' => $next];
        }

        if (!preg_match('/^-?\d+$/', $rawShowOrder)) {
            $this->recordSkip($excelRowNumber, "Show Order '{$rawShowOrder}' must be a valid integer.");
            return ['valid' => false, 'value' => null];
        }

        $showOrder = (int) $rawShowOrder;
        $this->maxShowOrderByGroup[$orderNo] = max($this->maxShowOrderByGroup[$orderNo] ?? 0, $showOrder);

        return ['valid' => true, 'value' => $showOrder];
    }

    protected function resolveApprovalStatus(array $row, ?Directory $existing, int $excelRowNumber): int|false
    {
        if (!array_key_exists('is_approved', $row)) {
            return (int) ($existing?->is_approved ?? 0);
        }

        $raw = $this->cleanScalar($row['is_approved']);
        if ($raw === null) {
            return (int) ($existing?->is_approved ?? 0);
        }

        $normalized = mb_strtolower($raw);
        return match ($normalized) {
            '0', 'pending' => 0,
            '1', 'approved' => 1,
            '2', 'rejected' => 2,
            default => $this->invalidStatus($excelRowNumber, "Invalid is_approved value '{$raw}'. Allowed: 0, 1, 2."),
        };
    }

    protected function resolvePublishStatus(array $row, ?Directory $existing, int $excelRowNumber): int|false
    {
        if (!array_key_exists('is_published', $row)) {
            return (int) ($existing?->is_published ?? 0);
        }

        $raw = $this->cleanScalar($row['is_published']);
        if ($raw === null) {
            return (int) ($existing?->is_published ?? 0);
        }

        $normalized = mb_strtolower($raw);
        return match ($normalized) {
            '0', 'draft', 'not published', 'unpublished' => 0,
            '1', 'published' => 1,
            default => $this->invalidStatus($excelRowNumber, "Invalid is_published value '{$raw}'. Allowed: 0, 1."),
        };
    }

    protected function invalidStatus(int $excelRowNumber, string $message): false
    {
        $this->recordSkip($excelRowNumber, $message);
        return false;
    }

    protected function sanitizeText(mixed $value, ?int $maxLength, string $field, int $excelRowNumber): string|null|false
    {
        $clean = $this->cleanScalar($value);
        if ($clean === null) {
            return null;
        }

        $clean = trim(strip_tags($clean));
        if ($clean === '') {
            return null;
        }

        if ($maxLength !== null && mb_strlen($clean) > $maxLength) {
            $this->recordSkip($excelRowNumber, "Field '{$field}' exceeds maximum length of {$maxLength} characters.");
            return false;
        }

        return $clean;
    }

    protected function cleanScalar(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_float($value) && floor($value) == $value) {
            $value = number_format($value, 0, '', '');
        }

        $trimmed = trim((string) $value);
        if ($trimmed === '' || strtoupper($trimmed) === 'NULL') {
            return null;
        }

        return $trimmed;
    }

    protected function normalizeLookupKey(string $value): string
    {
        $decoded = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($decoded)) ?? trim($decoded));
    }

    protected function isEffectivelyEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if ($this->cleanScalar($value) !== null) {
                return false;
            }
        }
        return true;
    }

    protected function recordSkip(int $excelRowNumber, string $reason): void
    {
        $this->skippedCount++;
        $this->errors[] = "Row {$excelRowNumber}: {$reason}";
    }

    public function getUpdatedCount(): int
    {
        return $this->updatedCount;
    }

    public function getInsertedCount(): int
    {
        return $this->insertedCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    /**
     * @return array<int, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
