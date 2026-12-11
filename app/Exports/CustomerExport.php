<?php

namespace App\Exports;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CustomerExport extends DefaultValueBinder implements
    FromQuery,
    WithCustomChunkSize,
    WithHeadings,
    WithMapping,
    WithTitle,
    ShouldAutoSize,
    WithStyles,
    WithColumnFormatting,
    WithCustomValueBinder,
    WithStrictNullComparison,
    WithEvents
{
    /**
     * @var array<string, string>
     */
    protected array $emirates;

    /**
     * @param  array<int, string>  $selectedColumns
     * @param  array<string, array<string, mixed>>  $columnDefinitions
     */
    public function __construct(
        protected Builder $query,
        protected array $selectedColumns,
        protected array $columnDefinitions
    ) {
        $this->emirates = config('constants.emirates', []);
    }

    public function query(): Builder
    {
        return $this->query;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function title(): string
    {
        return 'Customers';
    }

    public function headings(): array
    {
        return array_map(
            fn (string $columnKey): string => (string) ($this->columnDefinitions[$columnKey]['heading'] ?? $columnKey),
            $this->selectedColumns
        );
    }

    /**
     * @param  Customer  $customer
     */
    public function map($customer): array
    {
        return array_map(
            fn (string $columnKey): string => $this->sanitizeForExcel($this->resolveColumnValue($customer, $columnKey)),
            $this->selectedColumns
        );
    }

    public function columnFormats(): array
    {
        $formats = [];

        foreach ($this->selectedColumns as $index => $columnKey) {
            if (! empty($this->columnDefinitions[$columnKey]['is_text'])) {
                $columnLetter = Coordinate::stringFromColumnIndex($index + 1);
                $formats[$columnLetter] = NumberFormat::FORMAT_TEXT;
            }
        }

        return $formats;
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): array
    {
        $highestRow = $sheet->getHighestRow();
        $highestColumn = $sheet->getHighestColumn();

        $sheet->getStyle('A1:' . $highestColumn . '1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 11,
                'color' => ['rgb' => '0F172A'],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E8EEF9'],
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
                'bottom' => [
                    'borderStyle' => Border::BORDER_MEDIUM,
                    'color' => ['rgb' => '94A3B8'],
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(24);

        if ($highestRow >= 2) {
            $sheet->getStyle('A2:' . $highestColumn . $highestRow)->applyFromArray([
                'font' => [
                    'size' => 10,
                    'color' => ['rgb' => '1E293B'],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'E2E8F0'],
                    ],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_TOP,
                ],
            ]);

            $addressIndex = array_search('company_address', $this->selectedColumns, true);
            if ($addressIndex !== false) {
                $addressLetter = Coordinate::stringFromColumnIndex($addressIndex + 1);
                $sheet->getStyle($addressLetter . '2:' . $addressLetter . $highestRow)
                    ->getAlignment()
                    ->setWrapText(true);
            }
        }

        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $highestColumn = $sheet->getHighestColumn();

                $sheet->freezePane('A2');
                $sheet->setAutoFilter('A1:' . $highestColumn . '1');

                $addressIndex = array_search('company_address', $this->selectedColumns, true);
                if ($addressIndex !== false) {
                    $addressLetter = Coordinate::stringFromColumnIndex($addressIndex + 1);
                    $sheet->getColumnDimension($addressLetter)->setAutoSize(false);
                    $sheet->getColumnDimension($addressLetter)->setWidth(35);
                }
            },
        ];
    }

    protected function resolveColumnValue(Customer $customer, string $columnKey): mixed
    {
        $primaryContact = $customer->primaryContact;

        return match ($columnKey) {
            'customer_code' => $customer->customer_code,
            'name' => $customer->name,
            'email' => $customer->email,
            'industry' => $customer->industry?->name,
            'profile_grade' => $customer->profileGrade?->name,
            'website' => $customer->website,
            'registered_country' => $customer->country?->name,
            'emirate' => filled($customer->emirate)
                ? ($this->emirates[$customer->emirate] ?? ucfirst(str_replace('_', ' ', $customer->emirate)))
                : '',
            'google_map_link' => $customer->google_map_link,
            'company_address' => $customer->company_address,
            'sales_person_email' => $customer->salesPerson?->email,
            'login_enabled' => $customer->login_enabled ? 'Yes' : 'No',
            'username' => $customer->username,
            'primary_contact_name' => $primaryContact?->name,
            'primary_contact_email' => $primaryContact?->email,
            'primary_contact_designation' => $primaryContact?->designation,
            'primary_contact_landline' => $primaryContact?->landline,
            'primary_contact_mobile' => $primaryContact?->mobile,
            'primary_contact_whatsapp' => $primaryContact?->whatsapp,
            default => '',
        };
    }

    protected function sanitizeForExcel(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $stringValue = is_bool($value)
            ? ($value ? '1' : '0')
            : (is_scalar($value) ? (string) $value : '');

        if ($stringValue === '') {
            return '';
        }

        // Preserve international phone numbers (e.g. +971 50 123 4567) while neutralizing formula payloads.
        if (preg_match('/^\+[0-9][0-9\s().-]*$/', $stringValue) === 1) {
            return $stringValue;
        }

        if (preg_match('/^[=+\-@\t\r]/', ltrim($stringValue, ' ')) === 1) {
            return "'" . $stringValue;
        }

        return $stringValue;
    }
}
