let map, marker;
let mapex, markerext;
let cotizacionSaveInProgress = false;
const tasa_iva = 0.16;
const tasa_retencion = 0.04;
const MAX_PESO_CONTENEDOR_TON = 60;
const catalogo_clientes = document.querySelector("#txtClientes");
const formCotizacion = document.querySelector("#cotizacionCreateMultiple");
const frmMode = formCotizacion
    ? formCotizacion.getAttribute("sgt-cotizacion-action")
    : null;

const formFields = [
    {
        field: "origen",
        id: "origen",
        label: "Origen",
        required: true,
        type: "text",
        master: true,
    },
    {
        field: "destino",
        id: "destino",
        label: "Destino",
        required: true,
        type: "text",
        master: true,
    },
    {
        field: "num_contenedor",
        id: "num_contenedor",
        label: "Núm. Contenedor",
        required: true,
        type: "text",
        master: false,
    },
    {
        field: "tamano",
        id: "tamano",
        label: "Tamaño Contenedor",
        required: true,
        type: "numeric",
        master: false,
    },
    {
        field: "peso_reglamentario",
        id: "peso_reglamentario",
        label: "Peso Reglamentario",
        required: true,
        type: "numeric",
        master: true,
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
        field: "precio_viaje",
        id: "precio_viaje",
        label: "Precio Viaje",
        required: true,
        type: "money",
        master: true,
    },
    {
        field: "base_factura",
        id: "base_factura",
        label: "Base 1",
        required: true,
        type: "money",
        master: true,
    },
    {
        field: "fecha_modulacion",
        id: "fecha_modulacion",
        label: "Fecha Modulación",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "fecha_entrega",
        id: "fecha_entrega",
        label: "Fecha Entrega",
        required: false,
        type: "text",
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
        type: "money",
        master: true,
    },
    {
        field: "precio_tonelada",
        id: "precio_tonelada",
        label: "Precio Tonelada",
        required: false,
        type: "money",
        master: false,
    },
    {
        field: "burreo",
        id: "burreo",
        label: "Burreo",
        required: false,
        type: "money",
        master: true,
    },
    {
        field: "maniobra",
        id: "maniobra",
        label: "Maniobra",
        required: false,
        type: "money",
        master: true,
    },
    {
        field: "estadia",
        id: "estadia",
        label: "Estadía",
        required: false,
        type: "money",
        master: true,
    },
    {
        field: "otro",
        id: "otro",
        label: "Otros",
        required: false,
        type: "money",
        master: true,
    },
    {
        field: "iva",
        id: "iva",
        label: "IVA",
        required: false,
        type: "money",
        master: true,
    },
    {
        field: "retencion",
        id: "retencion",
        label: "Retención",
        required: false,
        type: "money",
        master: true,
    },
    {
        field: "base_taref",
        id: "base_taref",
        label: "Base 2",
        required: false,
        type: "money",
        master: true,
    },
    {
        field: "total",
        id: "total",
        label: "Total",
        required: false,
        type: "money",
        master: true,
    },
    {
        field: "terminal",
        id: "terminal",
        label: "Terminal",
        required: false,
        type: "text",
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
        field: "bloque",
        id: "bloque",
        label: "Block",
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
        field: "retencion_automatica",
        id: "retencion_automatica",
        label: "retencion_automatica",
        required: false,
        type: "checkbox",
        master: false,
    },
];

const editFormFields = [
    {
        field: "terminal",
        id: "terminal",
        label: "Terminal",
        required: false,
        type: "text",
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
        field: "bloque",
        id: "bloque",
        label: "Block",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "bloque_hora_i",
        id: "bloque_hora_i",
        label: "Hora inicio bloque",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "bloque_hora_f",
        id: "bloque_hora_f",
        label: "Hora fin bloque",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "num_boleta_liberacion",
        id: "num_boleta_liberacion",
        label: "Núm. Boleta de Liberación",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "num_doda",
        id: "num_doda",
        label: "Num. Doda",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "num_carta_porte",
        id: "num_carta_porte",
        label: "Núm. Carta Porte",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "boleta_vacio",
        id: "boleta_vacio",
        label: "Boleta vacio",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "fecha_boleta_vacio",
        id: "fecha_boleta_vacio",
        label: "Fecha Boleta vacío",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "eir",
        id: "eir",
        label: "EIR",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "cima",
        id: "cima",
        label: "Administrado por CIMA",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "ccp",
        id: "ccp",
        label: "Formato CCP",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "direccion_recinto",
        id: "direccion_recinto",
        label: "Dirección recinto",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "text_recinto",
        id: "text_recinto",
        label: "¿Va a recinto?",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "fecha_modulacion",
        id: "fecha_modulacion",
        label: "Fecha modulación",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "fecha_entrega",
        id: "fecha_entrega",
        label: "Fecha Entrega",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "fecha_eir",
        id: "fecha_eir",
        label: "Fecha EIR",
        required: false,
        type: "text",
        master: false,
    },
    {
        field: "total",
        id: "total",
        label: "Total + Gastos",
        required: false,
        type: "money",
        master: false,
    },
    {
        field: "direccion_entrega",
        id: "direccion_entrega",
        label: "Dirección de entrega",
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
        field: "retencion_automatica",
        id: "retencion_automatica",
        label: "retencion_automatica",
        required: false,
        type: "checkbox",
        master: false,
    },
];

let Contenedores = [];
let ContenedorA = [];
let ContenedorB = [];

const formFieldsBloque = [
    {
        field: "bloque",
        id: "bloque",
        label: "Block",
        required: false,
        type: "text",
        trigger: "none",
    },
    {
        field: "bloque_hora_i",
        id: "bloque_hora_i",
        label: "Hora Inicio",
        required: false,
        type: "text",
        trigger: "bloque",
    },
    {
        field: "bloque_hora_f",
        id: "bloque_hora_f",
        label: "Hora Fin",
        required: false,
        type: "text",
        trigger: "bloque",
    },
];

const formFieldsMec = [
    {
        field: "text_recinto",
        id: "text_recinto",
        label: "recinto",
        required: false,
        type: "text",
        trigger: "none",
    },
    {
        field: "direccion_entrega",
        id: "direccion_entrega",
        label: "Dirección Entrega",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "direccion_recinto",
        id: "direccion_recinto",
        label: "Dirección recinto",
        required: false,
        type: "text",
        trigger: "text_recinto",
    },
    {
        field: "id_proveedor",
        id: "id_proveedor",
        label: "Proveedor",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "id_transportista",
        id: "id_transportista",
        label: "Transportista",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_fraccion",
        id: "cp_fraccion",
        label: "Fracción",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_pedimento",
        id: "cp_pedimento",
        label: "Pedimento",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_clave_sat",
        id: "cp_clave_sat",
        label: "Clave Sat",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_clase_pedimento",
        id: "cp_clase_pedimento",
        label: "Clase pedimento",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_cantidad",
        id: "cp_cantidad",
        label: "Cantidad",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_valor",
        id: "cp_valor",
        label: "Valor",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_moneda_valor",
        id: "cp_moneda_valor",
        label: "Moneda",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_contacto_entrega",
        id: "cp_contacto_entrega",
        label: "Teléfono Contacto Entrega",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_fecha_tentativa_entrega",
        id: "cp_fecha_tentativa_entrega",
        label: "Fecha tentativa Entregra",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_hora_tentativa_entrega",
        id: "cp_hora_tentativa_entrega",
        label: "Hora tentativa Entregra",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "cp_comentarios",
        id: "cp_comentarios",
        label: "Comentarios Carta Porte",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "origen_captura",
        id: "origen_captura",
        label: "Origen de Captura",
        required: false,
        type: "text",
        master: false,
        trigger: "none",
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

const formFieldsFacturacion = [
    {
        field: "id_uso_cfdi",
        id: "id_uso_cfdi",
        label: "Seleccione Uso del CFDI",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "id_forma_pago",
        id: "id_forma_pago",
        label: "Selecciones Forma de Pago",
        required: true,
        type: "text",
        trigger: "none",
    },
    {
        field: "id_metodo_pago",
        id: "id_metodo_pago",
        label: "Seleccione Método de Pago",
        required: true,
        type: "text",
        trigger: "none",
    },
];

const formFieldsProveedor = [
    {
        field: "id_proveedor",
        id: "id_proveedor",
        label: "Proveedor",
        required: true,
        type: "text",
    },
    {
        field: "precio_viaje",
        id: "precio_proveedor",
        label: "Costo Viaje",
        required: true,
        type: "money",
    },
    {
        field: "burreo",
        id: "burreo_proveedor",
        label: "Burreo Proveedor",
        required: true,
        type: "money",
    },
    {
        field: "maniobra",
        id: "maniobra_proveedor",
        label: "Maniobra Proveedor",
        required: true,
        type: "money",
    },
    {
        field: "estadia",
        id: "estadia_proveedor",
        label: "Estadía",
        required: true,
        type: "money",
    },
    {
        field: "sobrepeso",
        id: "cantidad_sobrepeso_proveedor",
        label: "Sobre Peso",
        required: true,
        type: "text",
    },
    {
        field: "precio_sobre_peso",
        id: "sobrepeso_proveedor",
        label: "Precio Sobre Peso",
        required: true,
        type: "money",
    },
    {
        field: "precio_tonelada",
        id: "total_tonelada",
        label: "Total Tonelada",
        required: false,
        type: "money",
    },
    {
        field: "base_factura",
        id: "base1_proveedor",
        label: "Base 1",
        required: true,
        type: "money",
    },
    {
        field: "base_taref",
        id: "base2_proveedor",
        label: "Base 2",
        required: true,
        type: "money",
    },
    {
        field: "otro",
        id: "otro_proveedor",
        label: "Otros",
        required: false,
        type: "money",
    },
    {
        field: "iva",
        id: "iva_proveedor",
        label: "IVA",
        required: false,
        type: "money",
    },
    {
        field: "retencion",
        id: "retencion_proveedor",
        label: "Retención",
        required: false,
        type: "money",
    },
    {
        field: "total",
        id: "total_proveedor",
        label: "Total",
        required: false,
        type: "money",
    },
];

let focusSelectTarget = null;

$(document).on("focus", ".moneyformat", function (e) {
    if (this.readOnly || this.disabled) {
        return;
    }
    var val = this.value;
    var cleanVal = reverseMoneyFormat(val).trim();
    var num = parseFloat(cleanVal);

    if (!cleanVal || isNaN(num) || num === 0) {
        this.value = "";
        focusSelectTarget = null;
    } else {
        this.value = cleanVal;
        focusSelectTarget = this;
        setTimeout(() => {
            if (document.activeElement === this) {
                try {
                    this.select();
                } catch (err) {}
            }
        }, 10);
    }
});

$(document).on("blur", ".moneyformat", function (e) {
    if (this.readOnly || this.disabled) {
        return;
    }
    focusSelectTarget = null;
    var cleanVal = reverseMoneyFormat(this.value).trim();
    var num = parseFloat(cleanVal);

    if (!cleanVal || isNaN(num) || num === 0) {
        this.value = moneyFormat(0);
    } else {
        this.value = moneyFormat(num);
    }

    if ($(this).hasClass("calculo-cotizacion")) {
        calcularTotal();
        if (this.id === "precio_sobre_peso" && typeof valorSobrePrecio === "function") {
            valorSobrePrecio();
        }
    } else if ($(this).hasClass("calculo-proveedor")) {
        calcularTotal("proveedores");
        if (this.id === "sobrepeso_proveedor" && typeof valorSobrePrecioProveedor === "function") {
            valorSobrePrecioProveedor();
        }
    }
});

$(document).on("focus", "#tamano, #peso_reglamentario, #peso_contenedor", function (e) {
    if (this.readOnly || this.disabled) {
        return;
    }
    var cleanVal = String(this.value || "").trim();
    var num = parseFloat(cleanVal);

    if (!cleanVal || isNaN(num) || num === 0) {
        this.value = "";
        focusSelectTarget = null;
    } else {
        focusSelectTarget = this;
        setTimeout(() => {
            if (document.activeElement === this) {
                try {
                    this.select();
                } catch (err) {}
            }
        }, 10);
    }
});

$(document).on("blur", "#tamano, #peso_reglamentario, #peso_contenedor", function (e) {
    if (this.readOnly || this.disabled) {
        return;
    }
    focusSelectTarget = null;
    if (this.id === "peso_reglamentario" || this.id === "peso_contenedor") {
        if (typeof calcularSobrepeso === "function") {
            calcularSobrepeso();
        }
    }
});

$(document).on("mouseup", ".moneyformat, #tamano, #peso_reglamentario, #peso_contenedor", function (e) {
    if (this.readOnly || this.disabled) {
        return;
    }
    if (focusSelectTarget === this) {
        focusSelectTarget = null;
        e.preventDefault();
        try {
            this.select();
        } catch (err) {}
    }
});

function calcularTotal(modulo = "crear") {
    const fields =
        modulo == "crear" || modulo == "edit"
            ? formFields
            : formFieldsProveedor;

    const retAuto =
        document.getElementById("retencion_automatica")?.checked ?? true;

    const field_precio_viaje = fields.find((i) => i.field == "precio_viaje");
    const field_burreo = fields.find((i) => i.field == "burreo");
    const field_otro = fields.find((i) => i.field == "otro");
    const field_estadia = fields.find((i) => i.field == "estadia");
    const field_maniobra = fields.find((i) => i.field == "maniobra");

    let fieldprecioviajes = document.getElementById(field_precio_viaje.id);
    let fieldburreos = document.getElementById(field_burreo.id);
    let fieldotros = document.getElementById(field_otro.id);
    let fieldestadias = document.getElementById(field_estadia.id);
    let fieldmaniobras = document.getElementById(field_maniobra.id);

    let precio_viaje = 0;
    let burreo = 0;
    let otro = 0;
    let estadia = 0;
    let maniobra = 0;

    if (fieldprecioviajes) {
        precio_viaje =
            parseFloat(
                reverseMoneyFormat(
                    document.getElementById(field_precio_viaje.id).value,
                ),
            ) || 0;
    }

    if (fieldburreos) {
        burreo =
            parseFloat(
                reverseMoneyFormat(
                    document.getElementById(field_burreo.id).value,
                ),
            ) || 0;
    }

    if (fieldotros) {
        otro =
            parseFloat(
                reverseMoneyFormat(
                    document.getElementById(field_otro.id).value,
                ),
            ) || 0;
    }

    if (fieldestadias) {
        estadia =
            parseFloat(
                reverseMoneyFormat(
                    document.getElementById(field_estadia.id).value,
                ),
            ) || 0;
    }

    if (fieldmaniobras) {
        maniobra =
            parseFloat(
                reverseMoneyFormat(
                    document.getElementById(field_maniobra.id).value,
                ),
            ) || 0;
    }

    const subTotal =
        (precio_viaje ?? 0) +
        (burreo ?? 0) +
        (maniobra ?? 0) +
        (estadia ?? 0) +
        (otro ?? 0);

    const field_base_factura = fields.find((i) => i.field == "base_factura");

    let fieldbasefacturas = document.getElementById(field_base_factura.id);
    let baseFactura = 0;
    if (fieldbasefacturas) {
        baseFactura =
            parseFloat(
                reverseMoneyFormat(
                    document.getElementById(field_base_factura.id).value,
                ),
            ) || 0;
    }

    const iva = baseFactura * tasa_iva;

    /*
    |--------------------------------------------------------------------------
    | Retención
    |--------------------------------------------------------------------------
    */
    const field_iva = fields.find((i) => i.field == "iva");

    const field_retencion = fields.find((i) => i.field == "retencion");
    let fielretencion = document.getElementById(field_retencion.id);
    let fieldiva = document.getElementById(field_iva.id);
    if (fieldiva) {
        document.getElementById(field_iva.id).value = moneyFormat(iva);
    }
    let retencion = 0;

    if (retAuto) {
        retencion = baseFactura * tasa_retencion;

        if (fielretencion) {
            document.getElementById(field_retencion.id).value =
                moneyFormat(retencion);
            document.getElementById(field_retencion.id).readOnly = true;
        }
    } else {
        if (fielretencion) {
            retencion =
                parseFloat(
                    reverseMoneyFormat(
                        document.getElementById(field_retencion.id).value,
                    ),
                ) || 0;
            document.getElementById(field_retencion.id).readOnly = false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Totales
    |--------------------------------------------------------------------------
    */
    const totalSinRetencion =
        (precio_viaje ?? 0) +
        (burreo ?? 0) +
        (iva ?? 0) +
        (otro ?? 0) +
        (estadia ?? 0) +
        (maniobra ?? 0);

    const totalConRetencion = totalSinRetencion - retencion;

    let totalsobrepesoField = document.getElementById("total_sobrepeso_viaje");
    let totaltoneladaField = document.getElementById("total_tonelada");

    let precioTonelada = 0;
    if (modulo != "proveedores") {
        precioTonelada = totalsobrepesoField
            ? parseFloat(reverseMoneyFormat(totalsobrepesoField.value)) || 0
            : 0;
    } else {
        precioTonelada = totaltoneladaField
            ? parseFloat(reverseMoneyFormat(totaltoneladaField.value)) || 0
            : 0;
    }

    const totalFinal = totalConRetencion + precioTonelada;

    if (modulo != "proveedores" && document.querySelector("#txtSumGastos")) {
        let SumGastos =
            parseFloat(
                reverseMoneyFormat(
                    document.querySelector("#txtSumGastos").value,
                ),
            ) || 0;

        let txtResultGastos = document.querySelectorAll(".txtResultGastos");

        txtResultGastos.forEach(
            (r) => (r.value = moneyFormat(totalFinal + SumGastos)),
        );
    }

    let totalCotizacion =
        modulo == "proveedores"
            ? document.querySelectorAll(".total-cotizacion-proveedor")
            : document.querySelectorAll(".total-cotizacion");

    totalCotizacion.forEach((r) => {
        r.value = moneyFormat(totalFinal);
    });

    /*
    |--------------------------------------------------------------------------
    | Base Taref
    |--------------------------------------------------------------------------
    */
    const baseTaref = totalFinal - baseFactura - iva + retencion;

    const field_base_taref = fields.find((i) => i.field == "base_taref");
    const fieldbaseTaref = document.getElementById(field_base_taref.id);
    if (fieldbaseTaref) {
        document.getElementById(field_base_taref.id).value =
            moneyFormat(baseTaref);
    }
}
const chkRetencionAuto = document.getElementById("retencion_automatica");
const inputRetencion = document.getElementById("retencion");

if (chkRetencionAuto) {
    chkRetencionAuto.addEventListener("change", function () {
        if (this.checked) {
            inputRetencion.readOnly = true;
            calcularTotal(frmMode);
        } else {
            inputRetencion.readOnly = false;
            //inputRetencion.value = 0;
        }
    });
}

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

function googleMapsReady() {
    const mapElement = document.getElementById("map");
    if (!window.google?.maps || !mapElement) return;

    map = new google.maps.Map(mapElement, {
        center: { lat: 19.4326, lng: -99.1332 }, // CDMX por defecto
        zoom: 12,
    });
}

/* function cargarmapas() {
    const modal = document.getElementById('mapModal');

    modal.addEventListener('shown.bs.modal', function () {
        if (!map) {
            // Inicializa el mapa
            map = new google.maps.Map(document.getElementById('map'), {
                center: { lat: 19.4326, lng: -99.1332 }, // CDMX por defecto
                zoom: 12,
            });

            geocoder = new google.maps.Geocoder();

            // Click para agregar marcador
            map.addListener('click', function (e) {
                const lat = e.latLng.lat();
                const lng = e.latLng.lng();

                if (marker) marker.setMap(null);

                marker = new google.maps.Marker({
                    position: { lat, lng },
                    map: map,
                });

                document.getElementById('latitud').value = lat.toFixed(6);
                document.getElementById('longitud').value = lng.toFixed(6);

                // Geocodificación inversa
                geocoder.geocode({ location: { lat, lng } }, (results, status) => {
                    if (status === "OK" && results[0]) {
                        document.getElementById('direccion_mapa').value = results[0].formatted_address;
                    } else {
                        console.error("No se pudo obtener la dirección:", status);
                    }
                });
            });
        } else {

        }

        // Si hay dirección inicial pero no lat/lng, geocodificar
        const latVal = document.getElementById('latitud').value;
        const lngVal = document.getElementById('longitud').value;
        const direccion = document.getElementById('direccion_entrega').value;

        if ((!latVal || !lngVal) && direccion) {
            geocoder.geocode({ address: direccion }, (results, status) => {
                if (status === "OK" && results[0]) {
                    const location = results[0].geometry.location;
                    map.setCenter(location);
                    map.setZoom(16);

                    if (marker) marker.setMap(null);
                    marker = new google.maps.Marker({
                        position: location,
                        map: map,
                    });

                    document.getElementById('latitud').value = location.lat().toFixed(6);
                    document.getElementById('longitud').value = location.lng().toFixed(6);
                    document.getElementById('direccion_mapa').value = direccion;
                } else {
                    alert("No se pudo localizar la dirección. Verifica el formato o selecciona manualmente.");
                }
            });
        }
    });

    // Buscar por input
    document.getElementById('searchInput').addEventListener('keypress', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            let query = this.value;

            geocoder.geocode({ address: query }, (results, status) => {
                if (status === "OK" && results[0]) {
                    const location = results[0].geometry.location;
                    map.setCenter(location);
                    map.setZoom(16);
                } else {
                    console.error("No se encontró la dirección:", status);
                }
            });
        }
    });
} */
document.addEventListener("DOMContentLoaded", function () {
    // cargarmapas();

    const catalogo_clientes = document.querySelector("#txtClientes");
    const formCotizacion = document.querySelector("#cotizacionCreateMultiple");

    let frmMode = null;

    if (
        formCotizacion &&
        formCotizacion.hasAttribute("sgt-cotizacionCreate-action")
    ) {
        frmMode = formCotizacion.getAttribute("sgt-cotizacionCreate-action");
    }
    // Obtener elementos del DOM
    var pesoReglamentarioInput = document.getElementById("peso_reglamentario");
    var pesoContenedorInput = document.getElementById("peso_contenedor");
    var sobrepesoInput = document.getElementById("sobrepeso");

    var precioSobrePesoInput = document.getElementById("precio_sobre_peso");
    var precioToneladaInput = document.getElementById("precio_tonelada");
    var precioToneladaViajeInput = document.getElementById(
        "total_sobrepeso_viaje",
    );

    var precioSobrePesoProveedor = document.getElementById(
        "sobrepeso_proveedor",
    );
    var sobrePesoProveedor = document.getElementById(
        "cantidad_sobrepeso_proveedor",
    );
    var precioToneladaProveedor = document.getElementById("total_tonelada");
    const btnsaveCimaMep = document.getElementById("btnCambiarCimaOpcion");
    if (btnsaveCimaMep) {
        //para guardar si es cima en mep, pero se separo porq no envia informacion de cantidades y quitaba lo q ya tenian guardado
        btnsaveCimaMep.addEventListener("click", function () {
            Swal.fire({
                title: "Guardando...",
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                },
            });

            const idCotizacion = this.dataset.id;
            let cima = document.getElementById("cima").value;
            let ccp = document.getElementById("ccp").value;
            let num_boleta_liberacion = document.getElementById(
                "num_boleta_liberacion",
            ).value;
            let num_doda = document.getElementById("num_doda").value;
            let num_carta_porte =
                document.getElementById("num_carta_porte").value;
            let num_carta_porte_xml = document.getElementById(
                "num_carta_porte_xml",
            ).value;
            let fecha_boleta_vacio =
                document.getElementById("fecha_boleta_vacio").value;
            let fecha_eir = document.getElementById("fecha_eir").value;

            fetch("/cotizaciones/updateMep/" + idCotizacion, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": document
                        .querySelector('meta[name="csrf-token"]')
                        .getAttribute("content"),
                },
                body: JSON.stringify({
                    cima: cima,
                    ccp: ccp,
                    num_boleta_liberacion: num_boleta_liberacion,
                    num_doda: num_doda,
                    num_carta_porte: num_carta_porte,
                    num_carta_porte_xml: num_carta_porte_xml,
                    fecha_boleta_vacio: fecha_boleta_vacio,
                    fecha_eir: fecha_eir,
                }),
            })
                .then((response) => response.json())
                .then((data) => {
                    Swal.close();

                    if (data.success) {
                        Swal.fire({
                            icon: "success",
                            title: "Guardado correctamente",
                            text:
                                data.message ??
                                "La información se registró con éxito",
                        });
                    } else {
                        Swal.fire({
                            icon: "warning",
                            title: data.Titulo ?? "Atención",
                            text: data.Mensaje ?? "Ocurrió un problema",
                        });
                    }
                })
                .catch((error) => {
                    Swal.close();

                    Swal.fire({
                        icon: "error",
                        title: "Error",
                        text: "Ocurrió un error inesperado",
                    });

                    console.error(error);
                });
        });
    }

    // Agregar evento de cambio a los inputs
    pesoReglamentarioInput?.addEventListener("input", calcularSobrepeso);
    pesoContenedorInput?.addEventListener("input", calcularSobrepeso);
    pesoContenedorInput?.addEventListener("input", valorSobrePrecio);

    var sobrepesoViajeInput = document.getElementById("sobrepeso_viaje");

    function valorSobrePrecio() {
        if (!sobrepesoInput || !precioSobrePesoInput || !precioToneladaInput) return;
        // Obtener el valor de Sobrepeso
        var sobrepeso = parseFloat(sobrepesoInput.value.replace(/,/g, "")) || 0;

        // Obtener el valor de Precio Sobre Peso
        var precioSobrePeso =
            parseFloat(reverseMoneyFormat(precioSobrePesoInput.value)) || 0;

        // Calcular el resultado de la multiplicación
        var resultado = sobrepeso * precioSobrePeso;

        // Mostrar el resultado en el campo "Precio Tonelada"
        precioToneladaInput.value = moneyFormat(resultado);

        //Tomar en cuenta el sobrepeso de todos los contenedores. Para obtener el sobrepeso del viaje
        if (sobrepesoViajeInput && precioToneladaViajeInput) {
            let sobrePeso = reverseMoneyFormat(sobrepesoViajeInput.value);
            precioToneladaViajeInput.value = moneyFormat(
                sobrePeso * precioSobrePeso,
            );
        }

        // Calcular el total
        calcularTotal();
    }

    function valorSobrePrecioProveedor() {
        if (!sobrePesoProveedor || !precioSobrePesoProveedor || !precioToneladaProveedor) return;
        // Obtener el valor de Sobrepeso
        var sobrepeso =
            parseFloat(sobrePesoProveedor.value.replace(/,/g, "")) || 0;

        // Obtener el valor de Precio Sobre Peso
        var precioSobrePeso =
            parseFloat(reverseMoneyFormat(precioSobrePesoProveedor.value)) || 0;

        // Calcular el resultado de la multiplicación
        var resultado = sobrepeso * precioSobrePeso;

        // Mostrar el resultado en el campo "Precio Tonelada"
        precioToneladaProveedor.value = moneyFormat(resultado);

        // Calcular el total
        calcularTotal("proveedores");
    }
    // Función para calcular el sobrepeso
    function calcularSobrepeso() {
        if (!pesoReglamentarioInput || !pesoContenedorInput) return;
        var pesoReglamentario = parseFloat(pesoReglamentarioInput.value) || 0;
        var pesoContenedor = parseFloat(pesoContenedorInput.value) || 0;

        // Calcular sobrepeso
        if (pesoContenedor > MAX_PESO_CONTENEDOR_TON) {
            pesoContenedorInput.classList.add("is-invalid");
            if (sobrepesoInput) {
                sobrepesoInput.value = "0.0000";
            }
            sobrePesoViaje();
            calcularTotal();
            return;
        } else {
            pesoContenedorInput.classList.remove("is-invalid");
        }

        var sobrepeso = Math.max(pesoContenedor - pesoReglamentario, 0);

        // Mostrar sobrepeso en el input correspondiente con dos decimales

        if (sobrepesoInput) {
            sobrepesoInput.value = sobrepeso.toFixed(4);
        }

        sobrePesoViaje();
        // Calcular el total
        calcularTotal();
    }

    // Agregar evento de entrada al campo "Precio Sobre Peso"
    if (precioSobrePesoInput) {
        precioSobrePesoInput.addEventListener("input", () => {
            valorSobrePrecio();
        });
    }

    if (precioSobrePesoProveedor) {
        precioSobrePesoProveedor.addEventListener("input", () => {
            valorSobrePrecioProveedor();
        });
    }

    // Calcular sobrepeso inicialmente al cargar la página
    if (pesoContenedorInput && parseFloat(pesoContenedorInput.value) > MAX_PESO_CONTENEDOR_TON) {
        Swal.fire(
            "Peso de Contenedor fuera de rango",
            `El peso registrado (${pesoContenedorInput.value}) excede el máximo permitido de ${MAX_PESO_CONTENEDOR_TON} toneladas. Por favor corríjalo en toneladas (ej. 24.50) antes de guardar o actualizar el viaje.`,
            "warning"
        );
    }
    calcularSobrepeso();

    // Agregar eventos de cambio a los inputs para calcular automáticamente
    const base_facturaInput = document.getElementById("base_factura");
    if (base_facturaInput) {
        base_facturaInput.addEventListener("input", () => {
            calcularTotal();
        });
    }

    var inputMoneyFormat = $(".calculo-cotizacion");
    inputMoneyFormat.on("input", () => {
        calcularTotal();
    });
    var inputMoneyFormatProveedores = $(".calculo-proveedor");
    inputMoneyFormatProveedores.on("input", () => {
        calcularTotal("proveedores");
    });
});
let mapClickListener = null;
function crearurlmapalatitudlongitud(lat, lng) {
    let url = `https://www.google.com/maps/search/?api=1&query=${lat},${lng}`;
    console.log(url);
    return url;
}

const btnCopiarMapa = document.getElementById("btnCopiarMapa");
if (btnCopiarMapa) {
    btnCopiarMapa.addEventListener("click", () => {
        const url = document.getElementById("linkMapa").href;

        navigator.clipboard.writeText(url);

        const btn = document.getElementById("btnCopiarMapa");
        btn.innerHTML = '<i class="fas fa-check"></i>';

        setTimeout(() => {
            btn.innerHTML = '<i class="fas fa-copy"></i>';
        }, 1200);
    });
}

function actualizarDireccionInput(direccion) {
    const inputDireccion = document.getElementById("direccion_entrega");

    inputDireccion.value = direccion;

    inputDireccion.dispatchEvent(new Event("input", { bubbles: true }));

    inputDireccion.dispatchEvent(new Event("change", { bubbles: true }));
}

var modal = document.getElementById("mapModal");
if (modal) {
    modal.addEventListener("shown.bs.modal", function () {
        if (!map) {
            // Inicializar Google Maps
            map = new google.maps.Map(document.getElementById("map"), {
                center: { lat: 19.4326, lng: -99.1332 }, // CDMX por defecto
                zoom: 12,
            });
        }
        // Click en el mapa
        map.addListener("click", function (e) {
            const lat = e.latLng.lat();
            const lng = e.latLng.lng();
            aplicarUbicacionEnMapa(lat, lng);
        });

        const lat = parseFloat(document.getElementById("latitud").value);
        const lng = parseFloat(document.getElementById("longitud").value);
        const direccion = document.getElementById("direccion_entrega").value;

        if ((isNaN(lat) || isNaN(lng)) && direccion) {
            // Geocoding con dirección
            buscarDireccionEnMapa(direccion);
        }
    });
}

function aplicarUbicacionEnMapa(lat, lng, direccionOpt) {
    const latNum = parseFloat(lat);
    const lngNum = parseFloat(lng);

    if (isNaN(latNum) || isNaN(lngNum)) return;

    if (map) {
        map.setCenter({ lat: latNum, lng: lngNum });
        map.setZoom(16);
    }

    if (marker) marker.setMap(null);
    if (
        map &&
        typeof google !== "undefined" &&
        google.maps &&
        google.maps.Marker
    ) {
        marker = new google.maps.Marker({
            position: { lat: latNum, lng: lngNum },
            map: map,
        });
    }

    const latStr = latNum.toFixed(6);
    const lngStr = lngNum.toFixed(6);

    const inputLat = document.getElementById("latitud");
    if (inputLat) inputLat.value = latStr;

    const inputLng = document.getElementById("longitud");
    if (inputLng) inputLng.value = lngStr;

    const urlCrearMapa = crearurlmapalatitudlongitud(latStr, lngStr);
    const linkMapa = document.getElementById("linkMapa");
    if (linkMapa) {
        linkMapa.href = urlCrearMapa;
        const textoMapa = document.getElementById("textoMapa");
        if (textoMapa) {
            textoMapa.textContent = urlCrearMapa;
        } else {
            linkMapa.textContent = urlCrearMapa;
        }
    }

    if (
        direccionOpt &&
        typeof direccionOpt === "string" &&
        direccionOpt.trim() !== ""
    ) {
        actualizarDireccionInput(direccionOpt.trim());
        const dirMapa = document.getElementById("direccion_mapa");
        if (dirMapa) dirMapa.value = direccionOpt.trim();
    } else {
        geocodificardireccion(latNum, lngNum);
    }
}

if (document.getElementById("searchInput")) {
    document
        .getElementById("searchInput")
        .addEventListener("keypress", function (e) {
            if (e.key === "Enter") {
                e.preventDefault();
                let query = (this.value || "").trim();
                if (!query) return;

                if (esUrlGoogleMaps(query) || /^https?:\/\//i.test(query)) {
                    resolverUrlMapa(query);
                } else if (esTextoCoordenadas(query)) {
                    const match = query.match(
                        /^\s*(-?\d{1,3}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/,
                    );
                    if (match) {
                        aplicarUbicacionEnMapa(
                            parseFloat(match[1]),
                            parseFloat(match[2]),
                        );
                    }
                } else {
                    buscarDireccionEnMapa(query);
                }
            }
        });
}

function buscarDireccionEnMapa(query) {
    if (typeof google !== "undefined" && google.maps && google.maps.Geocoder) {
        const geocoder = new google.maps.Geocoder();
        geocoder.geocode({ address: query }, (results, status) => {
            if (
                status === "OK" &&
                results &&
                results[0] &&
                results[0].geometry
            ) {
                const loc = results[0].geometry.location;
                aplicarUbicacionEnMapa(
                    loc.lat(),
                    loc.lng(),
                    results[0].formatted_address,
                );
                return;
            }
            fallbackNominatimSearch(query);
        });
    } else {
        fallbackNominatimSearch(query);
    }
}

function fallbackNominatimSearch(query) {
    let formatted = formatearDireccion(query);
    fetch(
        `https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(formatted)}`,
    )
        .then((res) => res.json())
        .then((results) => {
            if (results && results.length > 0) {
                const lat = parseFloat(results[0].lat);
                const lng = parseFloat(results[0].lon);
                aplicarUbicacionEnMapa(lat, lng, results[0].display_name);
            } else {
                alert("No se pudo localizar la dirección especificada.");
            }
        })
        .catch((err) => {
            console.error("Error al buscar dirección:", err);
            alert("Error al contactar el servicio de mapas.");
        });
}

function resolverUrlMapa(url) {
    const tokenMeta = document.querySelector('meta[name="csrf-token"]');
    const _token = tokenMeta ? tokenMeta.getAttribute("content") : "";
    fetch("/coordenadas/resolver-link-google", {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "X-CSRF-TOKEN": _token,
            Accept: "application/json",
        },
        body: JSON.stringify({ shortUrl: url.trim(), url: url.trim() }),
    })
        .then((res) => res.json())
        .then((data) => {
            if (data.lat && data.lng) {
                const lat = parseFloat(data.lat);
                const lng = parseFloat(data.lng);
                const direccion = data.direccion || data.place_name || "";
                aplicarUbicacionEnMapa(lat, lng, direccion);
            } else {
                alert(
                    data.error ||
                        "No se pudo obtener la ubicación desde el enlace.",
                );
            }
        })
        .catch((err) => {
            console.error("Error en la petición:", err);
            alert("Error al contactar al servidor.");
        });
}

function geocodificardireccion(lat, long) {
    const latNum = parseFloat(lat);
    const lngNum = parseFloat(long);

    if (isNaN(latNum) || isNaN(lngNum)) return;

    if (typeof google !== "undefined" && google.maps && google.maps.Geocoder) {
        const geocoder = new google.maps.Geocoder();
        geocoder.geocode(
            { location: { lat: latNum, lng: lngNum } },
            (results, status) => {
                if (status === "OK" && results && results[0]) {
                    let direccion = results[0].formatted_address;
                    const inputLat = document.getElementById("latitud");
                    if (inputLat) inputLat.value = latNum.toFixed(6);

                    const inputLng = document.getElementById("longitud");
                    if (inputLng) inputLng.value = lngNum.toFixed(6);

                    actualizarDireccionInput(direccion);
                    const dirMapa = document.getElementById("direccion_mapa");
                    if (dirMapa) dirMapa.value = direccion;
                } else {
                    fallbackReverseNominatim(latNum, lngNum);
                }
            },
        );
    } else {
        fallbackReverseNominatim(latNum, lngNum);
    }
}

function fallbackReverseNominatim(lat, lng) {
    fetch(
        `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}`,
    )
        .then((res) => res.json())
        .then((data) => {
            if (data && data.display_name) {
                actualizarDireccionInput(data.display_name);
                const dirMapa = document.getElementById("direccion_mapa");
                if (dirMapa) dirMapa.value = data.display_name;
            }
        })
        .catch((err) => {
            console.warn("Error en reverse Nominatim:", err);
        });
}

function esUrlGoogleMaps(url) {
    if (!url || typeof url !== "string") return false;
    const trimmed = url.trim();
    return /^https?:\/\/(maps\.app\.goo\.gl|goo\.gl\/maps|(www\.)?google\.[a-z.]+\/maps|maps\.google\.[a-z.]+)\/.+/i.test(
        trimmed,
    );
}

function esShortUrlGoogleMaps(url) {
    return esUrlGoogleMaps(url);
}

function esTextoCoordenadas(texto) {
    if (!texto || typeof texto !== "string") return false;
    return /^\s*(-?\d{1,3}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)\s*$/.test(texto.trim());
}

function formatearDireccion(raw) {
    if (!raw || typeof raw !== "string") return "";

    let dir = raw.trim().toLowerCase();

    const reemplazos = [
        { regex: /\bcp\b/gi, texto: "" },
        { regex: /\bedo de mexico\b/gi, texto: "Estado de México" },
        { regex: /\bsan\b/gi, texto: "San" },
        { regex: /\bprolongacion\b/gi, texto: "Prolongación" },
        { regex: /\blecheria\b/gi, texto: "Lechería" },
        { regex: /\btulantongo\b/gi, texto: "Tulantongo" },
        { regex: /\bjuarez\b/gi, texto: "Juárez" },
    ];

    reemplazos.forEach((r) => (dir = dir.replace(r.regex, r.texto)));
    dir = dir
        .replace(/\s{2,}/g, " ")
        .replace(/,+/g, ",")
        .replace(/(^,|,$)/g, "");
    dir = dir
        .split(" ")
        .map((p) => p.charAt(0).toUpperCase() + p.slice(1))
        .join(" ");
    if (!dir.toLowerCase().includes("méxico")) dir += ", México";
    return dir;
}

var pesoReglamentarioInput = document.getElementById("peso_reglamentario");
var sobrepesoInput = document.getElementById("sobrepeso");
var pesoContenedorInput = document.getElementById("peso_contenedor");
var sobrePesoViajeInput = document.querySelector("#sobrepeso_viaje");
var totalSobrePesoViaje = document.querySelector("#total_sobrepeso_viaje");
var precioSobrePesoInpu = document.getElementById("precio_sobre_peso");
pesoContenedorInput.addEventListener("input", calcularSobrepeso);

function sobrePesoViaje() {
    let tabSelected = document.querySelector(
        'input[name="contenedorTabs"]:checked',
    );

    if (!tabSelected) return;
    initContenedores(tabSelected.value);

    let tipoViajeSelected = document.querySelector(
        'input[name="plan"]:checked',
    );

    let sobrePesoB =
        tipoViajeSelected.value == "Sencillo"
            ? 0
            : parseFloat(ContenedorB["sobrepeso"] || 0);
    let viajeSobrePeso = parseFloat(ContenedorA["sobrepeso"] || 0) + sobrePesoB;
    let precio = 0;
    if (sobrePesoViajeInput) {
        sobrePesoViajeInput.value = viajeSobrePeso;
        precio = reverseMoneyFormat(precioSobrePesoInpu.value);
    }

    if (totalSobrePesoViaje) {
        totalSobrePesoViaje.value = moneyFormat(
            parseFloat(viajeSobrePeso || 0) * parseFloat(precio || 0),
        );
    }

    var sobrePesoProveedor = document.getElementById(
        "cantidad_sobrepeso_proveedor",
    );
    if (sobrePesoProveedor) {
        sobrePesoProveedor.value = viajeSobrePeso.toFixed(4);
    }
}

function calcularSobrepeso() {
    var pesoReglamentario = parseFloat(pesoReglamentarioInput.value) || 0;
    var pesoContenedor = parseFloat(pesoContenedorInput.value) || 0;

    // Calcular sobrepeso
    var sobrepeso = Math.max(pesoContenedor - pesoReglamentario, 0);

    // Mostrar sobrepeso en el input correspondiente con dos decimales
    if (sobrepesoInput) {
        sobrepesoInput.value = sobrepeso.toFixed(4);
    }

    var sobrePesoProveedor = document.getElementById(
        "cantidad_sobrepeso_proveedor",
    );
    if (sobrePesoProveedor) {
        sobrePesoProveedor.value = sobrepeso.toFixed(4);
    }

    sobrePesoViaje();
    // Calcular el total
    calcularTotal();
}

$("#id_cliente").change(function () {
    var clienteId = $(this).val();
    if (clienteId) {
        var dataClientes = JSON.parse(catalogo_clientes.value);
        dataClientes.forEach((i) => {
            if (i.id == clienteId) {
                $("#telClient").text(i.telefono);
                $("#mailClient").text(i.correo.toLowerCase());
            }
        });
        getClientes(clienteId, null);
    } else {
        $("#id_subcliente").empty();
        $("#id_subcliente").append(
            '<option value="">Seleccionar subcliente</option>',
        );
    }
});

async function getContenedoresOnFull() {
    let _token = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    let referencia = document.querySelector("#referencia_full");

    let uuid = referencia ? referencia.textContent.trim() : "";

    if (!uuid || uuid.length == 0) return false;
    let ContenedorFields = ContenedorA;

    await $.ajax({
        url: "/cotizaciones/full",
        type: "post",
        data: { _token, uuid },
        beforeSend: () => {},
        success: (response) => {
            if (response && response.length >= 2) {
                ContenedorA = response[0];
                ContenedorB = response[1];

                sobrePesoViaje();
                calcularTotal();
            }
        },
        error: () => {},
    });
}

function initContenedores(Contenedor, action = "create") {
    const formData = {};
    let specificFields = formFields.filter((f) => f.master == false);

    specificFields.forEach((item) => {
        var input = item.field;
        var inputValue = document.getElementById(input);
        if (inputValue) {
            if (item.type == "money") {
                formData[input] =
                    inputValue.value.length > 0
                        ? parseFloat(reverseMoneyFormat(inputValue.value))
                        : 0;
            } else {
                formData[input] = inputValue.value;
            }
        }
    });

    //Agregar manualmente 2 campos
    if (action == "edit") {
        editFormFields.forEach((item) => {
            var input = item.field;
            var inputValue = document.getElementById(input);
            if (inputValue) {
                if (item.type == "money") {
                    formData[input] =
                        inputValue.value.length > 0
                            ? parseFloat(reverseMoneyFormat(inputValue.value))
                            : 0;
                } else {
                    formData[input] = inputValue.value;
                }
            }
        });
    }

    formData["sobrepeso"] = sobrepesoInput.value;
    //formData['precio_sobre_peso'] = precioSobrePesoInput.value;

    formData["Contenedor"] = Contenedor;
    if (Contenedor == "Contenedor-A") {
        formData["jerarquia"] = "Principal";
        ContenedorA = { ...formData };
    } else {
        formData["jerarquia"] = "Secundario";
        ContenedorB = { ...formData };
    }
}

function valorSobrePrecioContenedor() {
    var precioSobrePesoInput = document.getElementById("precio_sobre_peso");
    var precioToneladaInput = document.getElementById("precio_tonelada");
    var sobrepesoInput = document.getElementById("sobrepeso");
    // Obtener el valor de Sobrepeso
    var sobrepeso = parseFloat(sobrepesoInput.value.replace(/,/g, "")) || 0;

    // Obtener el valor de Precio Sobre Peso
    var precioSobrePeso =
        parseFloat(reverseMoneyFormat(precioSobrePesoInput.value)) || 0;

    // Calcular el resultado de la multiplicación
    var resultado = sobrepeso * precioSobrePeso;

    // Mostrar el resultado en el campo "Precio Tonelada"
    precioToneladaInput.value = moneyFormat(resultado);

    // Calcular el total
    // calcularTotal();
}

function showInfoContenedor(Contenedor) {
    //Guardamos los datos del contenedor activo
    let contenedorActivo =
        Contenedor == "Contenedor-A" ? "Contenedor-B" : "Contenedor-A";
    initContenedores(contenedorActivo, frmMode);
    //Cargamos los datos del contenedor que se desea visualizar
    let fieldsContenedor =
        Contenedor == "Contenedor-A" ? ContenedorA : ContenedorB;

    let specificFields = formFields.filter((f) => f.master == false);

    specificFields.forEach((item) => {
        var input = item.field;
        var htmlField = document.getElementById(input);
        if (htmlField) {
            if (item.type == "money") {
                htmlField.value = moneyFormat(fieldsContenedor[input]);
            } else {
                htmlField.value = fieldsContenedor[input];
            }
        }
    });

    let labelNumContedor = document.querySelectorAll(".labelNumContedor");
    labelNumContedor.forEach((c) => {
        let cont = document.getElementById(c.id);
        if (cont) cont.textContent = fieldsContenedor["num_contenedor"];
    });

    localStorage.setItem("numContenedor", fieldsContenedor["num_contenedor"]);
    if (typeof getFilesContenedor === "function") {
        getFilesContenedor();
    }

    calcularTotal();
    valorSobrePrecioContenedor();
}

async function validarContenedores(Contenedor) {
    let fieldsContenedor =
        Contenedor == "Contenedor-A" ? ContenedorA : ContenedorB;
    let specificFields = formFields.filter((f) => f.master == false);

    var passValidation = specificFields.every((item) => {
        var field = fieldsContenedor[item.field];

        if (item.required === true && field.length == 0) {
            Swal.fire(
                `Lo sentimos, el campo "${item.label}" de "${Contenedor}" es obligatorio.`,
                "Parece que no ha proporcionado información en el campo " +
                    item.label,
                "warning",
            );
            return false;
        }

        return true;
    });

    if (!passValidation) return passValidation;

    //Validaciones con condicionantes
    const pesoContVal = parseFloat(fieldsContenedor["peso_contenedor"]);
    if (isNaN(pesoContVal) || pesoContVal <= 0 || pesoContVal > MAX_PESO_CONTENEDOR_TON) {
        Swal.fire(
            `Peso de Contenedor inválido en "${Contenedor}"`,
            `El Peso del Contenedor debe expresarse en toneladas (mayor a 0 y máximo ${MAX_PESO_CONTENEDOR_TON} toneladas). Valor capturado: ${fieldsContenedor["peso_contenedor"] || 0}`,
            "warning"
        );
        return false;
    }

    /*let sobrePeso = fieldsContenedor['sobrepeso'];
   let precioSobrePeso = fieldsContenedor['precio_sobre_peso'];
   if(sobrePeso > 0 && precioSobrePeso.length <= 0){
        Swal.fire(`Lo sentimos, el campo "Precio Sobre Peso" de "${Contenedor}" es obligatorio`,"Parece que no ha proporcionado información en el campo Precio Sobre Peso","warning");
        return false;
   }*/

    return true;
}

$("#cotizacionCreateMultiple").on("submit", async function (e) {
    e.preventDefault();

    const actionFrm = this.getAttribute("sgt-cotizacion-action");

    var form = $(this);
    var url = form.attr("action");
    let input = document.querySelector('input[name="plan"]:checked');
    let tipoCotizacion = input.value;

    let tabSelected = document.querySelector(
        'input[name="contenedorTabs"]:checked',
    );

    initContenedores(tabSelected.value, actionFrm);

    let isValidForm = await validarContenedores("Contenedor-A");

    if (tipoCotizacion == "Full" && isValidForm) {
        isValidForm = await validarContenedores("Contenedor-B");
    }

    if (!isValidForm) return false;

    if ($("#id_cliente").val() == "") {
        Swal.fire(
            "Seleccione Cliente",
            "Aún no ha seleccionado Cliente, este es un campo requerido",
            "warning",
        );
        return false;
    }

    const selectSubClient = document.getElementById("id_subcliente");
    const subClientQty = selectSubClient.options.length;

    if (subClientQty > 1 && $("#id_subcliente").val() == "") {
        Swal.fire(
            "Seleccione SubCliente",
            "Aún no ha seleccionado SubCliente, este es un campo requerido",
            "warning",
        );
        return false;
    }

    let contenedores = [];
    contenedores = [...contenedores, ContenedorA];

    if (tipoCotizacion == "Full") {
        contenedores = [...contenedores, ContenedorB];
    }

    /** */
    var passValidation = formFields.every((item) => {
        var field = document.getElementById(item.field);
        if (field && item.master == true) {
            if (item.required === true && field.value.length == 0) {
                Swal.fire(
                    "El campo " + item.label + " es obligatorio",
                    "Parece que no ha proporcionado información en el campo " +
                        item.label,
                    "warning",
                );
                return false;
            }
        }
        return true;
    });

    if (!passValidation) return passValidation;

    //Validaciones con condicionantes
    const pesoContenedorField = document.getElementById("peso_contenedor");
    if (pesoContenedorField) {
        const pesoVal = parseFloat(pesoContenedorField.value);
        if (isNaN(pesoVal) || pesoVal <= 0 || pesoVal > MAX_PESO_CONTENEDOR_TON) {
            Swal.fire(
                "Peso de Contenedor inválido",
                `El Peso del Contenedor debe expresarse en toneladas (mayor a 0 y máximo ${MAX_PESO_CONTENEDOR_TON} toneladas). Verifique que no haya capturado kilogramos o un número de folio.`,
                "warning"
            );
            pesoContenedorField.classList.add("is-invalid");
            setTimeout(() => pesoContenedorField.focus(), 300);
            return false;
        }
        pesoContenedorField.classList.remove("is-invalid");
    }

    let sobrePeso = document.getElementById("sobrepeso")?.value ?? "0";
    let precioSobrePeso = document.getElementById("precio_sobre_peso")?.value ?? "0";
    if (parseFloat(sobrePeso) > 0 && String(precioSobrePeso).trim().length <= 0) {
        Swal.fire(
            "El campo Precio Sobre Peso es obligatorio",
            "Parece que no ha proporcionado información en el campo Precio Sobre Peso",
            "warning",
        );
        return false;
    }

    // Recalcular totales justo antes de armar el payload (cubre Enter sin blur)
    if (typeof calcularTotal === "function") {
        calcularTotal(actionFrm || "crear");
    }

    const formData = {};

    formFields.forEach((item) => {
        var input = item.field;
        var inputValue = document.getElementById(input);
        if (input === "total" && document.getElementById("total1")) {
            inputValue = document.getElementById("total1");
        }
        if (inputValue && item.master == true) {
            if (item.type == "money") {
                var cleanMoney = reverseMoneyFormat(inputValue.value).trim();
                var parsedMoney = parseFloat(cleanMoney);
                formData[input] = !isNaN(parsedMoney) ? parsedMoney : 0;
            } else {
                formData[input] = inputValue.value;
            }
        }
    });

    /**Si estamos editando y tiene asignado un proveedor... validar campos de proveedor */
    if (actionFrm == "edit") {
        var passValidation = formFieldsProveedor.every((item) => {
            var field = document.getElementById(item.id);
            if (field) {
                if (item.required === true && field.value.length == 0) {
                    Swal.fire(
                        "El campo " + item.label + " es obligatorio",
                        "Parece que no ha proporcionado información en el campo " +
                            item.label,
                        "warning",
                    );
                    return false;
                }
            }
            return true;
        });

        if (!passValidation) return passValidation;

        formFieldsProveedor.forEach((item) => {
            var input = item.id;
            var inputValue = document.getElementById(input);
            if (inputValue) {
                if (item.type == "money") {
                    var cleanProvMoney = reverseMoneyFormat(inputValue.value).trim();
                    var parsedProvMoney = parseFloat(cleanProvMoney);
                    formData[input] = !isNaN(parsedProvMoney) ? parsedProvMoney : 0;
                } else {
                    formData[input] = inputValue.value;
                }
            }
        });
    }

    formData["_token"] = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    formData["id_cliente"] = $("#id_cliente").val();
    formData["id_subcliente"] = selectSubClient.value;
    formData["Contenedores"] = contenedores;
    formData["TipoCotizacion"] = tipoCotizacion;
    formData["sobrePeso"] = sobrePeso;
    var cleanPrecioSobrePeso = reverseMoneyFormat(precioSobrePeso).trim();
    formData["precioSobrePeso"] =
        cleanPrecioSobrePeso && !isNaN(parseFloat(cleanPrecioSobrePeso))
            ? parseFloat(cleanPrecioSobrePeso)
            : 0;
    //coordenadas para comparacion

    //nueva cvalidacion de sellecion de lat y lng en mapa , si no no dejar guardar la cotizacion
    let latitud = document.getElementById("latitud")?.value ?? null;
    let longitud = document.getElementById("longitud")?.value ?? null;

    if ((latitud && !longitud) || (!latitud && longitud)) {
        Swal.fire(
            "Coordenadas incompletas",
            "Parece que ha proporcionado solo una coordenada, por favor asegúrese de seleccionar ambos valores de latitud y longitud en el mapa.",
            "warning",
        );
        return false;
    }

    //

    formData["latitud"] = latitud;
    formData["longitud"] = longitud;
    formData["direccion_mapa"] =
        document.getElementById("direccion_mapa")?.value ?? null;
    formData["fecha_seleccion"] =
        document.getElementById("fecha_seleccion")?.value ?? null;

    formData["retencion_automatica"] =
        document.getElementById("retencion_automatica")?.checked ?? null;

    formData["observaciones_edo_cuenta"] =
        document.getElementById("observaciones_edo_cuenta")?.value ?? null;

    formData["loaded_updated_at"] =
        document.getElementById("loaded_updated_at")?.value || null;
    formData["loaded_asignacion_updated_at"] =
        document.getElementById("loaded_asignacion_updated_at")?.value || null;

    $.ajax({
        url: url,
        type: "post",
        data: formData,
        beforeSend: function () {},
        success: function (data) {
            Swal.fire(data.Titulo, data.Mensaje, data.TMensaje).then(
                function () {
                    if (data.TMensaje == "success") {
                        location.reload();
                    }
                },
            );
        },
        error: function (xhr) {
            const resp = xhr?.responseJSON || {};
            if (xhr?.status === 409 && resp.conflict) {
                const esc = (v) =>
                    String(v ?? "")
                        .replace(/&/g, "&amp;")
                        .replace(/</g, "&lt;")
                        .replace(/>/g, "&gt;")
                        .replace(/"/g, "&quot;");
                const fmtMoney = (n) =>
                    "$" +
                    Number(n || 0).toLocaleString("es-MX", {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2,
                    });

                let tablaHtml = "";
                const conflicto = (resp.conflictos || [])[0] || {};
                const diffs = conflicto.diferencias || [];
                if (diffs.length > 0) {
                    const filasHtml = diffs
                        .map(
                            (d) => `<tr>
                                <td class="text-start fw-semibold">${esc(d.etiqueta)}</td>
                                <td class="text-end text-success fw-bold">${fmtMoney(d.actual_bd)}</td>
                                <td class="text-end text-danger">${fmtMoney(d.enviado)}</td>
                            </tr>`,
                        )
                        .join("");
                    tablaHtml = `<div class="table-responsive mt-3" style="max-height:240px;overflow-y:auto;">
                        <table class="table table-sm table-bordered mb-0" style="font-size:12px;">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-start">Concepto</th>
                                    <th class="text-end">En sistema</th>
                                    <th class="text-end">Tu envío</th>
                                </tr>
                            </thead>
                            <tbody>${filasHtml}</tbody>
                        </table>
                    </div>`;
                }

                Swal.fire({
                    icon: "warning",
                    title: resp.Titulo || "Conflicto de concurrencia",
                    html: `<p class="mb-1">${esc(resp.Mensaje)}</p>${
                        conflicto.ultima_actualizacion
                            ? `<small class="text-muted">Última modificación en sistema: <b>${esc(conflicto.ultima_actualizacion)}</b></small>`
                            : ""
                    }${tablaHtml}`,
                    confirmButtonText: "Recargar pantalla",
                    showCancelButton: true,
                    cancelButtonText: "Cancelar",
                }).then((r) => {
                    if (r.isConfirmed) {
                        location.reload();
                    }
                });
                return;
            }

            const msg =
                resp.Mensaje ||
                resp.message ||
                "Ha ocurrido un error, intentelo nuevamente";
            Swal.fire("Error", msg, "error");
        },
    });
});

$("#cotizacionCreate").on("submit", function (e) {
    e.preventDefault();
    if (cotizacionSaveInProgress) return false;

    var form = $(this);
    var url = form.attr("action");

    //Validaciones a campos obligatorios
    if ($("#id_cliente").val() == "") {
        Swal.fire(
            "Seleccione Cliente",
            "Aún no ha seleccionado Cliente, este es un campo requerido",
            "warning",
        );
        return false;
    }

    const selectSubClient = document.getElementById("id_subcliente");
    const subClientQty = selectSubClient.options.length;

    if (subClientQty > 1 && $("#id_subcliente").val() == "") {
        Swal.fire(
            "Seleccione SubCliente",
            "Aún no ha seleccionado SubCliente, este es un campo requerido",
            "warning",
        );
        return false;
    }

    var passValidation = formFields.every((item) => {
        var field = document.getElementById(item.field);
        if (field) {
            if (item.required === true && field.value.length == 0) {
                Swal.fire(
                    "El campo " + item.label + " es obligatorio",
                    "Parece que no ha proporcionado información en el campo " +
                        item.label,
                    "warning",
                );
                return false;
            }
        }
        return true;
    });

    if (!passValidation) return passValidation;

    //Validaciones con condicionantes
    const pesoContenedorField = document.getElementById("peso_contenedor");
    if (pesoContenedorField) {
        const pesoVal = parseFloat(pesoContenedorField.value);
        if (isNaN(pesoVal) || pesoVal <= 0 || pesoVal > MAX_PESO_CONTENEDOR_TON) {
            Swal.fire(
                "Peso de Contenedor inválido",
                `El Peso del Contenedor debe expresarse en toneladas (mayor a 0 y máximo ${MAX_PESO_CONTENEDOR_TON} toneladas). Verifique que no haya capturado kilogramos o un número de folio.`,
                "warning"
            );
            pesoContenedorField.classList.add("is-invalid");
            setTimeout(() => pesoContenedorField.focus(), 300);
            return false;
        }
        pesoContenedorField.classList.remove("is-invalid");
    }

    let sobrePeso = document.getElementById("sobrepeso").value;
    let precioSobrePeso = document.getElementById("precio_sobre_peso").value;
    if (sobrePeso > 0 && precioSobrePeso.length <= 0) {
        Swal.fire(
            "El campo Precio Sobre Peso es obligatorio",
            "Parece que no ha proporcionado información en el campo Precio Sobre Peso",
            "warning",
        );
        return false;
    }

    const formData = {};

    formFields.forEach((item) => {
        var input = item.field;
        var inputValue = document.getElementById(input);
        if (inputValue) {
            if (item.type == "money") {
                formData[input] =
                    inputValue.value.length > 0
                        ? parseFloat(reverseMoneyFormat(inputValue.value))
                        : 0;
            } else {
                formData[input] = inputValue.value;
            }
        }
    });

    formData["_token"] = document
        .querySelector('meta[name="csrf-token"]')
        .getAttribute("content");
    formData["id_cliente"] = $("#id_cliente").val();
    formData["id_subcliente"] = selectSubClient.value;

    //documentos (compatible con jQuery FileUploader y native input.files)
    const obtenerArchivoSeleccionado = (idInput) => {
        const input = document.getElementById(idInput);
        if (!input) return null;

        const uploader = $.fileuploader?.getInstance(input);
        const archivoElegido = uploader
            ?.getChoosedFiles?.()
            .find((item) => item.file instanceof File);

        return archivoElegido?.file || input.files?.[0] || null;
    };

    const boletaFile = obtenerArchivoSeleccionado("BoletaLib");
    const dodaFile = obtenerArchivoSeleccionado("Doda");
    const ccpFile = obtenerArchivoSeleccionado("CCP");

    if (boletaFile) {
        formData["boleta_liberacion_file"] = boletaFile;
    }

    if (dodaFile) {
        formData["doda_file"] = dodaFile;
    }

    if (ccpFile) {
        formData["ccp_file"] = ccpFile;
    }

    //nueva cvalidacion de sellecion de lat y lng en mapa , si no no dejar guardar la cotizacion
    let latitud = document.getElementById("latitud")?.value ?? null;
    let longitud = document.getElementById("longitud")?.value ?? null;

    const latVacia =
        latitud === null ||
        latitud === undefined ||
        latitud.toString().trim() === "";

    const lngVacia =
        longitud === null ||
        longitud === undefined ||
        longitud.toString().trim() === "";

    if (latVacia && lngVacia) {
        Swal.fire(
            "Sin coordenadas",
            "Por favor selecciona un punto en el mapa.",
            "warning",
        );
        return false;
    }

    if ((latVacia && !lngVacia) || (!latVacia && lngVacia)) {
        Swal.fire(
            "Coordenadas incompletas",
            "Debes seleccionar tanto latitud como longitud.",
            "warning",
        );
        return false;
    }

    const lat = Number(latitud);
    const lng = Number(longitud);

    const fueraDeMexico =
        isNaN(lat) ||
        isNaN(lng) ||
        lat < 14 ||
        lat > 33 ||
        lng < -118 ||
        lng > -86;

    if (fueraDeMexico) {
        Swal.fire(
            "Coordenadas fuera de rango",
            "Selecciona un punto dentro de México.",
            "warning",
        );
        return false;
    }

    //

    formData["latitud"] = latitud;
    formData["longitud"] = longitud;
    formData["direccion_mapa"] =
        document.getElementById("direccion_mapa")?.value ?? null;
    formData["fecha_seleccion"] =
        document.getElementById("fecha_seleccion")?.value ?? null;

    formData["modifico_informacion"] =
        document.getElementById("modifico_informacion")?.value ?? 0;

    //Obtenemos el UUID si es que ya se habia iniciado una cotizacion
    var uuid = localStorage.getItem("uuid");
    if (uuid != null) {
        formData["uuid"] = uuid;
    }

    //Validaciones Bloque
    passValidation = formFieldsBloque.every((item) => {
        let trigger = item.trigger;
        let field = document.getElementById(item.field);

        if (trigger != "none") {
            let primaryField = document.getElementById(trigger);
            if (
                primaryField &&
                primaryField.value.length > 0 &&
                field &&
                field.value.length == 0
            ) {
                Swal.fire(
                    "El campo " + item.label + " es obligatorio",
                    "Parece que no ha proporcionado información en el campo " +
                        item.label,
                    "warning",
                );
                return false;
            }
        }

        if (field) {
            if (item.required === true && field.value.length == 0) {
                Swal.fire(
                    "El campo " + item.label + " es obligatorio",
                    "Parece que no ha proporcionado información en el campo " +
                        item.label,
                    "warning",
                );
                return false;
            }
            formData[item.field] = field.value;
        }

        return true;
    });

    if (!passValidation) return passValidation;

    //formFieldsMec
    passValidation = formFieldsMec.every((item) => {
        let trigger = item.trigger;
        let field = document.getElementById(item.field);
        if (!field) {
            return true;
        }

        if (trigger != "none") {
            let primaryField = document.getElementById(trigger);
            if (
                primaryField &&
                primaryField.value.length > 0 &&
                field.value.length == 0
            ) {
                Swal.fire(
                    "El campo " + item.label + " es obligatorio",
                    "Parece que no ha proporcionado información en el campo " +
                        item.label,
                    "warning",
                );
                return false;
            }
        }

        const isHidden = field.closest(".d-none");

        if (field.disabled || field.readOnly || isHidden) return true;

        if (item.required === true && field.value.length == 0) {
            Swal.fire(
                "El campo " + item.label + " es obligatorio",
                "Parece que no ha proporcionado información en el campo " +
                    item.label,
                "warning",
            );
            return false;
        }

        formData[item.field] = field.value;

        return true;
    });

    if (!passValidation) return passValidation;

    //Validaciones Facturacion
    passValidation = formFieldsFacturacion.every((item) => {
        let trigger = item.trigger;
        let field = document.getElementById(item.field);
        if (!field) {
            return true;
        }

        if (trigger != "none") {
            let primaryField = document.getElementById(trigger);
            if (
                primaryField &&
                primaryField.value.length > 0 &&
                field.value.length == 0
            ) {
                Swal.fire(
                    "El campo " + item.label + " es obligatorio",
                    "Parece que no ha proporcionado información en el campo " +
                        item.label,
                    "warning",
                );
                return false;
            }
        }

        const isHidden = field.closest(".d-none");
        if (field.disabled || field.readOnly || isHidden) return true;

        if (item.required === true && field.value.length == 0) {
            Swal.fire(
                "El campo " + item.label + " es obligatorio",
                "Parece que no ha proporcionado información en el campo " +
                    item.label,
                "warning",
            );
            return false;
        }

        formData[item.field] = field.value;
        return true;
    });

    if (!passValidation) return passValidation;

    const multipartData = new FormData();

    Object.keys(formData).forEach((key) => {
        multipartData.append(key, formData[key]);
    });

    cotizacionSaveInProgress = true;
    const saveButton = document.getElementById("btnGuardarViaje");
    if (saveButton) saveButton.disabled = true;

    $.ajax({
        url: url,
        type: "post",
        data: multipartData,
        processData: false,
        contentType: false,
        beforeSend: function () {},
        success: async function (data) {
            try {
                if (data.TMensaje == "success") {
                    localStorage.setItem(
                        "numContenedor",
                        formData["num_contenedor"],
                    );

                    var uuid = localStorage.getItem("uuid");
                    if (uuid) {
                        if (form.data("sgtCotizacionAction") != "editar") {
                            form.attr(
                                "action",
                                `/cotizaciones/single/update/${data.folio}`,
                            );
                            form.attr("sgt-cotizacion-action", "editar");
                            form.data("sgtCotizacionAction", "editar");
                        }

                        await reinicializarFileUploader();
                        document
                            .getElementById("noticeFileUploader")
                            ?.classList.add("d-none");
                        document
                            .getElementById("fileUploaderContainer")
                            ?.classList.remove("d-none");
                        limpiarEstadoDocumentos();
                    } else {
                        location.reload();
                    }
                }

                await Swal.fire(data.Titulo, data.Mensaje, data.TMensaje);
            } finally {
                cotizacionSaveInProgress = false;
                if (saveButton) saveButton.disabled = false;
            }
        },
        error: function () {
            cotizacionSaveInProgress = false;
            if (saveButton) saveButton.disabled = false;
            Swal.fire(
                "Error",
                "Ha ocurrido un error, intentelo nuevamente",
                "error",
            );
        },
    });
});

$("#cotizacionesUpdate").on("submit", (e) => {
    e.preventDefault();
    //Validaciones a campos obligatorios
    if ($("#id_cliente").val() == "") {
        Swal.fire(
            "Seleccione Cliente",
            "Aún no ha seleccionado Cliente, este es un campo requerido",
            "warning",
        );
        return false;
    }

    const selectSubClient = document.getElementById("id_subcliente");
    const subClientQty = selectSubClient.options.length;

    if (subClientQty > 1 && $("#id_subcliente").val() == "") {
        Swal.fire(
            "Seleccione SubCliente",
            "Aún no ha seleccionado SubCliente, este es un campo requerido",
            "warning",
        );
        return false;
    }

    var passValidation = formFields.every((item) => {
        var field = document.getElementById(item.field);

        if (item.required === true && field.value.length == 0) {
            Swal.fire(
                "El campo " + item.label + " es obligatorio",
                "Parece que no ha proporcionado información en el campo " +
                    item.label,
                "warning",
            );
            return false;
        }

        return true;
    });

    if (!passValidation) return passValidation;

    //Validaciones con condicionantes
    const pesoContenedorField = document.getElementById("peso_contenedor");
    if (pesoContenedorField) {
        const pesoVal = parseFloat(pesoContenedorField.value);
        if (isNaN(pesoVal) || pesoVal <= 0 || pesoVal > MAX_PESO_CONTENEDOR_TON) {
            Swal.fire(
                "Peso de Contenedor inválido",
                `El Peso del Contenedor debe expresarse en toneladas (mayor a 0 y máximo ${MAX_PESO_CONTENEDOR_TON} toneladas). Verifique que no haya capturado kilogramos o un número de folio.`,
                "warning"
            );
            pesoContenedorField.classList.add("is-invalid");
            setTimeout(() => pesoContenedorField.focus(), 300);
            return false;
        }
        pesoContenedorField.classList.remove("is-invalid");
    }

    let sobrePeso = document.getElementById("sobrepeso").value;
    let precioSobrePeso = document.getElementById("precio_sobre_peso").value;
    if (sobrePeso > 0 && precioSobrePeso.length <= 0) {
        Swal.fire(
            "El campo Precio Sobre Peso es obligatorio",
            "Parece que no ha proporcionado información en el campo Precio Sobre Peso",
            "warning",
        );
        return false;
    }

    //Eliminamos el formato moneda de todos los campos antes de enviar al backend
    formFields.forEach((item) => {
        if (item.type == "money") {
            var field = document.getElementById(item.field);
            if (field) {
                var rev = reverseMoneyFormat(field.value).trim();
                field.value = (!rev || isNaN(parseFloat(rev))) ? 0 : rev;
            }
        }
    });

    formFieldsProveedor.forEach((item) => {
        if (item.type == "money") {
            var field = document.getElementById(item.id);
            if (field) {
                var rev = reverseMoneyFormat(field.value).trim();
                field.value = (!rev || isNaN(parseFloat(rev))) ? 0 : rev;
            }
        }
    });

    e.target.submit();
});
