/**
 * Precarga de diésel en tanque (Programar viaje / Editar planeación).
 *
 * - La precarga SIEMPRE se agrega como una fila adicional de diésel; nunca sustituye la carga propia del viaje.
 * - Soporta varias precargas en el mismo tanque (ej. viaje cancelado que ya traía otra precarga).
 * - Suma / resta los litros de la precarga al campo de litros diésel del viaje.
 */
(function () {
    function parseNum(v) {
        const n = parseFloat(String(v ?? '').replace(/[$,\s]/g, ''));
        return isNaN(n) ? 0 : n;
    }

    function fmtMoney(n) {
        return '$' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function init(cfg) {
        const container = cfg.container;
        const botonGastos = cfg.botonGastos;
        const camionSelect = cfg.camionSelect;
        const alerta = cfg.alerta;
        const texto = cfg.texto;
        const btnAplicar = cfg.btnAplicar;
        const litrosInputId = cfg.litrosInputId || 'litros_diesel';

        if (!container || !botonGastos) return;

        let disponibles = [];

        const yaAplicada = (id) => !!container.querySelector(`.gasto-item[data-precarga-id="${id}"]`);
        const pendientes = () => disponibles.filter(p => !yaAplicada(p.id));

        function render() {
            if (!alerta) return;
            const pend = pendientes();
            if (!pend.length) {
                alerta.style.display = 'none';
                return;
            }
            const total = pend.reduce((s, p) => s + parseNum(p.monto), 0);
            const litros = pend.reduce((s, p) => s + parseNum(p.litros), 0);
            const origenes = pend.map(p => p.origen_contenedor_num || 'Viaje previo').join(', ');
            if (texto) {
                texto.innerHTML = `La unidad cuenta con <b>${fmtMoney(total)}</b>` +
                    (litros > 0 ? ` (<b>${litros.toFixed(3)} L</b>)` : '') +
                    ` de Diésel precargado en tanque disponible (Contenedor origen: <b>${origenes}</b>).` +
                    (pend.length > 1 ? ` Se agregarán <b>${pend.length}</b> registros de diésel por separado.` : '') +
                    ` Se sumará a la carga propia del viaje.`;
            }
            alerta.style.display = 'block';
        }

        function verificar(idEquipo) {
            if (!idEquipo) {
                disponibles = [];
                render();
                return;
            }
            fetch(`/planeaciones/equipos/${idEquipo}/combustible-precargado`)
                .then(res => res.json())
                .then(data => {
                    disponibles = (data && data.success && data.tiene_precarga)
                        ? (data.items || (data.gasto ? [data.gasto] : []))
                        : [];
                    render();
                })
                .catch(() => {
                    disponibles = [];
                    render();
                });
        }

        function ajustarLitros(delta) {
            const inp = document.getElementById(litrosInputId);
            if (!inp || !delta) return;
            const nuevo = Math.max(0, parseNum(inp.value) + delta);
            inp.value = nuevo.toFixed(3);
        }

        function bloquearFila(row, p) {
            const sel = row.querySelector('.gasto-select');
            if (sel) {
                sel.style.pointerEvents = 'none';
                sel.setAttribute('tabindex', '-1');
                sel.classList.add('bg-light');
            }
            const inputMonto = row.querySelector('input[name="gasto_monto[]"]');
            if (inputMonto) {
                inputMonto.readOnly = true;
                inputMonto.classList.add('bg-light');
            }
            const chkPago = row.querySelector('.pagoInmediatoCheck');
            if (chkPago) {
                chkPago.disabled = true;
            }
            if (sel && p && !row.querySelector('.badge-precarga-live')) {
                const badge = document.createElement('div');
                badge.className = 'mt-1 badge-precarga-live';
                const litros = parseNum(p.litros);
                badge.innerHTML = `<span class="badge badge-sm bg-gradient-info text-white"><i class="fas fa-gas-pump me-1"></i> Precarga aplicada: <b>${p.origen_contenedor_num || 'Viaje previo'}</b>` +
                    `${litros > 0 ? ' · ' + litros.toFixed(3) + ' L' : ''} · sin salida de banco</span>`;
                sel.parentElement.appendChild(badge);
            }
        }

        function aplicarFila(p) {
            botonGastos.click();
            const row = container.querySelector('.gasto-item:last-child');
            if (!row) return false;

            row.dataset.gastoId = p.id;
            row.dataset.precargaId = p.id;
            row.dataset.precargaLitros = parseNum(p.litros);

            let idInput = row.querySelector('.gasto-id-input');
            if (!idInput) {
                idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.className = 'gasto-id-input';
                idInput.name = 'gasto_id[]';
                row.prepend(idInput);
            }
            idInput.value = p.id;

            const sel = row.querySelector('.gasto-select');
            if (sel) {
                sel.value = 'GDI02';
                sel.dispatchEvent(new Event('change', { bubbles: true }));
            }

            const inputMonto = row.querySelector('input[name="gasto_monto[]"]');
            if (inputMonto) inputMonto.value = parseNum(p.monto).toFixed(2);

            const chkPago = row.querySelector('.pagoInmediatoCheck');
            if (chkPago) {
                chkPago.checked = false;
                chkPago.dispatchEvent(new Event('change', { bubbles: true }));
            }

            bloquearFila(row, p);
            ajustarLitros(parseNum(p.litros));
            return true;
        }

        if (btnAplicar) {
            btnAplicar.addEventListener('click', function () {
                const pend = pendientes();
                if (!pend.length) return;
                pend.forEach(aplicarFila);

                const total = pend.reduce((s, p) => s + parseNum(p.monto), 0);
                const litros = pend.reduce((s, p) => s + parseNum(p.litros), 0);
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'success',
                        title: 'Precarga aplicada',
                        text: `Se agregó el diésel precargado (${fmtMoney(total)}${litros > 0 ? ', ' + litros.toFixed(3) + ' L' : ''}) como gasto adicional, conservando la carga propia del viaje. No requerirá salida de banco.`,
                        timer: 3500,
                        showConfirmButton: false
                    });
                }
                render();
            });
        }

        // Al quitar una fila de precarga: restar sus litros y volver a ofrecerla
        container.addEventListener('click', function (e) {
            const btn = e.target.closest('.removeGastoBtn');
            if (!btn) return;
            const row = btn.closest('.gasto-item');
            if (row && row.dataset.precargaId) {
                ajustarLitros(-parseNum(row.dataset.precargaLitros));
                setTimeout(render, 0);
            }
        });

        // Filas de precarga ya guardadas (editar planeación)
        container.querySelectorAll('.gasto-item[data-precarga-id]').forEach(row => bloquearFila(row, null));

        if (camionSelect) {
            camionSelect.addEventListener('change', function () {
                verificar(this.value);
            });
            if (window.jQuery) {
                window.jQuery(camionSelect).on('select2:select', function () {
                    verificar(window.jQuery(this).val());
                });
            }
            if (camionSelect.value) {
                verificar(camionSelect.value);
            }
        }

        return { verificar, render };
    }

    window.SgtPrecargaDiesel = { init };
})();
