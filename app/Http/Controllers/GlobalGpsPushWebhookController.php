<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessGlobalGpsPushJob;
use App\Services\GlobalGpsPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalGpsPushWebhookController extends Controller
{
    public function __construct(
        private readonly GlobalGpsPushService $pushService
    ) {
    }

    /**
     * Endpoint receptor oficial HTTP Push v1.1 (Global Móvil / IOPGPS).
     * Debe responder siempre HTTP 200 con {"code":0,"message":"success"} en < 3 segundos.
     */
    public function recibir(Request $request): JsonResponse
    {
        $validacion = $this->pushService->validarAccesoWebhook($request);
        if (!$validacion['ok']) {
            return response()->json([
                'code'    => $validacion['status'],
                'message' => $validacion['message'],
            ], $validacion['status']);
        }

        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return response()->json([
                'code'    => 0,
                'message' => 'success',
            ], 200);
        }

        // Normalizar por si algún envío trae un objeto individual en vez de array
        $records = array_is_list($payload) ? $payload : [$payload];
        $dataType = strtolower(trim((string) ($request->header('dataType') ?? '')));
        $sourceIp = (string) $request->ip();

        if (config('queue.default', 'sync') !== 'sync') {
            ProcessGlobalGpsPushJob::dispatch($dataType, $records, $sourceIp);
        } else {
            $this->pushService->procesarLotePush($dataType, $records, $sourceIp);
        }

        return response()->json([
            'code'    => 0,
            'message' => 'success',
        ], 200);
    }
}
