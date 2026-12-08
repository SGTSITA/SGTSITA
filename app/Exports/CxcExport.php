<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class CxcExport implements WithMultipleSheets
{
    use Exportable;

    public $vCotizaciones;
    public $vFechaCarbon;
    public $vBancosOficiales;
    public $vBancosNoOficiales;
    public $vCotizacion;
    public $vUser;
    public $vSepararUnidades;

    public function __construct($cotizaciones, $fechaCarbon, $bancosOficiales, $bancosNoOficiales, $cotizacion, $user, $separarUnidades = false)
    {
        $this->vCotizaciones = collect($cotizaciones);
        $this->vFechaCarbon = $fechaCarbon;
        $this->vBancosOficiales = $bancosOficiales;
        $this->vBancosNoOficiales = $bancosNoOficiales;
        $this->vCotizacion = $cotizacion;
        $this->vUser = $user;
        $this->vSepararUnidades = (bool) $separarUnidades;
    }

    public function sheets(): array
    {
        $gruposEstadoCuenta = $this->vCotizaciones->groupBy(function ($cot) {
            $numero = trim((string) (optional($cot->estadoCuenta)->numero ?? ''));
            return $numero !== '' ? $numero : 'SIN-ESTADO';
        });

        if ($gruposEstadoCuenta->isEmpty()) {
            return [
                new CxcSheetExport(
                    collect(),
                    $this->vFechaCarbon,
                    $this->vBancosOficiales,
                    $this->vBancosNoOficiales,
                    $this->vCotizacion,
                    $this->vUser,
                    $this->vSepararUnidades,
                    'CXC'
                ),
            ];
        }

        $sheets = [];
        $usedTitles = [];

        foreach ($gruposEstadoCuenta as $numeroEstadoCuenta => $itemsEstadoCuenta) {
            $sheetTitle = $this->sanitizarTituloHoja((string) $numeroEstadoCuenta, $usedTitles);
            $usedTitles[] = $sheetTitle;

            $sheets[] = new CxcSheetExport(
                $itemsEstadoCuenta->values(),
                $this->vFechaCarbon,
                $this->vBancosOficiales,
                $this->vBancosNoOficiales,
                $itemsEstadoCuenta->first(),
                $this->vUser,
                $this->vSepararUnidades,
                $sheetTitle
            );
        }

        return $sheets;
    }

    private function sanitizarTituloHoja(string $titulo, array $usados): string
    {
        $limpio = preg_replace('/[\[\]\:\*\?\/\\\\]/', '-', trim($titulo));
        $limpio = trim((string) $limpio);
        if ($limpio === '') {
            $limpio = 'SIN-ESTADO';
        }
        $base = mb_substr($limpio, 0, 31);
        $candidato = $base;
        $contador = 2;

        while (in_array($candidato, $usados, true)) {
            $sufijo = '-' . $contador;
            $candidato = mb_substr($base, 0, 31 - strlen($sufijo)) . $sufijo;
            $contador++;
        }

        return $candidato;
    }
}
