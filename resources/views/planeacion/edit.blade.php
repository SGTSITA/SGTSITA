@extends('layouts.app')

@section('template_title')
    Editar Planeación - Contenedor {{ $cotizacion->DocCotizacion->num_contenedor }}
@endsection

@section('content')
    <!-- Flatpickr CSS y JS CDN -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" />
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/es.js"></script>
    <script src="/js/sgt/planeacion/precarga-diesel.js?v={{ filemtime(public_path('js/sgt/planeacion/precarga-diesel.js')) }}"></script>

    @php
        $asignacion = $cotizacion->DocCotizacion->Asignaciones;
        $fechaInicioVal = $asignacion ? date('d/m/Y', strtotime($asignacion->fecha_inicio)) : date('d/m/Y');
        $fechaFinVal = $asignacion ? date('d/m/Y', strtotime($asignacion->fecha_fin)) : date('d/m/Y');
        $fechaAppRaw = null;
        if ($dineroViaje && $dineroViaje->fecha_entrega_monto) {
            $fechaAppRaw = $dineroViaje->fecha_entrega_monto;
        } elseif ($asignacion) {
            $fechaAppRaw = $asignacion->fecha_pago_salida ?: $asignacion->fecha_inicio;
        }
        $fechaAppVal = $fechaAppRaw ? date('d/m/Y', strtotime($fechaAppRaw)) : date('d/m/Y');
        $esElementalInicial = $asignacion ? (empty($asignacion->sueldo_viaje) || floatval($asignacion->sueldo_viaje) <= 0 || empty($asignacion->id_banco1_dinero_viaje)) : false;
    @endphp

    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-12">
                <div class="card shadow-lg border-radius-xl">
                    <div class="card-header bg-gradient-info text-white pb-3 pt-3 sticky-top"
                        style="z-index: 1020; box-shadow: 0 4px 10px rgba(0,0,0,0.15);">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <h5 class="mb-0 text-white font-weight-bolder">Completar / Editar Planeación</h5>
                            </div>
                            <a href="/planeaciones" class="btn btn-sm bg-white text-info font-weight-bold mb-0">
                                <i class="fa fa-arrow-left me-1"></i> Volver
                            </a>
                        </div>
                        <div class="row align-items-center text-sm g-2">
                            <div class="col-md-2 col-6">
                                <div class="p-2 rounded text-white" style="background-color: rgba(255,255,255,0.15);">
                                    <span class="d-block text-uppercase fw-bold"
                                        style="font-size: 0.65rem; opacity: 0.85;">Contenedor</span>
                                    <strong class="fs-6">{{ $cotizacion->DocCotizacion->num_contenedor }}</strong>
                                </div>
                            </div>
                            <div class="col-md-2 col-6">
                                <div class="p-2 rounded text-white" style="background-color: rgba(255,255,255,0.15);">
                                    <span class="d-block text-uppercase fw-bold"
                                        style="font-size: 0.65rem; opacity: 0.85;">Cliente</span>
                                    <strong class="fs-6 text-truncate d-block"
                                        title="{{ $cotizacion->Cliente->nombre }}">{{ $cotizacion->Cliente->nombre }}</strong>
                                </div>
                            </div>
                            <div class="col-md-3 col-6">
                                <div class="p-2 rounded text-white" style="background-color: rgba(255,255,255,0.15);">
                                    <span class="d-block text-uppercase fw-bold"
                                        style="font-size: 0.65rem; opacity: 0.85;">Peso / Precio Viaje</span>
                                    <strong class="fs-6">{{ $cotizacion->peso_contenedor ?? '--' }} /
                                        {{ $cotizacion->precio_viaje ? '$' . number_format($cotizacion->precio_viaje, 2) : '--' }}</strong>
                                </div>
                            </div>

                            <div class="col-md-5 col-12">
                                <div class="p-2 rounded text-white" style="background-color: rgba(255,255,255,0.15);">
                                    <span class="d-block text-uppercase fw-bold"
                                        style="font-size: 0.65rem; opacity: 0.85;"><i
                                            class="fa fa-map-marker-alt text-warning me-1"></i> Dirección de Entrega</span>
                                    <strong style="font-size: 0.85rem; font-weight: 700;" class="text-truncate d-block"
                                        title="{{ $cotizacion->direccion_entrega ?? '--' }}">{{ $cotizacion->direccion_entrega ?? '--' }}</strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('viajes.update', $cotizacion->id) }}"
                        id="formularioEditPlaneacion" enctype="multipart/form-data" role="form">
                        @csrf
                        <div class="card-body p-4">

                            <!-- TOGGLE PLANEACION ELEMENTAL -->
                            <div class="row mb-3">
                                <div class="col-12">
                                    <div class="form-check form-switch bg-light p-3 rounded border">
                                        <input class="form-check-input ms-0 me-2" type="checkbox" id="toggleElementalEdit" name="elemental" value="1" {{ $esElementalInicial ? 'checked' : '' }}>
                                        <label class="form-check-label font-weight-bold text-info" for="toggleElementalEdit" style="cursor: pointer;">
                                            ⚡ Planeación Elemental (Activar solo para modificar fechas, operador, unidad o chasis sin requerir sueldo, dinero de viaje ni banco)
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- FECHAS Y ASIGNACIÓN DE EQUIPO -->

                            <div class="row">
                                <div class="col-md-6 form-group">
                                    <label class="form-label font-weight-bold" for="txtFechaInicio">Fecha Salida *</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fa fa-calendar text-info"></i></span>
                                        <input name="txtFechaInicio" id="txtFechaInicio" type="text"
                                            class="form-control datepicker-input" value="{{ $fechaInicioVal }}"
                                            placeholder="dd/mm/aaaa" required>
                                    </div>
                                </div>
                                <div class="col-md-6 form-group">
                                    <label class="form-label font-weight-bold" for="txtFechaFinal">Fecha Entrega *</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fa fa-calendar text-info"></i></span>
                                        <input name="txtFechaFinal" id="txtFechaFinal" type="text"
                                            class="form-control datepicker-input" value="{{ $fechaFinVal }}"
                                            placeholder="dd/mm/aaaa" required>
                                    </div>
                                </div>
                            </div>


                            <div class="row">
                                <div class="col-md-3 form-group">
                                    <label class="form-label font-weight-bold" for="cmbCamion">Unidad *</label>
                                    <select class="form-select" name="cmbCamion" id="cmbCamion" required>
                                        <option value="">Seleccione Unidad</option>
                                        @foreach ($equipos as $item)
                                            @if ($item->tipo == 'Tractos / Camiones')
                                                <option value="{{ $item->id }}"
                                                    {{ $asignacion && $asignacion->id_camion == $item->id ? 'selected' : '' }}>
                                                    {{ $item->id_equipo }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-3 form-group">
                                    <label class="form-label font-weight-bold" for="cmbChasis">Chasis *</label>
                                    <select class="form-select" name="cmbChasis" id="cmbChasis" required>
                                        <option value="">Seleccione Chasis</option>
                                        @foreach ($equipos as $item)
                                            @if ($item->tipo == 'Chasis / Plataforma')
                                                <option value="{{ $item->id }}"
                                                    {{ $asignacion && $asignacion->id_chasis == $item->id ? 'selected' : '' }}>
                                                    {{ $item->id_equipo }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-3 form-group">
                                    <label class="form-label font-weight-bold" for="cmbChasis2">Chasis 2</label>
                                    <select class="form-select" name="cmbChasis2" id="cmbChasis2">
                                        <option value="">Seleccionar</option>
                                        @foreach ($equipos as $item)
                                            @if ($item->tipo == 'Chasis / Plataforma')
                                                <option value="{{ $item->id }}"
                                                    {{ $asignacion && $asignacion->id_chasis2 == $item->id ? 'selected' : '' }}>
                                                    {{ $item->id_equipo }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-3 form-group">
                                    <label class="form-label font-weight-bold" for="cmbDoly">Doly / Acoplador</label>
                                    <select class="form-select" name="cmbDoly" id="cmbDoly">
                                        <option value="">Seleccionar</option>
                                        @foreach ($equipos as $item)
                                            @if ($item->tipo == 'Chasis / Plataforma')
                                                <option value="{{ $item->id }}"
                                                    {{ $asignacion && $asignacion->id_dolys == $item->id ? 'selected' : '' }}>
                                                    {{ $item->id_equipo }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>


                            </div>

                            <hr class="horizontal dark my-4">

                            <!-- INFORMACIÓN DE PAGO / SUELDO Y DIESEL -->

                            <div class="row">
                                <div class="col-md-6 form-group">
                                    <label class="form-label font-weight-bold" for="cmbOperador">Operador *</label>
                                    <select class="form-select" name="cmbOperador" id="cmbOperador" required>
                                        <option value="">Seleccione operador</option>
                                        @foreach ($operadores as $item)
                                            <option value="{{ $item->id }}"
                                                {{ $asignacion && $asignacion->id_operador == $item->id ? 'selected' : '' }}>
                                                {{ $item->nombre }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3 form-group elemental-hidden-edit">
                                    <label class="form-label font-weight-bold" for="txtSueldoOperador">Sueldo Operador
                                        *</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-gradient-success text-white"><i
                                                class="ni ni-money-coins text-sm"></i></span>
                                        <input class="form-control moneyformat" name="txtSueldoOperador" id="txtSueldoOperador"
                                            type="text"
                                            value="{{ $asignacion && $asignacion->sueldo_viaje > 0 ? number_format($asignacion->sueldo_viaje, 2) : '0.00' }}"
                                            oninput="allowOnlyDecimals(event)" autocomplete="off"
                                            required>
                                    </div>
                                </div>
                            </div>
                            <div class="row elemental-hidden-edit">
                                <div class="col-md-3 form-group">
                                    <label class="form-label font-weight-bold" for="txtDineroViaje">Dinero viaje *</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-gradient-success text-white"><i
                                                class="ni ni-money-coins text-sm"></i></span>
                                        <input class="form-control moneyformat" name="txtDineroViaje" id="txtDineroViaje"
                                            type="text"
                                            value="{{ $asignacion && $asignacion->dinero_viaje > 0 ? number_format($asignacion->dinero_viaje, 2) : '0.00' }}"
                                            oninput="allowOnlyDecimals(event)" autocomplete="off"
                                            required>
                                    </div>
                                </div>

                                <div class="col-md-4 form-group">
                                    <label class="form-label font-weight-bold" for="cmbBanco">Banco *</label>
                                    <select class="form-select" name="cmbBanco" id="cmbBanco" required>
                                        <option value="">Seleccione banco</option>
                                        @foreach ($bancos as $item)
                                            <option value="{{ $item['id'] }}"
                                                {{ $asignacion && $asignacion->id_banco1_dinero_viaje == $item['id'] ? 'selected' : '' }}>
                                                {{ $item['display'] }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-2 form-group mt-2">
                                    <label class="form-label font-weight-bold" for="FechaAplicacionDinero">Fecha
                                        Aplicación *</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fa fa-calendar text-danger"></i></span>
                                        <input class="form-control" name="FechaAplicacionDinero"
                                            id="FechaAplicacionDinero" type="text" value="{{ $fechaAppVal }}"
                                            placeholder="dd/mm/aaaa" required>
                                    </div>
                                </div>

                                @php
                                    $bitacora = optional($cotizacion->DocCotizacion?->Asignaciones)->bitacoraViaje;
                                @endphp
                                <div class="col-md-4 form-group mt-2">
                                    <label class="form-label font-weight-bold" for="litros_diesel">Litros Diésel</label>
                                    <input type="text" inputmode="decimal" class="form-control text-end numeric-input"
                                        id="litros_diesel" name="litros_diesel"
                                        value="{{ !empty($cotizacion->litros_diesel) && $cotizacion->litros_diesel > 0 ? $cotizacion->litros_diesel : '0.000' }}"
                                        placeholder="0.000" oninput="allowOnlyDecimals(event)" autocomplete="off">
                                    @if($bitacora && $bitacora->costo)
                                        <div class="mt-1 small text-muted d-flex justify-content-between align-items-center">
                                            <span><strong>Importe (App):</strong> ${{ number_format($bitacora->costo, 2) }}</span>
                                            @if($bitacora->comprobante)
                                                @php
                                                    $dieselFiles = json_decode($bitacora->comprobante, true);
                                                    if (json_last_error() !== JSON_ERROR_NONE || !is_array($dieselFiles)) {
                                                        $dieselFiles = [$bitacora->comprobante];
                                                    }
                                                @endphp
                                                <div class="d-inline-flex gap-1 flex-wrap">
                                                    @foreach($dieselFiles as $idx => $file)
                                                        <a href="{{ asset($file) }}" target="_blank" class="badge bg-gradient-info text-white text-xxs">Ver Ticket {{ $idx + 1 }}</a>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                    @if(!empty($desgloseDiesel['tiene_desglose']) && !empty($desgloseDiesel['items']))
                                        <div class="mt-2">
                                            <a class="btn btn-xs bg-gradient-info text-white text-decoration-none shadow-none mb-1 d-inline-flex align-items-center gap-1"
                                               data-bs-toggle="collapse" href="#collapseDesgloseLitrosDiesel" role="button" aria-expanded="false">
                                                <i class="fas fa-gas-pump"></i>
                                                <span>Ver desglose ({{ count($desgloseDiesel['items']) }} cargas)</span>
                                                <i class="fas fa-chevron-down ms-1" style="font-size: 10px;"></i>
                                            </a>
                                            <div class="collapse" id="collapseDesgloseLitrosDiesel">
                                                <div class="card card-body p-2 border shadow-none bg-light text-start mt-1" style="font-size: 12px;">
                                                    <ul class="list-unstyled mb-0">
                                                        @foreach($desgloseDiesel['items'] as $dItem)
                                                            <li class="py-1 {{ !$loop->last ? 'border-bottom' : '' }}">
                                                                <div class="d-flex justify-content-between align-items-center gap-2">
                                                                    <div>
                                                                        <strong class="text-primary">{{ $dItem['contenedor'] }}</strong>
                                                                        <span class="badge {{ $dItem['es_precarga'] ? 'bg-info' : 'bg-secondary' }} text-white ms-1" style="font-size: 9px;">
                                                                            {{ $dItem['es_precarga'] ? 'Precarga' : 'Actual' }}
                                                                        </span>
                                                                    </div>
                                                                    <div class="text-end text-nowrap">
                                                                        <strong>{{ number_format((float) $dItem['litros'], 3) }} L</strong>
                                                                        @if(!empty($dItem['monto']))
                                                                            <span class="text-muted ms-1">(${{ number_format((float) $dItem['monto'], 2) }})</span>
                                                                        @endif
                                                                    </div>
                                                                </div>
                                                                @if(!empty($dItem['comprobantes']))
                                                                    <div class="mt-1 d-inline-flex gap-1 flex-wrap">
                                                                        @foreach($dItem['comprobantes'] as $cIdx => $rutaComp)
                                                                            <a href="{{ asset($rutaComp) }}" target="_blank" class="badge bg-gradient-info text-white text-xxs text-decoration-none">
                                                                                <i class="fas fa-receipt me-1"></i>Ticket {{ $cIdx + 1 }}
                                                                            </a>
                                                                        @endforeach
                                                                    </div>
                                                                @endif
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                                <div class="col-md-4 form-group mt-2">
                                    <label class="form-label font-weight-bold" for="litros_urea">Litros Urea</label>
                                    <input type="text" inputmode="decimal" class="form-control text-end numeric-input" id="litros_urea"
                                        name="litros_urea"
                                        value="{{ !empty($cotizacion->litros_urea) && $cotizacion->litros_urea > 0 ? $cotizacion->litros_urea : '0.000' }}"
                                        placeholder="0.000" oninput="allowOnlyDecimals(event)" autocomplete="off">
                                    @if($bitacora && $bitacora->costo_urea)
                                        <div class="mt-1 small text-muted d-flex justify-content-between align-items-center">
                                            <span><strong>Importe (App):</strong> ${{ number_format($bitacora->costo_urea, 2) }}</span>
                                            @if($bitacora->comprobante_urea)
                                                @php
                                                    $ureaFiles = json_decode($bitacora->comprobante_urea, true);
                                                    if (json_last_error() !== JSON_ERROR_NONE || !is_array($ureaFiles)) {
                                                        $ureaFiles = [$bitacora->comprobante_urea];
                                                    }
                                                @endphp
                                                <div class="d-inline-flex gap-1 flex-wrap">
                                                    @foreach($ureaFiles as $idx => $file)
                                                        <a href="{{ asset($file) }}" target="_blank" class="badge bg-gradient-info text-white text-xxs">Ver Ticket {{ $idx + 1 }}</a>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <hr class="horizontal dark my-4 elemental-hidden-edit">

                            <!-- GASTOS ADICIONALES -->

                            <div class="row elemental-hidden-edit">
                                <div class="col-12">
                                    <div id="contenedorAlertaPrecarga" class="mb-3" style="display: none;">
                                        <div class="alert alert-info d-flex align-items-center justify-content-between p-3 border-0 shadow-sm" style="background: linear-gradient(90deg, #1171ef, #11cdef); color: white;">
                                            <div class="d-flex align-items-center">
                                                <i class="fas fa-gas-pump fs-2 me-3 text-white"></i>
                                                <div>
                                                    <h6 class="mb-0 text-white font-weight-bold">Combustible Precargado en Tanque</h6>
                                                    <p class="mb-0 text-white text-xs" id="textoAlertaPrecarga">Esta unidad tiene diésel precargado disponible de un viaje previo cancelado.</p>
                                                </div>
                                            </div>
                                            <button type="button" class="btn btn-sm btn-white text-primary font-weight-bold shadow-sm" id="btnAplicarPrecarga">
                                                <i class="fas fa-check-circle me-1 text-success"></i> Aplicar al viaje
                                            </button>
                                        </div>
                                    </div>

                                    <button type="button" class="btn btn-success btn-sm mt-2" id="btnAddGastoEdit">
                                        <i class="ni ni-fat-add"></i> Agregar gastos al viaje
                                    </button>
                                    <div id="otrosGastosContainerEdit" class="mt-2">
                                        @foreach ($gastosAsignados as $gasto)
                                            @php
                                                $pago = $gasto->pagos->where('estatus', '!=', 'cancelado')->first();
                                                $motivo = null;
                                                $conceptoLower = strtolower($gasto->concepto ?? '');
                                                if (strpos($gasto->concepto, 'GCM01') === 0 || str_contains($conceptoLower, 'comisi')) {
                                                    $motivo = 'GCM01';
                                                } elseif (strpos($gasto->concepto, 'GDI02') === 0 || str_contains($conceptoLower, 'diesel') || str_contains($conceptoLower, 'diésel')) {
                                                    $motivo = 'GDI02';
                                                } elseif (strpos($gasto->concepto, 'GBV01') === 0 || str_contains($conceptoLower, 'burrero')) {
                                                    $motivo = 'GBV01';
                                                } elseif (strpos($gasto->concepto, 'GU001') === 0 || str_contains($conceptoLower, 'urea')) {
                                                    $motivo = 'GU001';
                                                } else {
                                                    $motivo = 'OTR01';
                                                }
                                                $pagoConBanco = $pago && !empty($pago->cuenta_bancaria_id);
                                                $esPagoInmediato = ($gasto->estatus === 'pagado') && $pagoConBanco;
                                                $bancoId = $pago ? $pago->cuenta_bancaria_id : '';
                                                $fechaPago =
                                                    $pago && $pago->fecha_pago && $pagoConBanco
                                                        ? date('d/m/Y', strtotime($pago->fecha_pago))
                                                        : '';
                                                $esPrecargaHeredada = $gasto->esPrecargaHeredada($cotizacion->id ?? null);
                                                $litrosPrecargaItem = 0;
                                                if ($esPrecargaHeredada) {
                                                    $histTmp = is_array($gasto->historial_reasignaciones) ? $gasto->historial_reasignaciones : [];
                                                    for ($hi = count($histTmp) - 1; $hi >= 0; $hi--) {
                                                        if (isset($histTmp[$hi]['litros']) && $histTmp[$hi]['litros'] !== null) {
                                                            $litrosPrecargaItem = (float) $histTmp[$hi]['litros'];
                                                            break;
                                                        }
                                                    }
                                                }
                                            @endphp
                                            <div class="row gasto-item align-items-center mb-3 border-bottom pb-3"
                                                 data-gasto-id="{{ $gasto->id }}"
                                                 @if ($esPrecargaHeredada)
                                                     data-precarga-id="{{ $gasto->id }}"
                                                     data-precarga-litros="{{ $litrosPrecargaItem }}"
                                                 @endif>
                                                <input type="hidden" class="gasto-id-input" name="gasto_id[]" value="{{ $gasto->id }}">
                                                <div class="col-md-3">
                                                    <label class="form-label mb-1">Motivo del gasto</label>
                                                    <select class="form-control gasto-select" name="gasto_nombre[]"
                                                        required>
                                                        <option value="">Seleccione un motivo</option>
                                                        <option value="GCM01"
                                                            {{ $motivo === 'GCM01' ? 'selected' : '' }}>GCM01 - Comisión
                                                        </option>
                                                        <option value="GDI02"
                                                            {{ $motivo === 'GDI02' ? 'selected' : '' }}>GDI02 - Diésel
                                                        </option>
                                                        <option value="GBV01"
                                                            {{ $motivo === 'GBV01' ? 'selected' : '' }}>GBV01 - Burrero Vacío
                                                        </option>
                                                        <option value="GU001"
                                                            {{ $motivo === 'GU001' ? 'selected' : '' }}>GU001 - Urea
                                                        </option>
                                                        <option value="OTR01"
                                                            {{ $motivo === 'OTR01' ? 'selected' : '' }}>Otros
                                                        </option>
                                                    </select>
                                                    @if (!empty($gasto->origen_contenedor_num))
                                                        @php
                                                            $historialItems = collect($gasto->historial_reasignaciones ?? []);
                                                            $collapseId = 'collapsePrecarga_' . ($gasto->id ?? uniqid());
                                                        @endphp
                                                        <div class="mt-2">
                                                            <a class="btn btn-xs bg-gradient-info text-white text-decoration-none shadow-none mb-1 d-inline-flex align-items-center gap-1"
                                                               data-bs-toggle="collapse" href="#{{ $collapseId }}" role="button" aria-expanded="false">
                                                                <i class="fas fa-gas-pump"></i>
                                                                <span>Precarga Diésel Activa: <b>{{ $gasto->origen_contenedor_num }}</b></span>
                                                                <i class="fas fa-chevron-down ms-1" style="font-size: 10px;"></i>
                                                            </a>
                                                            <div class="collapse" id="{{ $collapseId }}">
                                                                <div class="card card-body p-2 border shadow-none bg-light text-start mt-1" style="font-size: 12px;">
                                                                    <div class="fw-bold text-dark border-bottom pb-1 mb-1">
                                                                        <i class="fas fa-history me-1"></i> Trazabilidad del Diésel:
                                                                    </div>
                                                                    @if ($historialItems->isNotEmpty())
                                                                        <ul class="list-unstyled mb-0 ps-1">
                                                                            @foreach ($historialItems as $idx => $h)
                                                                                @php
                                                                                    $accion = $h['accion'] ?? '';
                                                                                    $isTanque = in_array($accion, ['deshecho_a_tanque', 'cancelado_y_precargado', 'retirado_a_tanque']);
                                                                                    $etiquetaAccion = match ($accion) {
                                                                                        'deshecho_a_tanque', 'cancelado_y_precargado' => 'Deshecho a tanque',
                                                                                        'retirado_a_tanque' => 'Retirado a tanque',
                                                                                        default => 'Aplicado a viaje',
                                                                                    };
                                                                                    $evidenciaObj = $h['evidencia'] ?? ($h['evidencia_origen'] ?? null);
                                                                                    $comprobantes = is_array($evidenciaObj) ? ($evidenciaObj['comprobantes'] ?? []) : [];
                                                                                @endphp
                                                                                <li class="py-1 {{ !$loop->last ? 'border-bottom' : '' }}">
                                                                                    <div>
                                                                                        <span class="badge bg-secondary me-1" style="font-size: 10px;">{{ $idx + 1 }}</span>
                                                                                        <strong class="text-primary">{{ $h['contenedor'] ?? 'S/N' }}</strong>
                                                                                        <span class="text-muted ms-1">({{ !empty($h['fecha']) ? \Carbon\Carbon::parse($h['fecha'])->format('d/m/Y H:i') : 'Fecha N/D' }})</span>
                                                                                        <span class="badge {{ $isTanque ? 'bg-warning text-dark' : 'bg-success text-white' }} ms-1" style="font-size: 9px;">
                                                                                            {{ $etiquetaAccion }}
                                                                                        </span>
                                                                                    </div>
                                                                                    @if (!empty($h['monto']) || !empty($h['litros']) || !empty($comprobantes))
                                                                                        <div class="mt-1 ps-3 text-muted" style="font-size: 11px;">
                                                                                            @if (!empty($h['monto']))
                                                                                                <span class="me-2"><i class="fas fa-dollar-sign"></i> {{ number_format((float) $h['monto'], 2) }}</span>
                                                                                            @endif
                                                                                            @if (!empty($h['litros']) && (float) $h['litros'] > 0)
                                                                                                <span class="me-2"><i class="fas fa-gas-pump"></i> {{ number_format((float) $h['litros'], 3) }} L</span>
                                                                                            @endif
                                                                                            @foreach ($comprobantes as $cIdx => $rutaComp)
                                                                                                <a href="{{ asset($rutaComp) }}" target="_blank" class="badge bg-info text-white text-decoration-none me-1">
                                                                                                    <i class="fas fa-receipt me-1"></i>Ticket {{ $cIdx + 1 }}
                                                                                                </a>
                                                                                            @endforeach
                                                                                        </div>
                                                                                    @endif
                                                                                </li>
                                                                            @endforeach
                                                                        </ul>
                                                                    @else
                                                                        <div class="text-muted">Origen inicial: <b>{{ $gasto->origen_contenedor_num }}</b></div>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endif
                                                </div>

                                                <div class="col-md-2 concepto-otro-col" style="{{ $motivo === 'OTR01' ? '' : 'display:none;' }}">
                                                    <label class="form-label mb-1">Concepto del gasto</label>
                                                    <input type="text" class="form-control concepto-otro-input" name="gasto_concepto_otro[]" value="{{ $motivo === 'OTR01' ? $gasto->concepto : '' }}" placeholder="Escriba el concepto" {{ $motivo === 'OTR01' ? 'required' : '' }}>
                                                </div>

                                                <div class="col-md-2">
                                                    <label class="form-label mb-1">Monto</label>
                                                    <div class="input-group">
                                                        <span class="input-group-text bg-gradient-success text-white">
                                                            <i class="ni ni-money-coins"></i>
                                                        </span>
                                                        <input type="text" inputmode="decimal"
                                                            class="form-control numeric-input" name="gasto_monto[]"
                                                            value="{{ floatval($gasto->monto_total) > 0 ? number_format($gasto->monto_total, 2, '.', '') : '0.00' }}"
                                                            placeholder="0.00" oninput="allowOnlyDecimals(event)" autocomplete="off" required>
                                                    </div>
                                                </div>

                                                <div class="col-md-1">
                                                    <label class="form-label mb-1 d-block">Pago inmed.</label>
                                                    <div class="form-check form-switch mt-2">
                                                        <input type="checkbox" class="form-check-input pagoInmediatoCheck"
                                                            name="gasto_pago_inmediato[]"
                                                            {{ $esPagoInmediato ? 'checked' : '' }}>
                                                    </div>
                                                </div>

                                                <div class="col-md-3 banco-col"
                                                    style="display: {{ $esPagoInmediato ? 'block' : 'none' }};">
                                                    <label class="form-label mb-1">Banco</label>
                                                    <select class="form-select" name="gasto_banco_id[]">
                                                        <option value="">Seleccione banco</option>
                                                        @foreach ($bancos as $item)
                                                            <option value="{{ $item['id'] }}"
                                                                {{ $bancoId == $item['id'] ? 'selected' : '' }}>
                                                                {{ $item['display'] }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>

                                                <div class="col-md-2 fecha-col"
                                                    style="display: {{ $esPagoInmediato ? 'block' : 'none' }};">
                                                    <label class="form-label mb-1">Fecha Aplicación</label>
                                                    <div class="input-group">
                                                        <span class="input-group-text"><i
                                                                class="fa fa-calendar text-danger"></i></span>
                                                        <input class="form-control dateInput" name="fechaAplicacion[]"
                                                            value="{{ $fechaPago }}" placeholder="Fecha"
                                                            type="text" />
                                                    </div>
                                                </div>

                                                <div class="col-md-1 text-end mt-4">
                                                    <button type="button"
                                                        class="btn btn-danger btn-sm removeGastoBtn mb-0">
                                                        <i class="ni ni-fat-remove"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>

                                    @if (isset($comprobacionesOperador) && $comprobacionesOperador->isNotEmpty())
                                        <div class="mt-4 pt-3 border-top" id="contenedorComprobacionesOperador">
                                            <div class="d-flex align-items-center justify-content-between mb-1">
                                                <h6 class="text-sm font-weight-bold text-secondary mb-0">
                                                    <i class="fas fa-receipt text-info me-1"></i> Comprobaciones de Viáticos registradas por el Operador
                                                </h6>
                                            </div>
                                            <p class="text-xs text-muted mb-2">
                                                Estos gastos fueron subidos por el chofer desde la App móvil o justificados de su dinero de viaje. Si alguno no procede (mentira, viaje anterior o rechazo), puede eliminarlo aquí para desvincularlo del viaje y descartarlo de su liquidación.
                                            </p>
                                            <div class="table-responsive">
                                                <table class="table table-sm align-items-center mb-0" id="tablaComprobacionesOperador">
                                                    <thead>
                                                        <tr class="text-xs text-secondary">
                                                            <th>Concepto</th>
                                                            <th>Monto</th>
                                                            <th>Fecha</th>
                                                            <th>Estatus</th>
                                                            <th>Tipo</th>
                                                            <th class="text-center">Acción</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach ($comprobacionesOperador as $comp)
                                                            @php
                                                                $esPagado = $comp->estatus === 'pagado' || ($comp->pagos && $comp->pagos->where('estatus', '!=', 'cancelado')->isNotEmpty());
                                                            @endphp
                                                            <tr class="text-xs" id="fila-comp-{{ $comp->id }}">
                                                                <td class="font-weight-bold">{{ $comp->concepto }}</td>
                                                                <td class="text-success font-weight-bold">${{ number_format($comp->monto_total, 2) }}</td>
                                                                <td>{{ $comp->fecha_gasto ? \Carbon\Carbon::parse($comp->fecha_gasto)->format('d/m/Y') : '--' }}</td>
                                                                <td>
                                                                    @if ($comp->estatus === 'cancelado')
                                                                        <span class="badge badge-sm bg-gradient-danger">Cancelado</span>
                                                                    @else
                                                                        <span class="badge badge-sm bg-gradient-info text-white">
                                                                            <i class="fas fa-mobile-alt me-1"></i> Subido por Chofer (Pendiente de Liquidar)
                                                                        </span>
                                                                    @endif
                                                                </td>
                                                                <td><span class="badge badge-sm bg-light text-dark">Viáticos de Operador</span></td>
                                                                <td class="text-center">
                                                                    <button type="button" class="btn btn-danger btn-xs py-1 px-2 mb-0 btn-eliminar-comprobacion" 
                                                                            data-id="{{ $comp->id }}" 
                                                                            data-concepto="{{ $comp->concepto }}" 
                                                                            data-monto="{{ number_format($comp->monto_total, 2) }}" 
                                                                            title="Rechazar / Eliminar gasto del operador">
                                                                        <i class="fas fa-trash-alt me-1"></i> Eliminar
                                                                    </button>
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>

                        </div>

                        <div class="card-footer d-flex justify-content-end gap-2 bg-light border-top p-3">
                            <a href="/planeaciones" class="btn btn-secondary font-weight-bold mb-0">Cancelar</a>
                            <button type="submit" class="btn bg-gradient-success text-white font-weight-bold mb-0"
                                id="btnGuardarEdit">
                                <i class="fa fa-save me-1"></i> Guardar Planeación
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Formatear campos monetarios iniciales (.moneyformat)
            document.querySelectorAll('.moneyformat').forEach(function(r) {
                if (r.value && r.value.trim() !== '') {
                    var num = parseFloat(reverseMoneyFormat(r.value).trim()) || 0;
                    r.value = moneyFormat(num);
                } else {
                    r.value = moneyFormat(0);
                }
            });

            // Manejo de Planeación Elemental en Edición
            const toggleElementalEdit = document.getElementById('toggleElementalEdit');
            const reqFieldsEdit = [
                document.getElementById('txtSueldoOperador'),
                document.getElementById('txtDineroViaje'),
                document.getElementById('cmbBanco'),
                document.getElementById('FechaAplicacionDinero')
            ];

            function actualizarEstadoElementalEdit() {
                const isElemental = toggleElementalEdit && toggleElementalEdit.checked;
                const hiddenElements = document.querySelectorAll('.elemental-hidden-edit');

                hiddenElements.forEach(el => {
                    if (isElemental) {
                        el.classList.add('d-none');
                        el.querySelectorAll('input, select, textarea').forEach(input => {
                            if (input.hasAttribute('required') || input.required) {
                                input.dataset.wasRequired = "true";
                                input.removeAttribute('required');
                                input.required = false;
                            }
                        });
                    } else {
                        el.classList.remove('d-none');
                        el.querySelectorAll('input, select, textarea').forEach(input => {
                            if (input.dataset.wasRequired === "true") {
                                input.setAttribute('required', 'required');
                                input.required = true;
                            }
                        });
                    }
                });

                reqFieldsEdit.forEach(field => {
                    if (field) {
                        if (isElemental) {
                            field.removeAttribute('required');
                            field.required = false;
                        } else {
                            field.setAttribute('required', 'required');
                            field.required = true;
                        }
                    }
                });
            }

            if (toggleElementalEdit) {
                toggleElementalEdit.addEventListener('change', actualizarEstadoElementalEdit);
                actualizarEstadoElementalEdit();
            }

            // Configurar Flatpickr para fechas
            if (typeof flatpickr !== 'undefined') {
                flatpickr("#txtFechaInicio", {
                    dateFormat: "d/m/Y",
                    locale: "es"
                });
                flatpickr("#txtFechaFinal", {
                    dateFormat: "d/m/Y",
                    locale: "es"
                });
                flatpickr("#FechaAplicacionDinero", {
                    dateFormat: "d/m/Y",
                    locale: "es"
                });
            }

            const botonGastos = document.getElementById('btnAddGastoEdit');
            const container = document.getElementById('otrosGastosContainerEdit');

            const opcionesGasto = [{
                    value: 'GCM01',
                    text: 'GCM01 - Comisión'
                },
                {
                    value: 'GDI02',
                    text: 'GDI02 - Diésel'
                },
                {
                    value: 'GBV01',
                    text: 'GBV01 - Burrero Vacío'
                },
                {
                    value: 'GU001',
                    text: 'GU001 - Urea'
                },
                {
                    value: 'OTR01',
                    text: 'Otros'
                }
            ];

            if (botonGastos) {
                botonGastos.addEventListener('click', function() {
                    const total = container.querySelectorAll('.gasto-item').length;

                    /*   if (total >= 2) {
                          Swal.fire("Límite alcanzado", "Solo puedes agregar un máximo de 2 gastos.",
                              "warning");
                          return;
                      } */

                    const gastoHTML = `
                <div class="row gasto-item align-items-center mb-3 border-bottom pb-3" data-gasto-id="">
                    <input type="hidden" class="gasto-id-input" name="gasto_id[]" value="">
                    <div class="col-md-3">
                        <label class="form-label mb-1">Motivo del gasto</label>
                        <select class="form-control gasto-select" name="gasto_nombre[]" required>
                            <option value="">Seleccione un motivo</option>
                            ${opcionesGasto.map(op => `<option value="${op.value}">${op.text}</option>`).join('')}
                        </select>
                    </div>

                    <div class="col-md-2 concepto-otro-col" style="display:none;">
                        <label class="form-label mb-1">Concepto del gasto</label>
                        <input type="text" class="form-control concepto-otro-input" name="gasto_concepto_otro[]" placeholder="Escriba el concepto">
                    </div>

                    <div class="col-md-2">
                        <label class="form-label mb-1">Monto</label>
                        <div class="input-group">
                            <span class="input-group-text bg-gradient-success text-white">
                                <i class="ni ni-money-coins"></i>
                            </span>
                            <input type="text" inputmode="decimal" class="form-control numeric-input" name="gasto_monto[]" placeholder="0.00" oninput="allowOnlyDecimals(event)" autocomplete="off" required>
                        </div>
                    </div>

                    <div class="col-md-1">
                        <label class="form-label mb-1 d-block">Pago inmed.</label>
                        <div class="form-check form-switch mt-2">
                            <input type="checkbox" class="form-check-input pagoInmediatoCheck" name="gasto_pago_inmediato[]">
                        </div>
                    </div>

                    <div class="col-md-3 banco-col" style="display:none;">
                        <label class="form-label mb-1">Banco</label>
                        <select class="form-select" name="gasto_banco_id[]">
                            <option value="">Seleccione banco</option>
                            @foreach ($bancos as $item)
                               <option value="{{ $item['id'] }}">{{ $item['display'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2 fecha-col" style="display:none;">
                        <label class="form-label mb-1">Fecha Aplicación</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fa fa-calendar text-danger"></i></span>
                            <input class="form-control dateInput" name="fechaAplicacion[]" placeholder="Fecha" type="text" />
                        </div>
                    </div>

                    <div class="col-md-1 text-end mt-4">
                        <button type="button" class="btn btn-danger btn-sm removeGastoBtn mb-0">
                            <i class="ni ni-fat-remove"></i>
                        </button>
                    </div>
                </div>`;

                    container.insertAdjacentHTML('beforeend', gastoHTML);

                    const ultimoDateInput = container.querySelector('.gasto-item:last-child .dateInput');
                    if (ultimoDateInput && typeof flatpickr !== 'undefined') {
                        flatpickr(ultimoDateInput, {
                            dateFormat: "d/m/Y",
                            locale: "es"
                        });
                    }
                    actualizarDisponibles();
                });
            }

            // Mostrar/ocultar banco según pago inmediato
            document.addEventListener('change', function(e) {
                if (e.target.classList.contains('pagoInmediatoCheck')) {
                    const row = e.target.closest('.gasto-item');
                    const bancoCol = row.querySelector('.banco-col');
                    const fechaCol = row.querySelector('.fecha-col');

                    bancoCol.style.display = e.target.checked ? 'block' : 'none';
                    fechaCol.style.display = e.target.checked ? 'block' : 'none';

                    if (!e.target.checked) {
                        bancoCol.querySelector('select').value = '';
                        fechaCol.querySelector('input').value = '';
                    }
                }

                if (e.target.classList.contains('gasto-select')) {
                    const row = e.target.closest('.gasto-item');
                    const conceptoCol = row.querySelector('.concepto-otro-col');
                    const conceptoInput = row.querySelector('.concepto-otro-input');
                    if (e.target.value === 'OTR01') {
                        conceptoCol.style.display = 'block';
                        conceptoInput.required = true;
                    } else {
                        conceptoCol.style.display = 'none';
                        conceptoInput.required = false;
                        conceptoInput.value = '';
                    }
                    actualizarDisponibles();
                }
            });

            // Eliminar gasto
            document.addEventListener('click', function(e) {
                if (e.target.closest('.removeGastoBtn')) {
                    e.target.closest('.gasto-item').remove();
                    actualizarDisponibles();
                }
            });

            function actualizarDisponibles() {
                const selects = Array.from(container.querySelectorAll('.gasto-select'));
                const seleccionados = selects.map(s => s.value).filter(v => v !== '' && v !== 'OTR01' && v !== 'GDI02');

                selects.forEach((select) => {
                    const valorActual = select.value;
                    const opciones = ['<option value="">Seleccione un motivo</option>'];

                    opcionesGasto.forEach(op => {
                        const ocupadoPorOtro = seleccionados.includes(op.value) && op.value !==
                            valorActual;
                        opciones.push(
                            `<option value="${op.value}" ${ocupadoPorOtro ? 'disabled' : ''}>${op.text}</option>`
                        );
                    });

                    select.innerHTML = opciones.join('');
                    select.value = valorActual;
                });
            }

            // Formatear monedas en inputs
            const moneyInputs = ['txtSueldoOperador', 'txtDineroViaje'];
            moneyInputs.forEach(id => {
                const input = document.getElementById(id);
                if (input) {
                    input.addEventListener('blur', function() {
                        let val = parseFloat(input.value.replace(/[$,]/g, ''));
                        if (!isNaN(val)) {
                            input.value = val.toLocaleString('en-US', {
                                minimumFractionDigits: 2,
                                maximumFractionDigits: 2
                            });
                        }
                    });
                }
            });

            // Envío del formulario vía AJAX con Loading y Swal
            const form = document.getElementById('formularioEditPlaneacion');
            form.addEventListener('submit', function(e) {
                e.preventDefault();

                const isElemental = toggleElementalEdit && toggleElementalEdit.checked;

                // Validaciones base obligatorias para ambos modos (fechas, unidad, chasis, operador)
                const fechaInicioInput = document.getElementById("txtFechaInicio");
                if (!fechaInicioInput || !fechaInicioInput.value.trim()) {
                    Swal.fire("Fecha de salida requerida", "Debe seleccionar la fecha de salida.", "error");
                    return;
                }

                const fechaFinalInput = document.getElementById("txtFechaFinal");
                if (!fechaFinalInput || !fechaFinalInput.value.trim()) {
                    Swal.fire("Fecha de entrega requerida", "Debe seleccionar la fecha de entrega.", "error");
                    return;
                }

                // Validar que fecha final >= fecha inicio
                if (fechaInicioInput.value && fechaFinalInput.value) {
                    const partesIni = fechaInicioInput.value.split('/');
                    const partesFin = fechaFinalInput.value.split('/');
                    if (partesIni.length === 3 && partesFin.length === 3) {
                        const dIni = new Date(partesIni[2], partesIni[1] - 1, partesIni[0]);
                        const dFin = new Date(partesFin[2], partesFin[1] - 1, partesFin[0]);
                        if (dFin < dIni) {
                            Swal.fire("Fechas inválidas", "La fecha de entrega no puede ser anterior a la fecha de salida.", "error");
                            return;
                        }
                    }
                }

                const camionSelect = document.getElementById("cmbCamion");
                if (!camionSelect || !camionSelect.value) {
                    Swal.fire("Unidad requerida", "Debe seleccionar una unidad.", "error");
                    return;
                }

                const chasisSelect = document.getElementById("cmbChasis");
                if (!chasisSelect || !chasisSelect.value) {
                    Swal.fire("Chasis requerido", "Debe seleccionar un chasis.", "error");
                    return;
                }

                const operadorSelect = document.getElementById("cmbOperador");
                if (!operadorSelect || !operadorSelect.value) {
                    Swal.fire("Operador requerido", "Debe seleccionar un operador.", "error");
                    return;
                }

                const gastosValidos = [];

                if (!isElemental) {
                    // Validar sueldo operador
                    const sueldoInput = document.getElementById("txtSueldoOperador");
                    const sueldoVal = parseFloat(sueldoInput ? sueldoInput.value.replace(/[$,]/g, '').trim() : 0) || 0;
                    if (sueldoVal <= 0) {
                        Swal.fire("Sueldo inválido", "El sueldo del operador debe ser mayor a 0.", "error");
                        return;
                    }

                    // Validar dinero viaje
                    const dineroInput = document.getElementById("txtDineroViaje");
                    if (!dineroInput || dineroInput.value.trim() === "") {
                        Swal.fire("Dinero de viaje requerido", "Debe ingresar el dinero de viaje.", "error");
                        return;
                    }

                    // Validar banco
                    const bancoSelect = document.getElementById("cmbBanco");
                    if (!bancoSelect || bancoSelect.value === "") {
                        Swal.fire("Banco requerido", "Debe seleccionar un banco.", "error");
                        return;
                    }

                    // Validar fecha de aplicación
                    const fechaAppInput = document.getElementById("FechaAplicacionDinero");
                    if (!fechaAppInput || fechaAppInput.value.trim() === "") {
                        Swal.fire("Fecha de aplicación requerida", "Debe ingresar la fecha de aplicación.", "error");
                        return;
                    }

                    // Validar litros diesel
                    const dieselInput = document.getElementById("litros_diesel");
                    const dieselVal = parseFloat(dieselInput ? dieselInput.value : 0) || 0;
                    if (dieselVal <= 0) {
                        Swal.fire("Litros diésel inválido", "Los litros de diésel deben ser mayores a 0.", "error");
                        return;
                    }

                    let errGasto = false;
                    container.querySelectorAll('.gasto-item').forEach(row => {
                        const selectMotivo = row.querySelector('.gasto-select');
                        const inputMonto = row.querySelector('input[name="gasto_monto[]"]');
                        const checkPago = row.querySelector('.pagoInmediatoCheck');
                        const selectBanco = row.querySelector('select[name="gasto_banco_id[]"]');
                        const inputFecha = row.querySelector('input[name="fechaAplicacion[]"]');
                        const inputConceptoOtro = row.querySelector('.concepto-otro-input');
                        const gastoId = row.dataset.gastoId || row.querySelector('.gasto-id-input')?.value || null;

                        if (selectMotivo) {
                            if (!selectMotivo.value) {
                                Swal.fire("Gasto inválido", "Debe seleccionar el motivo para todos los gastos adicionales.", "error");
                                errGasto = true;
                                return;
                            }

                            const montoVal = parseFloat(inputMonto.value) || 0;
                            if (montoVal <= 0) {
                                Swal.fire("Monto inválido", "El monto de los gastos adicionales debe ser mayor a 0.", "error");
                                errGasto = true;
                                return;
                            }

                            if (checkPago && checkPago.checked) {
                                if (!selectBanco.value) {
                                    Swal.fire("Banco requerido", "Para gastos con pago inmediato debe seleccionar un banco.", "error");
                                    errGasto = true;
                                    return;
                                }
                                if (!inputFecha.value) {
                                    Swal.fire("Fecha de aplicación requerida", "Para gastos con pago inmediato debe seleccionar una fecha de aplicación.", "error");
                                    errGasto = true;
                                    return;
                                }
                            }

                            gastosValidos.push({
                                id: gastoId ? parseInt(gastoId) : null,
                                motivo: selectMotivo.value,
                                conceptoOtro: inputConceptoOtro ? inputConceptoOtro.value : null,
                                monto: montoVal,
                                pagoInmediato: checkPago ? checkPago.checked : false,
                                banco: selectBanco ? selectBanco.value : null,
                                fechaAplicacion: (checkPago && checkPago.checked) ? inputFecha.value : null
                            });
                        }
                    });

                    if (errGasto) return;
                }

                const formData = new FormData(form);
                if (!isElemental) {
                    const sueldoInput = document.getElementById("txtSueldoOperador");
                    const dineroInput = document.getElementById("txtDineroViaje");
                    const sueldoLimpio = sueldoInput ? reverseMoneyFormat(sueldoInput.value).trim() : "0";
                    const dineroLimpio = dineroInput ? reverseMoneyFormat(dineroInput.value).trim() : "0";
                    formData.set('txtSueldoOperador', sueldoLimpio || "0");
                    formData.set('txtDineroViaje', dineroLimpio || "0");
                    formData.set('filasOtrosGastos', JSON.stringify(gastosValidos));
                } else {
                    formData.delete('filasOtrosGastos');
                }

                $.ajax({
                    url: form.action,
                    type: "POST",
                    data: formData,
                    processData: false,
                    contentType: false,
                    beforeSend: function() {
                        mostrarLoading("Actualizando datos de viaje... espere un momento");
                    },
                    success: function(data) {
                        ocultarLoading();
                        Swal.fire({
                            title: data.Titulo || "Éxito",
                            text: data.Mensaje ||
                                "Planeación actualizada correctamente",
                            icon: data.TMensaje || "success"
                        }).then(function() {
                            if (data.TMensaje === "success" || data.success) {
                                window.location.replace("/planeaciones");
                            }
                        });
                    },
                    error: function(xhr) {
                        ocultarLoading();
                        let errMsg = "Ocurrió un error al procesar la solicitud.";
                        if (xhr.responseJSON && xhr.responseJSON.Mensaje) {
                            errMsg = xhr.responseJSON.Mensaje;
                        }
                        Swal.fire("Error", errMsg, "error");
                    }
                });
            });

            // Inicializar flatpickr en gastos pre-cargados al cargar la página
            if (typeof flatpickr !== 'undefined') {
                container.querySelectorAll('.gasto-item .dateInput').forEach(input => {
                    flatpickr(input, {
                        dateFormat: "d/m/Y",
                        locale: "es"
                    });
                });
            }
            actualizarDisponibles();

            // Detección de Precarga de Combustible al seleccionar o cambiar Unidad
            if (window.SgtPrecargaDiesel) {
                window.SgtPrecargaDiesel.init({
                    container: container,
                    botonGastos: botonGastos,
                    camionSelect: document.getElementById("cmbCamion"),
                    alerta: document.getElementById("contenedorAlertaPrecarga"),
                    texto: document.getElementById("textoAlertaPrecarga"),
                    btnAplicar: document.getElementById("btnAplicarPrecarga"),
                    litrosInputId: "litros_diesel"
                });
            }

            // Eliminar / Rechazar comprobación de viáticos del operador
            document.addEventListener('click', function(e) {
                const btn = e.target.closest('.btn-eliminar-comprobacion');
                if (!btn) return;

                const gastoId = btn.dataset.id;
                const concepto = btn.dataset.concepto;
                const monto = btn.dataset.monto;
                const row = btn.closest('tr');

                Swal.fire({
                    title: '¿Rechazar / Eliminar gasto?',
                    html: `¿Está seguro de eliminar el gasto <b>"${concepto}"</b> por <b>$${monto}</b>?<br><br><small class="text-danger">Este gasto se descartará de las comprobaciones del operador y no se tomará en cuenta para su liquidación ni para el viaje.</small>`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: 'Sí, eliminar',
                    cancelButtonText: 'Cancelar'
                }).then((result) => {
                    if (result.isConfirmed) {
                        mostrarLoading("Eliminando gasto del operador...");
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || document.querySelector('input[name="_token"]')?.value;

                        $.ajax({
                            url: '/cotizaciones/gastos-operador/eliminar',
                            type: 'POST',
                            data: {
                                _token: token,
                                seleccionEliminarPago: [{ IdGasto: gastoId }]
                            },
                            success: function(resp) {
                                ocultarLoading();
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Gasto eliminado',
                                    text: resp.Mensaje || 'El gasto del operador fue eliminado correctamente.',
                                    timer: 2000,
                                    showConfirmButton: false
                                });
                                if (row) {
                                    row.style.transition = 'all 0.3s ease';
                                    row.style.backgroundColor = '#f8d7da';
                                    setTimeout(() => {
                                        row.remove();
                                        const tbody = document.querySelector('#tablaComprobacionesOperador tbody');
                                        if (tbody && tbody.querySelectorAll('tr').length === 0) {
                                            const cont = document.querySelector('#contenedorComprobacionesOperador');
                                            if (cont) cont.remove();
                                        }
                                    }, 300);
                                }
                            },
                            error: function(xhr) {
                                ocultarLoading();
                                const msg = xhr.responseJSON?.Mensaje || 'No se pudo eliminar el gasto del operador.';
                                Swal.fire('Error', msg, 'error');
                            }
                        });
                    }
                });
            });
        });
    </script>
@endsection
