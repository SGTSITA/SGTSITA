let urlRepo = "";
var _Folio = null;

var _token = document
    .querySelector('meta[name="csrf-token"]')
    .getAttribute("content");

var [BoletaLib, Doda, CartaPorte, PreAlta] = [
    {
        opcion: "BoletaLib",
        titulo: "Boleta de Liberación",
        agGrid: "BoletaLiberacion",
    },
    { opcion: "Doda", titulo: "DODA", agGrid: "DODA" },
    {
        opcion: "CartaPorte",
        titulo: "Carta Porte",
        agGrid: "FormatoCartaPorte",
    },
    { opcion: "PreAlta", titulo: "Pre Alta", agGrid: "PreAlta" },
];

let fileSettings = BoletaLib;

let fileCartaPorte = document.querySelector("#fileCartaPorte");
let btnFileCartaPorte = document.querySelector("#btnFileCartaPorte");
let btnFileDODA = document.querySelector("#btnFileDODA");
let btnFileBoletaLiberacion = document.querySelector(
    "#btnFileBoletaLiberacion",
);
let btnPreAlta = document.querySelector("#btnFilePrealta");

if (btnFileCartaPorte) {
    btnFileCartaPorte.addEventListener("click", () => {
        fileSettings = CartaPorte;
    });
}
if (btnFileDODA) {
    btnFileDODA.addEventListener("click", () => {
        fileSettings = Doda;
    });
}

if (btnFileBoletaLiberacion) {
    btnFileBoletaLiberacion.addEventListener("click", () => {
        fileSettings = BoletaLib;
    });
}

if (btnPreAlta) {
    btnPreAlta.addEventListener("click", () => {
        fileSettings = PreAlta;
    });
}

function getSubClientes() {
    var clienteId = $(this).val();
    if (clienteId) {
        $.ajax({
            type: "GET",
            url: "/subclientes/" + clienteId,
            success: function (data) {
                $.each(data, function (key, subcliente) {
                    $("#id_subcliente").append(
                        '<option value="' +
                            subcliente.id +
                            '">' +
                            subcliente.nombre +
                            "</option>",
                    );
                });
            },
        });
    }
}

function obtenerContenedorActualModal() {
    const select = document.getElementById("selectContenedores");
    if (select && select.value && select.value.trim() !== "") {
        return select.value.trim();
    }
    const title = document.getElementById("titleFileUploader");
    if (title && title.textContent && title.textContent.trim() !== "") {
        return title.textContent.trim();
    }
    const tag = document.getElementById("numContenedor");
    if (tag && tag.textContent && tag.textContent.trim() !== "") {
        return tag.textContent.trim().split(/\s+/)[0];
    }
    if (window.currentNumContenedor && String(window.currentNumContenedor).trim() !== "") {
        return String(window.currentNumContenedor).trim();
    }
    return (localStorage.getItem("numContenedor") || "").trim();
}

function obtenerCsrfTokenActual() {
    return (
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute("content") || _token
    );
}

function obtenerConfigDocumentoSeleccionado() {
    const checked = document.querySelector(".CheckTypeFile:checked");
    const val = (checked?.value || "").trim().toLowerCase();
    if (val === "doda") return Doda;
    if (val === "cartaporte" || val === "carta_porte") return CartaPorte;
    if (val === "prealta" || val === "pre_alta") return PreAlta;
    if (val === "boletaliberacion" || val === "boletalib") return BoletaLib;
    return fileSettings || BoletaLib;
}

function getUploadConfig() {
    let currentContenedor = obtenerContenedorActualModal();
    let activeConfig = obtenerConfigDocumentoSeleccionado();
    fileSettings = activeConfig;
    return {
        url: "/contenedores/files/upload",
        data: {
            urlRepo: activeConfig.opcion,
            numContenedor: currentContenedor,
            tipo_documento: document.querySelector(".CheckTypeFile:checked")
                ?.value,
            folio: document.getElementById("inputFolio")?.value,
            _token: obtenerCsrfTokenActual(),
        },
        type: "POST",
        enctype: "multipart/form-data",
        start: true,
        synchron: true,
        beforeSend: function (item, listEl, parentEl, newInputEl, inputEl) {
            let folioInput = document.getElementById("inputFolio");
            let container = document.getElementById("containerFolio");

            if (container && !container.classList.contains("d-none")) {
                let folio = folioInput?.value?.trim();

                if (!folio) {
                    Swal.fire(
                        "Debe ingresar el folio antes de subir el archivo",
                    );
                    setTimeout(() => {
                        adjuntarDocumentos();
                    }, 400);
                    return false;
                }
            }

            // Sincronizar datos dinámicos justo antes del envío (siempre desde el DOM de esta pestaña)
            const activeConfig = obtenerConfigDocumentoSeleccionado();
            fileSettings = activeConfig;
            if (item && item.upload && item.upload.data) {
                item.upload.data.urlRepo = activeConfig.opcion;
                item.upload.data.numContenedor = obtenerContenedorActualModal();
                item.upload.data.tipo_documento = document.querySelector(
                    ".CheckTypeFile:checked",
                )?.value;
                item.upload.data.folio =
                    document.getElementById("inputFolio")?.value;
                item.upload.data._token = obtenerCsrfTokenActual();
            }

            return true;
        },
        onSuccess: function (result, item) {
            var data = {};

            // get data
            if (result && result.files) data = result;
            else data.hasWarnings = true;

            // if success
            if (data.isSuccess && data.files[0]) {
                item.name = data.files[0].name;
                item.html
                    .find(".column-title > div:first-child")
                    .text(data.files[0].old_name)
                    .attr("title", data.files[0].old_name);
            }

            // if warnings
            if (data.hasWarnings) {
                for (var warning in data.warnings) {
                    alert(data.warnings[warning]);
                }

                item.html
                    .removeClass("upload-successful")
                    .addClass("upload-failed");
                return this.onError ? this.onError(item) : null;
            }

            item.html
                .find(".fileuploader-action-remove")
                .addClass("fileuploader-action-success");
            setTimeout(function () {
                item.html.find(".progress-bar2").fadeOut(400);
            }, 400);

            let gridApi = null;
            if (typeof apiGrid !== "undefined" && apiGrid) {
                gridApi = apiGrid;
            } else if (typeof gridOptions !== "undefined" && gridOptions?.api) {
                gridApi = gridOptions.api;
            }
            if (gridApi) {
                let dataGrid = gridApi.getGridOption("rowData");
                let cNum = obtenerContenedorActualModal();
                var rowIndex = dataGrid.findIndex(
                    (d) => d.NumContenedor == cNum,
                );

                const colId = fileSettings.agGrid;

                // Obtener el nodo de la fila
                const rowNode = gridApi.getDisplayedRowAtIndex(rowIndex);

                // Establecer un nuevo valor en la celda
                if (rowNode) {
                    rowNode.setDataValue(colId, true);
                }
            }

            toastr.options = {
                closeButton: true,
                debug: false,
                newestOnTop: false,
                progressBar: true,
                positionClass: "toastr-bottom-center",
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

            toastr.success(
                `Se cargó el archivo correctamente en el contenedor ${fileSettings.titulo}`,
                `${fileSettings.titulo}: Carga Exitosa`,
            );

            let folioInput = document.getElementById("inputFolio");
            if (folioInput) {
                folioInput.value = "";
            }

            // Actualizar documentos en memoria si existe docsData
            let cNum = obtenerContenedorActualModal();
            if (
                typeof docsData !== "undefined" &&
                cNum &&
                typeof fetch === "function"
            ) {
                fetch(`/viajes/file-manager/get-file-list/${encodeURIComponent(cNum)}?portal=cliente`)
                    .then((response) => response.json())
                    .then((json) => {
                        if (json && json.data) {
                            docsData = json.data;
                            let seleccionado = document.querySelector(
                                ".CheckTypeFile:checked",
                            );
                            if (
                                seleccionado &&
                                typeof actualizarFolio === "function"
                            ) {
                                actualizarFolio(seleccionado);
                            }
                        }
                    })
                    .catch((err) => console.log(err));
            }
        },
        onError: function (item, listEl, parentEl, newInputEl, inputEl, jqXHR) {
            var progressBar = item.html.find(".progress-bar2");

            if (progressBar.length) {
                progressBar.find("span").html(0 + "%");
                progressBar
                    .find(".fileuploader-progressbar .bar")
                    .width(0 + "%");
                item.html.find(".progress-bar2").fadeOut(400);
            }

            item.upload.status != "cancelled" &&
            item.html.find(".fileuploader-action-retry").length == 0
                ? item.html
                      .find(".column-actions")
                      .prepend(
                          '<button type="button" class="fileuploader-action fileuploader-action-retry" title="Retry"><i class="fileuploader-icon-retry"></i></button>',
                      )
                : null;

            if (item.upload.status === "cancelled" || !jqXHR) {
                return;
            }

            let errorMsg = "Ocurrió un error al subir el archivo. Inténtelo de nuevo.";
            if (jqXHR.status === 413) {
                errorMsg = "El archivo es demasiado pesado para el servidor. Comprima el PDF o reduzca su tamaño e inténtelo de nuevo.";
            } else if (jqXHR.status === 419 || jqXHR.status === 401) {
                errorMsg = "Tu sesión expiró. Recarga la página e inicia sesión de nuevo para subir el archivo.";
            } else if (jqXHR.responseJSON?.message || jqXHR.responseJSON?.error) {
                errorMsg = jqXHR.responseJSON.message || jqXHR.responseJSON.error;
            } else if (jqXHR.status === 0) {
                errorMsg = "Se perdió la conexión al subir el archivo. Verifique su internet e inténtelo nuevamente.";
            }

            if (typeof Swal !== "undefined") {
                Swal.fire("Error al subir documento", errorMsg, "error");
            } else if (typeof toastr !== "undefined") {
                toastr.error(errorMsg, "Error al subir documento");
            }
        },
        onProgress: function (data, item) {
            var progressBar = item.html.find(".progress-bar2");

            if (progressBar.length > 0) {
                progressBar.show();
                progressBar.find("span").html(data.percentage + "%");
                progressBar
                    .find(".fileuploader-progressbar .bar")
                    .width(data.percentage + "%");
            }
        },
        onComplete: (listEl) => {
            let hasErrors = false;
            if (listEl && listEl.find) {
                hasErrors =
                    listEl.find(".upload-failed, .has-warnings").length > 0;
            }

            // Reiniciar automáticamente el fileuploader si subió sin error para preparar el siguiente documento
            if (!hasErrors) {
                setTimeout(() => {
                    adjuntarDocumentos();
                    if (
                        typeof dt !== "undefined" &&
                        dt !== null &&
                        $.fn.DataTable.isDataTable("#kt_datatable_example_1")
                    ) {
                        dt.ajax.reload(null, false);
                    }
                }, 1000);
            }
        },
    };
}

function resetUploadConfig() {
    var $input = $("#content-file-input").find('input[type="file"]');
    if (!$input.length) return;
    var api = $.fileuploader.getInstance($input);
    if (!api) return;

    api.setOption("upload", getUploadConfig());
}

function adjuntarDocumentos() {
    var container = document.getElementById("content-file-input");
    if (!container) return;

    var oldInput = container.querySelector('input[type="file"]');
    if (oldInput) {
        try {
            var oldApi = $.fileuploader.getInstance(oldInput);
            if (oldApi && typeof oldApi.destroy === "function") {
                oldApi.destroy();
            }
        } catch (e) {
            console.warn("Error destruyendo fileuploader previo:", e);
        }
    }

    container.innerHTML = '<input type="file" name="files" id="fileuploader">';

    $("#content-file-input")
        .find('input[type="file"]')
        .fileuploader({
            captions: "es",
            enableApi: true,
            start: true,
            changeInput:
                '<div class="fileuploader-input">' +
                '<div class="fileuploader-input-inner">' +
                '<div class="fileuploader-icon-main"></div>' +
                '<h3 class="fileuploader-input-caption"><span>${captions.feedback}</span></h3>' +
                "<p>${captions.or}</p>" +
                '<button type="button" class="fileuploader-input-button"><span>${captions.button}</span></button>' +
                "</div>" +
                "</div>",
            theme: "dragdrop",
            upload: getUploadConfig(),
            beforeSelect: function (listEl, parentEl, newInputEl, inputEl) {
                resetUploadConfig();
            },
            onRemove: function (item) {
                $.post("remove", {
                    _token: _token,
                    _Folio: typeof _Folio !== "undefined" ? _Folio : null,
                    file: item.name,
                });
            },
            captions: $.extend(true, {}, $.fn.fileuploader.languages["es"], {
                feedback: "Arrastre y suelte sus archivos aquí",
                feedback2: "Arrastre y suelte sus archivos aquí",
                drop: "Arrastre y suelte sus archivos aquí",
                or: "o",
                button: "Examinar archivos",
            }),
        });
}
