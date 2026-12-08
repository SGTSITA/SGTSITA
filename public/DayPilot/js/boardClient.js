const fecha = new Date();
//const APP_URL = document.querySelector('meta[name="APP_URL"]').getAttribute('content');
let ajustes = [];
let canEndTravel = 0;
var allEvents = null;
var festivos = [];
let dpReady = false;
let buscarContenedor = document.querySelector("#txtBuscarContenedor");

function formatFecha(fechaISO) {
    const fecha = new Date(fechaISO);
    const btnGuardarBoard = document.querySelector("#btnGuardarBoard");
    const labelNotice = document.querySelector("#labelNotice");

    // Obtener día, mes y año
    const dia = String(fecha.getDate()).padStart(2, "0");
    const mes = String(fecha.getMonth() + 1).padStart(2, "0"); // Los meses empiezan desde 0
    const anio = fecha.getFullYear();

    // Formato final
    return `${dia}/${mes}/${anio}`;
}

async function initBoard(fromDate, toDate) {
    var _token = $('input[name="_token"]').val();

    const result = await $.ajax({
        method: "post",
        url: "/mec/planeaciones/monitor/board",
        data: { _token: _token, fromDate: fromDate },
        beforeSend: () => {
            if (dpReady) {
                dp.events.list = []; // Vacía la lista de eventos
                dp.update();
            }
        },
        success: (resp) => {
            dp.events.list = [];
            allEvents = resp.extractor;
            const countsByResource = {};
            let scrollToDate = null;
            if (resp.scrollDate) {
                scrollToDate = new DayPilot.Date(resp.scrollDate);
            }
            if (allEvents != null) {
                resp.extractor.forEach((i) => {
                    if (i.fecha_inicio !== null && i.fecha_fin !== null) {
                        let start = new DayPilot.Date(i.fecha_inicio);
                        let end = new DayPilot.Date(i.fecha_fin);
                        const resourceId = parseInt(i.id_cliente, 10);

                        countsByResource[resourceId] = (countsByResource[resourceId] || 0) + 1;

                        scrollToDate = scrollToDate ?? start;

                        var e = {
                            start: start,
                            end: end, // end exclusivo
                            id: i.id_contenedor,
                            resource: resourceId,
                            text: i.num_contenedor,
                            bubbleHtml: i.num_contenedor,
                            barColor: barColor(
                                Math.floor(Math.random() * 8) + 1,
                            ),
                            barBackColor: barBackColor(
                                Math.floor(Math.random() * 8) + 1,
                            ),
                            backColor: barBackColor(
                                Math.floor(Math.random() * 8) + 1,
                            ),
                            complete: 100,
                            tooltip: i.num_contenedor,
                        };

                        dp.events.list.push(e);
                    }
                });
            }

            const enrichResource = (nodo) => {
                if (Array.isArray(nodo.children)) {
                    const children = nodo.children.map(enrichResource);
                    const totalChildren = children.reduce(
                        (acc, child) => acc + Number(child.containerCount || 0),
                        0,
                    );
                    return Object.assign({}, nodo, {
                        children: children,
                        containerCount: totalChildren,
                        isGroupNode: true,
                    });
                }

                const resId = parseInt(nodo.id, 10);
                const count = countsByResource[resId] || 0;
                return Object.assign({}, nodo, {
                    containerCount: count,
                    isGroupNode: false,
                });
            };

            dp.resources = (resp.boardCentros || []).map(enrichResource);

            if (scrollToDate) {
                dp.startDate = scrollToDate.addDays(-2);
            } else {
                dp.startDate = new DayPilot.Date(fromDate);
            }

            if (dpReady) {
                dp.update();
            } else {
                dp.init();
                dpReady = true;
            }

            dp.scrollTo(new DayPilot.Date(fromDate));
        },
        error: (e) => {
            console.log("Ocurrio un error: " + e);
        },
    });

    return result;
}

/**Configuracion de DayPilot */
var mySugesstions = [];
var allEvents = [];

var dp = new DayPilot.Scheduler("dp");

dp.startDate = $("#daterange").attr("data-start");
dp.days = 365;
dp.rowHeaderWidth = 240;
dp.cellWidth = 185;
dp.rowMarginBottom = 10;
dp.rowMarginTop = 10;
dp.scale = "Day";
dp.locale = "es-mx";
dp.timeHeaders = [
    { groupBy: "Month", format: "MMMM yyyy" },
    { groupBy: "Day", format: "d" },
];

dp.onBeforeResHeaderRender = function (args) {
    const resData =
        args.resource && args.resource.data
            ? args.resource.data
            : args.resource || {};
    const count = Number(resData.containerCount || 0);
    const rawName = String(resData.name || "");
    const safeName = rawName
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");

    const badgeBg = count > 0 ? "#e2e8f0" : "#f1f5f9";
    const badgeColor = count > 0 ? "#1e293b" : "#64748b";
    const badgeBorder = count > 0 ? "#cbd5e1" : "#e2e8f0";
    const isGroup = Boolean(resData.isGroupNode || Array.isArray(resData.children));
    const badgeText = isGroup ? `${count} cont.` : `${count}`;
    const labelTooltip = isGroup
        ? `${rawName} — ${count} ${count === 1 ? "contenedor" : "contenedores"} en el calendario`
        : `${rawName} — ${count} ${count === 1 ? "contenedor planeado" : "contenedores planeados"}`;

    args.resource.html = `
        <div title="${labelTooltip.replace(/"/g, "&quot;")}" style="display:flex;align-items:center;justify-content:space-between;gap:6px;width:100%;padding:0 6px;">
            <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:${isGroup ? "600" : "500"};color:#334155;">${safeName}</span>
            <span style="flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;min-width:22px;padding:0 6px;border-radius:999px;font-size:11px;font-weight:700;background:${badgeBg};color:${badgeColor};border:1px solid ${badgeBorder};">${badgeText}</span>
        </div>
    `;
};

dp.crosshairType = "Full";
dp.allowEventOverlap = true;

dp.showToolTip = false;
dp.bubble = new DayPilot.Bubble();

dp.durationBarMode = "PercentComplete";

dp.contextMenu = new DayPilot.Menu({
    items: [
        {
            text: "... ",
            onClick: function (args) {
                Swal.fire({
                    title: "¿Desea ver las corrdenadas del viaje?",
                    showDenyButton: false,
                    showCancelButton: true,
                    confirmButtonText: "Si, Actualizar!",
                    cancelButtonText: "Cancelar!",
                    icon: "question",
                }).then((result) => {
                    /* Read more about isConfirmed, isDenied below */
                    if (result.isConfirmed) {
                        var event = args.source.data.id;
                    }
                });
            },
        },

        {
            //text: "Ver Detalles", onClick: function (args) {}
        } /*,
        {
            text: "Select", onClick: function (args) {
                dp.multiselect.add(args.source);
            }
        }*/,
    ],
});

dp.treeEnabled = true;
dp.treePreventParentUsage = true;

dp.heightSpec = "Max";
dp.height = 500;

dp.events.list = [];

dp.eventMovingStartEndEnabled = true;
dp.eventResizingStartEndEnabled = true;
dp.timeRangeSelectingStartEndEnabled = true;

/*dp.onBeforeCellRender = function (args) {
   var machines = $("#dp").data('allowmachines');
   //var machines = JSON.parse();

   for(i= 0; i< machines.length; i++){
       var disabled = true;
       if((machines[i]*1) === args.cell.resource){
           disabled = false;
           i = machines.length;
       }
       //console.log('machine: '+machines[i]+': '+disabled);
   }

   if (disabled == true) {
       args.cell.disabled = true;
       args.cell.backColor = "#ccc";
   }




   var fecha = ''+args.cell.start+'';
   fecha = fecha.substring(0,10);
   if(festivos.includes(fecha)){
       args.cell.disabled = true;
       args.cell.backColor = "#ea9999";
   }
};*/

function BoarCambio(args) {
    let inforAjustes = ajustes.filter((item) => {
        return item.text != args.e.data.text;
    });
    ajustes = inforAjustes
        ? [...inforAjustes, args.e.data]
        : [...ajustes, args.e.data];
    dp.message("Se cambió fecha del viaje: " + args.e.text());
    if (ajustes.length > 0) {
        btnGuardarBoard.classList.remove("d-none");
        labelNotice.textContent = `Viajes con cambios sin confirmar: ${ajustes.length}`;
        labelNotice.classList.remove("d-none");
        btnGuardarBoard.classList.add("parpadeando");
        labelNotice.classList.add("parpadeando");
        setTimeout(() => {
            btnGuardarBoard.classList.remove("parpadeando");
            labelNotice.classList.remove("parpadeando");
        }, 2500); // 2.5 segundos
    }
}
// event moving
dp.onEventMoved = function (args) {
    BoarCambio(args);
};

dp.onEventMoving = function (args) {};

// event resizing
dp.onEventResized = function (args) {
    BoarCambio(args);
};

// event creating
dp.onTimeRangeSelected = function (args) {};

dp.onEventMove = function (args) {
    if (args.ctrl) {
        var newEvent = new DayPilot.Event({
            start: args.newStart,
            end: args.newEnd,
            text: args.e.text(),
            resource: args.newResource,
            id: "id/" + args.e.id() + "/" + DayPilot.guid(), // generate random id
        });
        dp.events.add(newEvent);

        // notify the server about the action here
        args.preventDefault(); // prevent the default action - moving event to the new location
    }
};

dp.onRowClick = function (args) {
    //console.log(args);
};

dp.onEventClick = function (args) {
    getInfoViaje(
        args.e.data.start.value,
        args.e.data.end.value,
        args.e.data.text,
        args.e.data.id,
    );
};

function abrirMapaEnNuevaPestana(contenedor, tipoS, origenRastreo) {
    const url = `/coordenadas/mapa_rastreo?contenedor=${contenedor}&tipoS=${encodeURIComponent(tipoS)}&origenRastreo=${encodeURIComponent(origenRastreo)}`;
    window.open(url, "_blank");
}

function getInfoViaje(startDate, endDate, numContenedor_, idContendor) {
    let fechaSalida = document.querySelector("#fechaSalida");
    fechaSalida.textContent = formatFecha(startDate);

    let fechaEntrega = document.querySelector("#fechaEntrega");
    //fechaEntrega.textContent = formatFecha(endDate);

    let numContenedor = document.querySelector("#numContenedorSpan");
    numContenedor.textContent = numContenedor_;

    let nombreProveedor = document.querySelector("#nombreProveedor");
    let nombreTransportista = document.querySelector("#nombreTransportista");
    let contactoEntrega = document.querySelector("#ContactoEntrega");
    let nombreOperador = document.querySelector("#nombreOperador");
    let telefonoOperador = document.querySelector("#telefonoOperador");

    let origen = document.querySelector("#origen");
    let destino = document.querySelector("#destino");
    let nombreCliente = document.querySelector("#nombreCliente");
    let nombreSubcliente = document.querySelector("#nombreSubcliente");

    let id_equipo_camion = document.querySelector("#id_equipo_camion");
    let placas_camion = document.querySelector("#placas_camion");
    let marca_camion = document.querySelector("#marca_camion");
    let imei_camion = document.querySelector("#imei_camion");
    let id_equipo_chasis = document.querySelector("#id_equipo_chasis");
    let imei_chasis = document.querySelector("#imei_chasis");

    var _token = $('input[name="_token"]').val();

    $.ajax({
        url: "/planeaciones/monitor/board/info-viaje",
        type: "post",
        data: { _token: _token, id: idContendor },

        beforeSend: () => {
            $("#cima-label").addClass("d-none");
            mostrarLoading(
                "Espere un momento, cargando información del contenedor...",
            );

            document
                .querySelectorAll(".documentos")
                .forEach((d) => (d.innerHTML = "--"));

            if (nombreProveedor) nombreProveedor.textContent = "--";
            if (nombreTransportista) nombreTransportista.textContent = "--";
            if (contactoEntrega) contactoEntrega.textContent = "--";
            if (nombreOperador) nombreOperador.textContent = "--";
            if (telefonoOperador) telefonoOperador.textContent = "--";

            origen.textContent = "--";
            destino.textContent = "--";
            nombreCliente.textContent = "--";
            nombreSubcliente.textContent = "--";

            placas_camion.textContent = "--";
            id_equipo_camion.textContent = "--";
            marca_camion.textContent = "--";
            imei_camion.textContent = "--";
            id_equipo_chasis.textContent = "--";
            imei_chasis.textContent = "--";
        },

        success: (response) => {
            ocultarLoading();

            fechaEntrega.textContent = formatFecha(
                response.documentos.fecha_fin,
            );
            if (nombreProveedor) {
                nombreProveedor.textContent =
                    response.documentos?.id_proveedor
                        ? (response.documentos?.nombre_proveedor ?? "--")
                        : (response.documentos?.Empresa ?? "Transporte Propio");
            }
            if (contactoEntrega) {
                contactoEntrega.textContent =
                    response.documentos?.cp_contacto_entrega ??
                    response.cotizacion?.cp_contacto_entrega ??
                    "--";
            }
            if (nombreTransportista) {
                nombreTransportista.textContent =
                    response.documentos?.transportista_nombre ??
                    response.documentos?.nombre_proveedor ??
                    response.documentos?.Empresa ??
                    response.documentos?.nombre_empresa_asignacion ??
                    "--";
            }
            if (nombreOperador) {
                nombreOperador.textContent =
                    response.documentos?.operador ??
                    response.documentos?.nombre_operador ??
                    response.nombre ??
                    "--";
            }

            if (telefonoOperador) {
                telefonoOperador.textContent =
                    response.documentos?.beneficiario_telefono ??
                    response.documentos?.telefono_operador ??
                    "--";
            }

            origen.textContent = response.cotizacion.origen;
            destino.textContent = response.cotizacion.destino;
            nombreCliente.textContent = response.cliente.nombre;
            nombreSubcliente.textContent = response.subcliente?.nombre ?? "";

            placas_camion.textContent =
                response.documentos.placas_camion ?? "NA";
            id_equipo_camion.textContent =
                response.documentos.id_equipo_camion ?? "NA";
            marca_camion.textContent = response.documentos.marca_camion ?? "NA";
            imei_camion.textContent = response.documentos.imei_camion ?? "NA";
            id_equipo_chasis.textContent =
                response.documentos.id_equipo_chasis ?? "NA";
            imei_chasis.textContent = response.documentos.imei_chasis ?? "NA";

            const rowDieselPrecarga = document.getElementById("info_diesel_reasignado_row");
            const textoDieselPrecarga = document.getElementById("info_diesel_reasignado_texto");
            const listaHistorialDiesel = document.getElementById("info_diesel_historial_list");

            if (rowDieselPrecarga && textoDieselPrecarga) {
                if (response.diesel_precarga) {
                    const origen = response.diesel_precarga.origen_contenedor_num || response.diesel_precarga.origen_contenedor || 'Viaje previo';
                    textoDieselPrecarga.innerHTML = `Precarga Diésel: <b>${origen}</b> (${response.diesel_precarga.monto_formateado})`;
                    
                    if (listaHistorialDiesel) {
                        listaHistorialDiesel.innerHTML = "";
                        const historial = Array.isArray(response.diesel_precarga.historial) ? response.diesel_precarga.historial : [];
                        if (historial.length > 0) {
                            historial.forEach((h, idx) => {
                                const li = document.createElement("li");
                                li.className = "py-1 border-bottom";
                                const isTanque = h.accion === "deshecho_a_tanque" || h.accion === "cancelado_y_precargado";
                                const badgeClass = isTanque ? "bg-warning text-dark" : "bg-success text-white";
                                const accionTexto = isTanque ? "Deshecho a tanque" : "Aplicado a viaje";
                                li.innerHTML = `<span class="badge bg-secondary me-1" style="font-size: 10px;">${idx + 1}</span>
                                    <strong class="text-primary">${h.contenedor || 'S/N'}</strong>
                                    <span class="text-muted ms-1">(${h.fecha || 'Fecha N/D'})</span>
                                    <span class="badge ${badgeClass} ms-1" style="font-size: 9px;">${accionTexto}</span>`;
                                listaHistorialDiesel.appendChild(li);
                            });
                        } else {
                            listaHistorialDiesel.innerHTML = `<li class="text-muted">Origen inicial: <b>${origen}</b></li>`;
                        }
                    }

                    rowDieselPrecarga.classList.remove("d-none");
                } else {
                    rowDieselPrecarga.classList.add("d-none");
                }
            }
            let tipoS = "Cliente->Rastreo Board";
            // btnRastreo.addEventListener( se acumula el listener y se abren varias pestañas, se cambia por onclick
            //     "click",
            //     () => abrirMapaEnNuevaPestana(numContenedor_, tipoS),
            //     { once: false },
            // );

            btnRastreo.onclick = () => {
                abrirMapaEnNuevaPestana(numContenedor_, tipoS);
            };

            let documentosRequeridos = [
                "boleta_liberacion",
                "boleta_vacio",
                "carta_porte",
                "carta_porte_xml",
                "doc_ccp",
                "doc_eir",
                "doda",
            ];

            let documentos = response.documents || {};
            let documentosResumen = response.documentos || {};
            let cotizacionInfo = response.cotizacion || {};
            let allDocumentsCompleted = true;
            let documentosRequeridosFinal = [...documentosRequeridos];

            const esCima =
                Number(documentos["cima"] ?? documentosResumen["cima"] ?? 0) === 1;
            if (esCima) {
                $("#cima-label").removeClass("d-none");
                documentosRequeridosFinal = documentosRequeridosFinal.filter(
                    (doc) => doc !== "doc_eir",
                );
            } else {
                $("#cima-label").addClass("d-none");
            }

            documentosRequeridos.forEach((doc) => {
                let documento = document.querySelector("#" + doc);
                let valorDoc = documentos[doc] ?? documentosResumen[doc] ?? null;

                if (
                    !valorDoc &&
                    (doc === "carta_porte" || doc === "carta_porte_xml")
                ) {
                    valorDoc = cotizacionInfo[doc] ?? null;
                }
                if (!valorDoc && doc === "boleta_vacio") {
                    valorDoc = cotizacionInfo["img_boleta"] ?? null;
                }

                const tieneDocumento =
                    valorDoc !== null &&
                    valorDoc !== undefined &&
                    valorDoc !== false &&
                    valorDoc !== 0 &&
                    String(valorDoc).trim() !== "" &&
                    String(valorDoc).trim().toLowerCase() !== "no";

                if (documento) {
                    documento.innerHTML = tieneDocumento
                        ? `<i class="fas fa-circle-check text-success fa-lg"></i>`
                        : `<i class="fas fa-circle-xmark text-secondary fa-lg"></i>`;
                }

                if (documentosRequeridosFinal.includes(doc) && !tieneDocumento) {
                    allDocumentsCompleted = false;
                }
            });

            canEndTravel = allDocumentsCompleted;
        },

        error: () => {
            ocultarLoading();
        },
    });

    const modalElement = document.getElementById("viajeModal");
    const bootstrapModal = new bootstrap.Modal(modalElement);
    bootstrapModal.show();
}

function mostrarLoading(text = "Espere un momento...") {
    let label = document.querySelector("#loading-text");
    label.textContent = text;

    document.getElementById("loading-overlay").style.display = "flex";
}

function confirmarCambiosPlaneacion() {
    var _token = $('input[name="_token"]').val();
    let payload = { _token, ajustes: JSON.stringify(ajustes) };
    Swal.fire({
        title: `Guardar cambios para ${ajustes.length} ${ajustes.length > 1 ? "Viajes" : "Viaje"}`,
        text: `¿Desea guardar la programación de ${ajustes.length} viajes pendientes por confirmar?`,
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Sí, continuar",
        cancelButtonText: "Cancelar",
    }).then((result) => {
        if (result.isConfirmed) {
            $.ajax({
                url: "/planeaciones/viajes/reprogramar",
                type: "post",
                data: payload,
                beforeSend: () => {
                    mostrarLoading("Espere un momento, guardando cambios...");
                },
                success: (response) => {
                    ocultarLoading();
                    Swal.fire(
                        response.Titulo,
                        response.Mensaje,
                        response.TMensaje,
                    );
                },
                error: (e) => {
                    ocultarLoading();
                    Swal.fire("Ha ocurrido un error", "error", "error");
                },
            });
        }
    });
}

function ocultarLoading() {
    document.getElementById("loading-overlay").style.display = "none";
}
function abrirMapaEnNuevaPestana(numContenedor, tipoS, origenRastreo) {
    //const url = `/mapa-comparacion?latitud=${latitud}&longitud=${longitud}&latitud_seguimiento=${latitud_seguimiento}&longitud_seguimiento=${longitud_seguimiento}&contenedor=${contenedor}`;
    if (numContenedor) {
        const url = `/coordenadas/mapa_rastreo?contenedor=${numContenedor}&tipoS=${encodeURIComponent(tipoS)}&origenRastreo=${encodeURIComponent(origenRastreo)}`;
        window.open(url, "_blank");
    } else {
        Swal.fire(
            "Validación",
            "No se encontró información del contenedor.",
            "warning",
        );
        return;
    }
}

function encontrarContenedor(contenedor) {
    let busqueda = allEvents;
    const resultados = busqueda.filter((f) =>
        f.num_contenedor?.toLowerCase().includes(contenedor.toLowerCase()),
    );
    if (resultados.length != 1) {
        Swal.fire(
            "No se encontró contenedor",
            `No existe ningún contenedor "PLANEADO" con el numero de contenedor proporcionado` +
                `"${contenedor}". Por favor, verifique e intente de nuevo.`,
            "warning",
        );
        return;
    }

    let fromDate = resultados[resultados.length - 1]?.fecha_inicio;
    let toDate = resultados[resultados.length - 1]?.fecha_fin;
    let numContenedor = resultados[resultados.length - 1]?.num_contenedor;
    let idContendor = resultados[resultados.length - 1]?.id_contenedor;

    if (dpReady) {
        dp.scrollTo(new DayPilot.Date(fromDate));
        getInfoViaje(fromDate, toDate, numContenedor, idContendor);
    }
}

buscarContenedor.addEventListener("keypress", (e) => {
    if (e.key === "Enter") {
        encontrarContenedor(e.target.value);
    }
});
/*
buscarContenedor.addEventListener('keypress',e => {
   if (e.key === 'Enter') {
   encontrarContenedor(e.target.value)
   }
})*/

function barColor(i) {
    var colors = [
        "#A9A9A9",
        "#6aa84f",
        "#f1c232",
        "#cc0000",
        "#C8A2C8",
        "#0057B8",
    ];
    return colors[i % 6];
}

function barBackColor(i) {
    var colors = [
        "#CBCBCB",
        "#b6d7a8",
        "#ffe599",
        "#ea9999",
        "#D8BFD8",
        "#87CEEB",
    ];
    return colors[i % 6];
}

function zooming(ev) {
    var cellwidth = parseInt(ev);
    document.querySelector("#labelZoom").innerText = cellwidth;
    var start = dp.getViewPort().start;

    dp.cellWidth = cellwidth;
    dp.update();
    dp.scrollTo(start);
}
