@extends('layouts.app')

@section('template_title', 'Administrar GPS')

@section('content')
    <style>
        .gps-log-console {
            background: #111827;
            color: #e5e7eb;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.78rem;
            line-height: 1.45;
            max-height: 500px;
            overflow-y: auto;
            border-radius: 0.5rem;
            padding: 1rem;
        }
        .gps-log-line {
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
            padding: 4px 0;
            word-break: break-word;
            white-space: pre-wrap;
        }
        .gps-log-ERROR { color: #fca5a5; }
        .gps-log-WARNING { color: #fcd34d; }
        .gps-log-INFO { color: #93c5fd; }
        .gps-json-box {
            background: #0f172a;
            color: #a7f3d0;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.8rem;
            max-height: 360px;
            overflow: auto;
            border-radius: 0.5rem;
            padding: 0.85rem;
            margin-bottom: 0;
        }
        .gps-table td, .gps-table th {
            vertical-align: middle;
            font-size: 0.82rem;
        }
    </style>

    <div class="container-fluid py-3">
        {{-- Encabezado --}}
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h4 class="mb-0 fw-bold">
                    <i class="fa fa-satellite-dish text-primary me-2"></i>Administrar y Diagnosticar GPS
                </h4>
                <small class="text-muted">
                    Monitoreo centralizado de cuentas globales (/gps/setup), equipos personalizados (/equipos-gps/index), pruebas en tiempo real y logs GPS.
                </small>
            </div>
            <div class="d-flex gap-2">
                <button type="button" id="btnExportarTabActivo" class="btn btn-sm btn-success mb-0"
                    title="Exporta los datos visibles de la pestaña activa">
                    <i class="fa fa-download me-1"></i> Exportar
                </button>
                <button type="button" id="btnRefrescarTodo" class="btn btn-sm btn-primary mb-0">
                    <i class="fa fa-sync-alt me-1"></i> Actualizar
                </button>
            </div>
        </div>

        {{-- KPIs superiores --}}
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body py-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-xs text-uppercase text-muted fw-bold mb-1">Cuentas Globales (/gps/setup)</p>
                                <h4 class="mb-0 fw-bold" id="kpiTotalGlobales">—</h4>
                                <small class="text-success" id="kpiGlobalesToken">Con token activo: —</small>
                            </div>
                            <div class="icon icon-shape bg-gradient-primary shadow text-center border-radius-md">
                                <i class="fa fa-building text-lg opacity-10"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body py-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <p class="text-xs text-uppercase text-muted fw-bold mb-1">Equipos Personalizados</p>
                                <h4 class="mb-0 fw-bold" id="kpiTotalEquipos">—</h4>
                                <small class="text-info" id="kpiEquiposToken">Con token activo: —</small>
                            </div>
                            <div class="icon icon-shape bg-gradient-info shadow text-center border-radius-md">
                                <i class="fa fa-truck text-lg opacity-10"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body py-3">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div>
                                <p class="text-xs text-uppercase text-muted fw-bold mb-1">Rate-Limit Global GPS (IP)</p>
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <span id="kpiGlobalCooldownBadge" class="badge bg-secondary">Cargando...</span>
                                    <small class="text-muted fw-semibold" id="kpiGlobalHits">Auth último min: — / 2</small>
                                </div>
                                <button type="button" id="btnLimpiarCooldown" class="btn btn-xs btn-outline-warning mb-0 mt-1">
                                    <i class="fa fa-eraser me-1"></i> Limpiar cooldown
                                </button>
                            </div>
                            <div class="icon icon-shape bg-gradient-warning shadow text-center border-radius-md">
                                <i class="fa fa-shield-alt text-lg opacity-10"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tarjeta principal con filtros y pestañas --}}
        <div class="card shadow-sm">
            <div class="card-header pb-2">
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label for="filtroGpsCompany" class="form-label text-xs fw-bold mb-1">Compañía GPS</label>
                        <select id="filtroGpsCompany" class="form-select form-select-sm">
                            <option value="">Todas las compañías GPS</option>
                            @foreach ($companias as $c)
                                <option value="{{ $c['id'] }}" data-identifier="{{ $c['identifier'] }}">
                                    {{ $c['nombre'] }}{{ !$c['activo'] ? ' (Inactiva)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="filtroEstado" class="form-label text-xs fw-bold mb-1">Estado</label>
                        <select id="filtroEstado" class="form-select form-select-sm">
                            <option value="">Todos</option>
                            <option value="activo">Activo en BD</option>
                            <option value="inactivo">Inactivo en BD</option>
                            <option value="con_token">Con token vigente en caché</option>
                            <option value="sin_token">Sin token en caché</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="filtroBusqueda" class="form-label text-xs fw-bold mb-1">Buscar</label>
                        <input type="text" id="filtroBusqueda" class="form-control form-control-sm"
                            placeholder="Proveedor, usuario, empresa, equipo, placas, IMEI, AppID...">
                    </div>
                    <div class="col-md-2 d-grid">
                        <button type="button" id="btnAplicarFiltros" class="btn btn-sm btn-dark mb-0">
                            <i class="fa fa-filter me-1"></i> Filtrar
                        </button>
                    </div>
                </div>

                {{-- Pestañas --}}
                <ul class="nav nav-tabs mt-3" id="gpsMonitorTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active fw-semibold" id="tab-globales-btn" data-bs-toggle="tab"
                            data-bs-target="#tab-globales" type="button" role="tab">
                            <i class="fa fa-building me-1"></i> Cuentas Globales
                            <span class="badge bg-primary ms-1" id="badgeCountGlobales">0</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="tab-equipos-btn" data-bs-toggle="tab"
                            data-bs-target="#tab-equipos" type="button" role="tab">
                            <i class="fa fa-truck me-1"></i> Equipos Personalizados
                            <span class="badge bg-info ms-1" id="badgeCountEquipos">0</span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="tab-logs-btn" data-bs-toggle="tab"
                            data-bs-target="#tab-logs" type="button" role="tab">
                            <i class="fa fa-terminal me-1"></i> Logs GPS en Vivo
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link fw-semibold" id="tab-push-btn" data-bs-toggle="tab"
                            data-bs-target="#tab-push" type="button" role="tab">
                            <i class="fa fa-bolt me-1"></i> HTTP Push (Global Móvil)
                            <span class="badge bg-secondary ms-1" id="badgePushEstado">—</span>
                        </button>
                    </li>
                </ul>
            </div>

            <div class="card-body pt-3">
                <div class="tab-content" id="gpsMonitorTabContent">
                    {{-- TAB 1: Cuentas Globales --}}
                    <div class="tab-pane fade show active" id="tab-globales" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover table-sm align-items-center gps-table mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Compañía GPS</th>
                                        <th>Proveedor</th>
                                        <th>Empresa</th>
                                        <th>Usuarios ligados</th>
                                        <th>Cuenta / AppID</th>
                                        <th>Estado BD</th>
                                        <th>Caché Token</th>
                                        <th>Actualizado</th>
                                        <th class="text-end">Acción</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyGlobales">
                                    <tr>
                                        <td colspan="9" class="text-center py-4 text-muted">Cargando cuentas globales...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- TAB 2: Equipos Personalizados --}}
                    <div class="tab-pane fade" id="tab-equipos" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-hover table-sm align-items-center gps-table mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Compañía GPS</th>
                                        <th>Equipo</th>
                                        <th>Placas</th>
                                        <th>IMEI</th>
                                        <th>Usuario</th>
                                        <th>Cuenta / AppID</th>
                                        <th>Caché Token</th>
                                        <th>Actualizado</th>
                                        <th class="text-end">Acción</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyEquipos">
                                    <tr>
                                        <td colspan="9" class="text-center py-4 text-muted">Cargando equipos personalizados...</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- TAB 3: Visor de Logs GPS --}}
                    <div class="tab-pane fade" id="tab-logs" role="tabpanel">
                        <div class="row g-2 align-items-end mb-3">
                            <div class="col-md-3">
                                <label class="form-label text-xs fw-bold mb-1">Proveedor en Log</label>
                                <select id="logFiltroProveedor" class="form-select form-select-sm">
                                    <option value="">Todos los proveedores GPS</option>
                                    <option value="global_gps">Global GPS (IOPGPS)</option>
                                    <option value="telcel_gps">Telcel GPS (3dtracking)</option>
                                    <option value="wialon_gps">Wialon</option>
                                    <option value="skyangel_gps">SkyAngel</option>
                                    <option value="jimi_gps">Jimi / TrackSolid</option>
                                    <option value="beyond_gps">Beyond</option>
                                    <option value="sis_naanix">SIS / Naanix</option>
                                    <option value="lego_gps">Lego GPS</option>
                                    <option value="tracker_mx">GPS Tracker MX</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label text-xs fw-bold mb-1">Nivel</label>
                                <select id="logFiltroNivel" class="form-select form-select-sm">
                                    <option value="ALL">Todos</option>
                                    <option value="ERROR">Solo ERROR</option>
                                    <option value="WARNING">Solo WARNING</option>
                                    <option value="INFO">Solo INFO</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label text-xs fw-bold mb-1">Máx. líneas</label>
                                <select id="logFiltroLimite" class="form-select form-select-sm">
                                    <option value="50">50</option>
                                    <option value="150" selected>150</option>
                                    <option value="300">300</option>
                                    <option value="500">500</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label text-xs fw-bold mb-1">Buscar texto / IMEI / AppID</label>
                                <input type="text" id="logFiltroTexto" class="form-control form-control-sm"
                                    placeholder="Ej: 865190, FHAZAK, AUTH ERROR...">
                            </div>
                            <div class="col-md-2 d-grid">
                                <button type="button" id="btnCargarLogs" class="btn btn-sm btn-primary mb-0">
                                    <i class="fa fa-search me-1"></i> Consultar Logs
                                </button>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <small class="text-muted" id="logArchivoInfo">Archivo: —</small>
                            <small class="text-muted">Los secretos (appkey, password, tokens) se enmascaran automáticamente.</small>
                        </div>

                        <div class="gps-log-console" id="gpsLogConsole">
                            <div class="text-muted">Presiona "Consultar Logs" o selecciona esta pestaña para cargar las últimas líneas GPS.</div>
                        </div>
                    </div>

                    {{-- TAB 4: Configuración y Diagnóstico HTTP Push v1.1 (Global Móvil) --}}
                    <div class="tab-pane fade" id="tab-push" role="tabpanel">
                        {{-- KPIs Push --}}
                        <div class="row g-2 mb-3">
                            <div class="col-md-3">
                                <div class="border rounded p-2 h-100 bg-light">
                                    <div class="text-xs text-muted fw-bold text-uppercase">Estado Receptor Push</div>
                                    <div class="mt-1">
                                        <span id="pushKpiEstadoBadge" class="badge bg-secondary">Cargando...</span>
                                    </div>
                                    <small class="text-muted d-block mt-1" id="pushKpiUltimoPaquete">Último paquete: —</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="border rounded p-2 h-100 bg-light">
                                    <div class="text-xs text-muted fw-bold text-uppercase">IMEIs Reportando</div>
                                    <h5 class="mb-0 fw-bold mt-1" id="pushKpiImeis">0</h5>
                                    <small class="text-success" id="pushKpiImeisFrescos">Frescos (en TTL): 0</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="border rounded p-2 h-100 bg-light">
                                    <div class="text-xs text-muted fw-bold text-uppercase">Paquetes Recibidos (24h)</div>
                                    <h5 class="mb-0 fw-bold mt-1" id="pushKpiGps24h">0 GPS</h5>
                                    <small class="text-info" id="pushKpiHb24h">Heartbeat: 0</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="border rounded p-2 h-100 bg-light">
                                    <div class="text-xs text-muted fw-bold text-uppercase">Alarmas / Rechazos (24h)</div>
                                    <h5 class="mb-0 fw-bold mt-1">
                                        <span id="pushKpiAlarmas24h" class="text-warning">0</span> /
                                        <span id="pushKpiRechazos24h" class="text-danger">0</span>
                                    </h5>
                                    <small class="text-muted" id="pushKpiQueueDriver">Cola: sync</small>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            {{-- Panel de Configuración Push --}}
                            <div class="col-lg-7">
                                <div class="card border shadow-none h-100">
                                    <div class="card-header py-2 d-flex justify-content-between align-items-center bg-light">
                                        <span class="fw-bold text-sm">
                                            <i class="fa fa-sliders-h me-1 text-primary"></i>Configuración HTTP Push v1.1
                                        </span>
                                        <button type="button" id="btnCopiarFichaPush" class="btn btn-xs btn-outline-dark mb-0">
                                            <i class="fa fa-clipboard-list me-1"></i> Copiar datos para Global Móvil
                                        </button>
                                    </div>
                                    <div class="card-body py-3">
                                        <div class="mb-2">
                                            <label class="form-label text-xs fw-bold mb-1">Endpoint URL (POST — entregar a Global Móvil)</label>
                                            <div class="input-group input-group-sm">
                                                <input type="text" id="pushWebhookUrl" class="form-control font-monospace" readonly value="{{ url('/api/webhooks/global-gps/push') }}">
                                                <button type="button" id="btnCopiarPushUrl" class="btn btn-outline-secondary mb-0">
                                                    <i class="fa fa-copy"></i> Copiar
                                                </button>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label text-xs fw-bold mb-1">
                                                Token Permanente (<span id="pushTokenOrigenLabel" class="text-muted">sin configurar</span>)
                                            </label>
                                            <div class="input-group input-group-sm">
                                                <input type="text" id="pushTokenDisplay" class="form-control font-monospace" readonly placeholder="Sin token configurado — presiona Generar Token">
                                                <button type="button" id="btnRevelarPushToken" class="btn btn-outline-secondary mb-0" title="Ver u ocultar token">
                                                    <i class="fa fa-eye"></i>
                                                </button>
                                                <button type="button" id="btnCopiarPushToken" class="btn btn-outline-primary mb-0" title="Copiar token">
                                                    <i class="fa fa-copy"></i>
                                                </button>
                                                <button type="button" id="btnRotarPushToken" class="btn btn-warning mb-0" title="Generar nuevo token permanente">
                                                    <i class="fa fa-key me-1"></i> Generar / Rotar
                                                </button>
                                            </div>
                                            <small class="text-muted text-xs">Se almacena cifrado en BD con <code>Crypt::encryptString</code>. Si rotas el token, compártelo al equipo técnico de Global Móvil.</small>
                                        </div>

                                        <div class="row g-2 mb-2">
                                            <div class="col-md-4">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="pushEnabled">
                                                    <label class="form-check-label text-xs fw-bold" for="pushEnabled">Activar Push-First</label>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="pushFallbackRest" checked>
                                                    <label class="form-check-label text-xs fw-bold" for="pushFallbackRest">Fallback a REST</label>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" id="pushEnforceIp">
                                                    <label class="form-check-label text-xs fw-bold" for="pushEnforceIp">IP Whitelist estricta</label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="row g-2 mb-2">
                                            <div class="col-md-4">
                                                <label for="pushHeaderName" class="form-label text-xs fw-bold mb-1">Header Auth</label>
                                                <input type="text" id="pushHeaderName" class="form-control form-control-sm" value="accessToken">
                                            </div>
                                            <div class="col-md-4">
                                                <label for="pushFreshnessTtl" class="form-label text-xs fw-bold mb-1">TTL Frescura (min)</label>
                                                <input type="number" id="pushFreshnessTtl" class="form-control form-control-sm" min="1" max="1440" value="15">
                                            </div>
                                            <div class="col-md-4">
                                                <label for="pushRetentionDays" class="form-label text-xs fw-bold mb-1">Retención Eventos (días)</label>
                                                <input type="number" id="pushRetentionDays" class="form-control form-control-sm" min="1" max="90" value="15">
                                            </div>
                                        </div>

                                        <div class="row g-2 mb-3">
                                            <div class="col-md-7">
                                                <label for="pushAllowedIps" class="form-label text-xs fw-bold mb-1">IPs Permitidas (separadas por coma)</label>
                                                <input type="text" id="pushAllowedIps" class="form-control form-control-sm font-monospace" value="163.53.170.38, 119.13.102.160">
                                                <small class="text-muted text-xs">Oficiales v1.1: Test <code>163.53.170.38</code> · Prod <code>119.13.102.160</code></small>
                                            </div>
                                            <div class="col-md-5">
                                                <label class="form-label text-xs fw-bold mb-1 d-block">Tipos de Datos Aceptados</label>
                                                <div class="d-flex gap-3 mt-1">
                                                    <div class="form-check">
                                                        <input class="form-check-input push-dtype-chk" type="checkbox" value="gps" id="pushTypeGps" checked>
                                                        <label class="form-check-label text-xs" for="pushTypeGps">gps</label>
                                                    </div>
                                                    <div class="form-check">
                                                        <input class="form-check-input push-dtype-chk" type="checkbox" value="heartbeat" id="pushTypeHb" checked>
                                                        <label class="form-check-label text-xs" for="pushTypeHb">heartbeat</label>
                                                    </div>
                                                    <div class="form-check">
                                                        <input class="form-check-input push-dtype-chk" type="checkbox" value="alarm" id="pushTypeAlarm" checked>
                                                        <label class="form-check-label text-xs" for="pushTypeAlarm">alarm</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="d-flex justify-content-end">
                                            <button type="button" id="btnGuardarPushConfig" class="btn btn-sm btn-primary mb-0">
                                                <i class="fa fa-save me-1"></i> Guardar Configuración Push
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Simulador y Diagnóstico Técnico --}}
                            <div class="col-lg-5">
                                <div class="card border shadow-none h-100">
                                    <div class="card-header py-2 bg-light">
                                        <span class="fw-bold text-sm">
                                            <i class="fa fa-vial me-1 text-info"></i>Simulador / Prueba Técnica Push v1.1
                                        </span>
                                    </div>
                                    <div class="card-body py-3">
                                        <p class="text-xs text-muted mb-2">
                                            Ejecuta un paquete sintético con formato oficial v1.1 para verificar parseo, deduplicación, latencia y guardado en BD antes de activar producción.
                                        </p>
                                        <div class="row g-2 mb-2">
                                            <div class="col-5">
                                                <label for="simPushDataType" class="form-label text-xs fw-bold mb-1">dataType</label>
                                                <select id="simPushDataType" class="form-select form-select-sm">
                                                    <option value="gps">gps (Posición)</option>
                                                    <option value="heartbeat">heartbeat (Latido)</option>
                                                    <option value="alarm">alarm (Alarma)</option>
                                                </select>
                                            </div>
                                            <div class="col-7">
                                                <label for="simPushImei" class="form-label text-xs fw-bold mb-1">IMEI (15 dígitos)</label>
                                                <input type="text" id="simPushImei" class="form-control form-control-sm font-monospace" value="865190071378924">
                                            </div>
                                        </div>
                                        <div class="row g-2 mb-2 d-none" id="simPushAlarmRow">
                                            <div class="col-12">
                                                <label for="simPushAlarmCode" class="form-label text-xs fw-bold mb-1">alarmCode</label>
                                                <select id="simPushAlarmCode" class="form-select form-select-sm">
                                                    <option value="OVERSPEED">OVERSPEED</option>
                                                    <option value="FENCEOUT">FENCEOUT</option>
                                                    <option value="FENCEIN">FENCEIN</option>
                                                    <option value="SOS">SOS</option>
                                                    <option value="REMOVE">REMOVE</option>
                                                    <option value="LOWVOT">LOWVOT</option>
                                                    <option value="ACCON">ACCON</option>
                                                    <option value="ACCOFF">ACCOFF</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="d-grid mb-2">
                                            <button type="button" id="btnSimularPush" class="btn btn-sm btn-info mb-0">
                                                <i class="fa fa-play me-1"></i> Ejecutar Simulación Push
                                            </button>
                                        </div>
                                        <pre class="gps-json-box" style="max-height: 185px;" id="simPushResultado">{ "estado": "Listo para simular paquete HTTP Push v1.1" }</pre>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Filtros de tablas Push --}}
                        <div class="row g-2 align-items-end mb-2">
                            <div class="col-md-5">
                                <label for="pushFiltroBusqueda" class="form-label text-xs fw-bold mb-1">Buscar IMEI, Equipo, Placas, Alarma o IP</label>
                                <input type="text" id="pushFiltroBusqueda" class="form-control form-control-sm" placeholder="Ej: 865190, ECO1, OVERSPEED, 119.13...">
                            </div>
                            <div class="col-md-3">
                                <label for="pushFiltroTipoEvento" class="form-label text-xs fw-bold mb-1">Filtrar Eventos</label>
                                <select id="pushFiltroTipoEvento" class="form-select form-select-sm">
                                    <option value="">Todos (Alarmas y Rechazos)</option>
                                    <option value="alarm">Solo Alarmas</option>
                                    <option value="rejected">Solo Rechazos (401/403)</option>
                                </select>
                            </div>
                            <div class="col-md-2 d-grid">
                                <button type="button" id="btnRefrescarPush" class="btn btn-sm btn-dark mb-0">
                                    <i class="fa fa-sync-alt me-1"></i> Consultar Push
                                </button>
                            </div>
                        </div>

                        {{-- Tabla de Últimas Posiciones Push --}}
                        <h6 class="fw-bold text-sm mt-3 mb-2">
                            <i class="fa fa-map-marked-alt text-success me-1"></i>Últimas Posiciones Recibidas por HTTP Push
                        </h6>
                        <div class="table-responsive mb-4">
                            <table class="table table-hover table-sm align-items-center gps-table mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>IMEI</th>
                                        <th>Equipo / Placas</th>
                                        <th>Empresa</th>
                                        <th>Coordenadas</th>
                                        <th>Vel.</th>
                                        <th>Telemetría</th>
                                        <th>Última Posición</th>
                                        <th>Heartbeat</th>
                                        <th>Estado</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyPushPosiciones">
                                    <tr>
                                        <td colspan="9" class="text-center py-3 text-muted">Selecciona la pestaña HTTP Push para consultar posiciones.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        {{-- Tabla de Alarmas y Rechazos --}}
                        <h6 class="fw-bold text-sm mb-2">
                            <i class="fa fa-bell text-warning me-1"></i>Alarmas y Rechazos Recientes (Diagnóstico)
                        </h6>
                        <div class="table-responsive">
                            <table class="table table-hover table-sm align-items-center gps-table mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Tipo</th>
                                        <th>IMEI</th>
                                        <th>Alarma / Geocerca</th>
                                        <th>IP Origen</th>
                                        <th>HTTP</th>
                                        <th>Detalle</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyPushEventos">
                                    <tr>
                                        <td colspan="7" class="text-center py-3 text-muted">Sin eventos registrados.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal de Diagnóstico de Conexión en Tiempo Real --}}
    <div class="modal fade" id="modalDiagnosticoGps" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="fa fa-plug text-primary me-2"></i>Diagnóstico de Conexión GPS en Tiempo Real
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
                        <div>
                            <div class="fw-bold" id="diagTitulo">—</div>
                            <small class="text-muted" id="diagSubtitulo">—</small>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" id="chkForzarRefresh">
                            <label class="form-check-label text-xs fw-semibold" for="chkForzarRefresh"
                                title="Si se activa en Global GPS consume 1 de los 2 intentos de /api/auth por minuto">
                                Forzar renovación de token
                            </label>
                        </div>
                    </div>

                    <div id="diagLoading" class="text-center py-4 d-none">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="text-muted mt-2 mb-0">Consultando proveedor GPS en vivo...</p>
                    </div>

                    <div id="diagResultado" class="d-none">
                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <div class="border rounded p-2 text-center">
                                    <small class="text-muted d-block">Estatus</small>
                                    <span id="diagStatusBadge" class="badge bg-secondary">—</span>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="border rounded p-2 text-center">
                                    <small class="text-muted d-block">Tiempo de respuesta</small>
                                    <strong id="diagTiempoMs">—</strong>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="border rounded p-2 text-center">
                                    <small class="text-muted d-block">HTTP Status</small>
                                    <strong id="diagHttpStatus">—</strong>
                                </div>
                            </div>
                        </div>

                        <div id="diagMensajeBox" class="alert py-2 mb-3"></div>

                        <div id="diagCoordsBox" class="alert alert-light border py-2 mb-3 d-none">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <strong><i class="fa fa-map-marker-alt text-danger me-1"></i>Coordenadas:</strong>
                                    <span id="diagCoordsText"></span>
                                </div>
                                <a id="diagMapsLink" href="#" target="_blank" rel="noopener" class="btn btn-xs btn-outline-primary mb-0">
                                    <i class="fa fa-external-link-alt me-1"></i> Ver en Google Maps
                                </a>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label text-xs fw-bold mb-0">Respuesta en tiempo real (JSON sanitizado)</label>
                            <button type="button" id="btnCopiarDiagJson" class="btn btn-xs btn-outline-secondary mb-0">
                                <i class="fa fa-copy me-1"></i> Copiar JSON
                            </button>
                        </div>
                        <pre class="gps-json-box" id="diagJsonPayload">{}</pre>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" id="btnReintentarPrueba" class="btn btn-sm btn-primary mb-0">
                        <i class="fa fa-redo me-1"></i> Probar nuevamente
                    </button>
                    <button type="button" class="btn btn-sm btn-secondary mb-0" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('custom-javascript')
    <script>
        window.GPS_ADMIN_ROUTES = {
            data: @json(route('admin.gps.monitor.data')),
            probar: @json(route('admin.gps.monitor.probar')),
            logs: @json(route('admin.gps.monitor.logs')),
            limpiarCooldown: @json(route('admin.gps.monitor.limpiar_cooldown')),
            pushResumen: @json(route('admin.gps.monitor.push.resumen')),
            pushConfig: @json(route('admin.gps.monitor.push.config')),
            pushRotarToken: @json(route('admin.gps.monitor.push.rotar_token')),
            pushRevelarToken: @json(route('admin.gps.monitor.push.revelar_token')),
            pushSimular: @json(route('admin.gps.monitor.push.simular')),
            csrf: @json(csrf_token()),
        };
    </script>
    <script src="{{ asset('js/sgt/admin/gps-monitor.js') }}?v={{ filemtime(public_path('js/sgt/admin/gps-monitor.js')) }}"></script>
@endpush
