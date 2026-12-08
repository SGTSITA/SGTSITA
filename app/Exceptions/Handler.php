<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (Throwable $e, $request) {
            $es403 = $e instanceof AuthorizationException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403);

            if (!$es403) {
                return null;
            }

            try {
                $user = $request->user() ?? Auth::user();
                $context = [
                    'user_id'    => $user?->id,
                    'email'      => $user?->email,
                    'id_cliente' => $user?->id_cliente,
                    'id_empresa' => $user?->id_empresa,
                    'ip'         => $request->ip(),
                    'method'     => $request->method(),
                    'url'        => $request->fullUrl(),
                    'mensaje'    => $e->getMessage(),
                    'user_agent' => $request->userAgent(),
                ];

                Log::warning('[SECURITY][403] Acceso denegado', $context);

                $actorKey = 'security_403_count:' . ($user?->id ?? $request->ip());
                $intentos = (int) Cache::get($actorKey, 0) + 1;
                Cache::put($actorKey, $intentos, now()->addMinutes(10));

                if ($intentos >= 5) {
                    Log::alert('[SECURITY][ANOMALIA] Multiples intentos 403 en 10 min (posible escaneo o IDOR)', array_merge($context, [
                        'intentos_10min' => $intentos,
                    ]));
                }
            } catch (Throwable $logError) {
                // Nunca interrumpir la respuesta 403 por un error de log o cache
            }

            return null;
        });

        $this->renderable(function (TokenMismatchException $e, $request) {
        $sistemaActual = session('sistema_actual');

        Auth::logout();

        $request->session()->forget([
            'sistema_actual',
            'last_user_activity_at',
        ]);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $redirect = $sistemaActual === 'scb'
            ? route('scb.login')
            : url('login');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => false,
                'message' => 'Tu sesión expiró. Inicia sesión nuevamente.',
                'redirect' => $redirect,
            ], 419);
        }

        return redirect($redirect)
            ->withErrors([
                'email' => 'Tu sesión expiró. Inicia sesión nuevamente.',
            ]);
    });
    }
}
