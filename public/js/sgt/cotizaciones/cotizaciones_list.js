const localeText = {
    page: "Página",
    more: "Más",
    to: "a",
    of: "de",
    next: "Siguiente",
    last: "Último",
    first: "Primero",
    previous: "Anterior",
    loadingOoo: "Cargando...",
    selectAll: "Seleccionar todo",
    searchOoo: "Buscar...",
    blanks: "Vacíos",
    filterOoo: "Filtrar...",
    applyFilter: "Aplicar filtro...",
    equals: "Igual",
    notEqual: "Distinto",
    lessThan: "Menor que",
    greaterThan: "Mayor que",
    contains: "Contiene",
    notContains: "No contiene",
    startsWith: "Empieza con",
    endsWith: "Termina con",
    andCondition: "Y",
    orCondition: "O",
    group: "Grupo",
    columns: "Columnas",
    filters: "Filtros",
    pivotMode: "Modo Pivote",
    groups: "Grupos",
    values: "Valores",
    noRowsToShow: "Sin filas para mostrar",
    pinColumn: "Fijar columna",
    autosizeThiscolumn: "Ajustar columna",
    copy: "Copiar",
    resetColumns: "Restablecer columnas",
    blank: "Vacíos",
    notBlank: "No Vacíos",
    paginationPageSize: "Registros por página",
};

const btnFull = document.querySelector("#btnFull");
const btnCancelarFull = document.querySelector("#btnCancelarFull");

function abrirMapaEnNuevaPestana(contenedor, tipoS) {
    //const url = `/mapa-comparacion?latitud=${latitud}&longitud=${longitud}&latitud_seguimiento=${latitud_seguimiento}&longitud_seguimiento=${longitud_seguimiento}&contenedor=${contenedor}`;
    const url = `/coordenadas/mapa_rastreo?contenedor=${contenedor}&tipoS=${encodeURIComponent(tipoS)}`;
    window.open(url, "_blank");
}

function copiarTextoAlPortapapeles(event, texto) {
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    if (!texto) return;
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(texto).then(() => {
            if (typeof toastr !== "undefined") {
                toastr.success(`Copiado: ${texto}`, "Portapapeles");
            }
        }).catch(() => {
            copiarFallback(texto);
        });
    } else {
        copiarFallback(texto);
    }
}

function copiarFallback(texto) {
    const input = document.createElement("input");
    input.value = texto;
    document.body.appendChild(input);
    input.select();
    try {
        document.execCommand("copy");
        if (typeof toastr !== "undefined") {
            toastr.success(`Copiado: ${texto}`, "Portapapeles");
        }
    } catch (e) {
        console.error("Error al copiar texto", e);
    }
    document.body.removeChild(input);
}
window.copiarTextoAlPortapapeles = copiarTextoAlPortapapeles;
document.addEventListener("DOMContentLoaded", function () {
    let gridApi;
    let currentTab = "planeadas";
    let currentRequestId = 0;
    let activeAbortController = null;

    const tabs = document.querySelectorAll("#cotTabs .nav-link");

    tabs.forEach((tab) => {
        tab.addEventListener("click", function () {
            tabs.forEach((t) => t.classList.remove("active"));
            this.classList.add("active");
            currentTab = this.getAttribute("data-status");
            if (btnFull)
                btnFull.disabled =
                    currentTab == "en_espera" || currentTab == "aprobadas"
                        ? false
                        : true;

            getCotizacionesList();
        });
    });

    const columnDefs = [
        { headerCheckboxSelection: true, checkboxSelection: true, width: 30 },
        {
            headerName: "No",
            field: "id",
            sortable: true,
            filter: true,
            hide: true,
        },
        {
            headerName: "Tipo Viaje",
            field: "tipo",
            sortable: true,
            filter: true,
            hide: true,
        },
        {
            headerName: "Cliente",
            field: "cliente",
            sortable: true,
            filter: true,
            minWidth: 150,
        },
        {
            headerName: "# Contenedor",
            field: "contenedor",
            sortable: true,
            filter: true,
            width: 230,
            minWidth: 215,
            autoHeight: true,
            wrapText: true,
            cellRenderer: (params) => {
                if (!params.value) return '';
                const raw = String(params.value).trim();
                const escaped = raw.replace(/\\/g, "\\\\").replace(/'/g, "\\'");
                const esFull = params.data && params.data.tipo === "Full";
                const displayHtml = esFull
                    ? raw.split(/\s+/).filter(Boolean).join("<br>")
                    : raw;
                return `
                    <div class="d-flex align-items-center justify-content-between w-100 py-1" style="gap: 6px; overflow: hidden;">
                        <span class="fw-semibold" style="flex: 1 1 auto; min-width: 0; white-space: normal; overflow-wrap: anywhere; line-height: 1.35;">${displayHtml}</span>
                        <button type="button" class="btn btn-xs btn-link text-primary p-0 m-0 border-0 flex-shrink-0" 
                                onclick="copiarTextoAlPortapapeles(event, '${escaped}')" 
                                title="Copiar contenedor">
                            <i class="fa fa-copy"></i>
                        </button>
                    </div>
                `;
            },
            cellStyle: (params) => {
                const styles = {
                    "white-space": "normal",
                    "line-height": "1.35",
                    "display": "flex",
                    "align-items": "center",
                    "overflow": "hidden",
                };

                // Si la cotización es tipo "Full", aplicar fondo
                if (params.data && params.data.tipo === "Full") {
                    styles["background-color"] = "#ffe5b4";
                }

                return styles;
            },
        },
        {
            headerName: "Origen",
            field: "origen",
            sortable: true,
            filter: true,
            minWidth: 150,
        },
        {
            headerName: "Destino",
            field: "destino",
            sortable: true,
            filter: true,
            minWidth: 150,
        },
        ...(window.canVerProveedorSeguimiento ? [{
            headerName: "Proveedor",
            field: "proveedor",
            sortable: true,
            filter: true,
            minWidth: 160,
        }] : []),

        {
            headerName: "Estatus",
            field: "estatus",
            minWidth: 180,
            cellRenderer: function (params) {
                let color = "secondary";
                if (params.data.estatus === "Aprobada") color = "success";
                else if (params.data.estatus === "Cancelada") color = "danger";
                else if (params.data.estatus === "Pendiente") color = "warning";

                return `
                    <button class="btn btn-sm btn-outline-${color}" onclick="abrirCambioEstatus(${params.data.id})" title="Cambiar estatus">
                        <i class="fa fa-sync-alt me-1"></i> ${params.data.estatus}
                    </button>
                `;
            },
        },
        {
            headerName: "Coordenadas",
            field: "coordenadas",
            minWidth: 180,
            sortable: false,
            filter: false,
            cellRenderer: function (params) {
                return `
                    <button class="btn btn-sm btn-outline-info"
                    onclick="abrirModalCoordenadas(${params.data.id},${params.data.id_asignacion})"
                     title="Compartir coordenadas">
                     <i class="fa fa-map-marker-alt"></i> Compartir
                     </button>

                    `;
            },
        },
        {
            headerName: "Rastrear",
            field: "Rastrear",
            minWidth: 180,
            sortable: false,
            filter: false,
            cellRenderer: function (params) {
                let tipos = "Seguimiento: ";

                return `
                    <button class="btn btn-sm btn-success"
                    onclick="abrirMapaEnNuevaPestana('${params.data.contenedor}','${tipos}')"
                     title="Rastrear contenedor">
                     <i class="fa fa-shipping-fast"></i> Rastreo
                     </button>

                    `;
            },
        },
        {
            headerName: "Acciones",
            field: "acciones",
            minWidth: 500,
            cellRenderer: function (params) {
                let acciones = "";

                if (currentTab === "planeadas") {
                    acciones = `
                        <a href="${params.data.edit_url}" class="btn btn-sm btn-outline-secondary" title="Editar">
                            <i class="fa fa-edit"></i>
                        </a>
                        <button class="btn btn-sm btn-outline-primary" onclick="abrirCambioEmpresa(${params.data.id}, ${params.data.estatus_planeacion || 0}, '${params.data.coordenadas || ""}')" title="Cambiar Empresa">
                            <i class="fa fa-exchange-alt"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-warning" onclick="abrirDocumentos(${params.data.id})" title="Ver Documentos">
                            <i class="fa fa-folder"></i>
                        </button>
                        ${
                            params.data.tipo_asignacion === "Propio"
                                ? `
                            <button class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#cambioModal${params.data.id}" title="Asignación: Propio">
                                Propio
                            </button>
                        `
                                : `
                            <button class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#cambioModal${params.data.id}" title="Asignación: Subcontratado">
                                Sub.
                            </button>
                        `
                        }`;
                } else if (currentTab === "finalizadas") {
                    acciones = `
                    <a href="${params.data.edit_url}" class="btn btn-sm btn-outline-secondary" title="Editar">
                            <i class="fa fa-edit"></i>
                        </a>
                        <button class="btn btn-sm btn-outline-primary" onclick="descargarPDF(${params.data.id})" title="Descargar PDF">
                            <i class="fa fa-file-pdf"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-info" onclick="abrirDocumentos(${params.data.id})" title="Ver Documentos">
                            <i class="fa fa-folder"></i>
                        </button>
                    `;
                } else if (currentTab === "en_espera") {
                    acciones = `
                        <a href="${params.data.edit_url}" class="btn btn-sm btn-outline-secondary" title="Editar">
                            <i class="fa fa-edit"></i>
                        </a>
                        <button class="btn btn-sm btn-outline-info" onclick="abrirDocumentos(${params.data.id})" title="Ver Documentos">
                            <i class="fa fa-folder"></i>
                        </button>

                    `;
                } else if (currentTab === "aprobadas") {
                    acciones = `
                     <a href="${params.data.edit_url}" class="btn btn-sm btn-outline-secondary" title="Editar">
                            <i class="fa fa-edit"></i>
                        </a>
                        <button class="btn btn-sm btn-outline-primary" onclick="abrirCambioEmpresa(${params.data.id}, ${params.data.estatus_planeacion || 0}, '${params.data.coordenadas || ""}')" title="Cambiar Empresa">
                            <i class="fa fa-exchange-alt"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-info" onclick="abrirDocumentos(${params.data.id})" title="Ver Documentos">
                            <i class="fa fa-folder"></i>
                        </button>

                    `;
                } else if (currentTab === "canceladas") {
                    acciones = `
    <button class="btn btn-sm btn-outline-warning" onclick="abrirDocumentos(${params.data.id})" title="Ver Documentos">
    <i class="fa fa-folder"></i>
    </button>

                    `;
                }

                return acciones;
            },
        },
    ];

    const gridOptions = {
        columnDefs: columnDefs,
        domLayout: "autoHeight",
        pagination: true,
        paginationPageSize: 10,
        paginationPageSizeSelector: [10, 50, 100],
        rowSelection: "multiple",
        enableCellTextSelection: true,
        ensureDomOrder: true,
        defaultColDef: {
            resizable: true,
            flex: 1,
        },
        localeText: localeText,
        onRowSelected: (event) => {
            seleccionarContenedor();
        },
    };

    const myGridElement = document.querySelector("#myGrid");
    gridApi = agGrid.createGrid(myGridElement, gridOptions);

    function getCotizacionesList() {
        const overlay = document.getElementById("gridLoadingOverlay");
        if (overlay) overlay.style.display = "flex";

        // Cancelar petición anterior si todavía está pendiente
        if (activeAbortController) {
            activeAbortController.abort();
        }
        activeAbortController = new AbortController();
        const signal = activeAbortController.signal;

        const requestId = ++currentRequestId;
        const requestedTab = currentTab;

        let url = "/cotizaciones/list";
        if (requestedTab === "finalizadas") url = "/cotizaciones/finalizadas";
        if (requestedTab === "en_espera") url = "/cotizaciones/espera";
        if (requestedTab === "aprobadas") url = "/cotizaciones/aprobadas";
        if (requestedTab === "canceladas") url = "/cotizaciones/canceladas";

        if (gridApi) {
            gridApi.setGridOption("rowData", []);
        }

        fetch(url, { signal })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(
                        `Error en la petición: ${response.status} ${response.statusText}`,
                    );
                }
                return response.json();
            })
            .then((data) => {
                // Solo aplicar datos si esta respuesta pertenece a la última petición
                // y el usuario continúa en la misma pestaña
                if (
                    requestId === currentRequestId &&
                    currentTab === requestedTab
                ) {
                    if (gridApi) {
                        gridApi.setGridOption("rowData", data.list || []);
                    }
                }
            })
            .catch((error) => {
                if (error.name === "AbortError") {
                    // Petición cancelada intencionalmente por cambio de pestaña; ignorar
                    return;
                }
                console.error(
                    "❌ Error al obtener la lista de cotizaciones:",
                    error,
                );
            })
            .finally(() => {
                // Solo ocultar el spinner si esta petición sigue siendo la última vigente
                if (requestId === currentRequestId) {
                    if (overlay) overlay.style.display = "none";
                    activeAbortController = null;
                }
            });
    }

    window.getCotizacionesList = getCotizacionesList;
    getCotizacionesList();

    const botonAbrirModal = document.getElementById("abrirModalBtn");

    const txtOperador = document.querySelector("#txtOperador");
    const txtTelefono = document.querySelector("#txtTelefono");
    const txtNumUnidad = document.querySelector("#txtNumUnidad");
    const txtPlacas = document.querySelector("#txtPlacas");
    const txtSerie = document.querySelector("#txtSerie");
    const txtImei = document.querySelector("#txtImei");
    const txtNumChasisA = document.querySelector("#txtNumChasisA");
    const txtPlacasA = document.querySelector("#txtPlacasA");
    const txtImeiChasisA = document.querySelector("#txtImeiChasisA");

    const txtNumChasisB = document.querySelector("#txtNumChasisB");
    const txtPlacasB = document.querySelector("#txtPlacasB");
    const txtImeiChasisB = document.querySelector("#txtImeiChasisB");

    const dtpFechaSalida = document.querySelector("#txtFechaInicio");
    const dtpFechaEntrega = document.querySelector("#txtFechaFinal");

    const btnPlanear = document.querySelector("#btnPlanearViaje");
    const seccionPlanearViaje = document.querySelector(
        "#seccionProgramarViaje",
    );

    let modalElement = "viajeModal";

    const modalEl = document.getElementById(modalElement);
    let modal1 = bootstrap.Modal.getInstance(modalEl);

    if (botonAbrirModal) {
        botonAbrirModal.addEventListener("click", () => {
            let seleccion = gridApi.getSelectedRows();
            if (seleccion.length == 0) {
                Swal.fire(
                    "Seleccion",
                    "Tiene que seleccionar 1 contenendor para esta opcion( + Planear Viaje)",
                    "warning",
                );
                return false;
            }
            if (seleccion.length > 1) {
                Swal.fire(
                    "Seleccion",
                    "No se puede seleccionar dos contenendores para planear , marque solo 1 contenedor ( + Planear Viaje)",
                    "warning",
                );
                return false;
            }

            // Limpiar datos previos del modal para evitar que se arrastren a viajes sin asignación
            if (typeof window.limpiarModalViaje === "function") {
                window.limpiarModalViaje();
            }

            const card = document.getElementById("cardGpsMapa");
            if (card) card.classList.add("d-none");

            btnPlanear.classList.add("d-none");
            if (seccionPlanearViaje) seccionPlanearViaje.classList.remove("d-none");
            let statusViaje = "";
            let planeacionEstatus = 0;
            if (seleccion.length == 1) {
                document.getElementById("numeroContenedor").textContent =
                    seleccion[0].contenedor;
                document.getElementById("txtTipoViaje").value =
                    seleccion[0].tipo;
                document.getElementById("origenViaje").textContent =
                    seleccion[0].origen;
                document.getElementById("destinoViaje").textContent =
                    seleccion[0].destino;
                statusViaje = seleccion[0].estatus;

                document.getElementById("estatusViaje").textContent =
                    statusViaje;
            }

            let _token = document
                .querySelector('meta[name="csrf-token"]')
                .getAttribute("content");
            let idContenedor = seleccion[0].id;
            localStorage.setItem("idContenedor", idContenedor);
            localStorage.setItem("numContenedor", seleccion[0].contenedor);

            let payload = { _token, idContenedor };

            $.ajax({
                url: "/mep/viajes/consulta-asignacion",
                type: "post",
                data: payload,
                beforeSend: () => {},
                success: async (response) => {
                    if (
                        response &&
                        Array.isArray(response) &&
                        response.length > 0
                    ) {
                        const data = response[0];
                        planeacionEstatus =
                            data.contenedor?.cotizacion?.estatus_planeacion ??
                            0;
                        const cotEstatus =
                            data.contenedor?.cotizacion?.estatus ?? statusViaje;
                        statusViaje = cotEstatus;

                        document.getElementById("estatusViaje").textContent =
                            planeacionEstatus == 1 ? "Planeada" : statusViaje;

                        // ----- OPERADOR -----
                        txtOperador.value = data.operador?.nombre ?? "";
                        txtOperador.dataset.mepOperador =
                            data.operador?.id ?? "0";
                        txtTelefono.value = data.operador?.telefono ?? "";

                        // Helper para asegurar opción de equipo y actualizar visualmente Select2 sin disparar limpieza destructiva
                        const setEquipoAsignado = (selectEl, equipo) => {
                            if (!selectEl || !equipo) return;
                            const idEquipo = equipo.id_equipo ?? "";
                            const unitId = equipo.id ?? "0";

                            let opt = Array.from(selectEl.options).find(
                                (o) => String(o.value) === String(idEquipo),
                            );
                            if (!opt && idEquipo) {
                                opt = document.createElement("option");
                                opt.value = idEquipo;
                                opt.textContent = `${idEquipo} ${equipo.placas ? "(" + equipo.placas + ")" : ""}`;
                                opt.dataset.unitId = unitId;
                                selectEl.appendChild(opt);
                            } else if (opt) {
                                opt.dataset.unitId = unitId;
                            }

                            selectEl.value = idEquipo;
                            selectEl.dataset.mepUnidad = unitId;

                            if (
                                typeof jQuery !== "undefined" &&
                                typeof jQuery.fn.select2 !== "undefined"
                            ) {
                                jQuery(selectEl)
                                    .val(idEquipo)
                                    .trigger("change.select2");
                            }
                        };

                        // Helper para asegurar opción de GPS en el select
                        const setGpsAsignado = (
                            selectGpsId,
                            gpsId,
                            gpsNombre,
                        ) => {
                            const selectGps =
                                document.getElementById(selectGpsId);
                            if (!selectGps) return;
                            if (gpsId) {
                                let opt = Array.from(selectGps.options).find(
                                    (o) => String(o.value) === String(gpsId),
                                );
                                if (!opt) {
                                    opt = document.createElement("option");
                                    opt.value = gpsId;
                                    opt.textContent =
                                        gpsNombre || `GPS ${gpsId}`;
                                    selectGps.appendChild(opt);
                                }
                                selectGps.value = gpsId;
                            } else {
                                selectGps.selectedIndex = 0;
                            }
                        };

                        // ----- CAMIÓN -----
                        setEquipoAsignado(txtNumUnidad, data.camion);
                        txtPlacas.value = data.camion?.placas ?? "";
                        txtSerie.value = data.camion?.num_serie ?? "";
                        txtImei.value = data.camion?.imei ?? "";
                        setGpsAsignado(
                            "selectGPS",
                            data.camion?.gps_company_id,
                            data.camion?.gps?.nombre,
                        );

                        // ----- CHASIS A -----
                        setEquipoAsignado(txtNumChasisA, data.chasis);
                        txtPlacasA.value = data.chasis?.placas ?? "";
                        if (document.getElementById("txtSerieChasisA")) {
                            document.getElementById("txtSerieChasisA").value =
                                data.chasis?.num_serie ?? "";
                        }
                        txtImeiChasisA.value = data.chasis?.imei ?? "";
                        setGpsAsignado(
                            "selectChasisAGPS",
                            data.chasis?.gps_company_id,
                            data.chasis?.gps?.nombre,
                        );

                        // ----- CHASIS B -----
                        setEquipoAsignado(txtNumChasisB, data.chasis2);
                        txtPlacasB.value = data.chasis2?.placas ?? "";
                        if (document.getElementById("txtSerieChasisB")) {
                            document.getElementById("txtSerieChasisB").value =
                                data.chasis2?.num_serie ?? "";
                        }
                        txtImeiChasisB.value = data.chasis2?.imei ?? "";
                        setGpsAsignado(
                            "selectChasisBGPS",
                            data.chasis2?.gps_company_id,
                            data.chasis2?.gps?.nombre,
                        );

                        // Botones actualizar GPS
                        const btnActUnidad = document.getElementById(
                            "btnActualizarGPSUnidad",
                        );
                        if (btnActUnidad) {
                            btnActUnidad.style.display =
                                data.camion?.imei && data.camion?.gps_company_id
                                    ? "inline-block"
                                    : "none";
                        }
                        const btnActChasisA = document.getElementById(
                            "btnActualizarGPSChasisA",
                        );
                        if (btnActChasisA) {
                            btnActChasisA.style.display =
                                data.chasis?.imei && data.chasis?.gps_company_id
                                    ? "inline-block"
                                    : "none";
                        }
                        const btnActChasisB = document.getElementById(
                            "btnActualizarGPSChasisB",
                        );
                        if (btnActChasisB) {
                            btnActChasisB.style.display =
                                data.chasis2?.imei &&
                                data.chasis2?.gps_company_id
                                    ? "inline-block"
                                    : "none";
                        }

                        // Helper para parsear fecha (SQL YYYY-MM-DD..., ISO o DD/MM/YYYY) a Date
                        const parsearFechaParaFlatpickr = (fechaStr) => {
                            if (!fechaStr) return null;
                            if (fechaStr instanceof Date) return fechaStr;
                            const str = String(fechaStr).trim();

                            const matchIso = str.match(/^(\d{4})-(\d{2})-(\d{2})/);
                            if (matchIso) {
                                return new Date(
                                    parseInt(matchIso[1], 10),
                                    parseInt(matchIso[2], 10) - 1,
                                    parseInt(matchIso[3], 10),
                                );
                            }

                            const matchDmy = str.match(/^(\d{2})\/(\d{2})\/(\d{4})/);
                            if (matchDmy) {
                                return new Date(
                                    parseInt(matchDmy[3], 10),
                                    parseInt(matchDmy[2], 10) - 1,
                                    parseInt(matchDmy[1], 10),
                                );
                            }

                            const d = new Date(str);
                            return isNaN(d.getTime()) ? null : d;
                        };

                        //FECHAS
                        if (data.fecha_inicio) {
                            const dInicio = parsearFechaParaFlatpickr(data.fecha_inicio);
                            if (dInicio && dtpFechaSalida._flatpickr) {
                                dtpFechaSalida._flatpickr.setDate(dInicio, true);
                            } else if (dInicio) {
                                const dia = String(dInicio.getDate()).padStart(2, "0");
                                const mes = String(dInicio.getMonth() + 1).padStart(2, "0");
                                dtpFechaSalida.value = `${dia}/${mes}/${dInicio.getFullYear()}`;
                            } else {
                                dtpFechaSalida.value = data.fecha_inicio;
                            }
                        } else {
                            if (dtpFechaSalida._flatpickr) dtpFechaSalida._flatpickr.clear();
                            dtpFechaSalida.value = "";
                        }

                        if (data.fecha_fin) {
                            const dFin = parsearFechaParaFlatpickr(data.fecha_fin);
                            if (dFin && dtpFechaEntrega._flatpickr) {
                                dtpFechaEntrega._flatpickr.setDate(dFin, true);
                            } else if (dFin) {
                                const dia = String(dFin.getDate()).padStart(2, "0");
                                const mes = String(dFin.getMonth() + 1).padStart(2, "0");
                                dtpFechaEntrega.value = `${dia}/${mes}/${dFin.getFullYear()}`;
                            } else {
                                dtpFechaEntrega.value = data.fecha_fin;
                            }
                        } else {
                            if (dtpFechaEntrega._flatpickr) dtpFechaEntrega._flatpickr.clear();
                            dtpFechaEntrega.value = "";
                        }

                        const puedePlanear =
                            statusViaje === "Aprobada" ||
                            statusViaje === "Planeada" ||
                            statusViaje === "Planeado" ||
                            planeacionEstatus == 1;

                        if (puedePlanear) {
                            btnPlanear.classList.remove("d-none");
                        } else {
                            btnPlanear.classList.add("d-none");
                        }
                        if (seccionPlanearViaje) seccionPlanearViaje.classList.remove("d-none");

                        const equipoIdUnidad =
                            data.camion?.id || data.id_camion;
                        const equipoIdChasisA =
                            data.chasis?.id || data.id_chasis;
                        const equipoIdChasisB =
                            data.chasis2?.id || data.id_chasis2;

                        await Promise.all([
                            validarConexionGPS(
                                "Unidad",
                                data.camion?.imei,
                                data.camion?.gps_company_id,
                                equipoIdUnidad ? [equipoIdUnidad] : [],
                            ),

                            validarConexionGPS(
                                "ChasisA",
                                data.chasis?.imei,
                                data.chasis?.gps_company_id,
                                equipoIdChasisA ? [equipoIdChasisA] : [],
                            ),

                            validarConexionGPS(
                                "ChasisB",
                                data.chasis2?.imei,
                                data.chasis2?.gps_company_id,
                                equipoIdChasisB ? [equipoIdChasisB] : [],
                            ),
                        ]);

                        actualizarDistanciaEquipos();
                    } else {
                        // Viaje sin asignación previa: el formulario permanece limpio
                        const puedePlanear =
                            statusViaje === "Aprobada" ||
                            statusViaje === "Planeada" ||
                            statusViaje === "Planeado";

                        if (puedePlanear) {
                            btnPlanear.classList.remove("d-none");
                        } else {
                            btnPlanear.classList.add("d-none");
                        }
                        if (seccionPlanearViaje) seccionPlanearViaje.classList.remove("d-none");
                    }
                },
                error: (err) => {},
            });

            if (
                statusViaje === "Aprobada" ||
                statusViaje === "Planeada" ||
                statusViaje === "Planeado"
            ) {
                btnPlanear.classList.remove("d-none");
            }
            if (seccionPlanearViaje) seccionPlanearViaje.classList.remove("d-none");

            if (!modal1) {
                modal1 = bootstrap.Modal.getOrCreateInstance(modalEl);
            }

            modal1.show();
        });
    }

    if (btnFull) {
        btnFull.addEventListener("click", () => {
            let seleccion = gridApi.getSelectedRows();
            let validarCliente = seleccion.every(
                (element) => element.cliente === seleccion[0].cliente,
            );

            if (seleccion.length > 2) {
                Swal.fire(
                    "Maximo 2 contenedores",
                    "Lo sentimos, solo puede seleccionar maximo 2 contenedores, estos deben ser de un mismo cliente",
                    "warning",
                );
                return false;
            }

            if (!validarCliente) {
                Swal.fire(
                    "Cliente distinto",
                    "Lo sentimos, los contenedores deben ser de un mismo cliente",
                    "warning",
                );
                return false;
            }

            Swal.fire({
                title: "¿Estás seguro?",
                text: "Quiere unir los contenedores seleccionados en un viaje Full.",
                icon: "question",
                showCancelButton: true,
                confirmButtonText: "Sí, continuar",
                cancelButtonText: "No, cancelar",
                reverseButtons: true, // Opcional: invierte el orden de los botones
            }).then((result) => {
                if (result.isConfirmed) {
                    let _token = document
                        .querySelector('meta[name="csrf-token"]')
                        .getAttribute("content");
                    $.ajax({
                        url: "/cotizaciones/transformar/full",
                        type: "post",
                        data: { _token, seleccion },
                        beforeSend: () => {
                            mostrarLoading(
                                "Fusionando contenedores... espere un momento",
                            );
                        },
                        success: (response) => {
                            Swal.fire(
                                response.Titulo,
                                response.Mensaje,
                                response.TMensaje,
                            );
                            if (response.TMensaje == "success") {
                                getCotizacionesList();
                            }
                            ocultarLoading();
                        },
                        error: () => {
                            ocultarLoading();
                        },
                    });
                } else if (result.dismiss === Swal.DismissReason.cancel) {
                    // Acción si el usuario canceló
                    console.log("El usuario canceló");
                }
            });
        });
    }

    function cancelarFull() {
        let seleccion = gridApi.getSelectedRows();

        if (seleccion.length != 1) {
            Swal.fire(
                "Seleccione un contenedor",
                "Debe seleccionar un contenedor que sea Full",
                "warning",
            );
            return false;
        }
        if (!seleccion[0].tipo || seleccion[0].tipo != "Full") {
            Swal.fire(
                "Contenedor no es Full",
                "El contenedor seleccionado no es un viaje Full",
                "warning",
            );
            return false;
        }

        Swal.fire({
            title: "¿Estás seguro?",
            text: "Quiere separar los contenedores del viaje Full.",
            icon: "question",
            showCancelButton: true,
            confirmButtonText: "Sí, continuar",
            cancelButtonText: "No, cancelar",
            reverseButtons: true,
        }).then((result) => {
            if (result.isConfirmed) {
                let _token = document
                    .querySelector('meta[name="csrf-token"]')
                    .getAttribute("content");
                $.ajax({
                    url: "/cotizaciones/transformar/cancelar-full",
                    type: "post",
                    data: { _token, seleccion },
                    beforeSend: () => {},
                    success: (response) => {
                        Swal.fire(
                            response.Titulo,
                            response.Mensaje,
                            response.TMensaje,
                        );
                        if (response.TMensaje == "success") {
                            getContenedoresPendientes("all");
                        }
                    },
                    error: () => {},
                });
            } else if (result.dismiss === Swal.DismissReason.cancel) {
                // Acción si el usuario canceló
                console.log("El usuario canceló");
            }
        });
    }
    if (btnCancelarFull) {
        btnCancelarFull.addEventListener("click", cancelarFull);
    }

    function seleccionarContenedor() {
        let seleccion = gridApi.getSelectedRows();
        if (btnCancelarFull) {
            if (seleccion.length === 0) {
                btnCancelarFull.disabled = true;
                return;
            }

            // Obtener el tipo de la primera fila
            const tipoBase = seleccion[0].tipo;

            // Validar que TODAS tengan el mismo tipo
            const mismoTipo = seleccion.every((row) => row.tipo === tipoBase);

            if (mismoTipo && tipoBase === "Full") {
                btnCancelarFull.disabled = false;
            } else {
                btnCancelarFull.disabled = true;
            }
        }

        if (seleccion.length == 0) {
            return false;
        } //errro cuando se cambiaba de tab.
        localStorage.setItem("numContenedor", seleccion[0].contenedor);
        localStorage.setItem("idContenedor", seleccion[0].id);

        if (currentTab != "en_espera" && currentTab != "aprobadas")
            return false;

        if (seleccion.length > 2) {
            Swal.fire(
                "Maximo 2 contenedores",
                "Lo sentimos, solo puede seleccionar maximo 2 contenedores, estos deben ser de un mismo cliente",
                "warning",
            );
            return false;
        }

        let validarCliente = seleccion.every(
            (element) => element.cliente === seleccion[0].cliente,
        );

        if (!validarCliente) {
            Swal.fire(
                "Cliente distinto",
                "Lo sentimos, los contenedores deben ser de un mismo cliente",
                "warning",
            );
            return false;
        }
    }

    // Abrir el modal
    window.abrirModalCoordenadas = function (id_cotizacion, idAsignacion) {
        const modal = document.getElementById("modalCoordenadas");

        if (modal) {
            modal.style.display = "block";
            limpiarDatos();
            // Backdrop
            if (!document.querySelector(".modal-backdrop")) {
                const backdrop = document.createElement("div");
                backdrop.classList.add("modal-backdrop");
                backdrop.style.position = "fixed";
                backdrop.style.top = "0";
                backdrop.style.left = "0";
                backdrop.style.width = "100%";
                backdrop.style.height = "100%";
                backdrop.style.backgroundColor = "rgba(0,0,0,0.5)";
                backdrop.style.zIndex = "1040";
                document.body.appendChild(backdrop);
            }

            document.body.classList.add("modal-open");
            document.body.style.overflow = "hidden";

            document.getElementById("idCotizacionCompartir").value =
                id_cotizacion;
            document.getElementById("idAsignacionCompartir").value =
                idAsignacion;

            // Activar tab Mail por defecto
            cambiarTab("mail");
        }

        // Asegúrate de que el select para tipo de cuestionario exista
        const tipoSelect = document.getElementById("optipoCuestionario");
        if (tipoSelect) {
            tipoSelect.addEventListener("change", function () {
                // Verifica si se seleccionó una opción válida
                const tipoSeleccionado = tipoSelect.value;

                if (tipoSeleccionado) {
                    //limpiarDatos("");
                    // Aquí haces el fetch solo si hay una opción seleccionada
                    fetchCotizacion(id_cotizacion, tipoSeleccionado);
                } else {
                    // Si no hay selección válida, limpiamos los datos
                    limpiarDatos();
                }
            });
        }
    };

    // Función para buscar los datos de la cotización
    function fetchCotizacion(id_cotizacion, tipoCuestionario) {
        const link = `${window.location.origin}/coordenadas/questions/${id_cotizacion}/${tipoCuestionario}`;
        let _url = `/coordenadas/cotizaciones/get/${id_cotizacion}`;

        fetch(_url)
            .then((response) => response.json())
            .then((data) => {
                if (!data.list || data.list.length === 0) {
                    let messageNoData =
                        "No se encontró información para esta cotización.";
                    // Limpiar la información cuando no se encuentra
                    limpiarDatos(messageNoData);
                    return;
                }

                let bPasaValidacion = 0;

                const item = data.list[0];
                const mensaje = ` ${item.contenedor}`;
                if (data.coordenada) {
                    document.getElementById("estadoC").value =
                        data.coordenada.tipo_c_estado ?? 0;
                    document.getElementById("estadoB").value =
                        data.coordenada.tipo_b_estado ?? 0;
                    document.getElementById("estadoF").value =
                        data.coordenada.tipo_f_estado ?? 0;

                    let tVslidacion = "";

                    const estadoC = parseInt(
                        document.getElementById("estadoC").value,
                    ); //completo solo 1 vez, si ya esta finalizado y no se puede elegir otro tipo
                    const estadoB = parseInt(
                        document.getElementById("estadoB").value,
                    );
                    const estadoF = parseInt(
                        document.getElementById("estadoF").value,
                    );

                    if ([estadoC, estadoB, estadoF].includes(2)) {
                        if (estadoC === 2) {
                            alert(
                                'El cuestionario "Completo" ya ha sido finalizado, no se puede compartir.',
                            );
                        } else if (estadoB === 2) {
                            alert(
                                'El cuestionario "Burrero" ya ha sido finalizado, no se puede compartir.',
                            );
                        } else if (estadoF === 2) {
                            alert(
                                'El cuestionario "Foraneo" ya ha sido finalizado, no se puede compartir.',
                            );
                        }
                    } else {
                        // Un contenedor puede tener, burrero y foraneo, pero si es completo ya no se podrá elegir, validar compartir coordenadas.
                        bPasaValidacion = validarselectTipoCuentio(
                            estadoC,
                            estadoB,
                            estadoF,
                        );
                    }
                } else {
                    bPasaValidacion = 1;
                    // Primera vez compartiendo, todo en 0
                    document.getElementById("estadoC").value = 0;
                    document.getElementById("estadoB").value = 0;
                    document.getElementById("estadoF").value = 0;
                    validarselectTipoCuentio(estadoC, estadoB, estadoF);
                }

                if (bPasaValidacion === 1) {
                    // mail
                    document.getElementById("linkMail").innerText = link;
                    document.getElementById("mensajeText").innerText = mensaje;
                    // whatsapp
                    document.getElementById("wmensajeText").innerText = mensaje;
                    document.getElementById("linkWhatsapp").value = link;
                    // 🟢 Armamos el link para WhatsApp
                    const textoWhatsapp = `Contenedor: ${mensaje}\n\n${link}`;
                    document.getElementById("whatsappLink").href =
                        `https://wa.me/?text=${encodeURIComponent(textoWhatsapp)}`;
                } else {
                    console.error("❌ Validacion de estatus de cuestionario");
                }
            })
            .catch((error) => {
                console.error(
                    "❌ Error al obtener info de cotizaciones:",
                    error,
                );
            });
    }

    function validarselectTipoCuentio(estadoC, estadoB, estadoF) {
        const selectTipoCuestionario =
            document.getElementById("optipoCuestionario");
        let selecvalueuser = selectTipoCuestionario.value;
        // Deshabilitar las opciones basadas en el estado de los cuestionarios
        if (selecvalueuser === "b" || selecvalueuser === "f") {
            if (estadoC === 1) {
                // Si tipo C ya se compartió, deshabilitar opción b y f
                //  selectTipoCuestionario.querySelector('option[value="b"]').disabled = true;
                // selectTipoCuestionario.querySelector('option[value="f"]').disabled = true;
                alert(
                    'El cuestionario "completo" ya ha sido compartido, no se puede compartir otro tipo.',
                );
                return 0;
            } else if (estadoC === 0) {
                return 1;
            }
        }

        if (selecvalueuser === "c") {
            if (estadoB === 1 || estadoF === 1) {
                // Si tipo B o f ya se compartió, deshabilitar opción c
                //selectTipoCuestionario.querySelector('option[value="c"]').disabled = true;
                alert(
                    'El cuestionario "Burrero/Foraneo" ya ha sido compartido, no se puede compartir otro tipo.',
                );

                return 0;
            } else if (estadoB === 0 || estadoF === 0) {
                return 1;
            }
        }

        // Si ninguno está compartido, asegúrate de que todas las opciones estén habilitadas
        if (estadoC === 0 && estadoB === 0 && estadoF === 0) {
            // selectTipoCuestionario.querySelector('option[value="c"]').disabled = false;
            // selectTipoCuestionario.querySelector('option[value="b"]').disabled = false;
            // selectTipoCuestionario.querySelector('option[value="f"]').disabled = false;
            retLocal = 1;
        }
        return 1;
    }
    // Función para limpiar los datos
    function limpiarDatos(message = "") {
        // Limpiar los valores cuando no se selecciona una opción válida
        document.getElementById("linkMail").innerText = message;

        document.getElementById("mensajeText").innerText = "";
        document.getElementById("correoDestino").value = "";
        document.getElementById("wmensajeText").innerText = "";
        document.getElementById("linkWhatsapp").value = "";
        document.getElementById("whatsappLink").href = "#";
        document.getElementById("idAsignacionCompartir").value = "";
        const select = document.getElementById("optipoCuestionario");
        select.selectedIndex = 0;
        document.getElementById("idCotizacionCompartir").value = "";
        document.getElementById("idAsignacionCompartir").value = "";
    }
});

function abrirDocumentos(idCotizacion) {
    $(`#estatusDoc${idCotizacion}`).modal("show");
}

function descargarPDF(idCotizacion) {
    const fecha = new Date().toISOString().slice(0, 10); // formato: YYYY-MM-DD
    const link = document.createElement("a");
    link.href = `/cotizaciones/pdf/${idCotizacion}`;
    link.download = `cotizacion_${idCotizacion}_${fecha}.pdf`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

function aprobarCotizacion(idCotizacion) {
    Swal.fire({
        title: "¿Aprobar cotización?",
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Sí, aprobar",
    }).then((result) => {
        if (result.isConfirmed) {
            fetch(`/cotizaciones/update/estatus/${idCotizacion}`, {
                method: "PATCH",
                headers: {
                    "X-CSRF-TOKEN": document
                        .querySelector('meta[name="csrf-token"]')
                        .getAttribute("content"),
                },
                body: JSON.stringify({ estatus: "Aprobada" }),
            })
                .then(() =>
                    Swal.fire("Aprobada", "Cotización aprobada", "success"),
                )
                .then(() => getCotizacionesList());
        }
    });
}
function abrirCambioEmpresa(idCotizacion, estatusPlaneacion, coordenadas) {
    const form = document.getElementById("formCambioEmpresa");
    const route = `/cotizaciones/cambiar/empresa/${idCotizacion}`;
    form.setAttribute("action", route);

    // Si ya está planeada, interceptar submit para mostrar advertencia al usuario
    if (estatusPlaneacion == 1 || coordenadas === "Ver") {
        form.onsubmit = function (e) {
            e.preventDefault();
            Swal.fire({
                title: "¿Confirmar cambio?",
                text: "Esta cotización ya cuenta con planeación. Al cambiar de empresa o proveedor, la planeación se deshará (se eliminarán operadores, chasis, camiones, etc. de las asignaciones) y se registrará este movimiento en la auditoría para aclaraciones. ¿Desea continuar?",
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: "Sí, continuar y deshacer planeación",
                cancelButtonText: "Cancelar",
                customClass: {
                    confirmButton: "btn btn-danger me-2",
                    cancelButton: "btn btn-secondary",
                },
                buttonsStyling: false,
            }).then((result) => {
                if (result.isConfirmed) {
                    form.onsubmit = null; // quitar interceptor
                    form.submit();
                }
            });
            return false;
        };
    } else {
        form.onsubmit = null; // Limpiar interceptor si no está planeada
    }

    const modal = new bootstrap.Modal(
        document.getElementById("modalCambioEmpresa"),
    );
    modal.show();
}

function abrirCambioEstatus(idCotizacion) {
    const form = document.getElementById("formCambioEstatus");

    if (!form) {
        console.error("❌ No se encontró el formulario #formCambioEstatus");
        return;
    }

    // Setear la acción del formulario
    form.action = `/cotizaciones/update/estatus/${idCotizacion}`;

    // Mostrar el modal
    const modal = new bootstrap.Modal(
        document.getElementById("modalCambioEstatus"),
    );
    modal.show();
}
function abrirDocumentos(idCotizacion) {
    fetch(`/cotizaciones/documentos/${idCotizacion}`)
        .then((response) => response.json())
        .then((data) => {
            const modal = new bootstrap.Modal(
                document.getElementById("modalEstatusDocumentos"),
            );
            const titulo = document.getElementById("tituloContenedor");
            const cuerpo = document.getElementById("estatusDocumentosBody");

            titulo.innerText = `#${data.num_contenedor ?? "N/A"}`;
            cuerpo.innerHTML = "";

            const campos = [
                { label: "Num contenedor", valor: data.num_contenedor },
                { label: "Documento CCP", valor: data.doc_ccp },
                {
                    label: "Boleta de Liberación",
                    valor: data.boleta_liberacion,
                },
                { label: "Doda", valor: data.doda },
                { label: "Carta Porte", valor: data.carta_porte },
                { label: "Boleta Vacio", valor: data.boleta_vacio === "si" },
                { label: "EIR", valor: data.doc_eir },
                // { label: 'Foto Patio', valor: data.foto_patio },
                { label: "Evidencia Descarga", valor: data.evidencia_descarga },
            ];

            campos.forEach((item) => {
                const col = document.createElement("div");
                col.className = "col-6";
                col.innerHTML = `
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-solid ${item.valor ? "fa-check-circle text-success" : "fa-times-circle text-muted"}"></i>
                        <span class="fw-semibold">${item.label}</span>
                    </div>
                `;
                cuerpo.appendChild(col);
            });

            modal.show();
        })
        .catch((error) => {
            console.error("Error al obtener documentos:", error);
            Swal.fire(
                "Error",
                "No se pudieron obtener los documentos",
                "error",
            );
        });
}

function cambiarTab(tabId) {
    // Ocultamos todos los divs con clase 'tab-content'
    const tabs = document.querySelectorAll(".tab-content");
    tabs.forEach((tab) => {
        tab.style.display = "none";
    });

    // Mostramos solo el que corresponde
    const tabToShow = document.getElementById("tab-" + tabId);
    if (tabToShow) {
        tabToShow.style.display = "block";
    } else {
        console.error(`No se encontró el tab: tab-${tabId}`);
    }
}

function mostrarTab(tab) {
    // Ocultar ambos
    document.getElementById("tab-mail").style.display = "none";
    document.getElementById("tab-whatsapp").style.display = "none";

    // Quitar clase activa
    const tabs = document.querySelectorAll(".nav-link");
    tabs.forEach((el) => el.classList.remove("active"));

    // Mostrar el tab seleccionado
    document.getElementById(`tab-${tab}`).style.display = "block";

    // Activar tab
    document
        .querySelector(`.nav-link[href="#"][onclick*="${tab}"]`)
        .classList.add("active");
}

function cerrarModal() {
    const modal = document.getElementById("modalCoordenadas");
    limpCampos();
    if (modal) {
        modal.style.display = "none";
    }

    // Eliminar el fondo oscuro si existe
    const backdrop = document.querySelector(".modal-backdrop");
    if (backdrop) {
        backdrop.remove();
    }

    // Quitar la clase modal-open del body
    document.body.classList.remove("modal-open");
    document.body.style.overflow = ""; // restaurar scroll
}

function limpCampos() {
    document.getElementById("linkMail").innerText = "";

    document.getElementById("mensajeText").innerText = "";
    document.getElementById("correoDestino").value = "";
    document.getElementById("wmensajeText").innerText = "";
    document.getElementById("linkWhatsapp").value = "";
    document.getElementById("whatsappLink").href = "#";
    document.getElementById("idAsignacionCompartir").value = "";
    const select = document.getElementById("optipoCuestionario");
    select.selectedIndex = 0;
    document.getElementById("idCotizacionCompartir").value = "";
    document.getElementById("idAsignacionCompartir").value = "";
}
function copiarDesdeInput(inputId) {
    const input = document.getElementById(inputId);
    input.select();
    input.setSelectionRange(0, 99999);
    document.execCommand("copy");
    alert("¡Enlace copiado!");
}

function enviarMailCoordenadas() {
    const mensaje = document.getElementById("mensajeText").innerText;
    const asunto = "No. contenedor: " + mensaje;

    const link = document.getElementById("linkMail").innerText;
    const correo = document.getElementById("correoDestino").value;

    fetch("/coordenadas/cotizaciones/mail-coordenadas", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')
                .content,
        },
        body: JSON.stringify({
            correo: correo,
            asunto: asunto,
            mensaje: mensaje,
            link: link,
        }),
    })
        .then((res) => res.json())
        .then((data) => alert("Correo enviado ✅"))
        .catch((err) => console.error("Error:", err));
    saveCoordenadas();
}
function guardarYAbrirWhatsApp(event) {
    event.preventDefault();
    saveCoordenadas();
    window.open(document.getElementById("whatsappLink").href, "_blank");
}

function saveCoordenadas() {
    let idAsignacionSave = document.getElementById(
        "idAsignacionCompartir",
    ).value;
    let idCotizacionSave = document.getElementById(
        "idCotizacionCompartir",
    ).value;
    let typeQuestion = document.getElementById("optipoCuestionario").value;

    if (idAsignacionSave != null) {
        let tipoFlujo = null;
        let registroPuerto = null;
        let dentroPuerto = null;
        let descargaVacio = null;
        let cargadoContenedor = null;
        let filaFiscal = null;
        let moduladoTipo = null;
        let moduladoCoordenada = null;
        let enDestino = null;
        let inicioDescarga = null;
        let finDescarga = null;
        let recepcionDocFirmados = null;

        let tipoFlujoDatetime = null;
        let registroPuertoDatetime = null;
        let dentroPuertoDatetime = null;
        let descargaVacioDatetime = null;
        let cargadoContenedorDatetime = null;
        let filaFiscalDatetime = null;
        let moduladoTipoDatetime = null;
        let moduladoCoordenadaDatetime = null;
        let enDestinoDatetime = null;
        let inicioDescargaDatetime = null;
        let finDescargaDatetime = null;
        let recepcionDocFirmadosDatetime = null;
        let tipo_c_estado = document.getElementById("estadoC").value;
        let tipo_b_estado = document.getElementById("estadoB").value;
        let tipo_f_estado = document.getElementById("estadoF").value;

        if (typeQuestion == "b") {
            tipo_b_estado = 1;
        } else if (typeQuestion == "c") {
            tipo_c_estado = 1;
        } else if (typeQuestion == "f") {
            tipo_f_estado = 1;
        }

        const data = {
            idAsig: idAsignacionSave,
            idCotSave: idCotizacionSave,

            tipo_flujo: tipoFlujo ?? null,
            registro_puerto: registroPuerto ?? null,
            dentro_puerto: dentroPuerto ?? null,
            descarga_vacio: descargaVacio ?? null,
            cargado_contenedor: cargadoContenedor ?? null,
            fila_fiscal: filaFiscal ?? null,
            modulado_tipo: moduladoTipo ?? null,
            modulado_coordenada: moduladoCoordenada ?? null,
            en_destino: enDestino ?? null,
            inicio_descarga: inicioDescarga ?? null,
            fin_descarga: finDescarga ?? null,
            recepcion_doc_firmados: recepcionDocFirmados ?? null,

            tipo_flujo_datatime: tipoFlujoDatetime ?? null,
            registro_puerto_datatime: registroPuertoDatetime ?? null,
            dentro_puerto_datatime: dentroPuertoDatetime ?? null,
            descarga_vacio_datatime: descargaVacioDatetime ?? null,
            cargado_contenedor_datatime: cargadoContenedorDatetime ?? null,
            fila_fiscal_datatime: filaFiscalDatetime ?? null,
            modulado_tipo_datatime: moduladoTipoDatetime ?? null,
            modulado_coordenada_datatime: moduladoCoordenadaDatetime ?? null,
            en_destino_datatime: enDestinoDatetime ?? null,
            inicio_descarga_datatime: inicioDescargaDatetime ?? null,
            fin_descarga_datatime: finDescargaDatetime ?? null,
            recepcion_doc_firmados_datatime:
                recepcionDocFirmadosDatetime ?? null,

            tipo_c_estado: tipo_c_estado,
            tipo_b_estado: tipo_b_estado,
            tipo_f_estado: tipo_f_estado,
        };

        fetch("/coordenadas/compartir/save", {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": document.querySelector(
                    'meta[name="csrf-token"]',
                ).content,
            },
            body: JSON.stringify(data),
        })
            .then((res) => {
                if (res.status === 204) {
                    console.log("Coordenadas Actualizadas ✅");
                } else {
                    return res.json().then((data) => {
                        console.log("Coordenadas Actualizadas ✅");
                    });
                }
            })
            .catch((err) => console.error("Error:", err));
    }
}
