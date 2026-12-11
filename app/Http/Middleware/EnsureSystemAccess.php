<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureSystemAccess
{
    public function handle(Request $request, Closure $next)
    {
        /*
         * Modo compatible:
         * Si no hay usuario logueado, no tocamos nada.
         * Así no rompemos rutas públicas que ya existen.
         */
        if (!$request->user()) {
            return $next($request);
        }

        /*
         * SCB tiene su propio acceso.
         */
        if ($this->esRutaScb($request)) {
            return $next($request);
        }

        /*
         * Rutas públicas o compartidas que no deben exigir SGT-Acceso.
         */
        if ($this->esRutaPublica($request)) {
            return $next($request);
        }

        /*
         * Todo lo demás lo tratamos como SGT.
         */
        if ($request->user()->can('SGT-Acceso')) {
            /*
             * Frontera de seguridad para usuarios externos de cliente (MEC):
             * Un usuario con id_cliente > 0 (y no admin) únicamente puede acceder
             * a sus módulos MEC/externos y endpoints compartidos permitidos.
             */
            if ((int) $request->user()->id_cliente > 0 && (int) $request->user()->es_admin !== 1) {
                if (!$this->esRutaPermitidaClienteExterno($request)) {
                    abort(403, 'No autorizado para acceder a módulos internos del sistema.');
                }
            }

            return $next($request);
        }

        /*
         * Si el usuario solo tiene acceso a SCB, lo regresamos a SCB.
         */
        if ($request->user()->can('SCB-Acceso')) {
            if ($request->expectsJson() || !$request->isMethod('GET')) {
                abort(403, 'Tu usuario no tiene acceso al sistema SGT.');
            }

            return redirect()
                ->route('scb.dashboard')
                ->with('error', 'Tu usuario no tiene acceso al sistema SGT.');
        }

        abort(403, 'Tu usuario no tiene acceso a este sistema.');
    }

    private function esRutaScb(Request $request): bool
    {
        return $request->is('scb') ||
            $request->is('scb/*') ||
            $request->routeIs('scb.*');
    }

    private function esRutaPublica(Request $request): bool
    {
        /*
         * Nombres de rutas públicas o de auth.
         */
        if ($request->routeIs([
            'login',
            'login.custom',
            'logout',
            'signout',
            'aviso-privacidad',
        ])) {
            return true;
        }

        /*
         * Paths públicos.
         * Ajusta esta lista si tienes más rutas públicas reales.
         */
        return $request->is(
            '/',
            'login',
            'custom-login',
            'logout',
            'signout',
            'aviso-privacidad',

            /*
             * Rutas externas / compartidas que parecen públicas en tu web.php.
             */
            'coordenadas/questions/*',
            'coordenadas/edit/*',
            'coordenadas/guardarresp',
            'coordenadas/compartir/save',
            'coordenadas/mapa_rastreo',
            'coordenadas/mapa_rastreo_varios',
            'coordenadas/conboys/encontrar',
            'coordenadas/conboys/getconvoy/*',
            'coordenadas/conboys/agregar',
            'externos/*'
        );
    }

    private function esRutaPermitidaClienteExterno(Request $request): bool
    {
        if ($request->routeIs([
            'dashboard',
            'logout',
            'signout',
            'session.keepalive',
            'configmec',
            'configmec.update',
            'contactos.*',
            'notificaciones.*',
            'planeacion.info',
            'store.cotizaciones',
            'update.single',
            'store.cotizacioneslocal',
            'update.singlelocal',
            'update.cotizaciones',
            'viajes.*',
            'mis.*',
            'documents.*',
            'lista.patiolocal',
            'maniobras.*',
            'local.*',
            'cfdi.*',
            'subcliente.*',
            'client.subcliente.list',
            'upadate.subcliente',
            'ver.extcoordenadamapa',
            'seach.extcoordenadas',
            'extcompartircoor',
            'extsearchDoctos',
            'exrastrearContenedor',
            'exindex.conboys',
            'exfind-convoy',
            'extHistorialUbicaciones',
            'ext_index_documentos.reporteria',
            'ext_advance_documentos.buscador',
            'ext_export_documentos.export',
            'externos.*',
        ])) {
            return true;
        }

        return $request->is(
            'dashboard',
            'logout',
            'signout',
            'session/keep-alive',
            'gps',
            'mec/*',
            'viajes/*',
            'contenedores/*',
            'clientes/*',
            'subclientes/*',
            'coordenadas/*',
            'api/coordenadas/*',
            'cotizacion/*/acceso',
            'cotizacion/*/acceso/revocar',
            'documentos_ext/*',
            'externos/*',
            'sendfiles',
            'configmec',
            'configmec/*',
            'contactos',
            'contactos/*',
            'notificaciones',
            'notificaciones/*',
            'planeaciones/monitor/board/info-viaje',
            'cotizaciones/full',
            'cotizaciones/transformar/full',
            'cotizaciones/transformar/cancelar-full',
            'cotizaciones/transformar/foraneo',
            'cotizaciones/transformar/revertirforaneo',
            'cotizaciones/store',
            'cotizaciones/store-local',
            'cotizaciones/single-update/*',
            'cotizaciones/single-update-local/*',
            'cotizaciones/update/*'
        );
    }
}
