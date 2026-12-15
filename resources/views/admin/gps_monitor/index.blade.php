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
            csrf: @json(csrf_token()),
        };
    </script>
    <script src="{{ asset('js/sgt/admin/gps-monitor.js') }}?v={{ filemtime(public_path('js/sgt/admin/gps-monitor.js')) }}"></script>
@endpush
