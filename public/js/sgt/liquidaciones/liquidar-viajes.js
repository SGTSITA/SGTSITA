const gastosFormFields = [
    {
        field: "motivo",
        id: "motivo",
        label: "Descripción",
        required: true,
        type: "text",
    },
    {
        field: "monto1",
        id: "monto1",
        label: "Monto",
        required: true,
        type: "money",
    },
    {
        field: "categoria_movimiento",
        id: "categoria_movimiento",
        label: "Categoría",
        required: true,
        type: "text",
    },
    {
        field: "fecha_movimiento",
        id: "fecha_movimiento",
        label: "Fecha movimiento",
        required: true,
        type: "text",
    },
    {
        field: "fecha_aplicacion",
        id: "fecha_aplicacion",
        label: "Fecha aplicación",
        required: true,
        type: "text",
    },
    {
        field: "id_banco1",
        id: "id_banco1",
        label: "Fecha aplicación",
        required: true,
        type: "text",
    },
];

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
            '<span class="svg-icon svg-icon-muted svg-icon-2hx"><svg width="23" height="24" viewBox="0 0 23 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M21 13V13.5C21 16 19 18 16.5 18H5.6V16H16.5C17.9 16 19 14.9 19 13.5V13C19 12.4 19.4 12 20 12C20.6 12 21 12.4 21 13ZM18.4 6H7.5C5 6 3 8 3 10.5V11C3 11.6 3.4 12 4 12C4.6 12 5 11.6 5 11V10.5C5 9.1 6.1 8 7.5 8H18.4V6Z" fill="currentColor"/><path opacity="0.3" d="M21.7 6.29999C22.1 6.69999 22.1 7.30001 21.7 7.70001L18.4 11V3L21.7 6.29999ZM2.3 16.3C1.9 16.7 1.9 17.3 2.3 17.7L5.6 21V13L2.3 16.3Z" fill="currentColor"/></svg></span></span>';
        button.className = "btn btn-sm bg-gradient-success";
        button.style.fontSize = "10px";
        button.style.padding = "2px 6px";
        button.style.lineHeight = "1";

        const NumContenedorValue = params.data.NumContenedor;

        this.eventListener = () => assignEmpresa(NumContenedorValue);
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

const currencyFormatter = (value) => {
    return new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency: "MXN",
    }).format(value);
};

const formatFecha = (params) => {
    if (!params) return "";
    const [year, month, day] = params.split("-"); // Divide YYYY-MM-DD
    return `${day}/${month}/${year}`; // Retorna en formato d/m/Y
};

const gridOptions = {
    pagination: true,
    paginationPageSize: 10,
    paginationPageSizeSelector: [10, 20, 50, 100],
    rowSelection: {
        mode: "multiRow",
        headerCheckbox: true,
    },
    rowData: [],

    columnDefs: [
        { field: "IdAsignacion", hide: true },
        { field: "IdOperador", hide: true },
        { field: "IdContenedor", hide: true },
        { field: "ContenedorPrincipal", hide: true },
        { field: "Contenedores" },
        {
            field: "SueldoViaje",
            width: 150,
            valueFormatter: (params) => currencyFormatter(params.value),
            cellStyle: { textAlign: "right" },
        },
        {
            field: "DineroViaje",
            width: 150,
            valueFormatter: (params) => currencyFormatter(params.value),
            cellStyle: { textAlign: "right" },
        },
        {
            field: "GastosJustificados",
            width: 150,
            valueFormatter: (params) => currencyFormatter(params.value),
            cellStyle: { textAlign: "right" },
        },
        {
            field: "MontoPago",
            width: 150,
            valueFormatter: (params) => currencyFormatter(params.value),
            cellStyle: { textAlign: "right" },
        },
        { field: "FechaInicia", width: 150 },
        { field: "FechaTermina", width: 150 },
    ],

    localeText: localeText,
};

const myGridElement = document.querySelector("#myGrid");
let apiGrid = agGrid.createGrid(myGridElement, gridOptions);
// const gridInstance = new agGrid.Grid(myGridElement, gridOptions);

const paginationTitle = document.querySelector("#ag-32-label");

if (paginationTitle) {
    paginationTitle.textContent = "Registros por página";
}

let IdContenedor = null;
let IdOperador = document.querySelector("#IdOperador");
let dTotalPago = document.querySelector("#totalPago");
let dNumViajes = document.querySelector("#numViajes");
let btnSummaryPayment = document.querySelector("#btnSummaryPayment");
let sumaSalario = document.querySelector("#sumaSalario");
let sumaDineroViaje = document.querySelector("#sumaDineroViaje");
let sumaJustificados = document.querySelector("#sumaJustificados");
let totalPrestamo = document.querySelector("#totalPrestamo");
let sumaPago = document.querySelector("#sumaPago");
const sumaPrestamos = document.querySelector("#sumaPrestamos");
let contadorContenedores = document.querySelector("#contadorContenedores");
let btnConfirmaPago = document.querySelector("#btnConfirmaPago");
let btnConfirmaPagov2 = document.querySelector("#btnConfirmaPagov2");
let btnJustificar = document.querySelector("#btnJustificar");
let btnDineroViaje = document.querySelector("#btnDineroViaje");
let btnGestionarDineroViaje = document.querySelector("#btnGestionarDineroViaje");
let btnVerViaticosGuardados = document.querySelector("#btnVerViaticosGuardados");
let montoPagoPrestamo = document.querySelector("#montoPagoPrestamo");

let totalMontoPago = 0;
let saldoActual = 0;
let totalPagoPrestamo = 0;

const validFeedBack = document.querySelector("#valid-feedback");
const invalidFeedBack = document.querySelector("#invalid-feedback");

function mostrarViajesOperador(operador) {
    var _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    $.ajax({
        url: "/liquidaciones/viajes/operador",
        type: "post",
        data: { _token, operador },
        beforeSend: () => {
            mostrarLoading("Obteniendo viajes");
        },
        success: (response) => {
            apiGrid.setGridOption("rowData", response.viajes);
            dTotalPago.textContent = moneyFormat(response.totalPago);
            dNumViajes.textContent = response.numViajes;
            const saldoActual = Object.values(response.prestamos).reduce(
                (suma, p) => {
                    const cantidad = parseFloat(p.cantidad ?? 0);
                    const pagado = parseFloat(p.total_pagado ?? 0);

                    return suma + (cantidad - pagado);
                },
                0,
            );
            totalPrestamo.textContent = moneyFormat(saldoActual);

            let dataCContenedores = response.data;

            if (dataCContenedores.length > 0) {
                let saved = [];
                let maxJustificaciones = 0;
                dataCContenedores.forEach((contenedor) => {
                    let len =
                        (contenedor.justificacion &&
                            contenedor.justificacion.length) ||
                        0;
                    if (len > maxJustificaciones) maxJustificaciones = len;
                });

                for (let i = 0; i < Math.max(maxJustificaciones, 10); i++) {
                    let fila = {};
                    dataCContenedores.forEach((contenedor) => {
                        let id = contenedor.id_contenedor;
                        let c =
                            (contenedor.justificacion &&
                                contenedor.justificacion[i]) ||
                            null;
                        if (c) {
                            fila[`id_registro|${id}`] = c.id;
                            fila[`motivo|${id}`] = c.descripcion_gasto;
                            fila[`monto|${id}`] = parseFloat(c.monto).toFixed(
                                2,
                            );
                        } else {
                            fila[`id_registro|${id}`] = null;
                            fila[`motivo|${id}`] = "";
                            fila[`monto|${id}`] = "";
                        }
                    });
                    saved.push(fila);
                }

                console.log("Justificaciones cargadas desde backend:", saved);
                localStorage.setItem("justificaciones", JSON.stringify(saved));
            }

            if (saldoActual <= 0) {
                montoPagoPrestamo.disabled = true;
                montoPagoPrestamo.classList.add("is-invalid");
                montoPagoPrestamo.value = 0;
            } else {
            }

            ocultarLoading();
        },
        error: () => {
            ocultarLoading();
        },
    });
}

montoPagoPrestamo.addEventListener("input", (e) => {
    let montoPago = parseFloat(e.target.value) || 0;
    if (montoPago > 0 && montoPago <= saldoActual) {
        montoPagoPrestamo.classList.add("is-valid");
        montoPagoPrestamo.classList.remove("is-invalid");
        validFeedBack.textContent = `${moneyFormat(saldoActual - montoPago)} pendiente despues de la operación.`;
    } else if (montoPago > saldoActual) {
        montoPagoPrestamo.classList.add("is-invalid");
        montoPagoPrestamo.classList.remove("is-valid");
        invalidFeedBack.textContent = `El monto de pago es mayor al saldo actual del prestamo`;
    } else if (montoPago == 0) {
        montoPagoPrestamo.classList.remove("is-invalid");
        montoPagoPrestamo.classList.remove("is-valid");
    }
    totalPagoPrestamo = montoPago;
    sumaPago.textContent = moneyFormat(totalMontoPago - montoPago);
    sumaPrestamos.textContent = `- ${moneyFormat(montoPago)}`;
});

function summaryPay() {
    let pagoContenedores = apiGrid.getSelectedRows();
    if (pagoContenedores.length <= 0) {
        Swal.fire(
            "Seleccione contenedores",
            "Debe seleccionar al menos un contenedor de la lista",
            "warning",
        );
        return;
    }

    let suma = 0;
    let sumSalario = 0;
    let sumJustificado = 0;
    let sumDineroViaje = 0;

    pagoContenedores.forEach((c) => {
        suma = suma + parseFloat(c.MontoPago);
        sumSalario = sumSalario + parseFloat(c.SueldoViaje);
        sumDineroViaje =
            parseFloat(sumDineroViaje ?? 0) + parseFloat(c.DineroViaje ?? 0);
        sumJustificado = sumJustificado + parseFloat(c.GastosJustificados);
    });

    totalMontoPago = suma;

    sumaPago.textContent = moneyFormat(suma - totalPagoPrestamo);
    sumaSalario.textContent = moneyFormat(sumSalario);
    sumaDineroViaje.textContent = `- ${moneyFormat(sumDineroViaje)}`;
    sumaJustificados.textContent = `+ ${moneyFormat(sumJustificado)}`;
    contadorContenedores.textContent = `${pagoContenedores.length} de ${dNumViajes.textContent}`;

    const modalElement = document.getElementById("exampleModal");
    const bootstrapModal = new bootstrap.Modal(modalElement);
    bootstrapModal.show();
}
function activarRecalculo(prestamoPendiente) {
    document.querySelectorAll(".calc-input").forEach((input) => {
        input.addEventListener("input", function () {
            let sueldo =
                parseFloat(document.getElementById("edit_sueldo").value) || 0;
            let abono =
                parseFloat(document.getElementById("edit_abono").value) || 0;
            let dineroViaje =
                parseFloat(document.querySelector("input[readonly]").value) ||
                0;

            if (abono > prestamoPendiente) {
                alert("El abono no puede ser mayor al préstamo pendiente");
                document.getElementById("edit_abono").value = prestamoPendiente;
                abono = prestamoPendiente;
            }

            let total = sueldo + dineroViaje - prestamoPendiente - abono;

            document.getElementById("total_final").value = total.toFixed(2);

            if (total < 0) {
                document
                    .getElementById("total_final")
                    .classList.add("text-danger");
            } else {
                document
                    .getElementById("total_final")
                    .classList.remove("text-danger");
            }
        });
    });
}

function calcularResumen(rows) {
    let totalSueldo = 0;
    let totalDinero = 0;
    let totalJustificado = 0;
    let totalMontoPago = 0;
    rows.forEach((r) => {
        totalSueldo += parseFloat(r.SueldoViaje) || 0;
        totalDinero += parseFloat(r.DineroViaje) || 0;
        totalJustificado += parseFloat(r.GastosJustificados) || 0;
        totalMontoPago += parseFloat(r.MontoPago) || 0;
    });
    return { totalSueldo, totalDinero, totalJustificado, totalMontoPago };
}
function recalcularTotales() {
    const rowsGRID = apiGrid.getSelectedRows();
    const resumen = calcularResumen(rowsGRID);
    let d = dataRespons;
    let prestamoPendiente = parseFloat(d.prestamo_pendiente) || 0;
    let adelantoPendiente = parseFloat(d.adelanto_pendiente) || 0;
    let abono = parseFloat(document.getElementById("inputPrestamo").value) || 0;
    let abonoAdelanto =
        parseFloat(document.getElementById("inputAdelanto").value) || 0;
    let base =
        resumen.totalSueldo - resumen.totalDinero + resumen.totalJustificado;
    if (abono > prestamoPendiente) {
        abono = prestamoPendiente;
        document.getElementById("inputPrestamo").value = abono;
    }
    if (abono > base) {
        abono = base > 0 ? base : 0;
        document.getElementById("inputPrestamo").value = abono;
    }
    if (abonoAdelanto > adelantoPendiente) {
        abonoAdelanto = adelantoPendiente;
        document.getElementById("inputAdelanto").value = abonoAdelanto;
    }
    if (abonoAdelanto > base) {
        abonoAdelanto = base > 0 ? base : 0;
        document.getElementById("inputAdelanto").value = abonoAdelanto;
    }
    let totalFinal = base - (abono + abonoAdelanto);
    let prestamoRestante = prestamoPendiente - abono;
    document.getElementById("baseLabel").innerText =
        "Base: " + currencyFormatter(base);
    document.getElementById("prestamoLabel").innerText =
        "Préstamos (Abono: " + currencyFormatter(abono) + ")";
    document.getElementById("totalFinalLabel").innerText =
        currencyFormatter(totalFinal);
    document.getElementById("prestamoRestanteLabel").innerText =
        currencyFormatter(prestamoRestante);
    let adelantoRestante = adelantoPendiente - abonoAdelanto;
    document.getElementById("adelantoLabel").innerText =
        "Adelantos (Abono: " + currencyFormatter(abonoAdelanto) + ")";
    if (document.getElementById("adelantoRestanteLabel")) {
        document.getElementById("adelantoRestanteLabel").innerText =
            currencyFormatter(adelantoRestante);
    }
}
function renderResumen(selectedRows, data) {
    const resumen = calcularResumen(selectedRows);

    let prestamoPendiente = parseFloat(data.prestamo_pendiente) || 0;
    let adelantoPendiente = parseFloat(data.adelanto_pendiente) || 0;

    let prestamo = prestamoPendiente;
    let adelanto = adelantoPendiente;

    let base =
        resumen.totalSueldo - resumen.totalDinero + resumen.totalJustificado;

    let totalFinal = base - prestamo - adelanto;

    let html = `
    <div class="card shadow-none border bg-light p-3 mb-4">
        <div class="row">
            <!-- Columna Percepciones -->
            <div class="col-md-6 border-end">
                <h6 class="text-uppercase text-secondary font-weight-bolder text-xs mb-3">Percepciones (Ingresos)</h6>
                
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-sm">Total Sueldo Viajes:</span>
                    <span class="text-dark font-weight-bold">${currencyFormatter(resumen.totalSueldo)}</span>
                </div>
                
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-sm text-success">(+) Gastos Justificados:</span>
                    <span class="text-success font-weight-bold">+ ${currencyFormatter(resumen.totalJustificado)}</span>
                </div>
                
                <hr class="horizontal dark my-2">
                
                <div class="d-flex justify-content-between">
                    <span class="text-sm font-weight-bold text-primary" id="baseLabel">Base: ${currencyFormatter(base)}</span>
                    <span class="text-dark font-weight-bold">${currencyFormatter(resumen.totalSueldo + resumen.totalJustificado)}</span>
                </div>
            </div>
            
            <!-- Columna Deducciones -->
            <div class="col-md-6">
                <h6 class="text-uppercase text-secondary font-weight-bolder text-xs mb-3">Deducciones (Descuentos)</h6>
                
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-sm text-danger">(-) Dinero Viaje (Entregado):</span>
                    <span class="text-danger font-weight-bold">- ${currencyFormatter(resumen.totalDinero)}</span>
                </div>
                
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-sm fw-semibold" id="prestamoLabel">Préstamos (Abono: ${currencyFormatter(prestamo)})</span>
                        <input
                            type="number"
                            id="inputPrestamo"
                            class="form-control form-control-sm text-end w-auto ms-2"
                            value="${prestamo}"
                            min="0"
                            max="${prestamoPendiente}"
                            style="max-width:120px;"
                        >
                    </div>
                    <div class="d-flex justify-content-between text-xs text-muted mt-1 px-1">
                        <span>Pendiente: ${currencyFormatter(prestamoPendiente)}</span>
                        <span>Restante: <span id="prestamoRestanteLabel">${currencyFormatter(prestamoPendiente - prestamo)}</span></span>
                    </div>
                </div>
                
                <div class="mb-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-sm fw-semibold" id="adelantoLabel">Adelantos (Abono: ${currencyFormatter(adelanto)})</span>
                        <input
                            type="number"
                            id="inputAdelanto"
                            class="form-control form-control-sm text-end w-auto ms-2"
                            value="${adelanto}"
                            min="0"
                            max="${adelantoPendiente}"
                            style="max-width:120px;"
                        >
                    </div>
                    <div class="d-flex justify-content-between text-xs text-muted mt-1 px-1">
                        <span>Pendiente: ${currencyFormatter(adelantoPendiente)}</span>
                        <span>Restante: <span id="adelantoRestanteLabel">${currencyFormatter(adelantoPendiente - adelanto)}</span></span>
                    </div>
                </div>
            </div>
        </div>
        
        <hr class="horizontal dark my-3">
        
        <div class="row align-items-center">
            <div class="col-md-6">
                <span class="text-xs text-muted">Operador: <strong>${operadorNombre}</strong></span>
            </div>
            <div class="col-md-6 text-end">
                <div class="d-flex justify-content-end align-items-baseline">
                    <span class="text-sm me-3 font-weight-bold text-uppercase text-dark">Total Neto a Pagar:</span>
                    <span class="text-success font-weight-bolder h4 mb-0" id="totalFinalLabel">
                        ${currencyFormatter(totalFinal)}
                    </span>
                </div>
            </div>
        </div>
    </div>
    `;

    document.getElementById("previewResumen").innerHTML = html;

    const inputPrestamo = document.getElementById("inputPrestamo");
    const inputAdelanto = document.getElementById("inputAdelanto");

    if (inputPrestamo) {
        inputPrestamo.addEventListener("input", recalcularTotales);
    }

    if (inputAdelanto) {
        inputAdelanto.addEventListener("input", recalcularTotales);
    }

    recalcularTotales();
}

function renderViajes(rows) {
    const tbody = document.querySelector("#tablaViajes tbody");

    if (!rows.length) {
        document.getElementById("sectionViajes").style.display = "none";
        return;
    }

    document.getElementById("sectionViajesLabel").textContent =
        `Detalle Viajes (${rows.length})`;

    document.getElementById("sectionViajes").style.display = "block";

    tbody.innerHTML = rows
        .map(
            (r) => `
        <tr>
            <td>${r.Contenedores}</td>
            <td class="text-end">${currencyFormatter(r.SueldoViaje)}</td>
            <td class="text-end">${currencyFormatter(r.DineroViaje)}</td>
            <td class="text-end">${currencyFormatter(r.GastosJustificados)}</td>
            <td class="text-end">${currencyFormatter(r.MontoPago)}</td>
        </tr>
    `,
        )
        .join("");
}

function renderJustificados(data) {
    const tbody = document.querySelector("#tablaJustificados tbody");

    if (!data.length) {
        document.getElementById("sectionJustificados").style.display = "none";
        return;
    }

    document.getElementById("sectionJustificados").style.display = "block";

    tbody.innerHTML = data
        .map(
            (j) => `
        <tr>
            <td>${j.contenedor}</td>
            <td>${j.descripcion_gasto}</td>
            <td class="text-end">${currencyFormatter(j.monto)}</td>
        </tr>
    `,
        )
        .join("");
}

function formatearFechaSgt(val) {
    if (!val) return "";
    if (typeof val === "string" && val.includes("T")) {
        const datePart = val.split("T")[0];
        const parts = datePart.split("-");
        if (parts.length === 3) {
            return `${parts[2]}-${parts[1]}-${parts[0]}`;
        }
    }
    return val;
}

function renderDineroViaje(data) {
    const tbody = document.querySelector("#tablaDineroViaje tbody");

    if (!data.length) {
        document.getElementById("sectionDineroViaje").style.display = "none";
        return;
    }

    document.getElementById("sectionDineroViaje").style.display = "block";

    tbody.innerHTML = data
        .map(
            (d) => `
        <tr>
            <td>${d.num_contenedor}</td>
            <td>${d.motivo}</td>
            <td class="text-end">${currencyFormatter(d.monto)}</td>
            <td>${formatearFechaSgt(d.fecha_entrega_monto)}</td>
        </tr>
    `,
        )
        .join("");
}

function renderDeudas(data) {
    const tbody = document.querySelector("#tablaDeudas tbody");

    document.getElementById("sectionDeudas").style.display = "none";

    tbody.innerHTML = data
        .map(
            (d) => `
        <tr>
            <td>${d.tipo}${d.etiqueta_origen ? `<br><span class="badge bg-info bg-opacity-25 text-dark" style="font-size: 0.64rem; padding: 2px 5px; font-weight: 500;">${d.etiqueta_origen}</span>` : ""}</td>
            <td>${formatearFechaSgt(d.fecha_prestamo)}</td>
            <td class="text-end">${currencyFormatter(d.cantidad)}</td>
            <td class="text-end">${currencyFormatter(d.total_pagado)}</td>
            <td class="text-end">${currencyFormatter(d.cantidad - d.total_pagado)}</td>
        </tr>
    `,
        )
        .join("");
}
function renderVistaPrevia(selectedRows, data) {
    renderResumen(selectedRows, data);

    renderViajes(selectedRows);

    renderJustificados(data.justificados || []);

    renderDineroViaje(data.dinero_viaje || []);

    renderDeudas(data.prestamosadelantosDetalles || []);

    document.getElementById("modalPreviewLabel").innerText =
        "Vista Previa Liquidación " + operadorNombre;

    btnConfirmaPagov2.disabled = false;
    new bootstrap.Modal(document.getElementById("modalPreview")).show();
}
document.getElementById("btnPreview").addEventListener("click", () => {
    const selectedRows = apiGrid.getSelectedRows();

    if (!selectedRows.length) {
        alert("Selecciona al menos un viaje");
        return;
    }

    const ids = selectedRows.map((v) => v.IdContenedor);

    fetch("/liquidacion/vista-previa", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')
                .content,
        },
        body: JSON.stringify({
            operador_id: idOperador,
            viajes: ids,
        }),
    })
        .then((res) => res.json())
        .then((data) => {
            dataRespons = data;

            renderVistaPrevia(selectedRows, data);
        });
});
function confirmarLiquidacion() {
    let total = document.getElementById("totalFinalLabel").innerText;

    Swal.fire({
        title: "Confirmar Liquidación",
        html: `
            <div style="font-size:16px">
               <b>${operadorNombre}</b><br><br>
                Total a pagar:<br>
                <h3>${total}</h3>
            </div>
        `,
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Confirmar",
        cancelButtonText: "Cancelar",
        confirmButtonColor: "#28a745",
        cancelButtonColor: "#d33",
    }).then((result) => {
        if (result.isConfirmed) {
            aplicarPago();
        }
    });
}
function aplicarPago() {
    let banco = document.getElementById("cmbBankOne");
    let FechaAplicacionPago = document.getElementById(
        "FechaAplicacionPago",
    ).value;

    if (banco.value == "null") {
        Swal.fire(
            "Seleccione cuenta de retiro",
            "Por favor seleccione la cuenta de retiro",
            "warning",
        );
        return;
    }

    if (!FechaAplicacionPago) {
        Swal.fire(
            "Seleccione Fecha aplicacion",
            "Por favor seleccione fecha aplicacion para el pago",
            "warning",
        );
        return;
    }

    let pagoContenedores = apiGrid.getSelectedRows();
    let bancoId = banco.value;

    let totalPagoPrestamo =
        parseFloat(document.getElementById("inputPrestamo")?.value) || 0;

    let totalPagoAdelanto =
        parseFloat(document.getElementById("inputAdelanto")?.value) || 0;

    let totalMontoPago =
        parseFloat(
            document
                .getElementById("totalFinalLabel")
                .innerText.replace(/[$,]/g, ""),
        ) || 0;

    let _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");

    let _IdOperador = parseInt(IdOperador.value, 10);

    btnConfirmaPagov2.disabled = true;

    Swal.fire({
        title: "Procesando...",
        text: "Registrando pago y liquidación. Por favor espere...",
        allowOutsideClick: false,
        didOpen: () => {
            Swal.showLoading();
        },
    });

    $.ajax({
        url: "/liquidaciones/viajes/aplicar-pago",
        type: "post",
        data: {
            _token,
            _IdOperador,
            pagoContenedores,
            bancoId,
            totalMontoPago,
            totalPagoPrestamo,
            totalPagoAdelanto,
            FechaAplicacionPago,
        },

        success: (response) => {
            Swal.fire(response.Titulo, response.Mensaje, response.TMensaje);

            if (response.TMensaje == "success") {
                $("#btnDescargar").attr("data-id", response.IdLiquidacion);
                if (typeof mostrarViajesOperador === "function") {
                    mostrarViajesOperador(IdOperador.value);
                }
                btnConfirmaPagov2.disabled = true; // Permanecer bloqueado tras éxito
            } else {
                btnConfirmaPagov2.disabled = false; // Habilitar si la lógica de negocio falló
            }
        },

        error: () => {
            Swal.fire("Error", "Ha ocurrido un error al procesar el pago", "error");
            btnConfirmaPagov2.disabled = false;
        },
    });
}

// btnSummaryPayment.addEventListener("click", () => {
//     summaryPay();
// });

btnConfirmaPagov2.addEventListener("click", () => {
    confirmarLiquidacion();
});

btnJustificar.addEventListener("click", () => {
    openModalJustificar("justificar-multiple");
});

btnDineroViaje.addEventListener("click", () => {
    openModalJustificar("dinero_viaje");
});

document.getElementById("btnDescargar").addEventListener("click", function () {
    let reporteId = $(this).data("id");

    if (!reporteId) {
        const contenido = document.getElementById("modalPreview").innerHTML;
        const ventana = window.open("", "", "width=900,height=700");
        ventana.document.write(`
             <html>
         <head>
                <title>Liquidación Operador</title>
                 <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
               <style>
                    body { padding: 20px; }
                    table { width: 100%; }
                </style>
             </head>
             <body>
                 ${contenido}
             </body>
             </html>
         `);
        ventana.document.close();
        ventana.focus();
        // Espera a que cargue antes de imprimir
        ventana.onload = function () {
            ventana.print();
            ventana.close();
        };
    } else {
        let _token = document
            .querySelector('meta[name="csrf-token"]')
            .getAttribute("content");

        $.ajax({
            url: "/liquidaciones/historial/pagos/comprobante",
            method: "POST",
            data: {
                _token: _token,
                IdOperacion: reporteId,
                fileType: "pdf",
            },
            xhrFields: {
                responseType: "blob", // Asegura que el tipo de respuesta sea un Blob
            },
            success: function (response) {
                if (response instanceof Blob) {
                    var blob = new Blob([response], {
                        type: "application/pdf",
                    });
                    var url = URL.createObjectURL(blob);

                    var a = document.createElement("a");
                    a.style.display = "none";
                    a.href = url;
                    a.target = "_blank";
                    // a.download = 'Cuentas_por_pagar_{{ date('d-m-Y') }}.' + fileType;
                    document.body.appendChild(a);

                    // Inicia la descarga
                    a.click();

                    // Limpiar después de la descarga
                    window.URL.revokeObjectURL(url);
                    document.body.removeChild(a);

                    location.reload();
                } else {
                    console.error(
                        "La respuesta no es un Blob válido:",
                        response,
                    );
                }

                // alert('El archivo se ha descargado correctamente.');
            },
            error: function (xhr, status, error) {
                console.error(error);
                alert("Ocurrió un error al exportar los datos.");
            },
        });
    }
});

function openModalJustificar(accion = "justificar") {
    let justificaContenedores = apiGrid.getSelectedRows();
    let modalElement = null;

    if (justificaContenedores.length != 1 && accion != "justificar-multiple") {
        Swal.fire(
            "Seleccione un contenedor",
            "Debe seleccionar solo un contenedor de la lista",
            "warning",
        );
        return false;
    } else if (
        justificaContenedores.length < 1 &&
        accion == "justificar-multiple"
    ) {
        Swal.fire(
            "Seleccione contenedores",
            "Debe seleccionar al menos un contenedor de la lista",
            "warning",
        );
        return false;
    }

    if (accion == "justificar-multiple") {
        modalElement = document.getElementById("modal-justificar-multiple");

        // Ajuste del ancho del modal-dialog, no del grid
        const modalDialog = modalElement.querySelector(".modal-dialog");
        modalDialog.style.maxWidth = `${Math.min(200 + justificaContenedores.length * 250, 1200) + 20}px`;

        // Crear el grid, solo ajusta altura, no ancho
        crearPivotTable(justificaContenedores);
    } else {
        modalElement = document.getElementById("modal-justificar");
    }

    // Ajuste de títulos y campos
    document.querySelector("#actionTitle").textContent =
        accion == "justificar" ? "Justificar gastos" : "Registro dinero viaje";
    const bancoRetiro = document.querySelector("#bancoRetiro");
    accion == "justificar"
        ? bancoRetiro.classList.add("d-none")
        : bancoRetiro.classList.remove("d-none");
    document
        .getElementById("btnJustificar")
        .setAttribute("data-sgt-action", accion);

    const bootstrapModal = new bootstrap.Modal(modalElement);
    bootstrapModal.show();
}

function crearPivotTable(gridselectedrows) {
    const container = document.getElementById("gridJustificar");

    // Leer justificaciones guardadas
    let justificaciones = [];
    const saved = localStorage.getItem("justificaciones");
    if (saved) {
        try {
            const parsed = JSON.parse(saved);
            if (Array.isArray(parsed)) justificaciones = parsed;
        } catch (e) {
            console.error("Error al leer localStorage:", e);
        }
    }

    const contenedoresSeleccionados = gridselectedrows.map(
        (c) => c.IdContenedor,
    );
    let dataParaJustificar = [];

    // Agrupar justificaciones por contenedor
    const agrupadoPorContenedor = {};
    contenedoresSeleccionados.forEach((id) => {
        agrupadoPorContenedor[id] = justificaciones.filter((item) =>
            Object.keys(item).some((k) => k.includes(`|${id}`)),
        );
    });

    // Calcular el número máximo de filas necesarias
    const maxFilas = Math.max(
        ...contenedoresSeleccionados.map(
            (id) => agrupadoPorContenedor[id].length,
        ),
        10,
    );

    // Crear estructura inicial de datos
    for (let i = 0; i < maxFilas; i++) {
        let fila = {};
        contenedoresSeleccionados.forEach((id) => {
            const registro = agrupadoPorContenedor[id][i] || {};
            fila[`id_registro|${id}`] = registro[`id_registro|${id}`] ?? "";
            fila[`motivo|${id}`] = registro[`motivo|${id}`] ?? "";
            fila[`monto|${id}`] = registro[`monto|${id}`] ?? "";
        });
        dataParaJustificar.push(fila);
    }

    // Calcular totales iniciales
    const totales = {};
    contenedoresSeleccionados.forEach((id) => {
        let total = 0;
        dataParaJustificar.forEach((fila) => {
            const monto = parseFloat(fila[`monto|${id}`]);
            if (!isNaN(monto)) total += monto;
        });
        totales[id] = total;
    });

    const columns = [];
    const nestedHeadersLevel1 = [];
    const nestedHeadersLevel2 = [];

    gridselectedrows.forEach((c) => {
        const totalFormateado = new Intl.NumberFormat("es-MX", {
            style: "currency",
            currency: "MXN",
            minimumFractionDigits: 2,
        }).format(totales[c.IdContenedor] || 0);

        nestedHeadersLevel1.push({
            label: `${c.Contenedores}<br><span style="font-size: 14px; color: #008000;">${totalFormateado}</span>`,
            colspan: 2,
        });

        nestedHeadersLevel2.push("Concepto", "Monto");

        columns.push(
            {
                data: `motivo|${c.IdContenedor}`,
                editor: "text",
                className: "htCenter htMiddle",
                width: 150,
            },
            {
                data: `monto|${c.IdContenedor}`,
                type: "numeric",
                className: "htRight htMiddle",
                width: 100,
                numericFormat: { pattern: "0,0.00", culture: "es-MX" },
            },
        );
    });

    let anchoGrid =
        columns.reduce((sum, col) => sum + (col.width || 100), 0) + 50;
    if (gridselectedrows.length === 1) anchoGrid += 100;

    container.style.width = `${anchoGrid}px`;
    const alturaTabla = Math.min(260 + gridselectedrows.length * 30, 800);
    container.style.height = `${alturaTabla + 60}px`;

    function recalcularTotales() {
        contenedoresSeleccionados.forEach((id) => {
            let total = 0;
            dataParaJustificar.forEach((fila) => {
                const monto = parseFloat(fila[`monto|${id}`]);
                if (!isNaN(monto)) total += monto;
            });
            totales[id] = total;
        });

        window.hotInstance.updateSettings({
            nestedHeaders: [
                [
                    ...gridselectedrows.map((c) => ({
                        label: `${c.Contenedores}<br><span style="font-size: 14px; color: #008000;">${totales[c.IdContenedor].toLocaleString("es-MX", { style: "currency", currency: "MXN", minimumFractionDigits: 2 })}</span>`,
                        colspan: 2,
                    })),
                ],
                nestedHeadersLevel2,
            ],
        });
    }

    if (window.hotInstance) {
        window.hotInstance.updateSettings({
            data: dataParaJustificar,
            columns,
            nestedHeaders: [nestedHeadersLevel1, nestedHeadersLevel2],
            stretchH: "none",
            height: alturaTabla,
            viewportRowRenderingOffset: 0,
        });
        window.hotInstance.render();
        window.hotInstance.refreshDimensions();
    } else {
        window.hotInstance = new Handsontable(container, {
            data: dataParaJustificar,
            columns,
            nestedHeaders: [nestedHeadersLevel1, nestedHeadersLevel2],
            rowHeaders: true,
            stretchH: "none",
            manualColumnResize: true,
            manualRowResize: true,
            contextMenu: true,
            height: alturaTabla,
            viewportRowRenderingOffset: 0,
            licenseKey: "non-commercial-and-evaluation",
            afterChange: function (changes, source) {
                if (source === "loadData") return;
                guardarJustificacionesEnLocalStorage();
                recalcularTotales();
            },
        });
    }

    recalcularTotales();

    const modal = document.getElementById("modal-justificar-multiple");
    const modalDialog = modal.querySelector(".modal-dialog");
    modalDialog.style.maxWidth = `${anchoGrid + 60}px`;

    modal.addEventListener(
        "shown.bs.modal",
        () => {
            window.hotInstance.render();
            window.hotInstance.refreshDimensions();
        },
        { once: true },
    );
}
function guardarJustificacionesEnLocalStorage() {
    const data = window.hotInstance.getSourceData();
    localStorage.setItem("justificaciones", JSON.stringify(data));
    console.log("Datos guardados en localStorage");
}
document
    .getElementById("btnLimpiarTabla")
    .addEventListener("click", function () {
        Swal.fire({
            title: "¿Estás seguro?",
            text: "Se eliminarán todos los datos capturados en la tabla.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#d33",
            cancelButtonColor: "#3085d6",
            confirmButtonText: "Sí, limpiar",
            cancelButtonText: "Cancelar",
        }).then((result) => {
            if (result.isConfirmed) {
                let dataParaJustificar = window.hotInstance.getSourceData();
                dataParaJustificar = dataParaJustificar.map((fila) => {
                    const nuevaFila = {};
                    Object.keys(fila).forEach((k) => (nuevaFila[k] = ""));
                    return nuevaFila;
                });

                window.hotInstance.loadData(dataParaJustificar);
                limpiarJustificacionesLocalStorage();
            }
        });
    });

function limpiarJustificacionesLocalStorage() {
    localStorage.removeItem("justificaciones");
}
document.getElementById("btnAddRow").addEventListener("click", () => {
    if (window.hotInstance) {
        hotInstance.alter("insert_row", hotInstance.countRows());
    } else {
        console.log("La tabla no está inicializada", "error");
    }
});

function justificarGasto() {
    let monto = document.getElementById("txtMonto").value;
    if (monto.length == 0) {
        Swal.fire(
            "Ingrese Monto",
            "Por favor introduzca el monto del gasto que está justificando",
            "warning",
        );
        return false;
    }

    let txtDescripcion = document.getElementById("txtDescripcion").value;

    if (txtDescripcion.length == 0) {
        Swal.fire(
            "Ingrese descripción",
            "Por favor introduzca la descripción del gasto que está justificando",
            "warning",
        );
        return false;
    }

    let justificaContenedores = apiGrid.getSelectedRows();
    let DineroViaje = 0;
    let GastosJustificados = 0;
    let numContenedor;
    let IdOperador = null;
    justificaContenedores.forEach((cn) => {
        DineroViaje = cn.DineroViaje;
        GastosJustificados = cn.GastosJustificados || 0;
        numContenedor = cn.ContenedorPrincipal;
        IdOperador = cn.IdOperador;
    });

    let sinJustificar = DineroViaje - GastosJustificados;
    let montoJustificacion = reverseMoneyFormat(
        document.getElementById("txtMonto").value,
    );

    let _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");

    if (txtDescripcion.length == 0) {
        Swal.fire(
            "Ingrese descripcion",
            "Por favor introduzca la descripción del gasto que está justificando",
            "warning",
        );
        return false;
    }

    let payload = {
        _token,
        montoJustificacion,
        numContenedor,
        txtDescripcion,
        sinJustificar,
    };

    let accion = document.getElementById("btnJustificar").dataset.sgtAction;
    let url = null;
    if (accion == "dinero_viaje") {
        let cmbBancoRetiro = document.querySelector("#cmbBancoRetiro");
        let FechaAplicacionDinero = document.getElementById(
            "FechaAplicacionDinero",
        ).value;
        if (cmbBancoRetiro.value == "null")
            return Swal.fire(
                "Seleccione cuenta retiro",
                "Por favor seleccione banco de donde se retira el recurso",
                "warning",
            );
        if (!FechaAplicacionDinero)
            return Swal.fire(
                "Fecha aplicacion",
                "Por favor seleccione fecha aplicacion para movimeinto en banco",
                "warning",
            );

        payload = {
            ...payload,
            bank: cmbBancoRetiro.value,
            FechaAplicacionDinero: FechaAplicacionDinero,
        };
        url = "/liquidaciones/viajes/dinero_para_viaje";
    } else {
        url = "/liquidaciones/viajes/gastos/justificar";
    }

    $.ajax({
        url: url,
        type: "post",
        data: payload,
        beforeSend: () => {},
        success: (response) => {
            Swal.fire(response.Titulo, response.Mensaje, response.TMensaje);
            $("#exampleModal").modal("hide");
            if (response.TMensaje == "success") {
                document.getElementById("txtMonto").value = "";
                document.getElementById("txtDescripcion").value = "";
                mostrarViajesOperador(IdOperador);
            }
        },
        error: (error) => {
            Swal.fire("Error", "Ocurre un problema", "error");
        },
    });
}

function justificarGastoMultiple() {
    const allData = window.hotInstance.getSourceData();
    const gridselectedrows = apiGrid.getSelectedRows();

    const payload = [];
    const errores = [];

    allData.forEach((fila, rowIndex) => {
        gridselectedrows.forEach((c) => {
            const motivoKey = `motivo|${c.IdContenedor}`;
            const montoKey = `monto|${c.IdContenedor}`;

            const motivo = fila[motivoKey]?.trim() || "";
            const monto = fila[montoKey];

            if (!c.id_contenedor) {
                if (motivo && (!monto || isNaN(monto) || monto <= 0)) {
                    errores.push(
                        `Contenedor: ${c.Contenedores}, Fila: ${rowIndex + 1}`,
                    );

                    const colIndex = window.hotInstance.propToCol(montoKey);
                    resaltarCelda(rowIndex, colIndex, 8);
                }
            }

            if (c.IdContenedor && motivo && monto > 0) {
                payload.push({
                    idviatico: fila[`id_registro|${c.IdContenedor}`] || null,
                    IdContenedor: c.IdContenedor,
                    motivo,
                    monto: monto || 0,
                });
            }
        });
    });

    if (errores.length > 0) {
        Swal.fire({
            icon: "warning",
            title: "Faltan montos válidos",
            html: "Revisa las siguientes filas:<br>" + errores.join("<br>"),
        });
        return;
    }
    let token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");

    const btnGuardar = document.querySelector("#btnGuardarJustificacion");
    if (btnGuardar) btnGuardar.disabled = true;

    Swal.fire({
        title: "Guardando justificaciones...",
        text: "Por favor espere mientras se registran los viáticos.",
        allowOutsideClick: false,
        allowEscapeKey: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });

    fetch("/liquidaciones/viajes/gastos/justificar-multiple", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": token,
        },
        body: JSON.stringify({ filas: payload }),
    })
        .then((res) => res.json())
        .then((res) => {
            if (btnGuardar) btnGuardar.disabled = false;
            Swal.fire({
                icon: "success",
                title: "Guardado exitoso",
                text: "Las justificaciones se enviaron correctamente.",
            });
            limpiarJustificacionesLocalStorage();
            $("#modal-justificar-multiple").modal("hide");
            const IdOperador =
                gridselectedrows.length > 0
                    ? gridselectedrows[0].IdOperador
                    : null;
            if (IdOperador) {
                mostrarViajesOperador(IdOperador);
            }
        })
        .catch((err) => {
            if (btnGuardar) btnGuardar.disabled = false;
            console.error(err);
            Swal.fire({
                icon: "error",
                title: "Error al guardar",
                text: "Ocurrió un problema al enviar los datos al servidor.",
            });
        });
}

function resaltarCelda(row, col, veces = 3, intervalo = 300) {
    let count = 0;
    const celda = window.hotInstance.getCell(row, col);

    if (!celda) return;

    const originalBg = celda.style.backgroundColor;

    const blink = setInterval(() => {
        celda.style.backgroundColor = count % 2 === 0 ? "#ffcccc" : originalBg;
        count++;
        if (count > veces * 2) {
            celda.style.backgroundColor = originalBg;
            clearInterval(blink);
        }
    }, intervalo);
}

$(".moneyformat").on("focus", (e) => {
    var val = e.target.value;
    e.target.value = reverseMoneyFormat(val);
});

$(".moneyformat").on("blur", (e) => {
    var val = e.target.value;
    e.target.value = moneyFormat(val);
});

// =========================================================================
// GESTIÓN Y ELIMINACIÓN DE DINERO PARA VIAJE EXTRA (SPEC-008)
// =========================================================================

if (btnGestionarDineroViaje) {
    btnGestionarDineroViaje.addEventListener("click", () => {
        abrirModalGestionarDineroViaje();
    });
}

function abrirModalGestionarDineroViaje() {
    let seleccionados = apiGrid ? apiGrid.getSelectedRows() : [];
    if (!seleccionados || seleccionados.length === 0) {
        // Fallback a todos los viajes en pantalla
        seleccionados = (dataRespons && dataRespons.viajes) ? dataRespons.viajes : [];
    }

    if (!seleccionados || seleccionados.length === 0) {
        Swal.fire("Atención", "No hay viajes cargados para consultar el dinero de viaje.", "warning");
        return;
    }

    const idContenedores = seleccionados.map(c => c.IdContenedor);
    const tbody = document.getElementById("tbodyDinerosViaje");
    tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3"><i class="fa fa-spinner fa-spin me-2"></i>Consultando entregas de dinero...</td></tr>';

    const modalElem = document.getElementById("modal-historial-dinero");
    const bsModal = new bootstrap.Modal(modalElem);
    bsModal.show();

    let token = document.querySelector('meta[name="csrf-token"]').getAttribute("content");

    fetch("/liquidaciones/viajes/dinero-viaje/lista", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": token
        },
        body: JSON.stringify({ id_contenedores: idContenedores })
    })
    .then(r => r.json())
    .then(res => {
        if (!res.success || !res.data || res.data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-3">No hay registros de dinero para viaje para los viajes seleccionados.</td></tr>';
            return;
        }

        tbody.innerHTML = "";
        res.data.forEach(item => {
            const tr = document.createElement("tr");

            let tipoBadge = "";
            let accionBtn = "";

            if (item.es_cancelacion) {
                tipoBadge = '<span class="badge bg-secondary">Cancelación / Neteo</span>';
                accionBtn = '<span class="text-muted small">Neteado</span>';
            } else if (item.es_principal) {
                tipoBadge = '<span class="badge bg-primary">Principal (Planeación)</span>';
                accionBtn = `<button type="button" class="btn btn-xs btn-outline-warning text-dark fw-bold" onclick="eliminarDineroViajeModal(${item.id}, ${item.monto}, '${item.num_contenedor}', true)">
                                <i class="fa fa-ban me-1"></i> Eliminar Principal
                             </button>`;
            } else {
                tipoBadge = '<span class="badge bg-success">Extra (Liquidación)</span>';
                accionBtn = `<button type="button" class="btn btn-xs btn-outline-danger" onclick="eliminarDineroViajeModal(${item.id}, ${item.monto}, '${item.num_contenedor}', false)">
                                <i class="fa fa-trash me-1"></i> Eliminar Extra
                             </button>`;
            }

            const montoClase = item.es_cancelacion ? "text-danger fw-bold" : "text-success fw-bold";
            const montoSigno = item.es_cancelacion ? "-$" : "$";

            tr.innerHTML = `
                <td><strong>${item.num_contenedor}</strong></td>
                <td>${item.fecha || 'N/A'}</td>
                <td>${item.motivo || 'Dinero para viaje'}</td>
                <td>${item.banco}</td>
                <td class="text-end ${montoClase}">${montoSigno}${Math.abs(item.monto).toLocaleString("es-MX", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                <td class="text-center">${tipoBadge}</td>
                <td class="text-center">${accionBtn}</td>
            `;
            tbody.appendChild(tr);
        });
    })
    .catch(err => {
        console.error(err);
        tbody.innerHTML = '<tr><td colspan="7" class="text-center text-danger py-3">Error al cargar registros.</td></tr>';
    });
}

window.eliminarDineroViajeModal = function(idDinero, monto, numContenedor, esPrincipal = false) {
    const titulo = esPrincipal ? "¿Eliminar Dinero Principal de Planeación?" : "¿Eliminar dinero extra de viaje?";
    const mensajeAlerta = esPrincipal
        ? `¿Estás seguro de cancelar el <strong>Dinero Principal</strong> de <strong>$${Number(monto).toLocaleString('es-MX', { minimumFractionDigits: 2 })}</strong> del contenedor <strong>${numContenedor}</strong>?<br><br>` +
          `<div class="alert alert-warning text-start small mb-0">` +
          `<strong>Atención:</strong> Este es el dinero asignado originalmente en Planeación. Al eliminarlo:<br>` +
          `• Se generará la devolución bancaria y neteo negativo (-$${Number(monto).toLocaleString('es-MX', { minimumFractionDigits: 2 })}).<br>` +
          `• La asignación del viaje quedará con $0.00 en dinero para viaje.<br>` +
          `• Se reintegrará el saldo al pago del operador.</div>`
        : `¿Estás seguro de cancelar el dinero extra de <strong>$${Number(monto).toLocaleString('es-MX', { minimumFractionDigits: 2 })}</strong> del contenedor <strong>${numContenedor}</strong>?<br><br>` +
          `<small class="text-muted">Se generará la devolución bancaria, se insertará un registro de neteo negativo y se reintegrará al saldo del operador.</small>`;

    Swal.fire({
        title: titulo,
        html: mensajeAlerta,
        icon: esPrincipal ? "warning" : "question",
        showCancelButton: true,
        confirmButtonColor: "#d33",
        cancelButtonColor: "#6c757d",
        confirmButtonText: esPrincipal ? "Sí, eliminar Dinero Principal" : "Sí, cancelar dinero extra",
        cancelButtonText: "No, conservar"
    }).then((result) => {
        if (result.isConfirmed) {
            let token = document.querySelector('meta[name="csrf-token"]').getAttribute("content");
            mostrarLoading();

            fetch("/liquidaciones/viajes/dinero-viaje/eliminar", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": token
                },
                body: JSON.stringify({ id_dinero_contenedor: idDinero })
            })
            .then(r => r.json())
            .then(res => {
                ocultarLoading();
                if (res.success) {
                    Swal.fire({
                        icon: "success",
                        title: res.Titulo,
                        text: res.Mensaje
                    });
                    // Refrescar modal y viajes del operador
                    abrirModalGestionarDineroViaje();
                    const opVal = (IdOperador && IdOperador.value) ? IdOperador.value : (typeof IdOperador === "string" ? IdOperador : null);
                    if (opVal) {
                        mostrarViajesOperador(opVal);
                    }
                } else {
                    Swal.fire({
                        icon: res.TMensaje || "error",
                        title: res.Titulo || "No se pudo cancelar",
                        text: res.Mensaje || "Ocurrió un error inesperado"
                    });
                }
            })
            .catch(err => {
                ocultarLoading();
                console.error(err);
                Swal.fire("Error", "Ocurrió un error de conexión al cancelar el dinero.", "error");
            });
        }
    });
};

// =========================================================================
// GESTIÓN Y ELIMINACIÓN DE VIÁTICOS DE OPERADOR (SPEC-008)
// =========================================================================

if (btnVerViaticosGuardados) {
    btnVerViaticosGuardados.addEventListener("click", () => {
        abrirModalGestionarViaticos();
    });
}

function abrirModalGestionarViaticos() {
    const tbody = document.getElementById("tbodyViaticosGuardados");
    tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3"><i class="fa fa-spinner fa-spin me-2"></i>Cargando viáticos guardados...</td></tr>';

    const modalElem = document.getElementById("modal-gestionar-viaticos");
    const bsModal = new bootstrap.Modal(modalElem);
    bsModal.show();

    // Obtener los contenedores seleccionados en el grid principal
    let seleccionados = apiGrid ? apiGrid.getSelectedRows() : [];
    let idContenedores = [];

    if (seleccionados && seleccionados.length > 0) {
        idContenedores = seleccionados.map(s => s.IdContenedor).filter(Boolean);
    }

    // Fallback: si no hay seleccionados en el grid, tomar todas las filas de la tabla
    if (idContenedores.length === 0 && apiGrid) {
        apiGrid.forEachNode(node => {
            if (node.data && node.data.IdContenedor) {
                idContenedores.push(node.data.IdContenedor);
            }
        });
    }

    if (idContenedores.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">No hay viajes cargados para consultar viáticos.</td></tr>';
        return;
    }

    let token = document.querySelector('meta[name="csrf-token"]').getAttribute("content");

    fetch("/liquidaciones/viajes/gastos/guardados", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": token
        },
        body: JSON.stringify({ id_contenedores: idContenedores })
    })
    .then(r => r.json())
    .then(res => {
        if (!res.success || !res.data || res.data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">No hay justificaciones de viáticos registradas para estos viajes.</td></tr>';
            return;
        }

        tbody.innerHTML = "";
        let ultimoContenedor = null;

        res.data.forEach(v => {
            // Fila divisoria visual de contenedor si cambia de contenedor
            if (v.contenedor !== ultimoContenedor) {
                ultimoContenedor = v.contenedor;
                const trHeader = document.createElement("tr");
                trHeader.className = "table-light border-top border-bottom border-secondary";
                trHeader.innerHTML = `
                    <td colspan="4" class="fw-bold text-primary py-2">
                        <i class="fa fa-truck me-1"></i> Contenedor: <span class="badge bg-secondary">${v.contenedor}</span>
                    </td>
                `;
                tbody.appendChild(trHeader);
            }

            const tr = document.createElement("tr");
            tr.innerHTML = `
                <td class="ps-4"><strong>${v.contenedor}</strong></td>
                <td>${v.descripcion || 'Sin descripción'}</td>
                <td class="text-end fw-bold text-dark">$${Number(v.monto).toLocaleString("es-MX", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                <td class="text-center">
                    <button type="button" class="btn btn-xs btn-outline-danger" onclick="eliminarViaticoGuardado(${v.id}, ${v.monto}, '${(v.descripcion || '').replace(/'/g, "\\'")}')">
                        <i class="fa fa-trash me-1"></i> Eliminar
                    </button>
                </td>
            `;
            tbody.appendChild(tr);
        });
    })
    .catch(err => {
        console.error(err);
        tbody.innerHTML = '<tr><td colspan="4" class="text-center text-danger py-3">Error al consultar viáticos en el servidor.</td></tr>';
    });
}

window.eliminarViaticoGuardado = function(idViatico, monto, descripcion) {
    Swal.fire({
        title: "¿Eliminar viático de operador?",
        html: `¿Estás seguro de eliminar el viático <strong>"${descripcion}"</strong> por <strong>$${Number(monto).toLocaleString('es-MX', { minimumFractionDigits: 2 })}</strong>?<br><br>` +
              `<small class="text-muted">Se descontará de las deducciones del operador y se cancelará el gasto unificado. No se afectarán cuentas bancarias.</small>`,
        icon: "warning",
        showCancelButton: true,
        confirmButtonColor: "#d33",
        cancelButtonColor: "#6c757d",
        confirmButtonText: "Sí, eliminar viático",
        cancelButtonText: "Cancelar"
    }).then((result) => {
        if (result.isConfirmed) {
            let token = document.querySelector('meta[name="csrf-token"]').getAttribute("content");
            mostrarLoading();

            fetch("/liquidaciones/viajes/gastos/eliminar-viatico", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": token
                },
                body: JSON.stringify({ idviatico: idViatico })
            })
            .then(r => r.json())
            .then(res => {
                ocultarLoading();
                if (res.success) {
                    Swal.fire({
                        icon: "success",
                        title: res.Titulo,
                        text: res.Mensaje
                    });

                    // Cerrar modales y limpiar cache local
                    $("#modal-gestionar-viaticos").modal("hide");
                    $("#modal-justificar-multiple").modal("hide");
                    localStorage.removeItem("justificaciones");

                    const opVal = (IdOperador && IdOperador.value) ? IdOperador.value : (typeof IdOperador === "string" ? IdOperador : null);
                    if (opVal) {
                        mostrarViajesOperador(opVal);
                    }
                } else {
                    Swal.fire({
                        icon: res.TMensaje || "error",
                        title: res.Titulo || "Error",
                        text: res.Mensaje || "No se pudo eliminar el viático"
                    });
                }
            })
            .catch(err => {
                ocultarLoading();
                console.error(err);
                Swal.fire("Error", "Error de conexión al eliminar el viático.", "error");
            });
        }
    });
};
