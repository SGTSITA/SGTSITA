@extends('layouts.app')

@section('template_title')
    Buscador
@endsection

@section('css')
    <link rel="stylesheet" href="https://cdn.datatables.net/2.0.8/css/dataTables.bootstrap5.min.css" />
    <link rel="stylesheet" href="https://cdn.datatables.net/fixedcolumns/5.0.1/css/fixedColumns.bootstrap5.min.css" />
    <link rel="stylesheet" href="https://cdn.datatables.net/select/2.0.3/css/select.bootstrap5.min.css" />
@endsection

<style>
    /* Centrado de la vista previa del PDF */
    #pdf-preview-container {
        text-align: center;
        margin-top: 20px;
        margin-bottom: 20px;
    }

    #pdf-canvas {
        border: 1px solid #ddd;
        margin: 0 auto;
    }
</style>

@section('content')
    <div class="container-fluid h-100" style="min-height: 100vh;">
        <div class="row h-100">
            <div class="col-sm-12 d-flex">
                <div class="card w-100 h-100 d-flex flex-column">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5>Reporte de Cuentas por Cobrar</h5>
                    </div>
                    <div class="card-body d-flex flex-column">
                        <form id="filtroReporte" method="GET" action="{{ route('reporteria.advance') }}">
                            <div class="row align-items-end g-2">
                                <div class="col-md-2">
                                    <label for="id_client">Cliente</label>
                                    <select name="id_client" id="id_client" class="form-control">
                                        <option value="">Seleccionar Cliente</option>
                                        @foreach ($clientes as $cliente)
                                            <option value="{{ $cliente->id }}"
                                                {{ request('id_client') == $cliente->id ? 'selected' : '' }}>
                                                {{ $cliente->nombre }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-2">
                                    <label for="id_subcliente">Subcliente</label>
                                    <select name="id_subcliente" id="id_subcliente" class="form-control">
                                        <option value="">Seleccionar Subcliente</option>
                                        @foreach ($subclientes as $subcliente)
                                            <option value="{{ $subcliente->id }}"
                                                {{ request('id_subcliente') == $subcliente->id ? 'selected' : '' }}>
                                                {{ $subcliente->nombre }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-2">
                                    <label for="id_proveedor">Proveedor</label>
                                    <select name="id_proveedor" id="id_proveedor" class="form-control">
                                        <option value="">Seleccionar Proveedor</option>
                                        @foreach ($proveedores as $proveedor)
                                            <option value="{{ $proveedor->id }}"
                                                {{ request('id_proveedor') == $proveedor->id ? 'selected' : '' }}>
                                                {{ $proveedor->nombre }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                @php
                                    $esEmpresaGlobal = (bool) (auth()->user()?->Empresa?->requiere_unidad_gasto ?? false);
                                @endphp
                                @if ($esEmpresaGlobal)
                                <div class="col-md-2">
                                    <label for="id_equipo">Unidad / Equipo</label>
                                    <select name="id_equipo" id="id_equipo" class="form-control">
                                        <option value="">Todas las unidades</option>
                                        @if(isset($equipos))
                                            @foreach ($equipos as $eq)
                                                <option value="{{ $eq->id }}"
                                                    {{ request('id_equipo') == $eq->id ? 'selected' : '' }}>
                                                    {{ $eq->texto_select }}
                                                </option>
                                            @endforeach
                                        @endif
                                    </select>
                                </div>
                                @endif
                                <div class="col-md-2">
                                    <label for="numero_edo_cuenta">Num. Edo. Cuenta</label>
                                    <select name="numero_edo_cuenta" id="numero_edo_cuenta" class="form-control">
                                        <option value="">Seleccionar numero</option>
                                        @foreach ($estadosCuentas as $edoCuenta)
                                            <option value="{{ $edoCuenta->id }}"
                                                {{ request('numero_edo_cuenta') == $edoCuenta->id ? 'selected' : '' }}>
                                                {{ $edoCuenta->numero }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-2 d-flex align-items-end gap-1">
                                    <button type="submit"
                                        class="btn btn-primary btn-sm d-flex align-items-center justify-content-center"
                                        style="height: 38px; width: 38px; border-radius: 8px;" title="Buscar">
                                        <i class="fas fa-search"></i>
                                    </button>
                                    <a href="{{ route('index.reporteria') }}"
                                        class="btn btn-secondary btn-sm d-flex align-items-center justify-content-center"
                                        style="height: 38px; width: 38px; border-radius: 8px;" title="Limpiar filtros">
                                        <i class="fas fa-undo"></i>
                                    </a>
                                </div>
                            </div>
                        </form>

                        <div class="col-md-12 mt-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                            <div class="d-flex align-items-center gap-3">
                                <div class="form-check m-0">
                                    <input class="form-check-input" type="checkbox" id="checkDocumentos">
                                    <label class="form-check-label mb-0">
                                        Adjuntar documentos
                                    </label>
                                </div>

                                @if ($esEmpresaGlobal ?? false)
                                    <div class="form-check form-switch m-0 d-flex align-items-center">
                                        <input class="form-check-input" type="checkbox" id="checkSepararUnidadesCxc" name="separar_unidades" value="1" checked>
                                        <label class="form-check-label ms-2 mb-0 fw-bold text-dark text-xs" for="checkSepararUnidadesCxc">
                                            Separar por unidades
                                        </label>
                                    </div>
                                @endif

                                <div id="contenedorDocumentos" style="display:none; min-width: 300px;">
                                    <select name="documentos[]" id="documentos" class="form-control" multiple>
                                        @foreach ($documentos as $descripcion => $id)
                                            <option value="{{ $id }}">
                                                {{ str_replace('-', ' ', $descripcion) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <!-- Selector Tipo de Reporte (1 Predeterminado / 2 Personalizado) -->
                            <div class="d-flex align-items-center gap-3 px-3 py-2 bg-light rounded border">
                                <span class="fw-bold text-gray-700 fs-7">Tipo de reporte:</span>
                                <div class="form-check form-check-inline m-0">
                                    <input class="form-check-input" type="radio" name="tipo_reporte" id="tipo_reporte_1" value="predeterminado" checked>
                                    <label class="form-check-label fw-semibold text-gray-800 fs-7 mb-0 cursor-pointer" for="tipo_reporte_1">
                                        1 Predeterminado
                                    </label>
                                </div>
                                <div class="form-check form-check-inline m-0">
                                    <input class="form-check-input" type="radio" name="tipo_reporte" id="tipo_reporte_2" value="personalizado">
                                    <label class="form-check-label fw-semibold text-gray-800 fs-7 mb-0 cursor-pointer" for="tipo_reporte_2">
                                        2 Personalizado
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end my-2">
                            <button type="button" id="btnAsignarEdoCuenta" class="btn btn-primary d-none"
                                data-bs-toggle="modal">
                                Asignar No Edo cuenta
                            </button>
                        </div>

                        <div class="table-responsive" style="max-height: 500px; overflow-y: auto;">
                            <div class="mb-3"></div>
                            <div class="mb-3">
                                <button type="button" id="selectAllButton" class="btn btn-outline-secondary btn-sm">
                                    Seleccionar todo
                                </button>
                            </div>
                            <form id="exportForm" action="{{ route('cotizaciones.export') }}" method="POST">
                                @csrf
                                <table class="table table-flush" id="datatable-search">
                                    <thead class="thead">
                                        <tr>
                                            <th></th>
                                            <th>#</th>
                                            <th>Edo. Cuenta</th>
                                            <th>|</th>
                                            <th>Fecha inicio</th>
                                            <th>
                                                <img src="{{ asset('img/icon/user_predeterminado.webp') }}" alt=""
                                                    width="25px" />
                                                Cliente
                                            </th>
                                            <th>
                                                <img src="{{ asset('img/icon/user_predeterminado.webp') }}" alt=""
                                                    width="25px" />
                                                Subcliente
                                            </th>
                                            <th>
                                                <img src="{{ asset('img/icon/gps.webp') }}" alt=""
                                                    width="25px" />
                                                Origen
                                            </th>
                                            <th>
                                                <img src="{{ asset('img/icon/origen.png') }}" alt=""
                                                    width="25px" />
                                                Destino
                                            </th>
                                            <th>
                                                <img src="{{ asset('img/icon/contenedor.png') }}" alt=""
                                                    width="25px" />
                                                # Contenedor
                                            </th>
                                            @if (auth()->user()->Empresa?->esGlobalMultiEquipo())
                                                <th>
                                                    <img src="{{ asset('img/icon/camion.png') }}" alt=""
                                                        width="25px" />
                                                    Unidad / Tracto
                                                </th>
                                            @endif
                                            <th>Tipo</th>
                                            <th>
                                                <img src="{{ asset('img/icon/semaforos.webp') }}" alt=""
                                                    width="25px" />
                                                Estatus
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @if (Route::currentRouteName() != 'index.reporteria')
                                            @foreach ($cotizaciones as $cotizacion)
                                                <tr>
                                                    <td>
                                                        <input type="checkbox" name="cotizacion_ids[]"
                                                            value="{{ $cotizacion->id }}"
                                                            class="select-checkbox visually-hidden" />
                                                    </td>

                                                    <td>{{ $cotizacion->id }}</td>

                                                    <td>
                                                        {{ $cotizacion->numero_edo_cuenta ?? 'NA' }}
                                                    </td>

                                                    <td>
                                                        {{ $cotizacion->id_numero_edo_cuenta ?? '-' }}
                                                    </td>

                                                    <td>
                                                        {{ $cotizacion->fecha_inicio_guard
                                                            ? \Carbon\Carbon::parse($cotizacion->fecha_inicio_guard)->format('d-m-Y')
                                                            : 'Sin fecha' }}
                                                    </td>

                                                    <td>
                                                        {{ $cotizacion->cliente_nombre }}
                                                    </td>

                                                    <td>
                                                        {{ $cotizacion->nombre_subcliente ?? '-' }}
                                                    </td>

                                                    <td>
                                                        {{ $cotizacion->origen ?? '-' }}
                                                    </td>

                                                    <td>
                                                        {{ $cotizacion->destino ?? '-' }}
                                                    </td>

                                                    <td>
                                                        {{ $cotizacion->num_contenedor }}
                                                    </td>

                                                    @if (auth()->user()->Empresa?->esGlobalMultiEquipo())
                                                        <td>
                                                            <span class="badge bg-secondary">
                                                                {{ $cotizacion->texto_unidad ?? 'Sin unidad' }}
                                                            </span>
                                                        </td>
                                                    @endif

                                                    <td>
                                                        {{ $cotizacion->tipo }}
                                                    </td>

                                                    <td>
                                                        @can('cotizaciones-estatus')
                                                            <button type="button"
                                                                class="btn btn-outline-{{ $cotizacion->estatus == 'Aprobada' ? 'info' : 'success' }} btn-xs">
                                                                {{ $cotizacion->estatus }}
                                                            </button>
                                                        @endcan
                                                    </td>
                                                </tr>
                                            @endforeach
                                        @endif
                                    </tbody>
                                </table>
                                <button type="button" id="exportButton" data-filetype="pdf"
                                    class="btn btn-outline-secondary btn-sm exportButton" data-mode="preview">
                                    Vista previa
                                </button>
                                <div id="warningMessage" class="alert alert-warning d-none" role="alert">
                                    <strong>Advertencia!</strong>
                                    Debes seleccionar al menos una casilla para visualizar el reporte.
                                </div>
                                <div id="pdf-preview-container" class="d-none">
                                    <canvas id="pdf-canvas"></canvas>
                                    <div class="button-container">
                                        <button type="button" id="exportButtonExcel1" data-filetype="xlsx"
                                            class="btn btn-outline-secondary btn-sm exportButton" data-mode="download">
                                            Exportar a Excel
                                        </button>
                                        @if (isset($cotizaciones) && $cotizaciones != null)
                                            <input type="hidden" id="txtDataCotizaciones"
                                                value="{{ json_encode($cotizaciones) }}" />
                                        @endif

                                        <button type="button" id="downloadPdfButton"
                                            class="btn btn-outline-secondary btn-sm d-none exportButton"
                                            data-filetype="pdf" data-mode="download">
                                            Exportar a PDF
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="modalAsignarEdoCuenta" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-md modal-dialog-centered">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title">Asignar No Edo cuenta</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <input type="hidden" id="registroSeleccionado">
                    <input type="hidden" id="edoCuentaIdActual">
                    <input type="hidden" id="modoEdoCuenta"> <!-- crear | anexar | editar -->

                    <div class="mb-3 d-none" id="opcionModoEdoCuentaGroup">
                        <label class="form-label font-weight-bold">Acción a realizar</label>
                        <select class="form-select" id="selectModoAccionEdoCuenta">
                            <option value="crear">Crear nuevo estado de cuenta</option>
                            <option value="anexar">Anexar a estado de cuenta existente</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Número de estado de cuenta</label>
                        <input type="text" class="form-control" id="noEdoCuenta">
                        <small class="text-warning d-none" id="edoCuentaWarning">
                            ⚠️ Este número ya existe
                        </small>
                    </div>

                    <div class="form-check d-none" id="opcionesCambio">
                        <input class="form-check-input" type="checkbox" id="soloEstaCotizacion" checked>
                        <label class="form-check-label" id="lblSoloEstaCotizacion">
                            Aplicar cambio solo a las cotizaciones seleccionadas
                        </label>
                    </div>
                </div>

                <div class="modal-footer">
                    <button class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-primary" id="btnGuardarEdoCuenta">
                        Guardar
                    </button>
                </div>

            </div>
        </div>
    </div>

@endsection

@section('datatable')
    <script src="{{ asset('assets/vendor/jquery/dist/jquery.min.js') }}"></script>
    <script src="{{ asset('assets/vendor/select2/dist/js/select2.min.js') }}"></script>

    <!-- JS -->
    {{-- <script src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script> --}}
    <script src="https://cdn.datatables.net/2.0.8/js/dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/2.0.8/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.datatables.net/fixedcolumns/5.0.1/js/dataTables.fixedColumns.min.js"></script>
    <script src="https://cdn.datatables.net/fixedcolumns/5.0.1/js/fixedColumns.bootstrap5.min.js"></script>
    <script src="https://cdn.datatables.net/select/2.0.3/js/dataTables.select.min.js"></script>
    <script src="https://cdn.datatables.net/select/2.0.3/js/select.bootstrap5.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.10.377/pdf.min.js"></script>
    <script>
        let parametrosSearch = '';
        let valorEdicion = null;
        let numeroEdicion = null;
        $(document).ready(function() {


            $('#id_client').select2();
            $('#id_subcliente').select2();
            $('#id_proveedor').select2();
            $('#numero_edo_cuenta').select2();

            $('#documentos').select2({
                placeholder: "Selecciona documentos",
                allowClear: true,
                width: '100%'
            });

            function initDataTable() {
                return $('#datatable-search').DataTable({
                    columnDefs: [{
                            orderable: false,
                            className: 'select-checkbox',
                            targets: 0,
                        },
                        {
                            targets: 3,
                            visible: false,
                            searchable: false
                        }
                    ],
                    select: {
                        style: 'multi',
                        selector: 'td:first-child',
                    },
                    order: [
                        [1, 'asc']
                    ],
                    paging: true,
                    pageLength: 30,
                    fixedColumns: {
                        start: 2,
                    }
                });
            }

            let table = initDataTable();


            function buscarInformacion(parametros) {
                $.ajax({
                    url: "{{ route('reporteria.advance') }}",
                    method: 'GET',
                    data: parametros,
                    success: function(html) {

                        table.clear().destroy();

                        $('#datatable-search tbody').html(
                            $(html).find('#datatable-search tbody').html()
                        );

                        // Sincronizar las opciones del filtro de estados de cuenta
                        const nuevoSelectEdo = $(html).find('#numero_edo_cuenta').html();
                        if (nuevoSelectEdo) {
                            const valActual = $('#numero_edo_cuenta').val();
                            $('#numero_edo_cuenta').html(nuevoSelectEdo);
                            if (valActual && $('#numero_edo_cuenta option[value="' + valActual + '"]').length) {
                                $('#numero_edo_cuenta').val(valActual);
                            }
                        }

                        table = initDataTable();
                    }
                });

            }

            $('#filtroReporte').on('submit', function(e) {
                e.preventDefault();
                parametrosSearch = $(this).serialize();
                buscarInformacion(parametrosSearch);

            });


            table.on('select deselect', function() {

                const selectedCount = table.rows({
                    selected: true
                }).count();


                if (selectedCount === table.rows().count()) {
                    $('#selectAllButton').text('Deseleccionar todo');
                } else {
                    $('#selectAllButton').text('Seleccionar todo');
                }
                evaluarEstadoCuentaSeleccion();


            });

            // Botón "Seleccionar todo" para seleccionar/desmarcar todas las filas
            $('#selectAllButton').on('click', function() {
                if (
                    table
                    .rows({
                        selected: true,
                    })
                    .count() === table.rows().count()
                ) {
                    // Si todas las filas están seleccionadas, deseleccionarlas
                    table.rows().deselect();
                    $(this).text('Seleccionar todo'); // Cambiar el texto del botón
                } else {
                    // Si no todas las filas están seleccionadas, seleccionarlas
                    table.rows().select();
                    $(this).text('Deseleccionar todo'); // Cambiar el texto del botón
                }
            });

            $('.exportButton').on('click', function(event) {
                const selectedIds = table
                    .rows('.selected')
                    .data()
                    .toArray()
                    .map((row) => row[1]); // Obtener los IDs seleccionados

                if (selectedIds.length === 0) {
                    $('#warningMessage').removeClass('d-none');
                    return;
                }

                $('#warningMessage').addClass('d-none'); // Ocultar advertencia

                var fileType = $(this).data('filetype') || $(event.currentTarget).data('filetype');

                const adjuntarDocs = $('#checkDocumentos').is(':checked');

                let documentosSeleccionados = [];

                if (adjuntarDocs) {
                    documentosSeleccionados = $('#documentos').val() || [];
                }

                if (adjuntarDocs && documentosSeleccionados.length === 0) {
                    alert('Selecciona al menos un documento');
                    return;
                }

                var modo = $(this).data('mode');

                // Enviar los IDs seleccionados al controlador por Ajax
                $.ajax({
                    url: '{{ route('cotizaciones.export') }}',
                    method: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        selected_ids: selectedIds,
                        fileType: fileType,
                        adjuntar_docs: adjuntarDocs,
                        documentos: documentosSeleccionados,
                        modo: modo,
                        tipo_reporte: $('input[name="tipo_reporte"]:checked').val() || 'predeterminado',
                        separar_unidades: $('#checkSepararUnidadesCxc').length ? ($('#checkSepararUnidadesCxc').is(':checked') ? 1 : 0) : 0,
                    },
                    xhrFields: {
                        responseType: 'blob', // Indicar que esperamos una respuesta tipo blob (archivo)
                    },
                    success: function(response) {
                        const adjuntarDocs = $('#checkDocumentos').is(':checked');
                        let mimeType = 'application/' + fileType;

                        if (adjuntarDocs && modo != 'preview') {
                            mimeType = 'application/zip';
                            fileType = 'zip';
                        }
                        var blob = new Blob([response], {
                            type: mimeType,
                        });
                        var url = URL.createObjectURL(blob);

                        if (fileType === 'pdf' && modo === 'preview') {
                            // Mostrar el contenedor del PDF para vista previa
                            $('#pdf-preview-container').removeClass('d-none');

                            // Cargar el PDF en el canvas
                            var canvas = document.getElementById('pdf-canvas');
                            var context = canvas.getContext('2d');
                            var pdfUrl = url;

                            // Usar PDF.js para renderizar el PDF
                            pdfjsLib.getDocument(pdfUrl).promise.then(function(pdf) {
                                pdf.getPage(1).then(function(page) {
                                    var scale = 1.5;
                                    var viewport = page.getViewport({
                                        scale: scale,
                                    });

                                    canvas.height = viewport.height;
                                    canvas.width = viewport.width;

                                    page.render({
                                        canvasContext: context,
                                        viewport: viewport,
                                    });
                                });
                            });

                            // Mostrar el botón de descarga del PDF
                            $('#downloadPdfButton').removeClass('d-none');

                            // // Agregar un evento para descargar el PDF
                            // $('#downloadPdfButton').on('click', function() {
                            //     var a = document.createElement('a');
                            //     a.href = url;
                            //     a.download =
                            //         'cxc_' +
                            //         new Date().toLocaleDateString('es-ES').replaceAll(
                            //             '/', '-') +
                            //         '_' +
                            //         new Date()
                            //         .toLocaleTimeString('es-ES', {
                            //             hour12: false,
                            //         })
                            //         .replaceAll(':', '_') +
                            //         '.pdf';

                            //     document.body.appendChild(a);
                            //     a.click();
                            //     document.body.removeChild(a);
                            //     // No ocultar la vista previa después de la descarga
                            //     window.URL.revokeObjectURL(url);
                            // });
                        } else if (fileType === 'pdf' && modo === 'download') {
                            var a = document.createElement('a');
                            a.href = url;
                            a.download =
                                'cxc_' +
                                new Date().toLocaleDateString('es-ES').replaceAll('/', '-') +
                                '_' +
                                new Date()
                                .toLocaleTimeString('es-ES', {
                                    hour12: false,
                                })
                                .replaceAll(':', '_') +
                                '.pdf';

                            document.body.appendChild(a);
                            a.click();
                            document.body.removeChild(a);
                        } else if (fileType === 'xlsx') {
                            // Lógica para descargar el archivo Excel (si es necesario)
                            var a = document.createElement('a');
                            a.href = url;
                            a.download =
                                'cxc_' +
                                new Date().toLocaleDateString('es-ES').replaceAll('/', '-') +
                                '_' +
                                new Date()
                                .toLocaleTimeString('es-ES', {
                                    hour12: false,
                                })
                                .replaceAll(':', '_') +
                                '.xlsx';

                            document.body.appendChild(a);
                            a.click();
                            document.body.removeChild(a);
                        } else if (adjuntarDocs) {
                            var a = document.createElement('a');
                            a.href = url;
                            a.download =
                                'cxc_' +
                                new Date().toLocaleDateString('es-ES').replaceAll('/', '-') +
                                '_' +
                                new Date()
                                .toLocaleTimeString('es-ES', {
                                    hour12: false
                                })
                                .replaceAll(':', '_') +
                                '.zip';

                            document.body.appendChild(a);
                            a.click();
                            document.body.removeChild(a);
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error(error);
                        alert('Ocurrió un error al exportar los datos.');
                    },
                });
            });

            $('#id_client').on('change', function() {
                var clientId = $(this).val();
                if (clientId) {
                    $.ajax({
                        url: '/subclientes/' + clientId,
                        type: 'GET',
                        dataType: 'json',
                        success: function(data) {
                            $('#id_subcliente').empty();
                            $('#id_subcliente').append(
                                '<option selected value="">Seleccionar subcliente</option>');
                            $.each(data, function(key, subcliente) {
                                $('#id_subcliente').append(
                                    '<option value="' + subcliente.id + '">' +
                                    subcliente.nombre + '</option>',
                                );
                            });
                        },
                    });
                } else {
                    $('#id_subcliente').empty();
                    $('#id_subcliente').append('<option selected value="">Seleccionar subcliente</option>');
                }
            });


            function evaluarEstadoCuentaSeleccion() {
                const rows = table.rows('.selected').data().toArray();
                const rowsNodes = table.rows({
                    selected: true
                }).nodes().toArray();

                if (!rows.length) {
                    $('#btnAsignarEdoCuenta').addClass('d-none');
                    return;
                }


                let tieneAsignado = false;

                rows.forEach(row => {
                    const edo = row[2];
                    if (edo && edo !== 'NA') {
                        tieneAsignado = true;
                    }
                });

                const $btn = $('#btnAsignarEdoCuenta');

                if (tieneAsignado) {


                    const idsUnicos = [...new Set(
                        rows.map(r => r[3]).filter(v => v)
                    )];

                    if (idsUnicos.length > 1) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Edición no permitida',
                            text: 'Los registros seleccionados pertenecen a diferentes estados de cuenta, seleccione filas con el mismo numero para editar'
                        });
                        return;
                    }
                    valorEdicion = idsUnicos[0] ?? null;
                    numeroEdicion = rows[0][2];


                    $btn
                        .removeClass('d-none')
                        .removeClass('btn-primary')
                        .addClass('btn-warning')
                        .text('Editar No Edo Cuenta')
                        .data('modo', 'editar');
                } else {

                    $btn
                        .removeClass('d-none')
                        .removeClass('btn-warning')
                        .addClass('btn-primary')
                        .text('Asignar No Edo Cuenta')
                        .data('modo', 'crear');
                }
            }




            function ejecutarGuardarEdoCuenta(payload) {
                $.ajax({
                    url: '/reporteria/cxp/EdoCuenta/store',
                    method: 'POST',
                    data: payload,
                    beforeSend: () => {
                        Swal.fire({
                            title: 'Guardando...',
                            text: payload.modo === 'anexar' ? 'Anexando a estado de cuenta...' : 'Asignando estado de cuenta...',
                            allowOutsideClick: false,
                            didOpen: () => Swal.showLoading()
                        });
                    },
                    success: (resp) => {
                        if (!resp || !resp.ok) {
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: resp?.message ?? 'Error al guardar el estado de cuenta'
                            });
                            return;
                        }

                        $('#modalAsignarEdoCuenta').modal('hide');

                        Swal.fire({
                            icon: 'success',
                            title: 'Procesado',
                            text: resp.message || 'Estado de cuenta guardado correctamente',
                            timer: 1500,
                            showConfirmButton: false
                        });

                        buscarInformacion(parametrosSearch);
                        evaluarEstadoCuentaSeleccion();
                    },
                    error: (xhr) => {
                        const resp = xhr.responseJSON;
                        if (resp && resp.already_exists) {
                            const esEdicion = payload.modo === 'editar';
                            const tituloAlerta = 'Estado de Cuenta Ya Existe';
                            const textoPregunta = esEdicion
                                ? '¿Deseas transferir las cotizaciones seleccionadas a este estado de cuenta existente?'
                                : '¿Deseas anexar las cotizaciones seleccionadas a este estado de cuenta existente?';
                            const textoBoton = esEdicion ? 'Sí, Transferir' : 'Sí, Anexar';

                            Swal.fire({
                                icon: 'warning',
                                title: tituloAlerta,
                                html: (resp.message || 'El número de estado de cuenta ya existe.') + '<br><br><b>' + textoPregunta + '</b>',
                                showCancelButton: true,
                                confirmButtonText: textoBoton,
                                cancelButtonText: 'Cancelar',
                                confirmButtonColor: '#3085d6',
                                cancelButtonColor: '#d33'
                            }).then((result) => {
                                if (result.isConfirmed) {
                                    if (esEdicion) {
                                        payload.confirmar_transferencia = true;
                                    } else {
                                        payload.modo = 'anexar';
                                        $('#modoEdoCuenta').val('anexar');
                                        $('#selectModoAccionEdoCuenta').val('anexar');
                                    }
                                    ejecutarGuardarEdoCuenta(payload);
                                }
                            });
                            return;
                        }

                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: resp?.message ?? 'Error inesperado del servidor'
                        });
                    }
                });
            }

            $('#btnGuardarEdoCuenta').on('click', function() {
                let cotizacionesId = table
                    .rows('.selected')
                    .data()
                    .toArray()
                    .map(row => row[1]);

                let payload = {
                    _token: $('input[name="_token"]').val(),
                    cotizacionesId: cotizacionesId,
                    numero: $('#noEdoCuenta').val().trim(),
                    modo: $('#modoEdoCuenta').val(),
                    edo_cuenta_actual_id: $('#edoCuentaIdActual').val(),
                    solo_esta: $('#soloEstaCotizacion').is(':checked')
                };

                if (!payload.numero) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Falta información',
                        text: 'Debes ingresar un número de estado de cuenta'
                    });
                    return;
                }

                if (payload.cotizacionesId.length === 0) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Sin selección',
                        text: 'Selecciona al menos una cotización'
                    });
                    return;
                }

                ejecutarGuardarEdoCuenta(payload);
            });
        });

        $('#selectModoAccionEdoCuenta').on('change', function() {
            $('#modoEdoCuenta').val($(this).val());
        });

        function prepararModalCrear() {
            $('#modalAsignarEdoCuenta .modal-title')
                .text('Asignar No Edo Cuenta');

            $('#modoEdoCuenta').val('crear');
            $('#selectModoAccionEdoCuenta').val('crear');
            $('#opcionModoEdoCuentaGroup').removeClass('d-none');
            $('#edoCuentaIdActual').val('');

            $('#noEdoCuenta')
                .val('')
                .prop('readonly', false)
                .removeClass('is-invalid');

            $('#edoCuentaWarning').addClass('d-none');
            $('#opcionesCambio').addClass('d-none');
        }

        function prepararModalEditar(edoActual, edoCuentaId) {
            $('#modalAsignarEdoCuenta .modal-title')
                .text('Editar No Edo Cuenta');

            $('#modoEdoCuenta').val('editar');
            $('#opcionModoEdoCuentaGroup').addClass('d-none');
            $('#edoCuentaIdActual').val(edoCuentaId ?? '');

            $('#noEdoCuenta')
                .val(edoActual)
                .prop('readonly', false)
                .removeClass('is-invalid');

            $('#edoCuentaWarning').addClass('d-none');
            $('#opcionesCambio').removeClass('d-none');

            const totalSeleccionadas = (typeof table !== 'undefined' && table) ? table.rows('.selected').data().length : 1;
            const textoLabel = totalSeleccionadas > 1 
                ? `Aplicar cambio solo a las ${totalSeleccionadas} cotizaciones seleccionadas` 
                : 'Aplicar cambio solo a esta cotización';
            $('#lblSoloEstaCotizacion').text(textoLabel);
            $('#soloEstaCotizacion').prop('checked', true);
        }

        $('#btnAsignarEdoCuenta').on('click', function() {
            const modo = $(this).data('modo');

            $('#modoEdoCuenta').val(modo);

            let noActual = numeroEdicion;
            let idActual = valorEdicion;

            if (modo === 'editar') {
                prepararModalEditar(noActual, idActual);
            } else {
                prepararModalCrear();
            }

            $('#modalAsignarEdoCuenta').modal('show');
        });


        function abrirModalEdoCuenta({
            modo,
            edoCuentaId = null,
            numeroActual = ''
        }) {
            // básicos

            $('#modoEdoCuenta').val(modo);
            $('#edoCuentaIdActual').val(edoCuentaId ?? '');

            // reset
            $('#noEdoCuenta').val(numeroActual);
            $('#soloEstaCotizacion').prop('checked', false);
            $('#edoCuentaWarning').addClass('d-none');

            if (modo === 'editar') {
                $('#opcionesCambio').removeClass('d-none');
                const totalSeleccionadas = (typeof table !== 'undefined' && table) ? table.rows('.selected').data().length : 1;
                const textoLabel = totalSeleccionadas > 1 
                    ? `Aplicar cambio solo a las ${totalSeleccionadas} cotizaciones seleccionadas` 
                    : 'Aplicar cambio solo a esta cotización';
                $('#lblSoloEstaCotizacion').text(textoLabel);
                $('#soloEstaCotizacion').prop('checked', true);
            } else {
                $('#opcionesCambio').addClass('d-none');
            }

            $('#modalAsignarEdoCuenta').modal('show');
        }


        document.getElementById('checkDocumentos').addEventListener('change', function() {
            const contenedor = document.getElementById('contenedorDocumentos');

            contenedor.style.display = this.checked ? 'block' : 'none';

            if (!this.checked) {
                document.querySelectorAll('.documento-checkbox').forEach(el => el.checked = false);
            }
        });
    </script>
@endsection
