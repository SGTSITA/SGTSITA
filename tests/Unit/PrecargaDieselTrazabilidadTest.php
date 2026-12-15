<?php

namespace Tests\Unit;

use App\Models\Gasto;
use App\Services\BancosService;
use App\Services\GastosService;
use App\Services\OperadorGastosContabilidadService;
use App\Services\PlaneacionService;
use App\Services\ViajesCostosService;
use Tests\TestCase;

class PrecargaDieselTrazabilidadTest extends TestCase
{
    private function makePlaneacionService(): PlaneacionService
    {
        return new PlaneacionService(
            $this->createMock(BancosService::class),
            $this->createMock(GastosService::class),
            $this->createMock(OperadorGastosContabilidadService::class),
            $this->createMock(ViajesCostosService::class)
        );
    }

    public function test_detecta_precarga_heredada_contra_cotizacion_actual(): void
    {
        $gastoPropio = new Gasto(['origen_cotizacion_id' => null]);
        $gastoMismoOrigen = new Gasto(['origen_cotizacion_id' => 200]);
        $gastoHeredado = new Gasto(['origen_cotizacion_id' => 100]);

        $this->assertFalse($gastoPropio->esPrecargaHeredada(200));
        $this->assertFalse($gastoMismoOrigen->esPrecargaHeredada(200));
        $this->assertTrue($gastoHeredado->esPrecargaHeredada(200));
    }

    public function test_detecta_gasto_diesel_por_concepto_y_origen_legacy(): void
    {
        $service = $this->makePlaneacionService();

        $this->assertTrue($service->esGastoDiesel(new Gasto(['concepto' => 'GDI02 - Diésel'])));
        $this->assertTrue($service->esGastoDiesel(new Gasto(['concepto' => 'GDI02 - Diesel'])));
        $this->assertTrue($service->esGastoDiesel(new Gasto(['concepto' => 'Otro', 'origen_legacy' => 'asignacion_planeacionGDI02 - Diesel'])));
        $this->assertFalse($service->esGastoDiesel(new Gasto(['concepto' => 'GBV01 - Burrero Vacío'])));
    }

    public function test_resuelve_litros_de_precarga_desde_ultimo_snapshot_de_historial_multiviaje(): void
    {
        $service = $this->makePlaneacionService();

        $gasto = new Gasto([
            'concepto' => 'GDI02 - Diésel',
            'monto_total' => 22952.24,
            'origen_contenedor_num' => 'CSLU6157258',
            'historial_reasignaciones' => [
                [
                    'fecha' => '2026-12-05 10:00:00',
                    'contenedor' => 'CSLU6157258',
                    'accion' => 'deshecho_a_tanque',
                    'monto' => 22952.24,
                    'litros' => 850.5,
                    'evidencia' => ['comprobantes' => ['uploads/diesel/1/ticket1.jpg']],
                ],
                [
                    'fecha' => '2026-12-06 09:00:00',
                    'contenedor' => 'CAIU8972736',
                    'accion' => 'aplicado_a_viaje_edit',
                    'monto' => 22952.24,
                    'litros' => 850.5,
                ],
                [
                    'fecha' => '2026-12-06 14:00:00',
                    'contenedor' => 'CAIU8972736',
                    'accion' => 'deshecho_a_tanque',
                    'monto' => 22952.24,
                    'litros' => 850.5,
                    'evidencia' => null,
                ],
            ],
        ]);

        $this->assertSame(850.5, $service->resolverLitrosPrecarga($gasto));
    }

    public function test_desglose_diesel_no_muestra_extra_si_no_hay_precarga_heredada(): void
    {
        $service = $this->makePlaneacionService();
        $asignacion = new \App\Models\Asignaciones();
        $asignacion->id = 50;
        $cotizacion = new \App\Models\Cotizaciones();
        $cotizacion->id = 200;
        $cotizacion->litros_diesel = 120.90;

        $gastoPropio = new Gasto([
            'concepto' => 'GDI02 - Diésel',
            'monto_total' => 3252.18,
            'origen_cotizacion_id' => null,
        ]);

        $desglose = $service->obtenerDesgloseDieselViaje($asignacion, $cotizacion, 'CAIU8972736', collect([$gastoPropio]));

        $this->assertFalse($desglose['tiene_desglose']);
        $this->assertSame([], $desglose['items']);
        $this->assertSame(120.9, $desglose['total_litros']);
    }

    public function test_desglose_diesel_separa_litros_y_tickets_cuando_hay_precarga_heredada(): void
    {
        $service = $this->getMockBuilder(PlaneacionService::class)
            ->setConstructorArgs([
                $this->createMock(BancosService::class),
                $this->createMock(GastosService::class),
                $this->createMock(OperadorGastosContabilidadService::class),
                $this->createMock(ViajesCostosService::class),
            ])
            ->onlyMethods(['obtenerEvidenciaDieselAsignacion'])
            ->getMock();

        $service->method('obtenerEvidenciaDieselAsignacion')->willReturn([
            'comprobantes' => ['uploads/diesel/50/ticket_actual.jpg'],
        ]);

        $asignacion = new \App\Models\Asignaciones();
        $asignacion->id = 50;
        $cotizacion = new \App\Models\Cotizaciones();
        $cotizacion->id = 200;
        $cotizacion->litros_diesel = 971.40; // 120.90 propio + 850.50 precarga

        $gastoPropio = new Gasto([
            'concepto' => 'GDI02 - Diésel',
            'monto_total' => 3252.18,
            'origen_cotizacion_id' => null,
        ]);
        $gastoPropio->id = 10;

        $gastoPrecarga = new Gasto([
            'concepto' => 'GDI02 - Diésel',
            'monto_total' => 22952.24,
            'origen_cotizacion_id' => 100,
            'origen_contenedor_num' => 'CSLU6157258',
            'historial_reasignaciones' => [
                [
                    'contenedor' => 'CSLU6157258',
                    'accion' => 'deshecho_a_tanque',
                    'monto' => 22952.24,
                    'litros' => 850.50,
                    'evidencia' => ['comprobantes' => ['uploads/diesel/10/ticket_origen.jpg']],
                ],
            ],
        ]);
        $gastoPrecarga->id = 11;

        $desglose = $service->obtenerDesgloseDieselViaje($asignacion, $cotizacion, 'CAIU8972736', collect([$gastoPropio, $gastoPrecarga]));

        $this->assertTrue($desglose['tiene_desglose']);
        $this->assertSame(971.4, $desglose['total_litros']);
        $this->assertCount(2, $desglose['items']);
        $this->assertSame('CAIU8972736', $desglose['items'][0]['contenedor']);
        $this->assertSame(120.9, $desglose['items'][0]['litros']);
        $this->assertSame(['uploads/diesel/50/ticket_actual.jpg'], $desglose['items'][0]['comprobantes']);
        $this->assertSame('CSLU6157258', $desglose['items'][1]['contenedor']);
        $this->assertSame(850.5, $desglose['items'][1]['litros']);
        $this->assertSame(['uploads/diesel/10/ticket_origen.jpg'], $desglose['items'][1]['comprobantes']);
    }
}
