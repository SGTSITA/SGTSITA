(function () {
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
        applyFilter: "Aplicar filtro",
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
        noRowsToShow: "Sin contenedores para el periodo y filtros seleccionados",
        copy: "Copiar",
        resetColumns: "Restablecer columnas",
        blank: "Vacíos",
        notBlank: "No Vacíos",
        paginationPageSize: "Registros por página",
    };

    const formatMoney = (value) => {
        const num = Number(value ?? 0);
        return new Intl.NumberFormat("es-MX", {
            style: "currency",
            currency: "MXN",
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        }).format(isNaN(num) ? 0 : num);
    };

    const formatPct = (value) => {
        const num = Number(value ?? 0);
        return `${(isNaN(num) ? 0 : num).toFixed(2)}%`;
    };

    let apiGrid = null;
    let currentPreviewBlobUrl = null;
    let actualizandoSelectsDinamicos = false;

    function inicializarSelect2Filtros() {
        if (!window.jQuery || !$.fn || typeof $.fn.select2 !== "function") return;
        const opts = [
            { id: "#selClienteComparativo", placeholder: "-- Todos los Clientes --" },
            { id: "#selProveedorComparativo", placeholder: "-- Todos los Proveedores --" },
            { id: "#selEstadoCuentaComparativo", placeholder: "-- Todos --" },
        ];
        opts.forEach((cfg) => {
            const $el = $(cfg.id);
            if ($el.length) {
                $el.select2({
                    width: "100%",
                    placeholder: cfg.placeholder,
                    allowClear: false,
                    language: {
                        noResults: () => "Sin coincidencias",
                        searching: () => "Buscando...",
                    },
                });
            }
        });
    }

    function actualizarSelectsDinamicos(catalogos) {
        if (!catalogos) return false;
        let seleccionInvalidada = false;
        actualizandoSelectsDinamicos = true;
        try {
            // 1. Proveedores del rango (y cliente si está marcado)
            const selProv = document.getElementById("selProveedorComparativo");
            if (selProv && Array.isArray(catalogos.proveedores)) {
                const valorActual = String(selProv.value || "");
                const existeActual = valorActual !== "" && catalogos.proveedores.some((p) => String(p.id) === valorActual);
                if (valorActual !== "" && !existeActual) seleccionInvalidada = true;
                let html = '<option value="">-- Todos los Proveedores --</option>';
                catalogos.proveedores.forEach((p) => {
                    const nombreEsc = String(p.nombre || "").replace(/</g, "&lt;");
                    html += `<option value="${p.id}">${nombreEsc}</option>`;
                });
                selProv.innerHTML = html;
                selProv.value = existeActual ? valorActual : "";
                if (window.jQuery && $(selProv).data("select2")) {
                    $(selProv).trigger("change.select2");
                }
            }

            // 2. Estados de cuenta del rango (y cliente si está marcado)
            const selEc = document.getElementById("selEstadoCuentaComparativo");
            if (selEc && Array.isArray(catalogos.estados_cuenta)) {
                const valorActual = String(selEc.value || "");
                const existeActual =
                    valorActual === "sin_estado" ||
                    (valorActual !== "" && catalogos.estados_cuenta.some((e) => String(e.id) === valorActual));
                if (valorActual !== "" && !existeActual) seleccionInvalidada = true;
                let html = '<option value="">-- Todos --</option><option value="sin_estado">Sin Estado de Cuenta</option>';
                catalogos.estados_cuenta.forEach((e) => {
                    const numEsc = String(e.numero || "").replace(/</g, "&lt;");
                    html += `<option value="${e.id}">${numEsc}</option>`;
                });
                selEc.innerHTML = html;
                selEc.value = existeActual ? valorActual : "";
                if (window.jQuery && $(selEc).data("select2")) {
                    $(selEc).trigger("change.select2");
                }
            }
        } finally {
            actualizandoSelectsDinamicos = false;
        }
        return seleccionInvalidada;
    }

    function getFiltrosActuales() {
        const daterangeEl = document.getElementById("daterangeComparativo");
        return {
            startDate: daterangeEl?.getAttribute("data-start") || "",
            endDate: daterangeEl?.getAttribute("data-end") || "",
            id_cliente: document.getElementById("selClienteComparativo")?.value || "",
            id_proveedor: document.getElementById("selProveedorComparativo")?.value || "",
            id_estado_cuenta: document.getElementById("selEstadoCuentaComparativo")?.value || "",
            tipo_operacion: document.getElementById("selTipoOperacionComparativo")?.value || "todos",
            estatus_pago: document.getElementById("selEstatusPagoComparativo")?.value || "todos",
            mostrar_diferencia: document.getElementById("switchMostrarDiferencia")?.checked ? 1 : 0,
        };
    }

    function obtenerFilasVisibles() {
        const filas = [];
        if (!apiGrid) return filas;
        apiGrid.forEachNodeAfterFilterAndSort((node) => {
            if (node.data) filas.push(node.data);
        });
        return filas;
    }

    function obtenerFilasActivasParaCalculo() {
        if (!apiGrid) return [];
        const seleccionadas = [];
        apiGrid.forEachNodeAfterFilterAndSort((node) => {
            if (node.data && node.isSelected()) seleccionadas.push(node.data);
        });
        if (seleccionadas.length > 0) return seleccionadas;
        return obtenerFilasVisibles();
    }

    function recalcularTotalesGrid() {
        const filas = obtenerFilasActivasParaCalculo();
        let totalVenta = 0;
        let totalCosto = 0;

        filas.forEach((f) => {
            totalVenta += Number(f.precio_venta || 0);
            totalCosto += Number(f.precio_costo || 0);
        });

        const totalDiferencia = totalVenta - totalCosto;
        const margenPromedio = totalVenta > 0 ? (totalDiferencia / totalVenta) * 100 : 0;

        const elCont = document.getElementById("kpiContenedores");
        const elVenta = document.getElementById("kpiTotalVenta");
        const elCosto = document.getElementById("kpiTotalCosto");
        const elDif = document.getElementById("kpiTotalDiferencia");
        const elMargen = document.getElementById("kpiMargenPromedio");

        if (elCont) elCont.textContent = String(filas.length);
        if (elVenta) elVenta.textContent = formatMoney(totalVenta);
        if (elCosto) elCosto.textContent = formatMoney(totalCosto);
        if (elDif) {
            elDif.textContent = formatMoney(totalDiferencia);
            elDif.classList.toggle("text-danger", totalDiferencia < 0);
            elDif.classList.toggle("text-success", totalDiferencia >= 0);
        }
        if (elMargen) elMargen.textContent = `(${formatPct(margenPromedio)})`;

        if (apiGrid) {
            apiGrid.setGridOption("pinnedBottomRowData", [
                {
                    contenedor: `TOTAL (${filas.length})`,
                    fecha_formateada: "",
                    cliente: "",
                    proveedor: "",
                    estado_cuenta: "",
                    precio_venta: Number(totalVenta.toFixed(2)),
                    precio_costo: Number(totalCosto.toFixed(2)),
                    diferencia: Number(totalDiferencia.toFixed(2)),
                    margen_pct: Number(margenPromedio.toFixed(2)),
                    _isTotal: true,
                },
            ]);
        }
    }

    function toggleColumnaDiferencia(mostrar) {
        const kpiCard = document.getElementById("kpiCardDiferencia");
        if (kpiCard) {
            kpiCard.classList.toggle("d-none", !mostrar);
        }
        if (apiGrid) {
            apiGrid.setColumnsVisible(["diferencia", "margen_pct"], mostrar);
        }
    }

    function inicializarGrid() {
        const gridDiv = document.getElementById("gridComparativo");
        if (!gridDiv) return;

        const columnDefs = [
            {
                headerName: "",
                checkboxSelection: true,
                headerCheckboxSelection: true,
                headerCheckboxSelectionFilteredOnly: true,
                width: 48,
                maxWidth: 48,
                pinned: "left",
                sortable: false,
                filter: false,
                floatingFilter: false,
                suppressMenu: true,
            },
            {
                headerName: "Contenedor",
                field: "contenedor",
                minWidth: 190,
                flex: 1.2,
                filter: "agTextColumnFilter",
                floatingFilter: true,
                cellStyle: (params) => (params.data?._isTotal ? { fontWeight: "700" } : { fontWeight: "600" }),
            },
            {
                headerName: "Fecha",
                field: "fecha_formateada",
                width: 120,
                filter: "agTextColumnFilter",
                floatingFilter: true,
                cellClass: "text-center",
            },
            {
                headerName: "Cliente",
                field: "cliente",
                minWidth: 170,
                flex: 1.1,
                filter: "agTextColumnFilter",
                floatingFilter: true,
            },
            {
                headerName: "Proveedor",
                field: "proveedor",
                minWidth: 170,
                flex: 1.1,
                filter: "agTextColumnFilter",
                floatingFilter: true,
            },
            {
                headerName: "Estado de Cuenta",
                field: "estado_cuenta",
                minWidth: 155,
                flex: 0.9,
                filter: "agTextColumnFilter",
                floatingFilter: true,
                cellRenderer: (params) => {
                    if (params.data?._isTotal) return "";
                    const val = params.value || "Sin Estado de Cuenta";
                    if (val === "Sin Estado de Cuenta") {
                        return `<span class="badge bg-light text-secondary border">${val}</span>`;
                    }
                    return `<span class="badge bg-gradient-info">${val}</span>`;
                },
            },
            {
                headerName: "Precio Venta (Cotización)",
                field: "precio_venta",
                width: 155,
                filter: "agNumberColumnFilter",
                floatingFilter: true,
                valueFormatter: (params) => formatMoney(params.value),
                cellClass: "text-end fw-bold",
                cellStyle: (params) =>
                    params.data?._isTotal
                        ? { fontWeight: "700", color: "#0c4a6e" }
                        : { color: "#0369a1" },
            },
            {
                headerName: "Precio Costo (Proveedor)",
                field: "precio_costo",
                width: 155,
                filter: "agNumberColumnFilter",
                floatingFilter: true,
                valueFormatter: (params) => formatMoney(params.value),
                cellClass: "text-end fw-bold",
                cellStyle: (params) =>
                    params.data?._isTotal
                        ? { fontWeight: "700", color: "#9a3412" }
                        : { color: "#c2410c" },
            },
            {
                headerName: "Diferencia",
                field: "diferencia",
                width: 145,
                hide: false,
                filter: "agNumberColumnFilter",
                floatingFilter: true,
                valueFormatter: (params) => formatMoney(params.value),
                cellClass: "text-end fw-bold",
                cellStyle: (params) => {
                    const val = Number(params.value || 0);
                    return {
                        fontWeight: "700",
                        color: val < 0 ? "#dc2626" : "#15803d",
                    };
                },
            },
            {
                headerName: "% Margen",
                field: "margen_pct",
                width: 115,
                hide: false,
                filter: "agNumberColumnFilter",
                floatingFilter: true,
                valueFormatter: (params) => formatPct(params.value),
                cellClass: "text-end",
                cellStyle: (params) => {
                    const val = Number(params.value || 0);
                    return {
                        fontWeight: params.data?._isTotal ? "700" : "600",
                        color: val < 0 ? "#dc2626" : "#15803d",
                    };
                },
            },
        ];

        const gridOptions = {
            columnDefs,
            rowData: [],
            rowSelection: "multiple",
            suppressRowClickSelection: true,
            pagination: true,
            paginationPageSize: 50,
            paginationPageSizeSelector: [25, 50, 100, 250],
            animateRows: true,
            localeText,
            defaultColDef: {
                sortable: true,
                resizable: true,
                filter: true,
                floatingFilter: true,
            },
            getRowStyle: (params) => {
                if (params.node.rowPinned === "bottom") {
                    return {
                        backgroundColor: "#f1f5f9",
                        fontWeight: "700",
                        borderTop: "2px solid #cbd5e1",
                    };
                }
                return null;
            },
            onFilterChanged: () => recalcularTotalesGrid(),
            onSelectionChanged: () => recalcularTotalesGrid(),
        };

        apiGrid = agGrid.createGrid(gridDiv, gridOptions);
    }

    async function cargarComparativo() {
        const cfg = window.REPORTE_COMPARATIVO_CONFIG;
        if (!cfg || !apiGrid) return;

        const filtros = getFiltrosActuales();
        if (!filtros.startDate || !filtros.endDate) return;

        apiGrid.showLoadingOverlay();

        try {
            const response = await fetch(cfg.dataUrl, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": cfg.csrfToken,
                    Accept: "application/json",
                },
                body: JSON.stringify(filtros),
            });

            if (!response.ok) {
                const err = await response.json().catch(() => ({}));
                throw new Error(err.message || `Error HTTP ${response.status}`);
            }

            const payload = await response.json();
            const filas = Array.isArray(payload.data) ? payload.data : [];

            if (payload.catalogos_periodo) {
                const invalido = actualizarSelectsDinamicos(payload.catalogos_periodo);
                if (invalido) {
                    cargarComparativo();
                    return;
                }
            }

            apiGrid.setGridOption("rowData", filas);
            if (filas.length === 0) {
                apiGrid.showNoRowsOverlay();
            } else {
                apiGrid.hideOverlay();
            }
            recalcularTotalesGrid();
        } catch (error) {
            apiGrid.setGridOption("rowData", []);
            apiGrid.showNoRowsOverlay();
            recalcularTotalesGrid();
            if (typeof Swal !== "undefined") {
                Swal.fire("Error", error.message || "No se pudo cargar el reporte comparativo.", "error");
            }
        }
    }

    async function exportarComparativo(tipoExport, preview = false) {
        const cfg = window.REPORTE_COMPARATIVO_CONFIG;
        if (!cfg) return;

        const filasActivas = obtenerFilasActivasParaCalculo();
        if (filasActivas.length === 0) {
            if (typeof Swal !== "undefined") {
                Swal.fire("Sin datos", "No hay contenedores visibles para exportar.", "info");
            }
            return;
        }

        const filtros = getFiltrosActuales();
        const body = {
            ...filtros,
            tipo_export: tipoExport,
            preview: preview ? 1 : 0,
            selected_ids: filasActivas.map((f) => f.id_cotizacion),
        };

        const panelPreview = document.getElementById("panelVistaPreliminarComparativo");
        const previewContainer = document.getElementById("iframePreviewComparativo");

        if (preview && panelPreview && previewContainer) {
            panelPreview.classList.remove("d-none");
            previewContainer.innerHTML =
                '<span class="text-muted"><i class="fas fa-spinner fa-spin me-2"></i> Generando vista previa...</span>';
            panelPreview.scrollIntoView({ behavior: "smooth", block: "start" });
        }

        try {
            const response = await fetch(cfg.exportUrl, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": cfg.csrfToken,
                },
                body: JSON.stringify(body),
            });

            if (!response.ok) {
                throw new Error(`Error al generar el reporte (HTTP ${response.status}).`);
            }

            const blob = await response.blob();
            const blobUrl = URL.createObjectURL(blob);

            if (preview && previewContainer) {
                if (currentPreviewBlobUrl) {
                    URL.revokeObjectURL(currentPreviewBlobUrl);
                }
                currentPreviewBlobUrl = blobUrl;
                previewContainer.innerHTML = `<iframe src="${blobUrl}" style="width: 100%; height: 100%; border: none; border-radius: 8px;"></iframe>`;
                return;
            }

            const ext = tipoExport === "excel" ? "xlsx" : "pdf";
            const a = document.createElement("a");
            a.href = blobUrl;
            a.download = `Reporte_Comparativo_${filtros.startDate}_a_${filtros.endDate}.${ext}`;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(blobUrl), 5000);
        } catch (error) {
            if (preview && previewContainer) {
                previewContainer.innerHTML = `<span class="text-danger"><i class="fas fa-exclamation-triangle me-2"></i>${error.message}</span>`;
            } else if (typeof Swal !== "undefined") {
                Swal.fire("Error", error.message || "No se pudo exportar el reporte.", "error");
            }
        }
    }

    function bindEventos() {
        const filtrosIds = [
            "selClienteComparativo",
            "selProveedorComparativo",
            "selEstadoCuentaComparativo",
            "selTipoOperacionComparativo",
            "selEstatusPagoComparativo",
        ];

        filtrosIds.forEach((id) => {
            if (window.jQuery) {
                $(`#${id}`).on("change", () => {
                    if (actualizandoSelectsDinamicos) return;
                    cargarComparativo();
                });
            } else {
                const el = document.getElementById(id);
                if (el) {
                    el.addEventListener("change", () => {
                        if (actualizandoSelectsDinamicos) return;
                        cargarComparativo();
                    });
                }
            }
        });

        const switchDif = document.getElementById("switchMostrarDiferencia");
        if (switchDif) {
            switchDif.addEventListener("change", (e) => {
                toggleColumnaDiferencia(Boolean(e.target.checked));
            });
        }

        const btnLimpiar = document.getElementById("btnLimpiarFiltrosComparativo");
        if (btnLimpiar) {
            btnLimpiar.addEventListener("click", () => {
                actualizandoSelectsDinamicos = true;
                try {
                    document.getElementById("selClienteComparativo").value = "";
                    document.getElementById("selProveedorComparativo").value = "";
                    document.getElementById("selEstadoCuentaComparativo").value = "";
                    document.getElementById("selTipoOperacionComparativo").value = "todos";
                    document.getElementById("selEstatusPagoComparativo").value = "todos";
                    if (window.jQuery) {
                        $("#selClienteComparativo, #selProveedorComparativo, #selEstadoCuentaComparativo").trigger("change.select2");
                    }
                } finally {
                    actualizandoSelectsDinamicos = false;
                }
                if (apiGrid) {
                    apiGrid.setFilterModel(null);
                    apiGrid.deselectAll();
                }
                cargarComparativo();
            });
        }

        const btnPreview = document.getElementById("btnVistaPreliminarComparativo");
        if (btnPreview) {
            btnPreview.addEventListener("click", () => exportarComparativo("pdf", true));
        }

        const btnPdf = document.getElementById("btnExportarPdfComparativo");
        if (btnPdf) {
            btnPdf.addEventListener("click", () => exportarComparativo("pdf", false));
        }

        const btnExcel = document.getElementById("btnExportarExcelComparativo");
        if (btnExcel) {
            btnExcel.addEventListener("click", () => exportarComparativo("excel", false));
        }

        const btnCerrarPreview = document.getElementById("btnCerrarPreviewComparativo");
        if (btnCerrarPreview) {
            btnCerrarPreview.addEventListener("click", () => {
                document.getElementById("panelVistaPreliminarComparativo")?.classList.add("d-none");
            });
        }
    }

    $(document).ready(function () {
        inicializarSelect2Filtros();
        inicializarGrid();
        bindEventos();

        const today = new Date();
        const firstDayOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);
        const fmt = (d) => {
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, "0");
            const day = String(d.getDate()).padStart(2, "0");
            return `${y}-${m}-${day}`;
        };

        const startStr = fmt(firstDayOfMonth);
        const endStr = fmt(today);

        const daterangeInput = document.getElementById("daterangeComparativo");
        if (daterangeInput) {
            daterangeInput.value = `${startStr} AL ${endStr}`;
            daterangeInput.setAttribute("data-start", startStr);
            daterangeInput.setAttribute("data-end", endStr);
        }

        if (typeof initSgtDateRange === "function") {
            initSgtDateRange(
                "#daterangeComparativo",
                {
                    startDate: moment(startStr, "YYYY-MM-DD"),
                    endDate: moment(endStr, "YYYY-MM-DD"),
                },
                function (start, end) {
                    const s = start.format("YYYY-MM-DD");
                    const e = end.format("YYYY-MM-DD");
                    $("#daterangeComparativo").attr("data-start", s).attr("data-end", e);
                    cargarComparativo();
                }
            );
        }

        cargarComparativo();
    });
})();
