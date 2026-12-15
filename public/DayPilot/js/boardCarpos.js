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
        url: "/planeaciones/monitor/board",
        data: { _token: _token, fromDate: fromDate, toDate: toDate },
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
                    let x = Math.floor(Math.random() * 8) + 1;
                    if (i.fecha_inicio !== null) {
                        const resourceId = parseInt(i.id_cliente, 10);
                        countsByResource[resourceId] =
                            (countsByResource[resourceId] || 0) + 1;

                        scrollToDate =
                            scrollToDate ?? new DayPilot.Date(i.fecha_inicio);
                        // let fecha_finalmuestra = new DayPilot.Date(i.fecha_fin).addDays(1);
                        var e = {
                            start: new DayPilot.Date(i.fecha_inicio),
                            end: new DayPilot.Date(i.fecha_fin),
                            id: i.id_contenedor,
                            resource: resourceId,
                            text: i.num_contenedor,
                            bubbleHtml: i.num_contenedor,
                            barColor: barColor(x),
                            barBackColor: barBackColor(x),
                            backColor: barBackColor(x),
                            complete: 100,
                            tooltip: i.num_contenedor,
                        };
                        dp.events.list.push(e);
                    }

                    // const threads = array1.findIndex(element => element > 10);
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

            dp.startDate = scrollToDate?.addDays
                ? scrollToDate.addDays(-2)
                : new DayPilot.Date();

            const from = new DayPilot.Date(fromDate).addDays(-10);
            const to = new DayPilot.Date(toDate).addDays(10);

            const days = DayPilot.DateUtil.daysDiff(from, to) + 1;

            dp.startDate = from;
            dp.days = days;

            if (dpReady) {
                dp.update();
            } else {
                dp.init();
                dpReady = true;
            }

            if (fromDate) {
                dp.scrollTo(new DayPilot.Date(fromDate));
            }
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
dp.cellWidth = 160;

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
                        //var resp = eliminarEvento();

                        //   var _token = $('input[name="_token"]').val();
                        var event = args.source.data.id;

                        /*  $.ajax({
                        method:'post',
                        url:'/thread/programming/event/delete',
                        data:{_token: _token,event: event},
                        beforeSend:()=>{
                        },
                        success:(resp)=>{
                            Swal.fire(resp.Titulo, resp.Mensaje, resp.TMensaje);
                            if(resp.TMensaje === "success"){
                                dp.events.remove(args.source);
                            }
                        },
                        error:(err)=>{
                            console.log("error");
                        }
                    })*/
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

// event moving
dp.onEventMoved = function (args) {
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
};

dp.onEventMoving = function (args) {};

// event resizing
dp.onEventResized = function (args) {
    let endDate = args.newEnd.addDays(-1);

    endDate = endDate.addHours(23).addMinutes(0);

    args.e.data.end = endDate;

    let inforAjustes = ajustes.filter((item) => {
        return item.text != args.e.data.text;
    });
    ajustes = inforAjustes
        ? [...inforAjustes, args.e.data]
        : [...ajustes, args.e.data];

    dp.message("Periodo de viaje modificado: " + args.e.text());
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
let modoEdicion = false;
let asignacionId = null;
function abrirMapaEnNuevaPestana(contenedor, tipoS) {
    const url = `/coordenadas/mapa_rastreo?contenedor=${contenedor}&tipoS=${encodeURIComponent(tipoS)}`;
    window.open(url, "_blank");
}

function getInfoViaje(startDate, endDate, numContenedor_, idContendor) {
    let fechaSalida = document.querySelector("#fechaSalida");
    fechaSalida.textContent = formatFecha(startDate);

    let fechaEntrega = document.querySelector("#fechaEntrega");

    let numContenedor = document.querySelector("#numContenedorSpan");
    numContenedor.textContent = numContenedor_;

    let nombreProveedor = document.querySelector("#nombreProveedor");
    let nombreTransportista = document.querySelector("#nombreTransportista");
    let contactoEntrega = document.querySelector("#ContactoEntrega");
    let nombreOperador = document.querySelector("#nombreOperador");
    let telefonoOperador = document.querySelector("#telefonoOperador");

    let tipoViajeSpan = document.querySelector("#tipoViajeSpan");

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
            let docum = document.querySelectorAll(".documentos");
            docum.forEach((d) => {
                d.innerHTML = `--`;
            });

            if (nombreProveedor) nombreProveedor.textContent = "--";
            if (nombreTransportista) nombreTransportista.textContent = "--";
            if (contactoEntrega) contactoEntrega.textContent = "--";
            if (nombreOperador) nombreOperador.textContent = "--";
            if (telefonoOperador) telefonoOperador.textContent = "--";

            tipoViajeSpan.textContent = "--";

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
            fechaSalida.textContent = formatFecha(
                response.documentos.fecha_inicio,
            );
            fechaEntrega.textContent = formatFecha(
                response.documentos.fecha_fin,
            );

            asignacionId = response.documentos.asignacionId;
            if (nombreProveedor) {
                nombreProveedor.textContent = response.documentos.id_proveedor
                    ? (response.documentos.nombre_proveedor ?? "--")
                    : (response.documentos.Empresa ?? "Transporte Propio");
            }
            if (contactoEntrega) {
                contactoEntrega.textContent =
                    response.documentos?.cp_contacto_entrega ??
                    response.cotizacion?.cp_contacto_entrega ??
                    "--";
            }
            if (nombreTransportista) {
                nombreTransportista.textContent =
                    response.documentos.transportista_nombre ??
                    response.documentos.nombre_proveedor ??
                    response.documentos.Empresa ??
                    response.documentos.nombre_empresa_asignacion ??
                    "--";
            }
            if (nombreOperador) {
                nombreOperador.textContent =
                    response.documentos.operador ??
                    response.documentos.nombre_operador ??
                    response.nombre ??
                    "--";
            }
            if (telefonoOperador) {
                telefonoOperador.textContent =
                    response.documentos.beneficiario_telefono ??
                    response.documentos.telefono_operador ??
                    "--";
            }

            tipoViajeSpan.textContent = response.tipo;

            origen.textContent = response.cotizacion
                ? response.cotizacion.origen
                : "--";
            destino.textContent = response.cotizacion
                ? response.cotizacion.destino
                : "--";
            nombreCliente.textContent = response.cliente
                ? response.cliente.nombre
                : "--";
            nombreSubcliente.textContent = response.subcliente
                ? response.subcliente.nombre
                : "--";

            placas_camion.textContent =
                response.documentos.placas_camion ?? "NA";
            id_equipo_camion.textContent =
                response.documentos.id_equipo_camion ?? "NA";
            marca_camion.textContent = response.documentos.marca_camion ?? "NA";
            imei_camion.textContent = response.documentos.imei_camion ?? "NA";
            id_equipo_chasis.textContent =
                response.documentos.id_equipo_chasis ?? "NA";
            imei_chasis.textContent = response.documentos.imei_chasis ?? "NA";

            const rowDieselPrecarga = document.getElementById(
                "info_diesel_reasignado_row",
            );
            const textoDieselPrecarga = document.getElementById(
                "info_diesel_reasignado_texto",
            );
            const listaHistorialDiesel = document.getElementById(
                "info_diesel_historial_list",
            );

            if (rowDieselPrecarga && textoDieselPrecarga) {
                if (response.diesel_precarga) {
                    const origen =
                        response.diesel_precarga.origen_contenedor_num ||
                        response.diesel_precarga.origen_contenedor ||
                        "Viaje previo";
                    textoDieselPrecarga.innerHTML = `Precarga Diésel: <b>${origen}</b> (${response.diesel_precarga.monto_formateado})`;

                    if (listaHistorialDiesel) {
                        listaHistorialDiesel.innerHTML = "";
                        const historial = Array.isArray(
                            response.diesel_precarga.historial,
                        )
                            ? response.diesel_precarga.historial
                            : [];
                        if (historial.length > 0) {
                            historial.forEach((h, idx) => {
                                const li = document.createElement("li");
                                li.className = "py-1 border-bottom";
                                const isTanque =
                                    h.accion === "deshecho_a_tanque" ||
                                    h.accion === "cancelado_y_precargado";
                                const badgeClass = isTanque
                                    ? "bg-warning text-dark"
                                    : "bg-success text-white";
                                const accionTexto = isTanque
                                    ? "Deshecho a tanque"
                                    : "Aplicado a viaje";
                                li.innerHTML = `<span class="badge bg-secondary me-1" style="font-size: 10px;">${idx + 1}</span>
                                    <strong class="text-primary">${h.contenedor || "S/N"}</strong>
                                    <span class="text-muted ms-1">(${h.fecha || "Fecha N/D"})</span>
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

            if (response.tipo == "Viaje Propio") {
                $("#tipoViajeSpan").addClass("bg-gradient-success");
            } else {
                $("#tipoViajeSpan").addClass("bg-gradient-info");
            }
            let tipoS = "Planeacion-> Contenedor:";
            //Once en true para que se ejecute una sola vez y se elimine el listener    onclick="('${params.data.contenedor}')
            const btnFinalizar = document.getElementById("btnFinalizar");
            if (btnFinalizar) {
                btnFinalizar.addEventListener(
                    "click",
                    () => finalizarViaje(idContendor, numContenedor_),
                    { once: true },
                );
            }
            const btnDeshacer = document.getElementById("btnDeshacer");
            if (btnDeshacer) {
                btnDeshacer.addEventListener(
                    "click",
                    () => anularPlaneacion(idContendor, numContenedor_),
                    { once: true },
                );
            }
            const btnRastreo = document.getElementById("btnRastreo");
            if (btnRastreo) {
                btnRastreo.addEventListener(
                    "click",
                    () => abrirMapaEnNuevaPestana(numContenedor_, tipoS),
                    { once: true },
                );
            }

            // Update WhatsApp share data for Operator
            let divWhatsApp = document.getElementById(
                "datosCompartidosWhatsAppDiv",
            );
            if (divWhatsApp) {
                if (response.wa_text) {
                    divWhatsApp.style.display = "block";
                    let btnReenviar = document.getElementById(
                        "btnReenviarWhatsApp",
                    );
                    if (btnReenviar) {
                        btnReenviar.onclick = () => {
                            let url =
                                "https://wa.me/?text=" +
                                encodeURIComponent(response.wa_text);
                            window.open(url, "_blank");
                        };
                    }
                } else {
                    divWhatsApp.style.display = "none";
                }
            }

            const btnEv = document.getElementById("btnEditarViaje");
            if (btnEv) {
                btnEv.onclick = () => {
                    window.location.href = `/planeaciones/viajes/editar/${response.cotizacion.id}`;
                };
            }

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

function activarModoEdicion() {
    let contSalida = document.getElementById("contenedorFechaSalida");
    let contEntrega = document.getElementById("contenedorFechaEntrega");

    let valorInicio = document.getElementById("fechaSalida").textContent.trim();
    let valorFin = document.getElementById("fechaEntrega").textContent.trim();

    contSalida.innerHTML = `
        <input type="text" class="form-control form-control-sm dateInput"
            id="txtFechaInicio" value="${valorInicio}">
    `;

    contEntrega.innerHTML = `
        <input type="text" class="form-control form-control-sm dateInput"
            id="txtFechaFinal" value="${valorFin}">
    `;

    flatpickr(".dateInput", {
        dateFormat: "d/m/Y",
        locale: "es",
    });

    modoEdicion = true;

    const btnEv = document.getElementById("btnEditarViaje");
    if (btnEv) {
        btnEv.textContent = "Aplicar cambios";
        btnEv.classList.remove("btn-primary");
        btnEv.classList.add("btn-success");
    }
}
async function guardarCambios() {
    let fechaInicio = document.getElementById("txtFechaInicio").value;
    let fechaFinal = document.getElementById("txtFechaFinal").value;

    try {
        let res = await fetch(`/planeaciones/viajes/${asignacionId}/fechas`, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": document.querySelector(
                    'meta[name="csrf-token"]',
                ).content,
            },
            body: JSON.stringify({
                fecha_inicio: fechaInicio,
                fecha_fin: fechaFinal,
            }),
        });

        let data = await res.json();

        volverModoLectura(fechaInicio, fechaFinal);
    } catch (error) {
        console.error(error);
    }
}
function volverModoLectura(inicio, fin) {
    document.getElementById("contenedorFechaSalida").innerHTML =
        `<b id="fechaSalida">${inicio}</b>`;

    document.getElementById("contenedorFechaEntrega").innerHTML =
        `<b id="fechaEntrega">${fin}</b>`;

    modoEdicion = false;

    const btnEv = document.getElementById("btnEditarViaje");
    if (btnEv) {
        btnEv.textContent = "Editar viaje";
        btnEv.classList.remove("btn-success");
        btnEv.classList.add("btn-primary");
    }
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

if (btnGuardarBoard) {
    //btnGuardarBoard.addEventListener('click',confirmarCambiosPlaneacion)
}

function anularPlaneacion(idContenendor, numContenedor) {
    $("#viajeModal").modal("hide");
    var _token = $('input[name="_token"]').val();

    // Mostrar loader mientras consultamos el resumen financiero
    Swal.fire({
        title: "Consultando estado del viaje...",
        text: "Verificando dinero para viaje y combustible asignado",
        allowOutsideClick: false,
        didOpen: () => {
            Swal.showLoading();
        },
    });

    fetch(`/planeaciones/viaje/${idContenendor}/resumen-gastos-cancelacion`)
        .then((response) => response.json())
        .then((res) => {
            if (!res.success) {
                throw new Error(
                    res.message || "No se pudo obtener el resumen financiero",
                );
            }

            // 1. Caso Planeación Elemental (sin dinero ni diésel)
            if (res.es_elemental) {
                Swal.fire({
                    title: `Quitar programación ${numContenedor}`,
                    html: `<p class="text-muted">Esta planeación es <b>elemental</b> (no cuenta con salidas bancarias ni combustible pagado).</p><p>¿Deseas desprogramar este viaje?</p>`,
                    icon: "question",
                    showCancelButton: true,
                    confirmButtonText: "Sí, desprogramar",
                    cancelButtonText: "Volver",
                    confirmButtonColor: "#f1416c",
                }).then((confirmRes) => {
                    if (confirmRes.isConfirmed) {
                        ejecutarAnulacionPlaneacion(
                            idContenendor,
                            numContenedor,
                            {
                                _token: _token,
                                idContenendor: idContenendor,
                                numContenedor: numContenedor,
                            },
                        );
                    }
                });
                return;
            }

            // 2. Caso Planeación Completa con Dinero para Viaje y/o Diésel
            let htmlContent = `<div class="text-start fs-7" style="max-height: 400px; overflow-y: auto;">`;
            htmlContent += `
            <style>
                .swal2-popup .form-check-input[type='radio'] {
                    position: relative !important;
                    display: inline-flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    cursor: pointer;
                }
                .swal2-popup .form-check-input[type='radio']:after {
                    position: absolute !important;
                    top: 50% !important;
                    left: 50% !important;
                    transform: translate(-50%, -50%) !important;
                    margin: 0 !important;
                }
            </style>`;
            htmlContent += `<p class="mb-3 text-dark">El viaje cuenta con movimientos financieros emitidos. Selecciona el destino que se dará a cada concepto al cancelar la planeación para mantener la conciliación contable:</p>`;

            // Sección Dinero para Viaje
            if (res.dinero_viaje) {
                htmlContent += `
                <div class="card bg-light-warning border border-warning p-3 mb-3">
                    <div class="d-flex align-items-center mb-2">
                        <i class="fas fa-hand-holding-usd text-warning fs-3 me-2"></i>
                        <div>
                            <div class="fw-bolder text-dark">Dinero para Viaje: <span class="text-danger">${res.dinero_viaje.monto_formateado}</span> de  <b>${res.dinero_viaje.banco_nombre}</b></div>
                            <div class="text-muted fs-10">Operador: ${res.dinero_viaje.operador_nombre}</div>
                        </div>
                    </div>
                    <div class="fw-bold fs-8 text-dark mb-1">¿El operador devolverá este dinero al banco?</div>
                    <div class="form-check form-check-custom form-check-solid mb-1">
                        <input class="form-check-input" type="radio" name="opt_dinero_viaje" id="opt_dinero_prestamo" value="prestamo" checked>
                        <label class="form-check-label fs-8" for="opt_dinero_prestamo">
                            <b>No devolverá el dinero</b> — Se registrará como <b>Préstamo al Operador</b> (Se conservará la salida bancaria y se descontará en su liquidación).
                        </label>
                    </div>
                    <div class="form-check form-check-custom form-check-solid">
                        <input class="form-check-input" type="radio" name="opt_dinero_viaje" id="opt_dinero_devolucion" value="devolucion">
                        <label class="form-check-label fs-8" for="opt_dinero_devolucion">
                            <b>Sí devolverá el dinero</b> — Se cancelará la salida bancaria (Se restituirá el saldo a la cuenta bancaria).
                        </label>
                    </div>
                </div>`;
            }

            /* Sección Sueldo de Operador
            if (res.sueldo_viaje) {
                htmlContent += `
                <div class="card bg-light-secondary border p-3 mb-3">
                    <div class="d-flex align-items-center">
                        <i class="fas fa-user-tag text-secondary fs-3 me-2"></i>
                        <div>
                            <div class="fw-bolder text-dark">Sueldo de Operador Asignado: <span class="text-success">${res.sueldo_viaje.monto_formateado}</span></div>
                            <div class="text-muted fs-8">Operador: <b>${res.sueldo_viaje.operador_nombre}</b> | Al desprogramar, se anulará la asignación y no se computará en la liquidación.</div>
                        </div>
                    </div>
                </div>`;
            }
                */

            // Sección Diésel / Combustible
            if (res.diesel) {
                const unidadNombre =
                    res.unidad?.nombre ||
                    res.tracto?.nombre ||
                    res.tracto?.descripcion ||
                    res.tracto?.id_equipo ||
                    "Unidad asignada";
                const origenTexto = res.diesel.origen_contenedor_num
                    ? `<span class="badge badge-light-info ms-1">Precarga origen: ${res.diesel.origen_contenedor_num}</span>`
                    : "";
                htmlContent += `
                <div class="card bg-light-primary border border-primary p-3 mb-3">
                    <div class="d-flex align-items-center mb-2">
                        <i class="fas fa-gas-pump text-primary fs-3 me-2"></i>
                        <div>
                            <div class="fw-bolder text-dark">Diésel Asignado: <span class="text-primary">${res.diesel.monto_formateado}</span> ${origenTexto}</div>
                            <div class="text-muted fs-10">Unidad: <b>${unidadNombre}</b></div>
                        </div>
                    </div>
                    <div class="fw-bold fs-8 text-dark mb-1">¿Qué destino tendrá este combustible?</div>
                    <div class="form-check form-check-custom form-check-solid mb-1">
                        <input class="form-check-input" type="radio" name="opt_diesel" id="opt_diesel_precarga" value="precarga" checked>
                        <label class="form-check-label fs-8" for="opt_diesel_precarga">
                            <b>Permanecerá en el tanque de la unidad</b> — Se dejará como <b>Precarga disponible</b> para ser absorbida en el próximo viaje de esta unidad.
                        </label>
                    </div>
                    <div class="form-check form-check-custom form-check-solid mb-1">
                        <input class="form-check-input" type="radio" name="opt_diesel" id="opt_diesel_unidad" value="gasto_unidad">
                        <label class="form-check-label fs-8" for="opt_diesel_unidad">
                            <b>Se consumirá en taller / traslados</b> — Se registrará como gasto operativo directo de la unidad.
                        </label>
                    </div>
                    <div class="form-check form-check-custom form-check-solid">
                        <input class="form-check-input" type="radio" name="opt_diesel" id="opt_diesel_cancelar" value="cancelar">
                        <label class="form-check-label fs-8" for="opt_diesel_cancelar">
                            <b>No se cargará / Se cancelará con el proveedor</b> — Se anulará el gasto y la orden bancaria.
                        </label>
                    </div>
                </div>`;
            }

            htmlContent += `</div>`;

            Swal.fire({
                title: `Desprogramar Viaje: ${numContenedor}`,
                html: htmlContent,
                icon: "warning",
                width: "600px",
                showCancelButton: true,
                confirmButtonText: "Confirmar y Desprogramar",
                cancelButtonText: "Cancelar",
                confirmButtonColor: "#f1416c",
                preConfirm: () => {
                    const dineroAccion =
                        document.querySelector(
                            'input[name="opt_dinero_viaje"]:checked',
                        )?.value || "prestamo";
                    const dieselAccion =
                        document.querySelector(
                            'input[name="opt_diesel"]:checked',
                        )?.value || "precarga";
                    return {
                        dinero_viaje_accion: dineroAccion,
                        diesel_accion: dieselAccion,
                    };
                },
            }).then((modalResult) => {
                if (modalResult.isConfirmed && modalResult.value) {
                    ejecutarAnulacionPlaneacion(idContenendor, numContenedor, {
                        _token: _token,
                        idContenendor: idContenendor,
                        numContenedor: numContenedor,
                        dinero_viaje_accion:
                            modalResult.value.dinero_viaje_accion,
                        diesel_accion: modalResult.value.diesel_accion,
                    });
                }
            });
        })
        .catch((error) => {
            Swal.fire(
                "Error",
                error.message || "No pudimos consultar el resumen del viaje",
                "error",
            );
        });
}

function ejecutarAnulacionPlaneacion(idContenendor, numContenedor, payload) {
    Swal.fire({
        title: "Procesando desprogramación...",
        text: "Actualizando registros financieros y liberando contenedor",
        allowOutsideClick: false,
        didOpen: () => {
            Swal.showLoading();
        },
    });

    fetch(`/planeaciones/viaje/programa/anular`, {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
        },
        body: JSON.stringify(payload),
    })
        .then((response) => response.json())
        .then((data) => {
            Swal.fire(data.Titulo, data.Mensaje, data.TMensaje);
            if (data.TMensaje == "success") {
                if (typeof dp !== "undefined" && dp.events) {
                    dp.events.remove(idContenendor);
                }
                if (typeof getCotizacionesList === "function") {
                    getCotizacionesList();
                }
            }
        })
        .catch((error) => {
            Swal.fire(
                "Error",
                "No pudimos anular el programa del viaje",
                "error",
            );
        });
}

function finalizarViaje(idContenendor, numContenedor) {
    if (!canEndTravel) {
        Swal.fire({
            icon: "warning",
            title: "Faltan documentos",
            text: "No puedes finalizar el viaje hasta cargar todos los documentos.",
            confirmButtonText: "Entendido",
        });
        return;
    }

    $("#viajeModal").modal("hide");
    var _token = $('input[name="_token"]').val();
    Swal.fire({
        title: `Finalizar viaje ${numContenedor}`,
        text: `¿Se encuentra seguro que desea finalizar el viaje? Una vez realizada esta acción no se podrá deshacer`,
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Sí, continuar",
        cancelButtonText: "Cancelar",
    }).then((result) => {
        if (result.isConfirmed) {
            fetch(`/planeaciones/viaje/finalizar`, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                },
                body: JSON.stringify({
                    _token: _token,
                    idContenendor: idContenendor,
                }),
            })
                .then((response) => response.json())
                .then((data) => {
                    Swal.fire(data.Titulo, data.Mensaje, data.TMensaje);
                    if (data.TMensaje == "success") {
                        dp.events.remove(idContenendor); //Eliminar del board
                    }
                })
                .catch((error) => {
                    Swal.fire(
                        "Error",
                        "No pudimos finalizar el viaje",
                        "error",
                    );
                });
        }
    });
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
