let map, marker;
let mapex, markerext;
const tasa_iva = 0.16;
const tasa_retencion = 0.04;
const MAX_PESO_CONTENEDOR_TON = 60;

document.addEventListener("DOMContentLoaded", function () {
    const pesoReglamentarioInput = document.getElementById("peso_reglamentario");
    const pesoContenedorInput = document.getElementById("peso_contenedor");
    const sobrepesoInput = document.getElementById("sobrepeso");

    function calcularSobrepesoLocal() {
        if (!pesoContenedorInput) return;
        const pesoReglamentario = parseFloat(pesoReglamentarioInput?.value) || 22;
        const pesoContenedor = parseFloat(pesoContenedorInput.value) || 0;

        if (pesoContenedor > MAX_PESO_CONTENEDOR_TON) {
            pesoContenedorInput.classList.add("is-invalid");
            if (sobrepesoInput) {
                sobrepesoInput.value = "0.0000";
            }
            return;
        } else {
            pesoContenedorInput.classList.remove("is-invalid");
        }

        const sobrepeso = Math.max(pesoContenedor - pesoReglamentario, 0);
        if (sobrepesoInput) {
            sobrepesoInput.value = sobrepeso.toFixed(4);
        }
    }

    if (pesoContenedorInput) {
        pesoContenedorInput.addEventListener("input", calcularSobrepesoLocal);
        if (parseFloat(pesoContenedorInput.value) > MAX_PESO_CONTENEDOR_TON) {
            Swal.fire(
                "Peso de Contenedor fuera de rango",
                `El peso registrado (${pesoContenedorInput.value}) excede el máximo permitido de ${MAX_PESO_CONTENEDOR_TON} toneladas. Por favor corríjalo en toneladas (ej. 24.50) antes de guardar o actualizar el viaje.`,
                "warning"
            );
        }
    }
    if (pesoReglamentarioInput) {
        pesoReglamentarioInput.addEventListener("input", calcularSobrepesoLocal);
    }

    calcularSobrepesoLocal();
});
const catalogo_clientes = document.querySelector("#txtClientes");
const formCotizacion = document.querySelector("#cotizacionCreateMultiple");
const frmMode = formCotizacion
    ? formCotizacion.getAttribute("sgt-cotizacion-action")
    : null;

const formFields = [
    // Hidden
    {
        field: "id_cliente",
        id: "id_cliente",
        label: "ID Cliente",
        required: false,
        type: "hidden",
        master: false,
    },

    // Selects principales
    {
        field: "id_subcliente",
        id: "id_subcliente",
        label: "Sub Cliente",
        required: true,
        type: "select",
        master: true,
    },
    {
        field: "id_proveedor",
        id: "id_proveedorlocal",
        label: "Proveedor",
        required: false,
        type: "select",
        master: true,
    },
    {
        field: "id_transportista",
        id: "id_transportistalocal",
        label: "Transportista",
        required: true,
        type: "select",
        master: true,
    },

    // Datos del contenedor
    {
        field: "num_contenedor",
        id: "num_contenedor",
        label: "Número de Contenedor",
        required: true,
        type: "text",
        master: false,
    },
    {
        field: "tamano",
        id: "tamano",
        label: "Tamaño de Contenedor",
        required: true,
        type: "numeric",
        master: false,
    },
    {
        field: "peso_reglamentario",
        id: "peso_reglamentario",
        label: "Peso Reglamentario",
        required: false,
        type: "numeric",
        master: false,
    },
    {
        field: "sobrepeso",
        id: "sobrepeso",
        label: "Sobrepeso",
        required: false,
        type: "numeric",
        master: false,
    },
    {
        field: "precio_sobre_peso",
        id: "precio_sobre_peso",
        label: "Precio Sobre Peso",
        required: false,
        type: "numeric",
        master: true,
    },
    {
        field: "precio_tonelada",
        id: "precio_tonelada",
        label: "Precio Tonelada",
        required: false,
        type: "numeric",
        master: false,
    },
    {
        field: "peso_contenedor",
        id: "peso_contenedor",
        label: "Peso Contenedor",
        required: true,
        type: "numeric",
        master: false,
    },
    {
        field: "destino",
        id: "destino",
        label: "Destino",
        required: true,
        type: "text",
        master: false,
    },
    {
        field: "Costomaniobra",
        id: "Costomaniobra",
        label: "Costo Maniobra",
        required: true,
        type: "numeric",
        master: false,
    },
    {
        field: "estado_contenedor",
        id: "estado_contenedor",
        label: "Estado contenedor",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "origen_captura",
        id: "origen_captura",
        label: "Origen de Captura",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "agente_aduanal",
        id: "agente_aduanal",
        label: "Agente Aduanal",
        required: false,
        type: "text",
        master: true,
    },
    {
        field: "naviera_id",
        id: "naviera_id",
        label: "Naviera",
        required: false,
        type: "select",
        master: true,
    },
    {
        field: "cita_at",
        id: "cita_at",
        label: "Cita",
        required: false,
        type: "date",
        master: false,
    },
    {
        field: "eta",
        id: "eta",
        label: "ETA",
        required: false,
        type: "date",
        master: false,
    },
    {
        field: "pedimento_recibido_at",
        id: "pedimento_recibido_at",
        label: "Recepción de Pedimento",
        required: false,
        type: "date",
        master: false,
    },

    // Datos de ruta
    {
        field: "origen",
        id: "origen",
        label: "Origen",
        required: true,
        type: "text",
        master: true,
    },
    {
        field: "fecha_modulacion",
        id: "fecha_modulacion",
        label: "Fecha Modulación",
        required: true,
        type: "text",
        master: false,
    },
    {
        field: "num_pedimento",
        id: "num_pedimento",
        label: "Num. Pedimento",
        required: true,
        type: "text",
        master: false,
    },
    {
        field: "cp_clase_ped",
        id: "cp_clase_ped",
        label: "Clase Pedimento",
        required: true,
        type: "select",
        master: false,
    },

    // Estadías / pernoctas
    {
        field: "tarifa_estadia",
        id: "tarifa_estadia",
        label: "Tarifa Estadía",
        required: false,
        type: "numeric",
        master: false,
    },
    {
        field: "dias_estadia",
        id: "dias_estadia",
        label: "Días Estadía",
        required: false,
        type: "numeric",
        master: false,
    },
    {
        field: "total_estadia",
        id: "total_estadia",
        label: "Total Estadía",
        required: false,
        type: "numeric",
        master: false,
    },

    {
        field: "tarifa_pernocta",
        id: "tarifa_pernocta",
        label: "Tarifa Pernocta",
        required: false,
        type: "numeric",
        master: false,
    },
    {
        field: "dias_pernocta",
        id: "dias_pernocta",
        label: "Días Pernocta",
        required: false,
        type: "numeric",
        master: false,
    },
    {
        field: "total_pernocta",
        id: "total_pernocta",
        label: "Total Pernocta",
        required: false,
        type: "numeric",
        master: false,
    },

    {
        field: "total_general",
        id: "total_general",
        label: "Total General",
        required: false,
        type: "numeric",
        master: false,
    },
    {
        field: "observaciones",
        id: "observaciones",
        label: "Observaciones",
        required: false,
        type: "textarea",
        master: false,
    },
    {
        field: "nuevo_sello",
        id: "nuevo_sello",
        label: "Nuevo Sello",
        required: false,
        type: "hidden",
        master: false,
    },
    {
        field: "confirmacion_sello",
        id: "confirmacion_sello",
        label: "Confirmar Sello",
        required: false,
        type: "text",
        master: false,
    },

    // Campos comentados (los agrego por si se activan después)
    {
        field: "fecha_liberacion",
        id: "fecha_liberacion",
        label: "Fecha Liberación",
        required: false,
        type: "datetime",
        master: false,
    },
    {
        field: "motivo_demora",
        id: "motivo_demora",
        label: "Motivo Demora",
        required: false,
        type: "textarea",
        master: false,
    },
    {
        field: "responsable",
        id: "responsable",
        label: "Responsable",
        required: false,
        type: "text",
        master: false,
    },

    //boque
    {
        field: "bloque",
        id: "bloque",
        label: "Núm. Bloque",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "bloque_hora_i",
        id: "bloque_hora_i",
        label: "Hora Inicio",
        required: true,
        type: "time",
        master: false,
    },
    {
        field: "bloque_hora_f",
        id: "bloque_hora_f",
        label: "Hora Fin",
        required: true,
        type: "time",
        master: false,
    },
    {
        field: "num_autorizacion",
        id: "num_autorizacion",
        label: "Num. Autorización",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "puerto",
        id: "puerto",
        label: "Puerto",
        required: true,
        type: "select",
        master: false,
    },
    {
        field: "terminal_local",
        id: "terminal_local",
        label: "Terminal",
        required: true,
        type: "radio",
        master: false,
    },

    {
        field: "numBoleta",
        id: "numBoleta",
        label: "Folio Boleta Liberación",
        required: true,
        type: "text",
        master: false,
        trigger: "none",
    },
    {
        field: "numDoda",
        id: "numDoda",
        label: "Folio Doda",
        required: true,
        type: "text",
        master: false,
        trigger: "none",
    },
];

function getClientes(clienteId, subclienteid) {
    $.ajax({
        type: "GET",
        url: "/subclientes/" + clienteId,
        success: function (data) {
            $("#id_subcliente").empty();
            $("#id_subcliente").append(
                '<option value="">Seleccionar subcliente</option>',
            );
            $.each(data, function (key, subcliente) {
                if (subclienteid && subclienteid == subcliente.id) {
                    $("#id_subcliente").append(
                        '<option value="' +
                            subcliente.id +
                            '" selected>' +
                            subcliente.nombre +
                            "</option>",
                    );
                } else {
                    $("#id_subcliente").append(
                        '<option value="' +
                            subcliente.id +
                            '">' +
                            subcliente.nombre +
                            "</option>",
                    );
                }
            });
            $("#id_subcliente").select2();
        },
    });
}

function validateFormFields() {
    for (const f of formFields) {
        if (f.field === "numBoleta") {
            const boletaFile = obtenerArchivoSeleccionado("BoletaLib");
            if (!boletaFile) continue;
        }
        if (f.field === "numDoda") {
            const dodaFile = obtenerArchivoSeleccionado("Doda");
            if (!dodaFile) continue;
        }
        if (f.field === "terminal_local") {
            const puertoEl = document.getElementById("puerto");
            if (puertoEl && puertoEl.value === "LAZARO") {
                const checked = document.querySelector(
                    'input[name="terminal_local"]:checked',
                );
                if (!checked) {
                    Swal.fire({
                        icon: "warning",
                        title: "Campo requerido",
                        html: `El campo <strong>${f.label}</strong> es obligatorio.`,
                        confirmButtonText: "Entendido",
                    });
                    return false;
                }
            }
            continue;
        }
        if (!f.required) continue;
        const el = document.getElementById(f.id);

        if (!el) continue;

        const isHidden = el.closest(".d-none");

        if (el.disabled || el.readOnly || isHidden) continue;

        let value = el.value?.trim() ?? "";

        let invalid = false;

        switch (f.type) {
            case "select":
                if (value === "" || value === "0" || value === null)
                    invalid = true;
                break;

            case "numeric":
                if (value === "" || isNaN(value)) invalid = true;
                if (!invalid && f.field === "peso_contenedor") {
                    const pesoNum = parseFloat(value);
                    if (pesoNum <= 0 || pesoNum > MAX_PESO_CONTENEDOR_TON) {
                        el.classList.add("is-invalid");
                        Swal.fire({
                            icon: "warning",
                            title: "Peso de Contenedor inválido",
                            html: `El <strong>Peso del Contenedor</strong> debe expresarse en toneladas (mayor a 0 y máximo <strong>${MAX_PESO_CONTENEDOR_TON} toneladas</strong>).<br><br>Verifique que no haya capturado kilogramos o un número de folio.`,
                            confirmButtonText: "Entendido",
                        });
                        setTimeout(() => el.focus(), 300);
                        return false;
                    }
                    el.classList.remove("is-invalid");
                }
                break;

            case "time":
                if (!/^\d{2}:\d{2}(:\d{2})?$/.test(value)) invalid = true;
                break;

            default:
                if (value === "") invalid = true;
        }

        if (invalid) {
            Swal.fire({
                icon: "warning",
                title: "Campo requerido",
                html: `El campo <strong>${f.label}</strong> es obligatorio.`,
                confirmButtonText: "Entendido",
            });

            setTimeout(() => el.focus(), 300);

            return false;
        }
    }

    return true;
}

function getFormData() {
    const data = {};

    formFields.forEach((f) => {
        let value = null;

        if (f.type === "radio") {
            const checked = document.querySelector(
                `input[name="${f.field}"]:checked`,
            );
            value = checked ? checked.value : null;
        } else {
            const el = document.getElementById(f.id);
            if (!el) return;

            if (f.type === "select") {
                value =
                    el.value !== undefined && el.value !== ""
                        ? el.value
                        : el.options[el.selectedIndex]?.value || "";
            } else if (el.type === "checkbox") {
                value = el.checked ? "1" : "0";
            } else {
                value = el.value ?? "";
            }
        }

        if (value && typeof value === "string") {
            if (f.type === "numeric" && /[\d.,]+/.test(value)) {
                value = value.replace(/,/g, "").replace(/\$/g, "").trim();
                if (!isNaN(value)) value = parseFloat(value);
            }
        }

        data[f.field] = value;
    });

    //documentos
    const boletaFile = obtenerArchivoSeleccionado("BoletaLib");
    const dodaFile = obtenerArchivoSeleccionado("Doda");
    const cBoletaPatioFile = obtenerArchivoSeleccionado("BoletaPatio");

    if (boletaFile) {
        data["boleta_liberacion_file"] = boletaFile;
    }

    if (dodaFile) {
        data["doda_file"] = dodaFile;
    }

    if (cBoletaPatioFile) {
        data["BoletaPatio"] = cBoletaPatioFile;
    }

    data["_token"] = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");

    return data;
}

function obtenerArchivoSeleccionado(idInput) {
    const input = document.getElementById(idInput);
    if (!input) return null;

    const uploader = $.fileuploader?.getInstance(input);
    const archivoElegido = uploader?.getChoosedFiles?.().find((item) =>
        item.file instanceof File,
    );

    return archivoElegido?.file || input.files?.[0] || null;
}

function obtenerCotizacionIdActual() {
    return (
        window.currentCotizacionId ||
        document.getElementById("cotizacionCreate")?.dataset?.cotizacionId ||
        null
    );
}

function toggleBotonesGuardadoLocal(cargando, textoNormal) {
    const $btnGuardar = $("#solicitarservicio");
    const $btnContinuar = $("#btnContinuar");
    if (cargando) {
        $btnGuardar.prop("disabled", true).data("texto-original", $btnGuardar.text()).text("Guardando...");
        $btnContinuar.prop("disabled", true);
    } else {
        $btnGuardar.prop("disabled", false).text(textoNormal || $btnGuardar.data("texto-original") || "Actualizar local");
        $btnContinuar.prop("disabled", false);
    }
}

function resolverMensajeErrorAjaxLocal(err, fallback) {
    if (err?.status === 413) {
        return "Los archivos adjuntos superan el tamaño máximo permitido por el servidor. Comprima los PDF o súbalos uno por uno.";
    }
    if (err?.status === 419 || err?.status === 401) {
        return "Tu sesión expiró. Recarga la página e inicia sesión nuevamente para guardar y subir los documentos.";
    }
    if (err?.status === 0) {
        return "Se perdió la conexión con el servidor. Verifique su internet e inténtelo nuevamente.";
    }
    return (
        err?.responseJSON?.error ||
        err?.responseJSON?.message ||
        err?.responseJSON?.Mensaje ||
        fallback
    );
}

$("#solicitarservicio").on("click", function (e) {
    if (validateFormFields()) {
        const cotizacionId = obtenerCotizacionIdActual();
        if (cotizacionId) {
            updateCotizacion(cotizacionId);
        } else {
            guardarCotizacionLocal();
        }
    }
});

$("#solicitarservicio_legacy_unused").on("click", function (e) {
    if (validateFormFields()) {
        if (localStorage.getItem("cotizacionId")) {
            const cotizacionId = localStorage.getItem("cotizacionId");
            updateCotizacion(cotizacionId);
        } else {
            guardarCotizacionLocal();
        }
    }
});

$("#btnContinuar").on("click", function () {
    if (validateFormFields()) {
        const cotizacionId = obtenerCotizacionIdActual();
        if (cotizacionId) {
            updateCotizacion(cotizacionId);
        } else {
            guardarCotizacionLocal();
        }
    }
});

$("#btnContinuar_legacy_unused").on("click", function () {
    if (validateFormFields()) {
        if (localStorage.getItem("cotizacionId")) {
            const cotizacionId = localStorage.getItem("cotizacionId");
            updateCotizacion(cotizacionId);
        } else {
            guardarCotizacionLocal();
        }
    }
});

function guardarCotizacionLocal() {
    let formData = new FormData();

    const data = getFormData();
    for (const campo in data) {
        formData.append(campo, data[campo] ?? "");
    }

    toggleBotonesGuardadoLocal(true);

    return $.ajax({
        url: COTIZACION_URL,
        method: "POST",
        data: formData,
        processData: false,
        contentType: false,
        success: function (res) {
            if (res.TMensaje === "warning" || res.status === "warning") {
                Swal.fire({
                    icon: "warning",
                    title: res.Titulo || "Contenedor ya existe",
                    text: res.Mensaje || res.message,
                });
                return;
            }

            if (!res.success && res.status !== "success") {
                Swal.fire(
                    "Error",
                    res.message ||
                        res.Mensaje ||
                        "Error al guardar la solicitud local",
                    "error",
                );
                return;
            }

            // Guardamos ID en la pestaña actual para subir archivos (sin contaminar otras pestañas vía localStorage)
            const idGuardado = res.cotizacion_id || res.id;
            window.cotLocalId = idGuardado;
            window.currentCotizacionId = idGuardado;
            window.currentNumContenedor = res.num_contenedor;
            const formEl = document.getElementById("cotizacionCreate");
            if (formEl && idGuardado) {
                formEl.dataset.cotizacionId = String(idGuardado);
            }

            $("#noticeFileUploader").addClass("d-none");
            $("#fileUploaderContainer").removeClass("d-none");

            Swal.fire({
                icon: "success",
                title: "Guardado correctamente",
                text: "Ahora puede adjuntar los documentos.",
            });

            setTimeout(() => {
                initFileUploader();
            }, 300);
        },
        error: function (err) {
            console.error(err);
            const msg = resolverMensajeErrorAjaxLocal(err, "Error al guardar la solicitud local");
            Swal.fire("Error", msg, "error");
        },
        complete: function () {
            toggleBotonesGuardadoLocal(false);
        },
    });
}

function updateCotizacion(id) {
    const cotizacionId = Number(id);
    if (!Number.isInteger(cotizacionId) || cotizacionId <= 0) {
        console.error("ID de cotización local inválido:", id);
        Swal.fire(
            "No se pudo actualizar",
            "No se encontró el ID de la cotización. Recargue el viaje e inténtelo de nuevo.",
            "error",
        );
        return;
    }

    let formData = new FormData();
    const data = getFormData();

    // Convertir datos a FormData
    for (const campo in data) {
        formData.append(campo, data[campo] ?? "");
    }

    const url = `/cotizaciones/single/update-local/${cotizacionId}`;
    toggleBotonesGuardadoLocal(true);

    $.ajax({
        url: url,
        method: "POST",
        data: formData,
        processData: false,
        contentType: false,
        success: function (res) {
            if (res.TMensaje === "warning" || res.status === "warning") {
                Swal.fire({
                    icon: "warning",
                    title: res.Titulo || "Contenedor ya existe",
                    text: res.Mensaje || res.message,
                });
                return;
            }

            if (res.status === "error" || res.success === false) {
                Swal.fire(
                    "Error",
                    res.message ||
                        res.Mensaje ||
                        "Error al guardar la solicitud local",
                    "error",
                );
                return;
            }

            // Guardar ID de la cotización en la pestaña actual (sin usar localStorage compartido)
            const idDocumento = res.docum_cotizacion_id || res.id;
            const idCotizacionRespuesta = Number(res.cotizacion_id);
            const idCotizacion =
                Number.isInteger(idCotizacionRespuesta) &&
                idCotizacionRespuesta > 0
                    ? idCotizacionRespuesta
                    : cotizacionId;
            window.cotLocalId = idDocumento || idCotizacion || null;
            window.currentCotizacionId = idCotizacion;
            window.currentNumContenedor = res.num_contenedor;
            const formEl = document.getElementById("cotizacionCreate");
            if (formEl) {
                formEl.dataset.cotizacionId = String(idCotizacion);
            }

            // Mostrar file uploader
            $("#noticeFileUploader").addClass("d-none");
            $("#fileUploaderContainer").removeClass("d-none");

            if (Array.isArray(res.warnings) && res.warnings.length > 0) {
                Swal.fire({
                    icon: "warning",
                    title: "Actualizado con observaciones",
                    text: res.warnings.join(" "),
                });
            } else {
                Swal.fire({
                    icon: "success",
                    title: "Actualizado correctamente",
                    text: "Los datos y documentos se guardaron correctamente.",
                });
            }
            if (typeof reinicializarFileUploader === "function") {
                reinicializarFileUploader()
                    .then(() => limpiarEstadoDocumentos())
                    .catch((error) => {
                        console.error("No se pudieron recargar los documentos guardados:", error);
                        limpiarEstadoDocumentos();
                    });
            } else {
                limpiarEstadoDocumentos();
            }
        },
        error: function (err) {
            console.error(err);
            const msg = resolverMensajeErrorAjaxLocal(err, "Error al guardar la solicitud local");
            Swal.fire("Error", msg, "error");
        },
        complete: function () {
            toggleBotonesGuardadoLocal(false);
        },
    });
}
