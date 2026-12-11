@extends('layouts.app')

@section('template_title', 'Auditoría del sistema')

@section('content')
    <style>
        .break-word {
            word-break: break-word;
            white-space: pre-wrap;
            max-width: 250px;

        }
    </style>
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Auditoría del sistema</h5>
                    <p class="text-sm mb-0">Registro de altas, cambios y eliminaciones</p>

                    <div class="row g-2 mb-2 mt-2">
                        <div class="col-md-2">
                            <label class="form-label mb-1">Empresa</label>
                            <select id="filtroEmpresa" class="form-select">
                                <option value="">Todas</option>
                                @foreach ($empresas as $empresa)
                                    <option value="{{ $empresa->id }}">{{ $empresa->id }}-{{ $empresa->nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label mb-1">Módulo / Entidad</label>
                            <select id="filtroModulo" class="form-select select2" multiple="multiple"
                                data-placeholder="Todos los módulos">
                                @if (isset($modulosAgrupados))
                                    @foreach ($modulosAgrupados as $categoria => $modulos)
                                        <optgroup label="{{ $categoria }}">
                                            @foreach ($modulos as $clave => $etiqueta)
                                                <option value="{{ $clave }}">{{ $etiqueta }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endforeach
                                @endif
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label mb-1">Campo modificado</label>
                            <input type="text" id="filtroCampoModificado" class="form-control"
                                list="camposAuditoriaSugeridos" placeholder="Ej: tipo_viaje_seleccion">
                            <datalist id="camposAuditoriaSugeridos">
                                <option value="tipo_viaje_seleccion"></option>
                                <option value="estatus"></option>
                                <option value="estatus_maniobra_id"></option>
                                <option value="en_patio"></option>
                                <option value="litros_diesel"></option>
                                <option value="precio_viaje"></option>
                                <option value="id_proveedor"></option>
                                <option value="id_empresa"></option>
                            </datalist>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">Rango de fechas <small class="text-muted">(se ignora al buscar
                                    contenedores)</small></label>
                            <input type="text" id="auditoriaRange" class="form-control"
                                placeholder="Selecciona un rango">
                        </div>
                    </div>

                    <div class="row g-2 mb-3 align-items-end">
                        <div class="col-md-8">
                            <label class="form-label mb-1">Contenedores / Referencias <small class="text-muted">(uno o
                                    varios separados por coma, espacio o salto de línea — busca sin límite de
                                    fechas)</small></label>
                            <textarea id="contenedor" class="form-control" rows="2" placeholder="Ej: ISZ24, ISZ25, IS491, S508, ZVD30..."></textarea>
                        </div>
                        <div class="col-md-4 d-flex gap-2">
                            <button class="btn btn-primary flex-fill mb-0" id="btnBuscar">
                                Buscar
                            </button>
                            <button class="btn btn-success flex-fill mb-0" id="btnExportarExcel" type="button"
                                title="Exportar resultados filtrados a Excel">
                                Exportar Excel
                            </button>
                            <button class="btn btn-outline-secondary mb-0" id="btnLimpiarFiltros" type="button"
                                title="Limpiar filtros">
                                Limpiar
                            </button>
                        </div>
                    </div>
                </div>


                <div class="card-body">
                    <div id="auditoriaGrid" class="ag-theme-quartz" style="height: 600px;"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalAuditoria" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Detalle de Auditoría</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="auditoriaDetalle"></div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    <script src="{{ asset('assets/vendor/select2/dist/js/select2.min.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/ag-grid-community/dist/ag-grid-community.min.js"></script>

    <script>
        let gridApi;
        let fechaInicio = null;
        let fechaFin = null;

        $(document).ready(function() {
            if ($.fn.select2) {
                $('#filtroModulo').select2({
                    placeholder: 'Todos los módulos',
                    allowClear: true,
                    width: '100%'
                });
            }
        });

        const hoy = moment();
        const hace15Dias = moment().subtract(15, 'days');

        initSgtDateRange('#auditoriaRange', {
            startDate: hace15Dias,
            endDate: hoy,
            autoUpdateInput: false,
            opens: 'left'
        }, function(start, end) {
            fechaInicio = start.format('YYYY-MM-DD');
            fechaFin = end.format('YYYY-MM-DD');

            $('#auditoriaRange').val(
                `${fechaInicio} AL ${fechaFin}`
            );

            cargarDatos();
        });

        document.getElementById('btnBuscar').addEventListener('click', function() {
            cargarDatos();
        });

        document.getElementById('btnLimpiarFiltros').addEventListener('click', function() {
            document.getElementById('contenedor').value = '';
            document.getElementById('filtroCampoModificado').value = '';
            document.getElementById('filtroEmpresa').value = '';
            document.getElementById('auditoriaRange').value = '';
            fechaInicio = null;
            fechaFin = null;
            if (window.jQuery && $('#filtroModulo').length) {
                $('#filtroModulo').val(null).trigger('change');
            }
            if (gridApi) {
                gridApi.setGridOption('rowData', []);
            }
        });

        document.getElementById('contenedor').addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && (e.ctrlKey || !e.shiftKey)) {
                e.preventDefault();
                cargarDatos();
            }
        });

        document.getElementById('filtroCampoModificado').addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                cargarDatos();
            }
        });

        function buildAuditoriaParams(page = 1) {
            const params = new URLSearchParams({
                page
            });

            const contenedor = (document.getElementById('contenedor').value || '').trim();
            if (contenedor) {
                params.append('referencia', contenedor);
            } else if (fechaInicio && fechaFin) {
                params.append('fecha_inicio', fechaInicio);
                params.append('fecha_fin', fechaFin);
            }

            const campoModificado = (document.getElementById('filtroCampoModificado').value || '').trim();
            if (campoModificado) {
                params.append('campo_modificado', campoModificado);
            }

            const empresaId = document.getElementById('filtroEmpresa').value;
            if (empresaId) {
                params.append('empresa_id', empresaId);
            }

            const modulos = $('#filtroModulo').val();
            if (modulos) {
                if (Array.isArray(modulos)) {
                    modulos.forEach(m => {
                        if (m) params.append('modulos[]', m);
                    });
                } else if (modulos.trim()) {
                    params.append('modulo', modulos);
                }
            }

            return params;
        }

        document.getElementById('btnExportarExcel').addEventListener('click', function() {
            const params = buildAuditoriaParams(1);
            window.location.href = `/admin/auditoria-data/export-excel?${params.toString()}`;
        });

        function cargarDatos(page = 1) {
            const params = buildAuditoriaParams(page);

            fetch(`/admin/auditoria-data/inicial?${params}`)
                .then(r => r.json())
                .then(resp => {
                    gridApi.setGridOption('rowData', resp);
                })
                .catch(err => {
                    console.error(err);
                    alert('Error al cargar auditoría');
                });
        }



        const columnDefs = [{
                headerName: 'Fecha',
                field: 'created_at_local'
            },
            {
                headerName: 'Usuario',
                valueGetter: p => p.data.user?.name ?? 'Sistema'
            },
            {
                headerName: 'Empresa',
                valueGetter: p => p.data.empresa?.nombre ?? 'Sistema'
            },
            {
                headerName: 'Modelo',
                field: 'model',
                valueGetter: p => p.data.modelo_label || p.data.model
            },
            {
                headerName: 'ID Modelo',
                field: 'model_id'
            },
            {
                headerName: 'Referencia',
                field: 'referencia'
            },
            {
                headerName: 'Campos modificados',
                field: 'campos_modificados'
            },
            {
                headerName: 'Acción',
                field: 'action',
                cellRenderer: p => {
                    const map = {
                        created: 'success',
                        updated: 'warning',
                        deleted: 'danger'
                    };
                    const color = map[p.value] ?? 'info';
                    return `<span class="badge bg-${color}">${p.value.toUpperCase()}</span>`;
                }
            },
            {
                headerName: 'IP',
                field: 'ip'
            },
            {
                headerName: 'Detalle',
                cellRenderer: p => `
            <button class="btn btn-sm btn-primary" onclick="verAuditoria(${p.data.id})">
                Ver
            </button>
        `
            }
        ];



        const gridOptions = {
            columnDefs,
            pagination: true,
            paginationPageSize: 100,
            defaultColDef: {
                resizable: true,
                sortable: true,
                filter: true
            },
            onGridReady: params => {
                gridApi = params.api;
                // cargarDatos(); // carga inicial ya no porque mejor por filtro
            }
        };

        document.addEventListener('DOMContentLoaded', () => {
            agGrid.createGrid(document.querySelector('#auditoriaGrid'), gridOptions);
        });

        function getColor(action) {
            return {
                created: 'success',
                updated: 'warning',
                deleted: 'danger'
            } [action] || 'secondary';
        }

        function formatValue(val) {
            if (val === null || val === undefined || val === '') return '<i class="text-muted">—</i>';

            if (typeof val === 'object') {
                return `<pre>${JSON.stringify(val, null, 2)}</pre>`;
            }

            return val;
        }

        function formatField(field) {
            return field
                .replace(/_/g, ' ')
                .replace(/\b\w/g, l => l.toUpperCase());
        }

        function togglePayload() {
            const el = document.getElementById('payloadBox');
            el.style.display = el.style.display === 'none' ? 'block' : 'none';
        }



        function verAuditoria(id) {
            fetch(`/admin/auditoria/${id}`)
                .then(r => r.json())
                .then(data => {
                    renderDetalle(data);
                    new bootstrap.Modal('#modalAuditoria').show();
                });
        }

        function renderDetalle(data) {

            let html = `
<div class="mb-3">
    <div class="row g-2 small">

        <div class="col-md-4">
            <b>Acción:</b>
            <span class="badge bg-${getColor(data.accion)}">
                ${data.accion.toUpperCase()}
            </span>
        </div>

        <div class="col-md-4">
            <b>Modelo:</b> ${data.modelo_label || data.modelo} #${data.modelo_id}
        </div>

        <div class="col-md-4">
            <b>Fecha:</b> ${data.fecha}
        </div>

        <div class="col-md-4">
            <b>Usuario:</b> ${data.usuario}
        </div>

        <div class="col-md-4">
            <b>Correo:</b> ${data.correo}
        </div>

        <div class="col-md-4">
            <b>Empresa:</b> ${data.empresa ?? 'N/A'}
        </div>

        <div class="col-md-12">
            <b>Referencia:</b> ${data.referencia ?? 'N/A'}
        </div>

    </div>
</div>
<div class="form-check mb-2">
    <input class="form-check-input" type="checkbox" id="soloCambios">
    <label class="form-check-label" for="soloCambios">
        Mostrar solo cambios
    </label>
</div>

    <div class = "table-responsive" >
        <table class = "table table-bordered table-sm align-middle"  id="tablaAuditoria">
            <thead class = "table-light" >
                <tr>
                    <th style = "width:25%" > Campo </th>
                    <th style = "width:35%" > Antes </th>
                    <th style = "width:35%" > Después </th>
                </tr>
            </thead>
        <tbody>
                `;

            const keys = new Set([
                ...Object.keys(data.old || {}),
                ...Object.keys(data.new || {})
            ]);

            keys.forEach(key => {

                const oldVal = formatValue(data.old?.[key]);
                const newVal = formatValue(data.new?.[key]);

                const changed = oldVal !== newVal;

                html += `
            <tr class="${changed ? 'table-warning' : ''}">
                <td><b>${formatField(key)}</b></td>
              <td class="text-danger text-wrap break-word">${oldVal}</td>
<td class="text-success text-wrap break-word">${newVal}</td>
            </tr>
        `;
            });

            html += '</tbody></table></div>';


            const tienePayload = data.request_payload &&
                typeof data.request_payload === 'object' &&
                Object.keys(data.request_payload).length > 0;

            if (tienePayload) {
                html += `
            <hr>
            <button class="btn btn-sm btn-outline-secondary mb-2" onclick="togglePayload()">
                Ver request
            </button>
            <pre id="payloadBox" style="display:none;max-height:300px;overflow:auto;background:#111;color:#0f0;padding:10px;">
${JSON.stringify(data.request_payload, null, 2)}
            </pre>
        `;
            }


            html += `
<a href="/admin/auditoria/${data.id}/pdf" target="_blank"
   class="btn btn-danger btn-sm">
   Descargar PDF
</a>`;

            if (tienePayload) {
                html += `
<a href="/admin/auditoria/${data.id}/pdf?payload=1" target="_blank"
   class="btn btn-secondary btn-sm">
   PDF con payload
</a>`;
            }

            document.getElementById('auditoriaDetalle').innerHTML = html;
        }

        $(document).on('change', '#soloCambios', function() {

            const soloCambios = $(this).is(':checked');

            $('#tablaAuditoria tbody tr').each(function() {

                const esCambio = $(this).hasClass('table-warning');

                if (soloCambios) {
                    $(this).toggle(esCambio);
                } else {
                    $(this).show();
                }

            });
        });
    </script>
@endpush
