// para compartir el link y generar la informacion de whatsapp
let waLinkGenerado = null;
let waPasswordGenerado = null;
let waArchivosSeleccionados = [];

let tagNumContenedor = document.querySelector("#numContenedor");
let numContenedor = (tagNumContenedor?.textContent || "").trim();
//const safeValue = encodeURIComponent(numContenedor); //agregue porq habia uno que traia // en el num de contenendor , validar en captura..

let urlGetFiles = `/viajes/file-manager/get-file-list/${numContenedor}?portal=cliente`;
let archivosData = [];
let docsData = [];
let contendores = "";
let autorizaciones = "";
let dt = $("#kt_datatable_example_1")
    .on("xhr.dt", function (e, settings, json, xhr) {
        archivosData = json.documentos;
        contendores = json.numContenedor;
        autorizaciones = json.num_autorizaciones;
        docsData = json.data;
    })
    .DataTable({
        select: false,
        ajax: {
            url: urlGetFiles,
        },
        searchDelay: 500,

        order: [[5, "desc"]],
        select: {
            style: "multi",
            selector: 'td:first-child input[type="checkbox"]',
            className: "row-selected",
        },
        language: {
            paginate: {
                first: "Primero",
                last: "Último",
                next: "Siguiente",
                previous: "Anterior",
            },
            select: {
                rows: {
                    1: "",
                    _: "",
                },
            },
            decimal: ".",
            emptyTable: "No hay datos disponibles en la tabla",
            zeroRecords: "No se encontraron coincidencias",
            info: "_START_ a _END_ de _TOTAL_ entradas",
            infoFiltered: "(Filtrado de _MAX_ total de entradas)",
            lengthMenu: "Mostrar _MENU_ entradas",
            thousands: ",",
        },
        columns: [
            { data: null },
            { data: "secondaryFileName" },
            { data: "num_doc" },
            { data: "fileType" },
            { data: "fileSize" },
            { data: "fileDate" },
            { data: null },
            { data: "fileCode" },
        ],
        columnDefs: [
            {
                targets: 0,
                orderable: false,
                render: function (data) {
                    return `
                    <div class="form-check form-check-sm form-check-custom form-check-solid">
                        <input class="form-check-input" type="checkbox" value="cotizaciones/cotizacion${data.identifier}/${data.filePath}" />
                    </div>`;
                },
            },
            {
                targets: 6,

                orderable: false,

                render: function (data, type, row) {
                    return `
                        <a href="/cotizaciones/cotizacion${data.identifier}/${encodeURIComponent(data.filePath)}?v=${Date.now()}" target="_blank" class="btn btn-active-primary btn-sm">
                            Ver Archivo
                        </a>
                    `;
                },
            },
            {
                targets: 7,
                visible: false,
                searchable: false,
            },
        ],
    });

const filterSearch = document.querySelector(
    '[data-kt-docs-table-filter="search"]',
);
filterSearch.addEventListener("keyup", function (e) {
    dt.search(e.target.value).draw();
});

dt.on("draw", function () {
    //
    toggleToolbars();
    //   handleDeleteRows();
    initToggleToolbar();
    KTMenu.createInstances();
});

var initToggleToolbar = function () {
    // Toggle selected action toolbar
    // Select all checkboxes
    const container = document.querySelector("#kt_datatable_example_1");
    const checkboxes = container.querySelectorAll('[type="checkbox"]');

    // Select elements
    const deleteSelected = document.querySelector(
        '[data-kt-docs-table-select="delete_selected"]',
    );

    // Toggle delete selected toolbar
    checkboxes.forEach((c) => {
        // Checkbox on click event
        c.addEventListener("click", function () {
            setTimeout(function () {
                toggleToolbars();
            }, 50);
        });
    });

    // Deleted selected rows
    if (deleteSelected) {
        deleteSelected.addEventListener("click", function () {
            // SweetAlert2 pop up --- official docs reference: https://sweetalert2.github.io/
            Swal.fire({
                text: "¿Esta seguro que quiere eliminar los archivos seleccionados?",
                icon: "question",
                showCancelButton: true,
                buttonsStyling: false,
                showLoaderOnConfirm: true,
                confirmButtonText: "Si, Eliminar!",
                cancelButtonText: "No",
                customClass: {
                    confirmButton: "btn fw-bold btn-danger",
                    cancelButton: "btn fw-bold btn-active-light-primary",
                },
            }).then(function (result) {
                if (result.value) {
                    // Simulate delete request -- for demo purpose only
                    Swal.fire({
                        text: "Deleting selected customers",
                        icon: "info",
                        buttonsStyling: false,
                        showConfirmButton: false,
                        timer: 2000,
                    }).then(function () {
                        Swal.fire({
                            text: "You have deleted all selected customers!.",
                            icon: "success",
                            buttonsStyling: false,
                            confirmButtonText: "Ok, got it!",
                            customClass: {
                                confirmButton: "btn fw-bold btn-primary",
                            },
                        }).then(function () {
                            // delete row data from server and re-draw datatable
                            dt.draw();
                        });

                        // Remove header checked box
                        const headerCheckbox =
                            container.querySelectorAll('[type="checkbox"]')[0];
                        headerCheckbox.checked = false;
                    });
                } else if (result.dismiss === "cancel") {
                }
            });
        });
    }
};

// Toggle toolbars
var toggleToolbars = function () {
    // Define variables
    const container = document.querySelector("#kt_datatable_example_1");
    const toolbarBase = document.querySelector(
        '[data-kt-docs-table-toolbar="base"]',
    );
    const toolbarSelected = document.querySelector(
        '[data-kt-docs-table-toolbar="selected"]',
    );
    const selectedCount = document.querySelector(
        '[data-kt-docs-table-select="selected_count"]',
    );

    // Select refreshed checkbox DOM elements
    const allCheckboxes = container.querySelectorAll('tbody [type="checkbox"]');

    // Detect checkboxes state & count
    let checkedState = false;
    let count = 0;

    // Count checked boxes
    allCheckboxes.forEach((c) => {
        if (c.checked) {
            checkedState = true;
            count++;
        }
    });

    // Toggle toolbars
    if (checkedState) {
        selectedCount.innerHTML = count;
        toolbarBase.classList.add("d-none");
        toolbarSelected.classList.remove("d-none");
    } else {
        toolbarBase.classList.remove("d-none");
        toolbarSelected.classList.add("d-none");
    }
};

const btnDocumets = document.querySelector("#btnDocs");
const btnAdjuntos = document.querySelector("#btnAdjuntos");
const btnWhatsApp = document.querySelector("#btnWhatsApp");
const buttonSendMail = document.querySelector(
    '[data-kt-inbox-form="sendmail"]',
);
const mainEmail = document.querySelector("#compose_to");
const phoneWhatsApp = document.querySelector("#phone_wa");
const ccEmail = document.querySelector("#compose_cc");
const emailCC = document.querySelector('[data-kt-inbox-form="cc"]');
const subject = document.querySelector("#compose_subject");
const messageMail = document.querySelector("#kt_inbox_form_editor");
let selectContenedores = document.querySelector("#selectContenedores");
const btnEnviarWhatsappv2 = document.querySelector("#btnEnviarWhatsapp");
const btnCancelarWhatsApp = document.querySelector("#btnCancelarWhatsApp");
const modalWhatsApp2Element = document.querySelector("#modalWhatsapp");
let modalWhatsApp2 = null;

selectContenedores.addEventListener("change", (e) => {
    window.currentNumContenedor = (e.target.value || "").trim();
    if (typeof resetUploadConfig === "function") {
        resetUploadConfig();
    }
});

function goToUploadDocuments() {
    let titleFileUploader = document.querySelector("#titleFileUploader");
    let contenedores = numContenedor
        .trim()
        .replace(/\s+/g, "*")
        .split("*")
        .filter(Boolean);

    while (selectContenedores.options.length > 0) {
        selectContenedores.remove(0);
    }

    contenedores.forEach((c) => {
        let option = document.createElement("option");
        option.value = c;
        option.text = c;
        selectContenedores.appendChild(option);
    });

    const contenedorActivo = contenedores[0] || "";
    titleFileUploader.textContent = contenedorActivo.toUpperCase();
    window.currentNumContenedor = contenedorActivo;
    if (typeof resetUploadConfig === "function") {
        resetUploadConfig();
    }
    const modalElement = document.getElementById("kt_modal_fileuploader");
    const bootstrapModal = bootstrap.Modal.getOrCreateInstance(modalElement);
    bootstrapModal.show();

    //aki buscar folio de los cheked paso 1

    let seleccionado = document.querySelector(".CheckTypeFile:checked");
    if (seleccionado) {
        actualizarFolio(seleccionado);
    }
}

function modalEmail() {
    subject.value = `Documentos Contenedor ${numContenedor}`;
    const tag = document.getElementById("tagEnvioDocumentos");
    $("#emailAddress").removeClass("d-none");
    $("#phoneNumber").addClass("d-none");
    buttonSendMail.setAttribute("data-kt-inbox-form", "sendmail");
    tag.textContent = "Enviar documentos vía Correo Electrónico";
    const modalElement = document.getElementById("modal-enviar-correo");
    const bootstrapModal = new bootstrap.Modal(modalElement);
    bootstrapModal.show();
}

const inputTelefono = document.getElementById("telefono_wa_input");
const dropdown = document.getElementById("contactos_dropdown");
const wrapper = document.getElementById("telefono_wa_wrapper");
const hiddenInput = document.getElementById("telefonos_wa");

let contactosWhatsapp = [];
let contactosSeleccionados = [];

async function cargarContactosWhatsapp() {
    try {
        const res = await fetch("/contactos/list"); // usa tu ruta real
        contactosWhatsapp = await res.json();
        mostrarDropdown("");
    } catch (err) {
        console.error("Error cargando contactos:", err);
    }
}

function renderTags() {
    // Elimina todos menos el input
    [...wrapper.querySelectorAll(".tag")].forEach((el) => el.remove());

    contactosSeleccionados.forEach((c) => {
        const tag = document.createElement("div");
        tag.dataset.telefono = c.telefono;
        tag.className =
            "tag d-flex align-items-center bg-light rounded-pill px-2 py-1 gap-2";
        tag.innerHTML = `
            <img src="${c.foto ?? "/assets/images/faces/default-avatar.png"}" class="rounded-circle" width="25" height="25" />
            <span>${c.nombre}</span>
            <span class="text-danger cursor-pointer" style="font-weight: bold;">&times;</span>
        `;
        tag.querySelector("span.text-danger").onclick = () => {
            contactosSeleccionados = contactosSeleccionados.filter(
                (x) => x.telefono !== c.telefono,
            );
            renderTags();
        };
        wrapper.insertBefore(tag, inputTelefono);
    });

    // Actualizar input oculto
    hiddenInput.value = contactosSeleccionados.map((c) => c.telefono).join(",");
}

function mostrarDropdown(filtro) {
    filtro = filtro?.trim().toLowerCase() || ""; // Asegura que sea string sin espacios

    const coincidencias = contactosWhatsapp.filter((c) => {
        const yaSeleccionado = contactosSeleccionados.some(
            (s) => s.telefono === c.telefono,
        );
        const nombre = (c.nombre || "").toLowerCase();
        const telefono = c.telefono || "";
        const filtroLower = (filtro || "").toLowerCase();

        return (
            !yaSeleccionado &&
            (nombre.includes(filtroLower) || telefono.includes(filtroLower))
        );
    });

    dropdown.innerHTML = "";
    if (coincidencias.length === 0) {
        dropdown.classList.remove("show");
        return;
    }

    coincidencias.forEach((c) => {
        const item = document.createElement("a");
        item.className = "dropdown-item d-flex align-items-center";
        item.href = "#";
        item.innerHTML = `
            <img src="${c.foto ?? "/assets/images/faces/default-avatar.png"}" class="rounded-circle me-2" width="30" height="30" />
            <div>
                <div class="fw-semibold">${c.nombre}</div>
                <small class="text-muted">${c.telefono}</small>
            </div>
        `;
        item.onclick = (e) => {
            e.preventDefault();
            contactosSeleccionados.push(c);
            renderTags();
            inputTelefono.value = "";
            mostrarDropdown(""); //  refresca el dropdown después de agregar
        };
        dropdown.appendChild(item);
    });

    dropdown.classList.add("show");
}

// Eventos
inputTelefono.addEventListener("input", (e) => {
    mostrarDropdown(e.target.value);
});

inputTelefono.addEventListener("focus", () => {
    mostrarDropdown(inputTelefono.value);
});

inputTelefono.addEventListener("blur", () => {
    setTimeout(() => dropdown.classList.remove("show"), 150);
});

$("#modal-enviar-correo").on("shown.bs.modal", () => {
    cargarContactosWhatsapp();
});

function modalWhatsApp() {
    const tag = document.getElementById("tagEnvioDocumentos");
    $("#phoneNumber").removeClass("d-none");
    $("#emailAddress").addClass("d-none");
    buttonSendMail.setAttribute("data-kt-inbox-form", "WhatsApp");

    tag.textContent = "Enviar documentos vía WhatsApp";
    subject.value = `Documentos Contenedor ${numContenedor}`;
    const modalElement = document.getElementById("modal-enviar-correo");
    const bootstrapModal = new bootstrap.Modal(modalElement);
    bootstrapModal.show();
}

function sendEmail() {
    let channel = buttonSendMail.getAttribute("data-kt-inbox-form");

    if (!validarEmail(mainEmail.value) && channel == "sendmail") {
        Swal.fire(
            "Dirección invalida",
            "Lo sentimos, el dato en el campo Para no es un correo electrónico",
            "warning",
        );
        return false;
    }

    emailCC.classList.forEach((c) => {
        if (c == "d-flex") {
            if (!validarEmail(ccEmail.value)) {
                Swal.fire(
                    "Dirección invalida en Cc (Copiar a)",
                    "Lo sentimos, el dato en el campo Cc no es un correo electrónico",
                    "warning",
                );
                return false;
            }
        }
    });

    if (subject.value.length == 0) {
        Swal.fire("Escribir Asunto", "Por favor introduzca asunto", "warning");
        return false;
    }

    if (messageMail.textContent.length == 0) {
        Swal.fire(
            "Escribir mensaje",
            "Por favor escriba un breve mensaje para el receptor",
            "warning",
        );
        return false;
    }

    enviarCorreo();
}

function enviarCorreo() {
    let attachmentFiles = [];
    const allCheckboxes = document.querySelectorAll('tbody [type="checkbox"]');
    let checkedState = false;
    let count = 0;

    allCheckboxes.forEach((c) => {
        if (c.checked) {
            checkedState = true;
            count++;

            const row = c.closest("tr");
            const labelText = row
                .querySelector("td:nth-child(2)")
                .textContent.trim();

            let tmpFile = { file: c.value, documentSubject: labelText };
            attachmentFiles = [...attachmentFiles, tmpFile];
        }
    });

    const tags = document.querySelectorAll("#telefono_wa_wrapper .tag");
    const telefonos = Array.from(tags).map((tag) => tag.dataset.telefono);

    buttonSendMail.setAttribute("data-kt-indicator", "on");
    let channel = buttonSendMail.getAttribute("data-kt-inbox-form");
    let _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    fetch("/sendfiles", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
        },
        body: JSON.stringify({
            _token: _token,
            channel,
            wa_phone: telefonos,
            email: mainEmail.value,
            secondaryEmail: ccEmail.value,
            subject: subject.value,
            message: messageMail.textContent,
            attachmentFiles: attachmentFiles,
            numContenedor: numContenedor,
        }),
    })
        .then((response) => response.json())
        .then((data) => {
            Swal.fire(data.Titulo, data.Mensaje, data.TMensaje);
        })
        .catch((error) => console.error("Error:", error))
        .finally(() => {
            buttonSendMail.removeAttribute("data-kt-indicator");
            $("#modal-enviar-correo").modal("hide");
            mainEmail.value = "";
            ccEmail.value = "";
            if (window.quillEditor) {
                window.quillEditor.setText(""); // Limpia el contenido sin desactivar el editor
            }
        });
}

function mostrarLoading() {
    return Swal.fire({
        title: "Generando acceso",
        text: "Espere un momento...",
        allowOutsideClick: false,
        didOpen: () => {
            Swal.showLoading();
        },
    });
}

if (btnEnviarWhatsappv2) {
    btnEnviarWhatsappv2.addEventListener("click", EnviarWhatsappGenerados);
}

async function abrirModalWhatsapp() {
    if (modalWhatsApp2Element && !modalWhatsApp2) {
        modalWhatsApp2 = new bootstrap.Modal(modalWhatsApp2Element);
    }
    if (modalWhatsApp2Element) {
        const modalTitle = modalWhatsApp2Element.querySelector(".modal-title");
        if (modalTitle) {
            modalTitle.textContent = esLocal ? "Compartir enlace por WhatsApp" : "Compartir información de maniobra";
        }
    }
    waArchivosSeleccionados = obtenerArchivosSeleccionados();

    if (waArchivosSeleccionados.length === 0) {
        alert("Seleccione al menos un archivo");
        return;
    }

    mostrarLoading();

    let id_proveedor = archivosData.cotizacion.transportista_local;
    if (!id_proveedor) {
        id_proveedor = archivosData.cotizacion.id_proveedor;
    }

    try {
        const res = await fetch(`/cotizacion/${archivosData.id}/acceso`, {
            method: "POST",
            headers: {
                "Content-Type": "application/json",
                "X-CSRF-TOKEN": document
                    .querySelector('meta[name="csrf-token"]')
                    .getAttribute("content"),
            },
            body: JSON.stringify({
                archivos: waArchivosSeleccionados,
                proveedor_id: id_proveedor,
                eslocal: esLocal,
            }),
        });

        const data = await res.json();

        if (!data.success) {
            Swal.close();
            Swal.fire(
                data.titulo,
                data.message ?? "Error al generar link",
                "warning",
            );
            return;
        }

        waLinkGenerado = data.link;
        waPasswordGenerado = data.password;

        cargarDatosModalWhatsapp();

        Swal.close();

        modalWhatsApp2.show();
    } catch (error) {
        Swal.close();
        console.error(error);
        alert("Error de conexión");
    }
}

if (btnCancelarWhatsApp) {
    btnCancelarWhatsApp.addEventListener("click", () => {
        waLinkGenerado = null;
        waPasswordGenerado = null;
        waArchivosSeleccionados = [];
        if (modalWhatsApp2) {
            modalWhatsApp2.hide();
        }
    });
}

function EnviarWhatsappGenerados() {
    let data = archivosData;
    const autorizacion = wa_no_autorizacion.value;
    const obs = wa_observaciones.value;
    const addpesoDireccion = !waArchivosSeleccionados.some(
        (doc) => doc.fileCode === "Pre-Alta",
    );

    let tieneAutorizacion =
        autorizacion && autorizacion !== "null" && autorizacion !== "undefined";
    let tieneObservacion = obs && obs !== "null" && obs !== "undefined";
    let messageadd = "";
    let messageadd2 = "";
    let mensaje = `
${esLocal ? `Fecha: ${wa_fecha.value}` : `Fecha entrega: ${wa_fecha.value}`}

Referencia: ${wa_referencia.value}
Horario: ${wa_hora_inicio.value} - ${wa_hora_fin.value}`.trim();

    messageadd = `
Terminal: ${wa_terminal.value}

${wa_cambio_sello.checked ? "*CAMBIO DE SELLO*" : ""}

${tieneAutorizacion ? `No Autorización: ${wa_no_autorizacion.value}` : ""}

${tieneObservacion ? `${obs}` : ""}

${!esLocal && addpesoDireccion ? `Peso: ${data.cotizacion.peso_contenedor}` : ""}
${!esLocal && addpesoDireccion ? `Destino: ${data.cotizacion.destino ?? ""}` : ""}
`.trim();

    if (waLinkGenerado) {
        messageadd2 = `
Documentos:
${waLinkGenerado}
Contraseña de acceso: ${waPasswordGenerado}
        `.trim();
    } else {
        messageadd2 = "";
    }

    let messagefinal = mensaje + "\n" + messageadd + (messageadd2 ? "\n\n" + messageadd2 : "");
    const url = `https://wa.me/?text=${encodeURIComponent(messagefinal)}`;
    window.open(url, "_blank");
}

function cargarDatosModalWhatsapp() {
    let data = archivosData;
    let limpiocontenrepl = contendores.replaceAll("*", " ");

    document.getElementById("wa_fecha").value = esLocal
        ? data.cita_at
        : (data.cotizacion.fecha_entrega ?? "");
    document.getElementById("wa_referencia").value = `${limpiocontenrepl}`;

    document.getElementById("wa_hora_inicio").value =
        data.cotizacion.bloque_hora_i_local ?? "";
    document.getElementById("wa_hora_fin").value =
        data.cotizacion.bloque_hora_f_local ?? "";
    if (
        data.cotizacion.tipo_viaje_seleccion == "local" ||
        archivosData.cotizacion.tipo_viaje_seleccion == "local_to_foraneo"
    ) {
        document
            .getElementById("div_terminal_whatsapp")
            .classList.remove("d-none");
        document
            .getElementById("div_servicios_whatsapp")
            .classList.remove("d-none");
        document
            .getElementById("div_observaciones_whatsapp")
            .classList.remove("d-none");
        document
            .getElementById("div_no_autorizacion")
            .classList.remove("d-none");
    } else {
        document.getElementById("wa_hora_inicio").value =
            data.cotizacion.bloque_hora_i ?? "";
        document.getElementById("wa_hora_fin").value =
            data.cotizacion.bloque_hora_f ?? "";
        document
            .getElementById("div_terminal_whatsapp")
            .classList.add("d-none");
        document
            .getElementById("div_servicios_whatsapp")
            .classList.add("d-none");
        document
            .getElementById("div_observaciones_whatsapp")
            .classList.add("d-none");
        document.getElementById("div_no_autorizacion").classList.add("d-none");
        document.getElementById("wa_fecha").value =
            data.cotizacion.fecha_entrega;
    }
    document.getElementById("wa_terminal").value = data.terminal ?? "";
    document.getElementById("wa_cambio_sello").checked =
        !!data.cotizacion.confirmacion_sello;
    document.getElementById("wa_observaciones").value =
        data.cotizacion.observaciones ?? "";
    document.getElementById("wa_no_autorizacion").value = autorizaciones ?? "";
}

function obtenerArchivosSeleccionados() {
    let archivos = [];

    let table = $("#kt_datatable_example_1").DataTable();

    table.rows().every(function () {
        let row = this.node();
        let checked = $(row).find('input[type="checkbox"]').is(":checked");

        if (checked) {
            let data = this.data();

            archivos.push({
                docId: data.identifier,
                fileCode: data.fileCode,
            });
        }
    });

    return archivos;
}
btnDocumets.addEventListener("click", goToUploadDocuments);
btnAdjuntos.addEventListener("click", modalEmail);
if (btnWhatsApp) {
    btnWhatsApp.addEventListener("click", modalWhatsApp);
}

buttonSendMail.addEventListener("click", sendEmail);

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

    let seleccionado = document.querySelector(".CheckTypeFile:checked");
    if (seleccionado) {
        actualizarFolio(seleccionado);
    }
}

function loadOperatorFiles() {
    let tbody = document.getElementById("tblOperatorFilesBody");
    let msg = document.getElementById("noOperatorFilesMessage");
    if (!tbody) return;

    tbody.innerHTML = '<tr><td colspan="6" class="text-center">Cargando archivos del operador...</td></tr>';
    msg.classList.add("d-none");

    fetch(`/viajes/file-manager/get-operator-files/${numContenedor}`)
        .then(response => response.json())
        .then(data => {
            tbody.innerHTML = '';
            if (data.files && data.files.length > 0) {
                data.files.forEach(file => {
                    let tr = document.createElement("tr");
                    tr.innerHTML = `
                        <td>
                            <a href="${file.url}" target="_blank">
                                <img src="${file.url}" alt="${file.name}" class="rounded" style="width: 50px; height: 50px; object-fit: cover; border: 1px solid #ddd;" onerror="this.onerror=null; this.src='/assets/images/faces/default-avatar.png';">
                            </a>
                        </td>
                        <td>${file.name}</td>
                        <td>
                            <span class="badge badge-light-info fw-bold">${file.tipo}</span>
                        </td>
                        <td>${file.size}</td>
                        <td>${file.date}</td>
                        <td class="text-end">
                            <a href="${file.url}" target="_blank" class="btn btn-sm btn-light-primary btn-active-primary me-2">
                                Ver
                            </a>
                            <a href="${file.url}" download="${file.name}" class="btn btn-sm btn-light-success btn-active-success">
                                Descargar
                            </a>
                        </td>
                    `;
                    tbody.appendChild(tr);
                });
            } else {
                msg.classList.remove("d-none");
            }
        })
        .catch(err => {
            console.error("Error loading operator files:", err);
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger">Error al cargar los archivos.</td></tr>';
        });
}

$(document).ready(() => {
    loadOperatorFiles();
});
