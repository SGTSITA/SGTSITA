<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ControlDineroViajeExport implements FromView, ShouldAutoSize, WithStyles
{
    public function __construct(protected array $data, protected string $empresaNombre = '')
    {
    }

    public function view(): View
    {
        return view('gastos.exports.control_dinero_viaje_excel', [
            'filas' => $this->data['filas'] ?? [],
            'resumen' => $this->data['resumen'] ?? [],
            'from' => $this->data['from'] ?? '',
            'to' => $this->data['to'] ?? '',
            'empresaNombre' => $this->empresaNombre,
        ]);
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 13]],
            4 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1B365D'],
                ],
            ],
        ];
    }
}
