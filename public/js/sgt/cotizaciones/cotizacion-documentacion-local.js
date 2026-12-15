let docsData = [];
class MissionResultRenderer {
    eGui;

    // Optional: Params for rendering. The same params that are passed to the cellRenderer function.
    init(params) {
        let icon = document.createElement("img");
        icon.src = `https://www.ag-grid.com/example-assets/icons/${params.value ? "tick-in-circle" : "cross-in-circle"}.png`;
        icon.setAttribute("style", "width: auto; height: auto;");

        this.eGui = document.createElement("span");
        this.eGui.setAttribute(
            "style",
            "display: flex; justify-content: center; height: 100%; align-items: center",
        );
        this.eGui.appendChild(icon);
    }

    // Required: Return the DOM element of the component, this is what the grid puts into the cell
    getGui() {
        return this.eGui;
    }

    // Required: Get the cell to refresh.
    refresh(params) {
        return false;
    }
}

class CustomButtonComponent {
    eGui;
    eButton;
    eventListener;

    init(params) {
        this.eGui = document.createElement("div");
        let button = document.createElement("button");
        button.innerHTML =
            '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path opacity="0.3" d="M5 16C3.3 16 2 14.7 2 13C2 11.3 3.3 10 5 10H5.1C5 9.7 5 9.3 5 9C5 6.2 7.2 4 10 4C11.9 4 13.5 5 14.3 6.5C14.8 6.2 15.4 6 16 6C17.7 6 19 7.3 19 9C19 9.4 18.9 9.7 18.8 10C18.9 10 18.9 10 19 10C20.7 10 22 11.3 22 13C22 14.7 20.7 16 19 16H5ZM8 13.6H16L12.7 10.3C12.3 9.89999 11.7 9.89999 11.3 10.3L8 13.6Z" fill="currentColor" /><path d="M11 13.6V19C11 19.6 11.4 20 12 20C12.6 20 13 19.6 13 19V13.6H11Z" fill="currentColor" /></svg>';
        button.className = "btn btn-sm btn-primary";
        button.style.fontSize = "10px";
        button.style.padding = "2px 6px";
        button.style.lineHeight = "1";

        const NumContenedorValue = params.data.NUM_CONTENEDOR_REFER || params.data.NumContenedor;

        this.eventListener = () => goToUploadDocuments(NumContenedorValue);
        button.addEventListener("click", this.eventListener);
        this.eGui.appendChild(button);
    }

    getGui() {
        return this.eGui;
    }

    refresh(params) {
        return true;
    }

    destroy() {
        if (button) {
            button.removeEventListener("click", this.eventListener);
        }
    }
}

function verHistorialEstatus(maniobraId, contenedor) {
    fetch(`/viajes/maniobras/${maniobraId}/historial-estatus`)
        .then((res) => res.json())
        .then((data) => {
            let html = "";
            let title = `Historial de estatus - ${contenedor || ""}`;

            if (data.length === 0) {
                html = '<p class="text-muted text-center">Sin historial</p>';
            }

            data.forEach((item) => {
                html += `
                    <div class="mb-3 border-start ps-3">
                        <strong>${item.estatus}</strong><br>
                        <small class="text-muted">
                          Fecha Creado:  ${item.created_at}
                        </small>
                        <p class="mb-0">${item.nota ?? ""}</p>
                    </div>
                `;
            });

            document.getElementById("historialEstatusContenido").innerHTML =
                html;
            document.getElementById("modalHistorialEstatusTitle").innerText =
                title;

            new bootstrap.Modal(
                document.getElementById("modalHistorialEstatus"),
            ).show();
        });
}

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

const estatusColorMap = {
    1: "badge-light-info", // Local solicitado
    2: "badge-light-success", // En patio
    3: "badge-light-info", // En revisión
    4: "badge-light-warning", // En proceso doc
    5: "badge-light-success", // Docs liberados
    6: "badge-light-warning", // Para liberación
    7: "badge-light-success", // Liberado
    8: "badge-light-warning", // Listo para salir
    9: "badge-light-success", // Fuera de patio
    10: "badge-light-info", // En espera
    11: "badge-light-danger", // Incidencia
    12: "badge-light-danger", // Cancelado
};

const agCellClassRules = {
    "badge fs-base": () => true,
    ...Object.fromEntries(
        Object.entries(estatusColorMap).map(([id, clase]) => [
            clase,
            (p) => p.data?.estatus_maniobra_id == id,
        ]),
    ),
};
let motivoBloqueo = "Selecciona al menos un registro";

function bloquearBoton(btn) {
    btn.classList.add("disabled");
    btn.style.pointerEvents = "auto";
}

function habilitarBoton(btn) {
    btn.classList.remove("disabled");
    btn.style.pointerEvents = "auto";
}

const gridOptions = {
    pagination: true,
    paginationPageSize: 500,
    paginationPageSizeSelector: [200, 500, 1000],

    rowSelection: {
        mode: "multiRow",
        headerCheckbox: true,
    },

    onSelectionChanged: (event) => {
        const rows = event.api.getSelectedRows();
        const btn = document.getElementById("btnConvertirForaneo");

        if (rows.length === 0) {
            motivoBloqueo = "Selecciona al menos un registro";
            bloquearBoton(btn);
            return;
        }

        const hayForaneos = rows.some((r) => r.convertido_foraneo);
        const sinDocumentos = rows.filter((r) => !r.BoletaLiberacion || !r.DODA);

        if (hayForaneos) {
            motivoBloqueo = "No puedes convertir registros que ya son foráneos";
            bloquearBoton(btn);
        } else if (sinDocumentos.length > 0) {
            const lista = sinDocumentos
                .map((r) => r.NumContenedor || `ID #${r.id}`)
                .join(", ");
            motivoBloqueo = `No puedes convertir a foráneo sin DODA y Boleta de Liberación (${lista})`;
            bloquearBoton(btn);
        } else {
            motivoBloqueo = "";
            habilitarBoton(btn);
        }
    },

    defaultColDef: {
        sortable: true,
        filter: true,
        resizable: true,
    },

    columnDefs: [
        // ===== OCULTOS / CONTROL =====
        { field: "id", hide: true },
        { field: "estatus_maniobra_id", hide: true },
        { field: "tipo", hide: true },
        { field: "NUM_CONTENEDOR_REFER", hide: true },
        { field: "convertido_foraneo", hide: true },

        // ===== DOCUMENTOS =====
        {
            field: "BoletaLiberacion",
            headerName: "Boleta Liberación",
            width: 120,
            cellRenderer: MissionResultRenderer,
            valueFormatter: (p) => (p.value ? "SI" : "NO"),
        },
        {
            field: "DODA",
            width: 90,
            cellRenderer: MissionResultRenderer,
            valueFormatter: (p) => (p.value ? "SI" : "NO"),
        },
        // {
        //     field: 'FormatoCartaPorte',
        //     headerName: 'Carta Porte',
        //     width: 110,
        //     cellRenderer: MissionResultRenderer,
        // },
        // {
        //     field: 'PreAlta',
        //     headerName: 'Pre-Alta',
        //     width: 90,
        //     cellRenderer: MissionResultRenderer,
        // },
        // {
        //     field: 'foto_patio',
        //     headerName: 'Foto Patio',
        //     width: 100,
        //     cellRenderer: MissionResultRenderer,
        // },
        {
            field: "BoletaPatio",
            headerName: "Boleta Patio",
            width: 110,
            cellRenderer: MissionResultRenderer,
            valueFormatter: (p) => (p.value ? "SI" : "NO"),
        },

        {
            field: "NumContenedor",
            headerName: "Contenedor",
            minWidth: 180,
            autoHeight: true,
            cellStyle: (params) => {
                const styles = {
                    whiteSpace: "normal",
                    lineHeight: "1.5",
                };

                if (params.data.tipo === "Full") {
                    styles.backgroundColor = "#ffe5b4";
                }

                return styles;
            },
        },
        {
            field: "Referencia",
            headerName: "Referencia",
            minWidth: 150,
            autoHeight: true,
        },
        {
            field: "estado_contenedor",
            headerName: "Estado Contenedor",
            width: 130,
            cellRenderer: (p) => {
                if (p.value === "Ninguno") {
                    return `<span class="text-muted">Ninguno</span>`;
                }

                const colors = {
                    VERDE: "#198754",
                    AMARILLO: "#ffc107",
                    ROJO: "#dc3545",
                    OVT: "#0d6efd",
                };

                return `
        <span style="font-weight:bold; color:${colors[p.value] || "#000"}">
            ${p.value}
        </span>
    `;
            },
        },

        {
            field: "EstatusManiobra",
            headerName: "Estatus",

            cellClassRules: agCellClassRules,
            minWidth: 180,
            cellRenderer: (p) => {
                if (!p.value) return "";

                return `
            <span
                style="cursor:pointer; text-decoration:underline;"
                onclick="verHistorialEstatus(${p.data.id}, '${p.data.NUM_CONTENEDOR_REFER || p.data.NumContenedor}')"
                title="Ver historial de estatus"
            >
                ${p.value}
            </span>
        `;
            },
        },

        { field: "Origen", minWidth: 120 },
        { field: "Destino", minWidth: 120 },
        {
            field: "FechaModulacion",
            headerName: "Fecha Modulación",
            width: 140,
        },

        { field: "Peso", width: 80 },
        { field: "Tamano", headerName: "Tamaño", width: 70 },

        { field: "Terminal", width: 120 },
        { field: "Puerto", width: 100 },
        { field: "NAutorizacion", headerName: "N° Autorización", width: 150 },
        { field: "FechaSolicitud", headerName: "Fecha Solicitud", width: 140 },
        { field: "naviera", headerName: "Naviera", width: 150 },
        { field: "cita_at", headerName: "Fecha Cita", width: 140 },
        { field: "eta", headerName: "ETA", width: 140 },
        {
            field: "pedimento_recibido_at",
            headerName: "Fecha Pedimento",
            width: 180,
        },

        { field: "cp_pedimento", headerName: "Pedimento", width: 120 },
        { field: "cp_clase_ped", headerName: "Clase Pedimento", width: 120 },
        { field: "dias_estadia", headerName: "Días Estadía", width: 120 },
        { field: "dias_pernocta", headerName: "Días Pernocta", width: 120 },
        { field: "tarifa_estadia", headerName: "Tarifa Estadía", width: 120 },
        { field: "tarifa_pernocta", headerName: "Tarifa Pernocta", width: 120 },
        { field: "total_estadia", headerName: "Total Estadía", width: 120 },
        { field: "total_pernocta", headerName: "Total Pernocta", width: 120 },
        { field: "costo_maniobra_local", headerName: "Maniobra", width: 120 },
        { field: "total_general", headerName: "Total General", width: 120 },
        { field: "agente_aduanal", minWidth: 180 },

        { field: "Empresa", minWidth: 180 },
        { field: "Proveedor", minWidth: 180 },
        { field: "Cliente", minWidth: 180 },
        { field: "Subcliente", minWidth: 180 },

        {
            field: "Observaciones",
            minWidth: 220,
            wrapText: true,
            autoHeight: true,
        },
    ],

    localeText: localeText,
};

const myGridElement = document.querySelector("#myGrid");
let apiGrid = agGrid.createGrid(myGridElement, gridOptions);
// const gridInstance = createGrid(myGridElement, gridOptions)//new agGrid.Grid(myGridElement, gridOptions);

const paginationTitle = document.querySelector("#ag-32-label");

if (paginationTitle) {
    paginationTitle.textContent = "Registros por página";
}
/* if (!btnDocumets) {
    const btnDocumets = document.querySelectorAll(".btnDocs");
} */

//const api = createGrid(gridDiv, gridOptions)
let columnsCache = [];

function toggleColumns() {
    const container = document.getElementById("columnsCheckboxes");
    container.innerHTML = "";
    columnsCache = [];

    gridOptions.columnDefs.forEach((col) => {
        if (!col.field) return;

        columnsCache.push(col);

        const checked = !col.hide;

        container.innerHTML += `
    <div class="col-12 column-item mb-2"
         data-field="${col.field}"
         data-name="${(col.headerName || col.field).toLowerCase()}">

        <div class="card shadow-sm cursor-move">
            <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                <span class="fw-semibold">
                    ☰ ${col.headerName || col.field}
                </span>

                <div class="form-check form-switch m-0">
                    <input
                        class="form-check-input"
                        type="checkbox"
                        ${checked ? "checked" : ""}
                        onchange="toggleColumn('${col.field}', this.checked)"
                    >
                </div>
            </div>
        </div>
    </div>
`;
    });

    new bootstrap.Modal(document.getElementById("columnsModal")).show();

    new Sortable(document.getElementById("columnsCheckboxes"), {
        animation: 150,
        ghostClass: "bg-light",
    });
}

let btnAplicarcambiosmodal = document.getElementById("btnAplicarCambios");
function applyColumnsOrderFromModal() {
    const items = document.querySelectorAll(".column-item");

    const state = [];
    let order = 0;

    items.forEach((el) => {
        const field = el.dataset.field;
        const checkbox = el.querySelector('input[type="checkbox"]');

        state.push({
            colId: field,
            hide: !checkbox.checked,
            order: order++,
        });
    });

    apiGrid.applyColumnState({
        state,
        applyOrder: true,
    });

    saveColumnsState();
}

if (btnAplicarcambiosmodal) {
    btnAplicarcambiosmodal.addEventListener(
        "click",
        applyColumnsOrderFromModal,
    );
}

function toggleColumn(field, visible) {
    apiGrid.applyColumnState({
        state: [{ colId: field, hide: !visible }],
    });
}
function filterColumns(text) {
    text = text.toLowerCase();
    document.querySelectorAll(".column-item").forEach((el) => {
        el.style.display = el.dataset.name.includes(text) ? "" : "none";
    });
}
function formatBool($value) {
    return $value ? "SI" : "NO";
}
function exportExcel() {
    apiGrid.exportDataAsCsv({
        fileName: "maniobras.csv",
    });
}
function updateColumnSwitches(visible) {
    document
        .querySelectorAll('#columnsCheckboxes input[type="checkbox"]')
        .forEach((checkbox) => {
            checkbox.checked = visible;
        });
}

function showAllColumns() {
    const state = columnsCache.map((col) => ({
        colId: col.field,
        hide: false,
    }));

    apiGrid.applyColumnState({ state });
    updateColumnSwitches(true);
}

function hideAllColumns() {
    const state = columnsCache.map((col) => ({
        colId: col.field,
        hide: true,
    }));

    apiGrid.applyColumnState({ state });
    updateColumnSwitches(false);
}
function exportPDF() {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF({
        orientation: "landscape",
        unit: "mm",
        format: [216, 356],
    });

    const booleanFields = [
        "BoletaLiberacion",
        "DODA",
        "BoletaPatio",
        "FormatoCartaPorte",
        "PreAlta",
        "foto_patio",
    ];

    const columns = apiGrid
        .getColumnDefs()
        .filter((c) => !c.hide)
        .map((c) => ({
            header: c.headerName || c.field,
            dataKey: c.field,
        }));

    const data = [];
    apiGrid.forEachNodeAfterFilterAndSort((node) => {
        data.push({ ...node.data });
    });

    doc.autoTable({
        columns,
        body: data,
        styles: { fontSize: 8 },

        didParseCell: function (hookData) {
            if (hookData.section !== "body") return;

            const { cell, column, row } = hookData;
            const field = column.dataKey;

            if (booleanFields.includes(field)) {
                const value = row.raw[field];

                if (value) {
                    cell.text = ["SI"];
                    cell.styles.fillColor = [212, 237, 218]; // verde
                    cell.styles.textColor = [40, 167, 69];
                } else {
                    cell.text = ["NO"];
                    cell.styles.fillColor = [248, 215, 218]; // rojo
                    cell.styles.textColor = [220, 53, 69];
                }

                cell.styles.fontStyle = "bold";
                cell.styles.halign = "center";
            }
        },
    });

    doc.save("maniobras.pdf");
}

function saveColumnsState() {
    localStorage.setItem(
        "maniobras_columns",
        JSON.stringify(apiGrid.getColumnState()),
    );
    let gridNamebydata = document
        .getElementById("myGrid")
        .getAttribute("data-name");
    //grid_viajes_solicitados_local

    var _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    $.ajax({
        url: "viajes/columnas-estado/store",
        type: "post",
        data: {
            _token,
            grid_key: gridNamebydata,
            stateColumns: JSON.stringify(apiGrid.getColumnState()),
        },
        beforeSend: () => {},
        success: (response) => {
            //console.log('Columnas guardadas en el servidor');
            if (!response.ok) {
                Swal.fire({
                    icon: "Error",
                    message:
                        "No se pudo guardar el orden de columnas por usuario.",
                    title: "Error",
                });
            }

            //aqui paso ok true y mandamos alerta para informar
            Swal.fire({
                icon: "success",
                message: "Datos guardaos correctamente",
                title: "Guardado",
            });
        },
        error: () => {},
    });
}

function getContenedoresPendientes(estatus = "Local") {
    var _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");

    const validarForaneos = document.getElementById("validar_foraneos");
    const OcultarForaneos = validarForaneos ? (validarForaneos.checked ? 1 : 0) : 0;
    $.ajax({
        url: "/viajes/documents/pending-local",
        type: "post",
        data: { _token, estatus, OcultarForaneos },
        beforeSend: () => {},
        success: (response) => {
            console.log(response);
            console.log(response.length);

            if (response.length > 0 && btnDocumets) {
                btnDocumets.forEach((btn) => (btn.disabled = false));
            }
            apiGrid.setGridOption("rowData", response);
        },
        error: () => {},
    });
}
function getContenedoresPendientesPatio(estatus = "Local") {
    var _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    $.ajax({
        url: "/viajes/documents/pending-local-patio",
        type: "post",
        data: { _token, estatus },
        beforeSend: () => {},
        success: (response) => {
            if (response.length > 0) {
                btnDocumets.forEach((btn) => (btn.disabled = false));
            }
            apiGrid.setGridOption("rowData", response);
        },
        error: () => {},
    });
}

function goToUploadDocuments(numContenedorFromBtn = null) {
    let numContenedor = numContenedorFromBtn;

    if (!numContenedor) {
        let contenedor = apiGrid.getSelectedRows();
        if (contenedor.length != 1) {
            toastr.options = {
                closeButton: true,
                debug: false,
                newestOnTop: false,
                progressBar: true,
                positionClass: "toastr-top-center",
                preventDuplicates: false,
                onclick: null,
                showDuration: "1500",
                hideDuration: "1000",
                timeOut: "5000",
                extendedTimeOut: "1000",
                showEasing: "swing",
                hideEasing: "linear",
                showMethod: "fadeIn",
                hideMethod: "fadeOut",
            };

            toastr.error(
                `Debe seleccionar unicamente un contenedor para esta opción`,
            );
            return false;
        }
        contenedor.forEach((c) => (numContenedor = c.NUM_CONTENEDOR_REFER || c.NumContenedor));
    }

    if (!numContenedor) return;

    let selectContenedores = document.querySelector("#selectContenedores");
    let titleFileUploader = document.querySelector("#titleFileUploader");

    if (selectContenedores) {
        while (selectContenedores.options.length > 0) {
            selectContenedores.remove(0);
        }

        let contenedores = numContenedor.replace(/\s+/g, "*").split("*").filter(Boolean);

        contenedores.forEach((c) => {
            let option = document.createElement("option");
            option.value = c;
            option.text = c;
            selectContenedores.appendChild(option);
        });

        titleFileUploader.textContent = contenedores[0].toUpperCase();
        localStorage.setItem("numContenedor", contenedores[0]);

        // Fetch documents info for the first container
        fetch(`/viajes/file-manager/get-file-list/${contenedores[0]}`)
            .then(response => response.json())
            .then(json => {
                docsData = json.data;
                let seleccionado = document.querySelector(".CheckTypeFile:checked");
                if (seleccionado) {
                    actualizarFolio(seleccionado);
                }
            });
    } else {
        titleFileUploader.textContent = numContenedor.toUpperCase();
        localStorage.setItem("numContenedor", numContenedor);
    }

    const modalElement = document.getElementById("kt_modal_fileuploader");
    const bootstrapModal = new bootstrap.Modal(modalElement);
    bootstrapModal.show();
    if (typeof adjuntarDocumentos === "function") {
        adjuntarDocumentos();
    }
}

function cancelarViajeQuestion() {
    let contenedor = apiGrid.getSelectedRows();
    if (contenedor.length != 1) {
        toastr.options = {
            closeButton: true,
            debug: false,
            newestOnTop: false,
            progressBar: true,
            positionClass: "toastr-top-center",
            preventDuplicates: false,
            onclick: null,
            showDuration: "1500",
            hideDuration: "1000",
            timeOut: "5000",
            extendedTimeOut: "1000",
            showEasing: "swing",
            hideEasing: "linear",
            showMethod: "fadeIn",
            hideMethod: "fadeOut",
        };

        toastr.error(
            `Debe seleccionar unicamente un contenedor para esta opción`,
        );
        return false;
    }
    Swal.fire({
        title: "¿Desea cancelar el viaje seleccionado?",
        text: 'Está a punto de cancelar el viaje, si está seguro haga click en "Si, Cancelar"',
        icon: "question",
        confirmButtonText: "Si, Cancelar",
        cancelButtonText: "No quiero cancelarlo",
        showCancelButton: true,
    }).then((respuesta) => {
        if (respuesta.isConfirmed) {
            cancelarViajeConfirm();
        }
    });
}

function cancelarViajeConfirm() {
    let contenedor = apiGrid.getSelectedRows();
    if (contenedor.length <= 0) return;

    let numContenedor = null;
    contenedor.forEach((c) => (numContenedor = c.NUM_CONTENEDOR_REFER || c.NumContenedor));

    let _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");

    $.ajax({
        url: "/viajes/cancelar",
        type: "post",
        data: { _token, numContenedor },
        beforeSend: () => {},
        success: (response) => {
            Swal.fire(response.Titulo, response.Mensaje, response.TMensaje);
        },
        error: (err) => {
            Swal.fire(
                "Ocurrio un error",
                "No se pudo procesar la solicitud",
                "error",
            );
        },
    });
}

function viajeFull() {
    let seleccion = apiGrid.getSelectedRows();

    if (seleccion.length > 2) {
        Swal.fire(
            "Maximo 2 contenedores",
            "Lo sentimos, solo puede seleccionar maximo 2 contenedores, estos deben ser de un mismo cliente",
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
                beforeSend: () => {},
                success: (response) => {
                    Swal.fire(
                        response.Titulo,
                        response.Mensaje,
                        response.TMensaje,
                    );
                    if (response.TMensaje == "success") {
                        getCotizacionesList();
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

function convertirForaneo() {
    let seleccion = apiGrid.getSelectedRows();
    let btnforaneo = document.getElementById("btnConvertirForaneo");
    if (btnforaneo.classList.contains("disabled")) {
        Swal.fire({
            icon: "warning",
            title: "Acción no permitida",
            text: motivoBloqueo,
            confirmButtonText: "Entendido",
        });
        return;
    }

    Swal.fire({
        title: "¿Estás seguro?",
        text: "Esta accion convertirá los contenedores seleccionados a viaje foráneo.",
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
                url: "/cotizaciones/transformar/foraneo",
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
                        let estat =
                            document.getElementById("estatus_maniobra").value;
                        getContenedoresPendientes(estat);
                    }
                },
                error: () => {},
            });
        } else if (result.dismiss === Swal.DismissReason.cancel) {
            console.log("El usuario canceló");
        }
    });
}

function fileManager() {
    var _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    var url = "/viajes/file-manager-local";

    let contenedor = apiGrid.getSelectedRows();

    if (contenedor.length != 1) {
        toastr.options = {
            closeButton: true,
            debug: false,
            newestOnTop: false,
            progressBar: true,
            positionClass: "toastr-top-center",
            preventDuplicates: false,
            onclick: null,
            showDuration: "1500",
            hideDuration: "1000",
            timeOut: "5000",
            extendedTimeOut: "1000",
            showEasing: "swing",
            hideEasing: "linear",
            showMethod: "fadeIn",
            hideMethod: "fadeOut",
        };

        toastr.error(
            `Debe seleccionar unicamente un contenedor para esta opción`,
        );
        return false;
    }

    let numContenedor = null;
    contenedor.forEach((c) => (numContenedor = c.NUM_CONTENEDOR_REFER));

    var form = $(
        '<form action="' +
            url +
            '" method="post" >' +
            '<input type="hidden" name="idCotizacion" value="' +
            (typeof viaje !== "undefined" && viaje ? viaje.id || "" : "") +
            '" />' +
            '<input type="hidden" name="numContenedor" value="' +
            numContenedor +
            '" />' +
            '<input type="hidden" name="_token" value="' +
            _token +
            '" />' +
            "</form>",
    );

    $("body").append(form);
    form.submit();

    setTimeout(() => {
        if (form) {
            form.remove();
        }
    }, 1000);
}

function editarViaje() {
    const _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    const url = "/viajes/editar-local";

    let seleccionados = apiGrid.getSelectedRows();

    if (seleccionados.length !== 1) {
        toastr.options = {
            closeButton: true,
            debug: false,
            newestOnTop: false,
            progressBar: true,
            positionClass: "toastr-top-center",
            preventDuplicates: false,
            onclick: null,
            showDuration: "1500",
            hideDuration: "1000",
            timeOut: "5000",
            extendedTimeOut: "1000",
            showEasing: "swing",
            hideEasing: "linear",
            showMethod: "fadeIn",
            hideMethod: "fadeOut",
        };

        toastr.error(
            `Debe seleccionar unicamente un contenedor para esta opción`,
        );
        return false;
    }

    const viaje = seleccionados[0];

    // Si es FULL y tiene más de un viaje asociado, mostrar modal
    const contenedores = (viaje.NUM_CONTENEDOR_REFER || viaje.NumContenedor)?.split(" ")
        .map((c) => c.trim())
        .filter(Boolean);

    if (contenedores.length > 1) {
        const contenedorOpciones =
            document.getElementById("contenedorOpciones");
        contenedorOpciones.innerHTML = ""; // Limpia opciones anteriores

        contenedores.forEach((numContenedor) => {
            const btn = document.createElement("button");
            btn.classList.add("btn", "btn-outline-primary", "mb-2", "w-100");
            btn.textContent = `Editar contenedor: ${numContenedor}`;
            btn.onclick = () => {
                const form = $(
                    '<form action="' +
                        url +
                        '" method="post">' +
                        '<input type="hidden" name="numContenedor" value="' +
                        numContenedor +
                        '" />' +
                        '<input type="hidden" name="_token" value="' +
                        _token +
                        '" />' +
                        "</form>",
                );
                $("body").append(form);
                form.submit();

                setTimeout(() => {
                    if (form) form.remove();
                }, 1000);
            };
            contenedorOpciones.appendChild(btn);
        });

        const modal = new bootstrap.Modal(
            document.getElementById("modalSeleccionContenedor"),
        );
        modal.show();
        return;
    }

    //  Comportamiento original si NO es FULL o solo hay un contenedor
    let numContenedor = null;
    seleccionados.forEach((c) => (numContenedor = c.NUM_CONTENEDOR_REFER));

    const form = $(
        '<form action="' +
            url +
            '" method="post" >' +
            '<input type="hidden" name="idCotizacion" value="' +
            (typeof viaje !== "undefined" && viaje ? viaje.id || "" : "") +
            '" />' +
            '<input type="hidden" name="numContenedor" value="' +
            numContenedor +
            '" />' +
            '<input type="hidden" name="_token" value="' +
            _token +
            '" />' +
            "</form>",
    );

    $("body").append(form);
    form.submit();

    setTimeout(() => {
        if (form) {
            form.remove();
        }
    }, 1000);
}

function getFilesCFDI() {
    var _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    var url = "/viajes/file-manager/cfdi-files";

    let contenedores = apiGrid.getSelectedRows();
    if (contenedores.length <= 0) {
        toastr.options = {
            closeButton: true,
            debug: false,
            newestOnTop: false,
            progressBar: true,
            positionClass: "toastr-top-center",
            preventDuplicates: false,
            onclick: null,
            showDuration: "1500",
            hideDuration: "1000",
            timeOut: "5000",
            extendedTimeOut: "1000",
            showEasing: "swing",
            hideEasing: "linear",
            showMethod: "fadeIn",
            hideMethod: "fadeOut",
        };

        toastr.info(`Debe seleccionar al menos un contenedor`);
        return false;
    }

    $.ajax({
        url: url,
        type: "post",
        data: { _token, contenedores },
        beforeSend: () => {},
        success: (response) => {
            if (response.success) {
                const fileURL = `viajes/file-manager/cfdi-files/${response.zipUrl}`;
                const link = document.createElement("a");
                link.href = fileURL;
                document.body.appendChild(link);
                link.click();

                document.body.removeChild(link);
            } else {
                Swal.fire(
                    "Ha ocurrido un error",
                    "No se pudo descargar el archivo",
                    "warning",
                );
            }
        },
        error: () => {},
    });
}
function mostrarDescripcionEstatus(select) {
    const opcion = select.options[select.selectedIndex];
    const descripcion = opcion.dataset.descripcion;

    document.getElementById("descripcionEstatus").innerText =
        descripcion || "Seleccione un estatus para ver la descripción";
}
function ModalCambiarEstatus() {
    let contenedores = apiGrid.getSelectedRows();

    if (contenedores.length == 0) {
        Swal.fire(
            "Validacion",
            "Seleccione al menos un contenedor de la tabla...",
            "warning",
        );
        return false;
    }

    let maniobraId = contenedores[0].id;
    let statusActual = contenedores[0].estatus_maniobra_id;

    document.getElementById("nota_estatus").value = "";

    document.getElementById("estatus_id").value = statusActual;

    document.getElementById("maniobra_id").value = maniobraId;

    const modal = new bootstrap.Modal(
        document.getElementById("modalCambiarEstatus"),
    );
    modal.show();
}

function guardarCambioEstatus() {
    const maniobraId = document.getElementById("maniobra_id").value;
    const estatusId = document.getElementById("estatus_id").value;
    const notaEstatus = document.getElementById("nota_estatus").value;
    var _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");

    if (!estatusId) {
        alert("Seleccione un estatus");
        return;
    }
    try {
        fetch(`viajes/maniobras/cambiar-estatus`, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": _token,
            },
            body: JSON.stringify({
                estatus_id: estatusId,
                idCotizacion: maniobraId, //cotizacion id
                notaEstatus: notaEstatus,
            }),
        })
            .then((r) => r.json())
            .then((resp) => {
                if (resp.TMensaje === "success") {
                    Swal.fire(resp.Titulo, resp.Mensaje, "success").then(() => {
                        getContenedoresPendientes("all");
                    });

                    //cerramos modal
                    const modalElement = document.getElementById(
                        "modalCambiarEstatus",
                    );
                    const modal = bootstrap.Modal.getInstance(modalElement);
                    modal.hide();
                }
            });
    } catch (e) {
        console.error("Error al cambiar estatus:", e);
        Swal.fire("Error", e.Mensaje, "error");
    }
}

//document.querySelector('#btnDocs').addEventListener('click', goToUploadDocuments);
const btnDocsopciones = document.querySelector("#btnDocs");
if (btnDocsopciones) {
    btnDocsopciones.addEventListener("click", () => goToUploadDocuments());
}

let selectContenedores = document.querySelector("#selectContenedores");
if (selectContenedores) {
    selectContenedores.addEventListener("change", (e) => {
        let container = e.target.value;
        localStorage.setItem("numContenedor", container);
        fetch(`/viajes/file-manager/get-file-list/${container}`)
            .then(response => response.json())
            .then(json => {
                docsData = json.data;
                let seleccionado = document.querySelector(".CheckTypeFile:checked");
                if (seleccionado) {
                    actualizarFolio(seleccionado);
                }
            });
    });
}

function obtenerFolioPorTipo(tipo) {
    if (!docsData || docsData.length === 0) return "";

    let file = docsData.find((f) => f.fileCode === tipo);

    if (!file) return "";

    return file.num_doc || "";
}

function actualizarFolio(radioSeleccionado) {
    let container = document.getElementById("containerFolio");
    let label = document.getElementById("labelFolio");
    let input = document.getElementById("inputFolio");

    if (!container || !label || !input) return;

    input.value = "";

    if (
        radioSeleccionado.value === "CartaPorte" ||
        radioSeleccionado.value === "BoletaPatio"
    ) {
        container.classList.add("d-none");
        return;
    }

    container.classList.remove("d-none");
    input.type = "text";
    let tipoSearchDoc = "";
    switch (radioSeleccionado.value) {
        case "BoletaLiberacion":
            label.innerText = "Folio Boleta de Liberación";
            input.placeholder = "Ej: BL-12345";
            tipoSearchDoc = "Boleta-de-liberacion";
            break;

        case "DODA":
            label.innerText = "Folio DODA";
            input.placeholder = "Ej: DODA-98765";
            tipoSearchDoc = "Doda";
            break;

        case "Prealta":
            label.innerText = "Fecha Pre Alta";
            input.placeholder = "";
            input.type = "date";
            tipoSearchDoc = "Pre-Alta";
            break;
    }

    let folioExistente = obtenerFolioPorTipo(tipoSearchDoc);
    if (radioSeleccionado.value === "Prealta") {
        if (folioExistente) {
            let fecha = new Date(folioExistente);
            input.value = fecha.toISOString().split("T")[0];
        } else {
            input.value = "";
        }
    } else {
        input.value = folioExistente || "";
    }
}

let radios = document.querySelectorAll(".CheckTypeFile");

if (radios.length > 0) {
    radios.forEach((radio) => {
        radio.addEventListener("change", function () {
            actualizarFolio(this);
        });
    });
}
