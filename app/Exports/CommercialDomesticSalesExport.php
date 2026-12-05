<?php

namespace App\Exports;

use App\Http\Controllers\Reports\CommercialDomesticSalesController;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Commercial / Domestic sales report: the same rows and totals as the screen.
 */
class CommercialDomesticSalesExport implements FromArray, ShouldAutoSize, WithStyles
{
    private int $headingRow;

    /**
     * @param  Collection<int, object>  $rows
     * @param  array<string, float|int>  $totals
     */
    public function __construct(
        private Collection $rows,
        private array $totals,
        private string $group,
        private string $dateFrom,
        private string $dateTo,
    ) {}

    /**
     * @return array<int, array<int, mixed>>
     */
    public function array(): array
    {
        $out = [
            [config('app.name').' - Commercial / Domestic Sales'],
            ['Period: '.$this->dateFrom.' to '.$this->dateTo.' | By '.CommercialDomesticSalesController::GROUPS[$this->group]],
            [],
        ];
        $this->headingRow = count($out) + 1;

        $out[] = [CommercialDomesticSalesController::GROUPS[$this->group], 'Settlements', 'Sold', 'Commercial qty', 'Commercial value', 'Domestic qty', 'Domestic value', 'Domestic %', 'Domestic extra', 'Total value'];

        foreach ($this->rows as $row) {
            $out[] = [
                $this->label($row),
                (int) $row->settlements,
                $row->sold,
                $row->commercial_qty,
                round($row->commercial_value, 2),
                $row->domestic_qty,
                round($row->domestic_value, 2),
                round($row->domestic_share, 2),
                round($row->domestic_premium, 2),
                round($row->total_value, 2),
            ];
        }

        $t = $this->totals;
        $out[] = [
            'Total', (int) $t['settlements'], $t['sold'], $t['commercial_qty'], round($t['commercial_value'], 2),
            $t['domestic_qty'], round($t['domestic_value'], 2), round($t['domestic_share'], 2), round($t['domestic_premium'], 2), round($t['total_value'], 2),
        ];

        return $out;
    }

    private function label(object $row): string
    {
        return match ($this->group) {
            'day' => Carbon::parse($row->label)->format('d M Y'),
            'settlement' => $row->label.' ('.Carbon::parse($row->settlement_date)->format('d M Y').', '.($row->salesman ?? '—').')',
            default => (string) ($row->label ?? '—'),
        };
    }

    /**
     * @return array<int|string, mixed>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            $this->headingRow => ['font' => ['bold' => true], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E2E8F0']]],
            $sheet->getHighestRow() => ['font' => ['bold' => true]],
        ];
    }
}
