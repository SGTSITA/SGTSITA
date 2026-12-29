@extends('layouts.app')

@section('template_title')
    Reporte Comparativo (Venta vs Costo)
@endsection

@section('content')
    <div class="container-fluid py-2">
        <div class="row">
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header pb-2">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <h5 class="mb-0 font-weight-bold text-dark">
                                    <i class="fas fa-balance-scale text-primary me-2"></i>Reporte Comparativo (Venta vs Costo)
                                </h5>
                                <span class="text-xs text-muted">
                                    Comparativa de precio final de venta y precio final de costo por contenedor
                                </span>
                            </div>

                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <div class="form-check form-switch d-inline-flex align-items-center me-2 mb-0">
                                    <input class="form-check-input" type="checkbox" id="switchMostrarDiferencia" value="1" checked>
                                    <label class="form-check-label ms-2 mb-0 fw-bold text-dark text-xs" for="switchMostrarDiferencia">
                                        Mostrar Diferencia
                                    </label>
                                </div>

                                <button type="button" class="btn btn-sm bg-gradient-info text-white mb-0" id="btnVistaPreliminarComparativo">
                                    <i class="fas fa-eye me-1"></i> Vista Preliminar
                                </button>
                                <button type="button" class="btn btn-sm bg-gradient-danger text-white mb-0" id="btnExportarPdfComparativo">
                                    <i class="fas fa-file-pdf me-1"></i> PDF
                                </button>
                                <button type="button" class="btn btn-sm bg-gradient-success text-white mb-0" id="btnExportarExcelComparativo">
                                    <i class="fas fa-file-excel me-1"></i> Excel
                                </button>
                            </div>
                        </div>

                        {{-- Filtros Superiores --}}
                        <div class="row g-2 mt-3 align-items-end">
                            <div class="col-12 col-md-3 col-lg-2">
                                <label class="text-xs font-weight-bolder text-uppercase mb-1 text-muted">Periodo</label>
                                <input type="text" id="daterangeComparativo" readonly
                                    class="form-control form-control-sm border px-2"
                                    style="background-color: #fff; box-shadow: none; cursor: pointer;" />
                            </div>

                            <div class="col-12 col-md-3 col-lg-2">
                                <label class="text-xs font-weight-bolder text-uppercase mb-1 text-muted">Cliente</label>
                                <select id="selClienteComparativo" class="form-select form-select-sm border px-2">
                                    <option value="">-- Todos los Clientes --</option>
                                    @foreach ($clientes as $cliente)
                                        <option value="{{ $cliente->id }}">{{ $cliente->nombre }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-12 col-md-3 col-lg-2">
                                <label class="text-xs font-weight-bolder text-uppercase mb-1 text-muted">Proveedor</label>
                                <select id="selProveedorComparativo" class="form-select form-select-sm border px-2">
                                    <option value="">-- Todos los Proveedores --</option>
                                    @foreach ($proveedores as $prov)
                                        <option value="{{ $prov->id }}">{{ $prov->nombre }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-12 col-md-3 col-lg-2">
                                <label class="text-xs font-weight-bolder text-uppercase mb-1 text-muted">Estado de Cuenta</label>
                                <select id="selEstadoCuentaComparativo" class="form-select form-select-sm border px-2">
                                    <option value="">-- Todos --</option>
                                    <option value="sin_estado">Sin Estado de Cuenta</option>
                                    @foreach ($estadosCuenta as $ec)
                                        <option value="{{ $ec->id }}">{{ $ec->numero }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-6 col-md-3 col-lg-2">
                                <label class="text-xs font-weight-bolder text-uppercase mb-1 text-muted">Tipo Operación</label>
                                <select id="selTipoOperacionComparativo" class="form-select form-select-sm border px-2">
                                    <option value="todos">-- Todos --</option>
                                    <option value="subcontratado">Subcontratado (Proveedor)</option>
                                    <option value="propio">Propio</option>
                                </select>
                            </div>

                            <div class="col-6 col-md-3 col-lg-1">
                                <label class="text-xs font-weight-bolder text-uppercase mb-1 text-muted">Cobro</label>
                                <select id="selEstatusPagoComparativo" class="form-select form-select-sm border px-2">
                                    <option value="todos">Todos</option>
                                    <option value="0">Por Cobrar</option>
                                    <option value="1">Pagado</option>
                                </select>
                            </div>

                            <div class="col-12 col-md-2 col-lg-1 d-flex justify-content-end">
                                <button type="button" id="btnLimpiarFiltrosComparativo"
                                    class="btn btn-sm btn-outline-secondary mb-0 w-100" title="Limpiar filtros">
                                    <i class="fas fa-eraser"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="card-body pt-2">
                        {{-- Tarjetas KPI --}}
                        <div class="row g-2 mb-3">
                            <div class="col-6 col-md-3">
                                <div class="border rounded p-2 px-3 bg-light">
                                    <div class="text-xxs text-uppercase text-muted font-weight-bolder">Contenedores</div>
                                    <div class="h6 mb-0 font-weight-bolder text-dark" id="kpiContenedores">0</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="border rounded p-2 px-3" style="background-color: #f0f9ff;">
                                    <div class="text-xxs text-uppercase text-info font-weight-bolder">Total Precio Venta (Cotización)</div>
                                    <div class="h6 mb-0 font-weight-bolder text-dark" id="kpiTotalVenta">$0.00</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="border rounded p-2 px-3" style="background-color: #fff7ed;">
                                    <div class="text-xxs text-uppercase text-warning font-weight-bolder">Total Precio Costo (Proveedor)</div>
                                    <div class="h6 mb-0 font-weight-bolder text-dark" id="kpiTotalCosto">$0.00</div>
                                </div>
                            </div>
                            <div class="col-6 col-md-3" id="kpiCardDiferencia">
                                <div class="border rounded p-2 px-3" style="background-color: #f0fdf4;">
                                    <div class="text-xxs text-uppercase text-success font-weight-bolder">Diferencia (Venta − Costo)</div>
                                    <div class="d-flex align-items-baseline gap-2">
                                        <span class="h6 mb-0 font-weight-bolder text-success" id="kpiTotalDiferencia">$0.00</span>
                                        <span class="text-xs text-muted" id="kpiMargenPromedio">(0.00%)</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- AG-Grid --}}
                        <div id="gridComparativo" class="col-12 ag-theme-quartz" style="height: 580px;"></div>

                        {{-- Panel Vista Preliminar PDF --}}
                        <div id="panelVistaPreliminarComparativo" class="mt-4 d-none">
                            <hr class="horizontal dark my-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6 class="mb-0 font-weight-bold text-dark">
                                    <i class="fas fa-file-pdf me-2 text-danger"></i>Vista Preliminar del Reporte (PDF)
                                </h6>
                                <button type="button" class="btn btn-xs btn-outline-secondary mb-0" id="btnCerrarPreviewComparativo">
                                    <i class="fas fa-times me-1"></i> Cerrar vista previa
                                </button>
                            </div>
                            <div id="iframePreviewComparativo"
                                style="width: 100%; height: 680px; background-color: #f5f5f5; border-radius: 8px;"
                                class="shadow-sm d-flex align-items-center justify-content-center">
                                <span class="text-muted"><i class="fas fa-spinner fa-spin me-2"></i> Generando vista previa...</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('select2')
    <script src="{{ asset('assets/vendor/select2/dist/js/select2.min.js') }}"></script>
    <style>
        .select2-container--default .select2-selection--single {
            height: 31px !important;
            border: 1px solid #d2d6da !important;
            border-radius: 0.375rem !important;
            display: flex !important;
            align-items: center !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 29px !important;
            font-size: 0.8rem !important;
            padding-left: 8px !important;
            padding-right: 26px !important;
        }
        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 29px !important;
        }
        .select2-dropdown {
            font-size: 0.82rem !important;
            z-index: 1060 !important;
        }
    </style>
@endsection

@push('custom-javascript')
    <script src="https://cdn.jsdelivr.net/npm/ag-grid-community/dist/ag-grid-community.min.js"></script>
    <script src="{{ asset('js/sgt/common.js') }}?v={{ filemtime(public_path('js/sgt/common.js')) }}"></script>
    <script>
        window.REPORTE_COMPARATIVO_CONFIG = {
            dataUrl: @json(route('reporteria.comparativo.data')),
            exportUrl: @json(route('reporteria.comparativo.export')),
            csrfToken: @json(csrf_token()),
        };
    </script>
    <script src="{{ asset('js/sgt/reporteria/rpt-comparativo.js') }}?v={{ filemtime(public_path('js/sgt/reporteria/rpt-comparativo.js')) }}"></script>
@endpush
