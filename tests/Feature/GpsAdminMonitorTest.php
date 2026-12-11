<?php

namespace Tests\Feature;

use App\Models\GpsCompany;
use App\Models\GpsCompanyProveedor;
use App\Models\User;
use App\Services\GpsAdminService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GpsAdminMonitorTest extends TestCase
{
    public function test_non_admin_user_receives_403_on_gps_admin_endpoints(): void
    {
        $nonAdmin = User::where(function ($q) {
            $q->where('es_admin', '!=', 1)->orWhereNull('es_admin');
        })->first();

        $this->assertNotNull($nonAdmin);

        $this->actingAs($nonAdmin)->get('/admin/gps-monitor')->assertStatus(403);
        $this->actingAs($nonAdmin)->getJson('/admin/gps-monitor/data')->assertStatus(403);
        $this->actingAs($nonAdmin)->getJson('/admin/gps-monitor/logs')->assertStatus(403);
        $this->actingAs($nonAdmin)->postJson('/admin/gps-monitor/limpiar-cooldown')->assertStatus(403);
        $this->actingAs($nonAdmin)->postJson('/admin/gps-monitor/probar-conexion', [
            'origen' => 'global',
            'id'     => 1,
        ])->assertStatus(403);
    }

    public function test_admin_can_access_monitor_data_logs_and_clear_cooldown(): void
    {
        $admin = User::where('es_admin', 1)->first();
        $this->assertNotNull($admin);

        $this->actingAs($admin)->get('/admin/gps-monitor')->assertStatus(200);

        $dataResp = $this->actingAs($admin)->getJson('/admin/gps-monitor/data');
        $dataResp->assertStatus(200)->assertJsonStructure([
            'kpis' => [
                'total_globales',
                'globales_con_token',
                'total_equipos',
                'equipos_con_token',
                'global_auth_cooldown',
                'global_auth_hits_minuto',
                'global_auth_limite',
            ],
            'globales',
            'equipos',
        ]);

        // Verificar que ninguna fila expone appkey ni password
        $rawBody = $dataResp->getContent();
        $this->assertStringNotContainsString('"appkey"', $rawBody);
        $this->assertStringNotContainsString('"password"', $rawBody);

        // Probar visor de logs
        $logsResp = $this->actingAs($admin)->getJson('/admin/gps-monitor/logs?limite=20');
        $logsResp->assertStatus(200)->assertJsonStructure(['archivo', 'tamano_mb', 'lineas']);

        // Probar limpieza de cooldown
        Cache::put('gps:globalgps:auth_cooldown', true, now()->addMinutes(5));
        $this->actingAs($admin)->postJson('/admin/gps-monitor/limpiar-cooldown')
            ->assertStatus(200)
            ->assertJson(['success' => true]);
        $this->assertFalse(Cache::has('gps:globalgps:auth_cooldown'));
    }

    public function test_secret_sanitization_masks_sensitive_keys_in_payload_and_logs(): void
    {
        $service = app(GpsAdminService::class);

        $sanitized = $service->sanitizarPayload([
            'account'     => 'FHAZAK',
            'appkey'      => 'secret-key-123',
            'password'    => 'my-pass',
            'nested'      => ['SessionId' => 'sess-abc', 'lat' => 19.4],
        ]);

        $this->assertSame('FHAZAK', $sanitized['account']);
        $this->assertSame('***OCULTO***', $sanitized['appkey']);
        $this->assertSame('***OCULTO***', $sanitized['password']);
        $this->assertSame('***OCULTO***', $sanitized['nested']['SessionId']);
        $this->assertSame(19.4, $sanitized['nested']['lat']);

        $logLine = '[2026-12-11 11:54:02] local.INFO: RASTREO {"account":"FHAZAK","appkey":"17huazhzqr02w8ehiwmrsqpbtdtwao50"}';
        $cleanLog = $service->sanitizarLineaLog($logLine);
        $this->assertStringNotContainsString('17huazhzqr02w8ehiwmrsqpbtdtwao50', $cleanLog);
        $this->assertStringContainsString('"appkey":"***OCULTO***"', $cleanLog);
    }

    public function test_admin_can_run_live_connection_test_with_mocked_provider(): void
    {
        $admin = User::where('es_admin', 1)->first();
        $globalCompany = GpsCompany::where('identifier', GpsCompany::IDENTIFIER_GLOBAL)->first();
        $configGlobal = $globalCompany
            ? GpsCompanyProveedor::where('id_gps_company', $globalCompany->id)->first()
            : null;

        if (!$admin || !$configGlobal) {
            $this->markTestSkipped('Sin configuración global de GlobalGPS en BD local.');
        }

        Http::fake([
            'https://open.iopgps.com/api/auth*' => Http::response([
                'code'        => 0,
                'accessToken' => 'fake-token-1234567890',
            ], 200),
        ]);

        $resp = $this->actingAs($admin)->postJson('/admin/gps-monitor/probar-conexion', [
            'origen'         => 'global',
            'id'             => $configGlobal->id,
            'forzar_refresh' => false,
        ]);

        $resp->assertStatus(200)->assertJsonStructure([
            'success',
            'origen',
            'gps_nombre',
            'tiempo_ms',
            'http_status',
            'message',
            'payload',
        ]);
    }
}
