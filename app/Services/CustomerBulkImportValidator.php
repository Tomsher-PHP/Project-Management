<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

class CustomerBulkImportValidator
{
    public const WORKSHEET_NAME = 'Customer Upload';

    public const MAX_FILE_SIZE_BYTES = 20 * 1024 * 1024; // 20 MB

    public const MAX_ROWS_LIMIT = 5000;

    public const EXPECTED_HEADERS = [
        'A' => 'customer_code',
        'B' => 'name',
        'C' => 'email',
        'D' => 'industry',
        'E' => 'customer_profile_grade',
        'F' => 'website',
        'G' => 'registered_country',
        'H' => 'emirate',
        'I' => 'google_map_link',
        'J' => 'company_address',
        'K' => 'sales_person_email',
        'L' => 'new_to_company',
        'M' => 'is_active',
        'N' => 'primary_contact_name',
        'O' => 'primary_contact_email',
        'P' => 'primary_contact_designation',
        'Q' => 'primary_contact_landline',
        'R' => 'primary_contact_mobile',
        'S' => 'primary_contact_whatsapp',
    ];

    /**
     * Validate the uploaded .xlsx workbook structure, worksheet, headers, and data row presence.
     *
     * @return array{is_valid_structure: bool, structure_error: string|null, highest_row: int, total_rows: int}
     */
    public function validateWorkbook(UploadedFile|string $file): array
    {
        $filePath = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $originalFilename = $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($file);

        if (! $filePath || ! file_exists($filePath) || ! is_readable($filePath)) {
            return $this->invalidStructure('The uploaded file could not be read.');
        }

        $fileSize = @filesize($filePath);
        if ($fileSize === false || $fileSize <= 0) {
            return $this->invalidStructure('The uploaded Excel file is empty.');
        }

        if ($fileSize > self::MAX_FILE_SIZE_BYTES) {
            return $this->invalidStructure('The file size cannot exceed 20 MB.');
        }

        $extension = strtolower((string) pathinfo($originalFilename, PATHINFO_EXTENSION));
        if ($extension !== 'xlsx') {
            return $this->invalidStructure('The uploaded file must be a valid .xlsx Excel workbook.');
        }

        try {
            $identifiedType = IOFactory::identify($filePath);
            if ($identifiedType !== 'Xlsx') {
                return $this->invalidStructure('The uploaded file must be a valid .xlsx Excel workbook.');
            }

            $sheet = $this->loadWorksheet($filePath);
        } catch (Throwable $e) {
            return $this->invalidStructure($e->getMessage() ?: 'Unable to parse Excel file. Please ensure it is a valid .xlsx workbook.');
        }

        $headerError = $this->validateHeaders($sheet);
        if ($headerError !== null) {
            return $this->invalidStructure($headerError);
        }

        $highestRow = (int) $sheet->getHighestDataRow();
        $totalNonEmptyRows = 0;

        for ($row = 2; $row <= $highestRow; $row++) {
            if (! $this->isRowCompletelyEmpty($sheet, $row)) {
                $totalNonEmptyRows++;
                if ($totalNonEmptyRows > self::MAX_ROWS_LIMIT) {
                    return $this->invalidStructure('The workbook exceeds the maximum limit of ' . self::MAX_ROWS_LIMIT . ' data rows.');
                }
            }
        }

        if ($totalNonEmptyRows === 0) {
            return $this->invalidStructure('No non-blank data rows found in the "' . self::WORKSHEET_NAME . '" worksheet.');
        }

        return [
            'is_valid_structure' => true,
            'structure_error' => null,
            'highest_row' => $highestRow,
            'total_rows' => $totalNonEmptyRows,
        ];
    }

    /**
     * Load only the designated Customer Upload worksheet.
     *
     * @throws \RuntimeException
     */
    public function loadWorksheet(string $filePath): Worksheet
    {
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadEmptyCells(false);
        $reader->setLoadSheetsOnly([self::WORKSHEET_NAME]);
        $spreadsheet = $reader->load($filePath);

        $sheet = $spreadsheet->getSheetByName(self::WORKSHEET_NAME);
        if (! $sheet) {
            throw new \RuntimeException("The workbook must contain a '" . self::WORKSHEET_NAME . "' worksheet.");
        }

        return $sheet;
    }

    /**
     * Read a range of rows from the worksheet in chunks without evaluating formulas.
     *
     * @return array<int, array{excel_row: int, has_formula: bool, formula_error: string|null, row: array<string, string|null>, raw_values: array<string, string>}>
     */
    public function readRowRange(Worksheet $sheet, int $startRow, int $endRow): array
    {
        $rows = [];

        for ($rowNum = $startRow; $rowNum <= $endRow; $rowNum++) {
            if ($this->isRowCompletelyEmpty($sheet, $rowNum)) {
                continue;
            }

            $hasFormula = false;
            $formulaColumns = [];
            $rowData = [];
            $rawValues = [];

            foreach (self::EXPECTED_HEADERS as $col => $headerName) {
                $cell = $sheet->getCell($col . $rowNum);
                $rawVal = $cell->getValue();
                $isFormula = $cell->getDataType() === DataType::TYPE_FORMULA
                    || (is_string($rawVal) && str_starts_with(ltrim($rawVal), '='));

                if ($isFormula) {
                    $hasFormula = true;
                    $formulaColumns[] = $headerName;
                }

                $stringVal = $this->rawCellToString($rawVal);
                $rowData[$headerName] = $stringVal;
                $rawValues[$headerName] = $stringVal ?? '';
            }

            $rows[] = [
                'excel_row' => $rowNum,
                'has_formula' => $hasFormula,
                'formula_error' => $hasFormula
                    ? 'Formula-based values are not allowed in import columns (' . implode(', ', $formulaColumns) . ').'
                    : null,
                'row' => $rowData,
                'raw_values' => $rawValues,
            ];
        }

        return $rows;
    }

    /**
     * Validate Row 1 column headers match the expected template columns.
     */
    protected function validateHeaders(Worksheet $sheet): ?string
    {
        foreach (self::EXPECTED_HEADERS as $col => $expectedHeader) {
            $actual = trim((string) $sheet->getCell($col . '1')->getValue());
            if ($actual !== $expectedHeader) {
                return "Invalid column header in cell {$col}1. Expected '{$expectedHeader}', found '{$actual}'.";
            }
        }

        return null;
    }

    /**
     * Check whether all 19 expected columns in a row are empty.
     */
    protected function isRowCompletelyEmpty(Worksheet $sheet, int $rowNum): bool
    {
        foreach (array_keys(self::EXPECTED_HEADERS) as $col) {
            $val = $sheet->getCell($col . $rowNum)->getValue();
            if ($val !== null && trim((string) $val) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Convert a raw PhpSpreadsheet cell value to string while preserving leading zeros.
     */
    protected function rawCellToString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_scalar($value)) {
            $str = (string) $value;

            return trim($str) !== '' ? $str : null;
        }

        return null;
    }

    /**
     * @return array{is_valid_structure: false, structure_error: string, highest_row: 0, total_rows: 0}
     */
    protected function invalidStructure(string $message): array
    {
        return [
            'is_valid_structure' => false,
            'structure_error' => $message,
            'highest_row' => 0,
            'total_rows' => 0,
        ];
    }
}
