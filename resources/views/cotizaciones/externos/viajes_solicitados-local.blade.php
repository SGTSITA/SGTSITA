@extends('layouts.usuario_externo')

@section('WorkSpace')
    <div class="row gx-5 gx-xl-10">
        <div class="col-sm-12 mb-5 mb-xl-10">
            <div class="card card-flush h-lg-100">
                <div class="card-header">
                    <h3 class="card-title align-items-start flex-column">
                        <span class="card-label fw-bold text-gray-900">Movimientos locales(Burrero)</span>
                    </h3>
                    <div class="card-toolbar">
                        <div>
                            <button class="btn btn-primary btn-sm" data-kt-menu-trigger="click"
                                data-kt-menu-placement="bottom-end" data-kt-menu-overflow="true">
                                Opciones
                                <i class="ki-outline ki-plus fs-1 text-gray-500 me-n1"></i>
                            </button>
                            <!--begin::Menu 2-->
                            <div class="menu menu-sub menu-sub-dropdown menu-column menu-rounded menu-gray-800 menu-state-bg-light-primary fw-semibold w-200px"
                                data-kt-menu="true">
                                <!--begin::Menu item-->
                                <div class="menu-item px-3">
                                    <div class="menu-content fs-6 text-gray-900 fw-bold px-3 py-4">
                                        Acciones rápidas
                                    </div>
                                </div>
                                <!--end::Menu item-->
                                <!--begin::Menu separator-->
                                <div class="separator mb-3 opacity-75"></div>
                                <!--end::Menu separator-->
                                <!--begin::Menu item-->
                                {{--
                                    <div class="menu-item px-3">
                                    <a class="menu-link px-3" onclick="getFilesCFDI()"> Obtener CFDI Carta Porte </a>
                                    </div>
                                --}}
                                @can('cotizaciones-edit')
                                    <div class="menu-item px-3">
                                        <a class="menu-link px-3" onclick="editarViaje()">Editar Viaje</a>
                                    </div>
                                @endcan

                                <div class="menu-item px-3">
                                    <a class="menu-link px-3" onclick="fileManager()">Ver Documentos</a>
                                </div>
                                <div class="menu-item px-3">
                                    <a class="menu-link px-3" onclick="ModalCambiarEstatus()">
                                        Cambiar Estatus
                                    </a>
                                </div>
                                <div class="menu-item px-3">
                                    <a class="menu-link px-3" onclick="cancelarViajeQuestion()">Cancelar Viaje</a>
                                </div>

                                <!--end::Menu item-->

                                <!--div class="menu-item px-3" data-kt-menu-trigger="hover" data-kt-menu-placement="right-start">

                                                                                                                                                                                                                                                                                                                    <a href="#" class="menu-link px-3" data-bs-toggle="modal" data-bs-target="#kt_modal_top_up_wallet">
                                                                                                                                                                                                                                                                                                                      <span class="menu-title">Ver documentos</span>
                                                                                                                                                                                                                                                                                                                      <span class="menu-arrow"></span>
                                                                                                                                                                                                                                                                                                                    </a>


                                                                                                                                                                                                                                                                                                                    <div class="menu-sub menu-sub-dropdown w-175px py-4">

                                                                                                                                                                                                                                                                                                                      <div class="menu-item px-3">
                                                                                                                                                                                                                                                                                                                        <a href="#" class="menu-link px-3"> DODA </a>
                                                                                                                                                                                                                                                                                                                      </div>

                                                                                                                                                                                                                                                                                                                      <div class="menu-item px-3">
                                                                                                                                                                                                                                                                                                                        <a href="#" class="menu-link px-3"> Pre Alta </a>
                                                                                                                                                                                                                                                                                                                      </div>

                                                                                                                                                                                                                                                                                                                      <div class="menu-item px-3">
                                                                                                                                                                                                                                                                                                                        <a href="#" class="menu-link px-3"> Boleta de liberación </a>
                                                                                                                                                                                                                                                                                                                      </div>
                                                                                                                                                                                                                                                                                                                      <div class="menu-item px-3">
                                                                                                                                                                                                                                                                                                                        <a href="#" class="menu-link px-3"> Formato Carta Porte </a>
                                                                                                                                                                                                                                                                                                                      </div>

                                                                                                                                                                                                                                                                                                                    </div>

                                                                                                                                                                                                                                                                                                                  </div-->

                                <!--begin::Menu separator-->
                                <div class="separator mt-3 opacity-75"></div>
                                <div class="menu-item px-3">
                                    <a class="menu-link px-3" onclick="viajeFull()">Viajar en Full</a>
                                </div>
                                <div class="separator mt-3 opacity-75"></div>
                                <div class="menu-item px-3 disabled" id="btnConvertirForaneo">
                                    <a class="menu-link px-3" onclick="convertirForaneo()">Convertir a Foraneo</a>
                                </div>

                                <!--end::Menu separator-->
                                <!--begin::Menu item-->
                                {{--
                                    <div class="menu-item px-3">
                                    <div class="menu-content px-3 py-3">
                                    <button class="btn btn-primary  btn-sm px-4" name="btnDocs" id="btnDocs"
                                    disabled="true"> Agregar documentos </button>
                                    </div>
                                    </div>
                                --}}
                                {{--
                                    <div class="menu-item px-3">
                                    <div class="menu-content px-3 py-3">
                                    <button type="button" class="btn btn-sm btn-success" title="Rastrear contenedor"
                                    id="btnRastreo"><i class="fa fa-shipping-fast"></i> Rastreo</button>
                                    </div>
                                    </div>
                                --}}

                                <!--end::Menu item-->
                            </div>
                            <!--end::Menu 2-->
                            <!--end::Menu-->
                            <!--begin::Wrapper-->
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row mb-6">
                        <div class="col-md-4">
                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="ki-duotone ki-filter fs-2">
                                        <span class="path1"></span>
                                        <span class="path2"></span>
                                    </i>
                                </span>

                                <div class="form-floating flex-grow-1">
                                    <select class="form-select form-select-lg" id="estatus_maniobra" name="estatus_maniobra"
                                        onchange="getContenedoresPendientes(this.value)">
                                        <option value="all">Todos</option>
                                        @foreach ($estatusManiobras as $estatus)
                                            <option value="{{ $estatus->id }}">
                                                {{ $estatus->nombre }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <label class="text-gray-700">Estatus de maniobra</label>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-check form-switch form-check-custom form-check-solid mt-4">
                                <input class="form-check-input" type="checkbox" id="validar_foraneos"
                                    name="validar_planeacion" value="1" checked>
                                <label class="form-check-label fw-semibold text-gray-700" for="validar_foraneos">
                                    Ocultar Foraneos
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="mb-3 d-flex gap-2">
                            <button class="btn btn-sm btn-primary" onclick="toggleColumns()">
                                Columnas
                            </button>

                            <button class="btn btn-sm btn-success" onclick="exportExcel()">
                                Exportar Excel
                            </button>

                            <button class="btn btn-sm btn-danger" onclick="exportPDF()">
                                Exportar PDF
                            </button>
                        </div>
                        <div id="myGrid" class="col-12 ag-theme-quartz mb-6" style="height: 550px"
                            data-name="grid_viajes_solicitados_local"></div>

                        <div class="modal fade" id="kt_modal_top_up_wallet" tabindex="-1" aria-hidden="true">
                            <!--begin::Modal dialog-->
                            <div class="modal-dialog modal-fullscreen p-9">
                                <!--begin::Modal content-->
                                <div class="modal-content modal-rounded">
                                    <!--begin::Modal header-->
                                    <div class="modal-header py-7 d-flex justify-content-between">
                                        <!--begin::Modal title-->
                                        <div class="mb-3">
                                            <!--begin::Title-->
                                            <h3 class="mb-3">Boleta de liberación</h3>
                                            <!--end::Title-->

                                            <!--begin::Description-->
                                            <div class="text-muted fw-semibold fs-5">
                                                Contenedor
                                                <span class="fw-bold link-primary">PPPP0009991</span>
                                                .
                                            </div>
                                            <!--end::Description-->
                                        </div>

                                        <div class="btn btn-sm btn-icon btn-active-color-primary" data-bs-dismiss="modal">
                                            <i class="ki-duotone ki-cross fs-1">
                                                <span class="path1"></span>
                                                <span class="path2"></span>
                                            </i>
                                        </div>
                                    </div>
                                    <div class="modal-body scroll-y m-5"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalSeleccionContenedor" tabindex="-1" aria-labelledby="seleccionContenedorLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-md">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Selecciona un contenedor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">Este viaje es Full. Por favor selecciona cuál deseas editar:</p>
                    <div id="contenedorOpciones" class="list-group">
                        <!-- Aquí se agregan dinámicamente los botones -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    @include('cotizaciones.externos.modal_fileuploader-local')
    @include('cotizaciones.externos.modal-cambio-estatus')

    <div class="modal fade" id="columnsModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">

                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-layout-text-sidebar-reverse me-2"></i>
                        Configurar columnas
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <!-- Acciones -->
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <input type="text" class="form-control form-control-sm w-50" placeholder="Buscar columna..."
                            onkeyup="filterColumns(this.value)" />

                        <div class="btn-group">
                            <button class="btn btn-sm btn-outline-primary" onclick="showAllColumns()">
                                Mostrar todas
                            </button>
                            <button class="btn btn-sm btn-outline-secondary" onclick="hideAllColumns()">
                                Ocultar todas
                            </button>
                        </div>
                    </div>

                    <!-- Lista columnas -->
                    <div id="columnsCheckboxes" class="row g-2" style="max-height: 350px; overflow-y: auto;"></div>

                </div>

                <div class="modal-footer">
                    <button class="btn btn-sm btn-primary" data-bs-dismiss="modal" id="btnAplicarCambios">
                        Aplicar cambios
                    </button>
                </div>

            </div>
        </div>
    </div>
    <style>
        .disabled-link {
            pointer-events: none;
            /* Desactiva los clics */
            color: gray;
            /* Cambia el estilo visual */
            cursor: default;
        }

        .card {
            max-width: 100%;
            overflow-x: hidden;
        }
    </style>
@endsection

@push('javascript')
    <link href="{{ asset('assets/metronic/fileuploader/font/font-fileuploader.css') }}" rel="stylesheet" />
    <link href="{{ asset('assets/metronic/fileuploader/jquery.fileuploader.min.css') }}" media="all"
        rel="stylesheet" />
    <link href="{{ asset('assets/metronic/fileuploader/jquery.fileuploader-theme-dragdrop.css') }}" media="all"
        rel="stylesheet" />
    <script src="{{ asset('assets/metronic/fileuploader/jquery.fileuploader.min.js') }}" type="text/javascript"></script>
    <script
        src="{{ asset('assets/metronic/fileuploader/cotizacion-cliente-externo-local.js') }}?v={{ filemtime(public_path('assets/metronic/fileuploader/cotizacion-cliente-externo-local.js')) }}"
        type="text/javascript"></script>

    <script src="https://cdn.jsdelivr.net/npm/ag-grid-community/dist/ag-grid-community.min.js"></script>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>


    <script
        src="{{ asset('js/sgt/cotizaciones/cotizacion-documentacion-local.js') }}?v={{ filemtime(public_path('js/sgt/cotizaciones/cotizacion-documentacion-local.js')) }}">
    </script>
    <script>
        const btnDocumets = document.querySelectorAll(".btnDocs");
        $(document).ready(() => {
            getContenedoresPendientes('all');

            let filtroEdManiobra = document.getElementById('estatus_maniobra');


            adjuntarDocumentos();
            const chekedForaneos = document.getElementById('validar_foraneos');
            if (chekedForaneos) {
                chekedForaneos.addEventListener('change', function() {
                    const estatus = filtroEdManiobra.value;
                    if (this.checked) {
                        this.value = 1;
                    } else {
                        this.value = 0;
                    }

                    getContenedoresPendientes(estatus);
                });
            }

            const savedState = @json($stateGridColumns);
            /*   console.log('savedState:', savedState);
              console.log('Tipo:', typeof savedState);
              console.log('Es arreglo:', Array.isArray(savedState)); */

            if (Array.isArray(savedState) && savedState.length > 0) {
                apiGrid.applyColumnState({
                    state: savedState,
                    applyOrder: true
                });
            }

        });
    </script>
    <style>
        .rag-red {
            background-color: #cc222244;
        }

        .rag-green {
            background-color: #198754;
        }
    </style>
@endpush
