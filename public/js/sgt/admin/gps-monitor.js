(function () {
    const routes = window.GPS_ADMIN_ROUTES || {};
    let pruebaActual = null;
    let ultimoJsonTexto = '{}';
    let modalInstancia = null;
    let ultimosGlobales = [];
    let ultimosEquipos = [];
    let ultimosLogs = [];

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderBadgeToken(vigente, detalle) {
        if (vigente) {
            return `<span class="badge bg-success">${esc(detalle || 'Vigente')}</span>`;
        }
        return `<span class="badge bg-light text-dark border">${esc(detalle || 'Sin caché')}</span>`;
    }

    async function cargarDatos() {
        const params = new URLSearchParams({
            gps_company_id: document.getElementById('filtroGpsCompany')?.value || '',
            estado: document.getElementById('filtroEstado')?.value || '',
            q: document.getElementById('filtroBusqueda')?.value || '',
        });

        const tbodyGlobales = document.getElementById('tbodyGlobales');
        const tbodyEquipos = document.getElementById('tbodyEquipos');
        if (tbodyGlobales) {
            tbodyGlobales.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted">Cargando...</td></tr>';
        }
        if (tbodyEquipos) {
            tbodyEquipos.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted">Cargando...</td></tr>';
        }

        try {
            const resp = await fetch(`${routes.data}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await resp.json();

            renderKpis(data.kpis || {});
            renderGlobales(data.globales || []);
            renderEquipos(data.equipos || []);
        } catch (err) {
            console.error('Error cargando datos GPS Admin:', err);
            if (tbodyGlobales) {
                tbodyGlobales.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-danger">Error al consultar datos.</td></tr>';
            }
        }
    }

    function renderKpis(kpis) {
        document.getElementById('kpiTotalGlobales').textContent = kpis.total_globales ?? 0;
        document.getElementById('kpiGlobalesToken').textContent = `Con token activo: ${kpis.globales_con_token ?? 0}`;
        document.getElementById('kpiTotalEquipos').textContent = kpis.total_equipos ?? 0;
        document.getElementById('kpiEquiposToken').textContent = `Con token activo: ${kpis.equipos_con_token ?? 0}`;
        document.getElementById('badgeCountGlobales').textContent = kpis.total_globales ?? 0;
        document.getElementById('badgeCountEquipos').textContent = kpis.total_equipos ?? 0;

        const badge = document.getElementById('kpiGlobalCooldownBadge');
        if (kpis.global_auth_cooldown) {
            badge.className = 'badge bg-danger';
            badge.textContent = 'Cooldown activo (6 min)';
        } else {
            badge.className = 'badge bg-success';
            badge.textContent = 'Operativo';
        }
        document.getElementById('kpiGlobalHits').textContent =
            `Auth último min: ${kpis.global_auth_hits_minuto ?? 0} / ${kpis.global_auth_limite ?? 2}`;
    }

    function renderGlobales(rows) {
        ultimosGlobales = Array.isArray(rows) ? rows : [];
        const tbody = document.getElementById('tbodyGlobales');
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted">No se encontraron cuentas globales con los filtros actuales.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map((r) => {
            const usuariosHtml = (r.usuarios && r.usuarios.length)
                ? r.usuarios.map((u) => `<div class="text-xs">${esc(u)}</div>`).join('')
                : '<span class="text-muted text-xs">Sin usuario vinculado</span>';

            const estadoBadge = r.estado_bd
                ? '<span class="badge bg-success">Activo</span>'
                : '<span class="badge bg-secondary">Inactivo</span>';

            return `
                <tr>
                    <td><span class="badge bg-dark">${esc(r.gps_nombre)}</span></td>
                    <td class="fw-semibold">${esc(r.proveedor)}</td>
                    <td>${esc(r.empresa)}</td>
                    <td>${usuariosHtml}</td>
                    <td><code>${esc(r.cuenta_publica)}</code></td>
                    <td>${estadoBadge}</td>
                    <td>${renderBadgeToken(r.token_vigente, r.token_detalle)}</td>
                    <td class="text-xs text-muted">${esc(r.updated_at || '-')}</td>
                    <td class="text-end">
                        <button type="button" class="btn btn-xs btn-outline-primary mb-0 btn-probar-gps"
                            data-origen="global"
                            data-id="${r.id}"
                            data-titulo="${esc(r.gps_nombre + ' — ' + r.proveedor)}"
                            data-subtitulo="Cuenta: ${esc(r.cuenta_publica)} | Empresa: ${esc(r.empresa)}">
                            <i class="fa fa-plug me-1"></i> Probar
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function renderEquipos(rows) {
        ultimosEquipos = Array.isArray(rows) ? rows : [];
        const tbody = document.getElementById('tbodyEquipos');
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-4 text-muted">No se encontraron equipos personalizados con los filtros actuales.</td></tr>';
            return;
        }

        tbody.innerHTML = rows.map((r) => `
            <tr>
                <td><span class="badge bg-dark">${esc(r.gps_nombre)}</span></td>
                <td class="fw-semibold">${esc(r.id_equipo)} <small class="text-muted">(${esc(r.tipo)})</small></td>
                <td>${esc(r.placas)}</td>
                <td><code>${esc(r.imei)}</code></td>
                <td class="text-xs">${esc(r.usuario)}</td>
                <td><code>${esc(r.cuenta_publica)}</code></td>
                <td>${renderBadgeToken(r.token_vigente, r.token_detalle)}</td>
                <td class="text-xs text-muted">${esc(r.updated_at || '-')}</td>
                <td class="text-end">
                    <button type="button" class="btn btn-xs btn-outline-info mb-0 btn-probar-gps"
                        data-origen="equipo"
                        data-id="${r.id}"
                        data-titulo="${esc(r.gps_nombre + ' — ' + r.id_equipo)}"
                        data-subtitulo="IMEI: ${esc(r.imei)} | Placas: ${esc(r.placas)} | Cuenta: ${esc(r.cuenta_publica)}">
                        <i class="fa fa-satellite me-1"></i> Probar
                    </button>
                </td>
            </tr>
        `).join('');
    }

    async function ejecutarPruebaConexion() {
        if (!pruebaActual) return;

        const loading = document.getElementById('diagLoading');
        const resultado = document.getElementById('diagResultado');
        const btnRetry = document.getElementById('btnReintentarPrueba');
        const forzar = document.getElementById('chkForzarRefresh')?.checked ? 1 : 0;

        loading.classList.remove('d-none');
        resultado.classList.add('d-none');
        btnRetry.disabled = true;

        try {
            const resp = await fetch(routes.probar, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': routes.csrf,
                },
                body: JSON.stringify({
                    origen: pruebaActual.origen,
                    id: Number(pruebaActual.id),
                    forzar_refresh: Boolean(forzar),
                }),
            });

            const data = await resp.json();

            const statusBadge = document.getElementById('diagStatusBadge');
            statusBadge.className = data.success ? 'badge bg-success' : 'badge bg-danger';
            statusBadge.textContent = data.success ? 'CONECTADO' : 'ERROR / SIN SEÑAL';

            document.getElementById('diagTiempoMs').textContent = `${data.tiempo_ms ?? 0} ms`;
            document.getElementById('diagHttpStatus').textContent = data.http_status ?? resp.status;

            const msgBox = document.getElementById('diagMensajeBox');
            msgBox.className = data.success ? 'alert alert-success py-2 mb-3' : 'alert alert-danger py-2 mb-3';
            msgBox.textContent = data.message || (data.success ? 'Conexión exitosa.' : 'No se pudo validar la conexión.');

            const coordsBox = document.getElementById('diagCoordsBox');
            if (data.coordenadas && (data.coordenadas.lat || data.coordenadas.lng)) {
                const lat = data.coordenadas.lat;
                const lng = data.coordenadas.lng;
                const vel = data.coordenadas.velocidad ?? 0;
                const ts = data.coordenadas.timestamp ? ` | Reporte: ${data.coordenadas.timestamp}` : '';
                document.getElementById('diagCoordsText').textContent = `${lat}, ${lng} | Vel: ${vel} km/h${ts}`;
                document.getElementById('diagMapsLink').href = `https://www.google.com/maps?q=${encodeURIComponent(lat + ',' + lng)}`;
                coordsBox.classList.remove('d-none');
            } else {
                coordsBox.classList.add('d-none');
            }

            ultimoJsonTexto = JSON.stringify(data.payload ?? data, null, 2);
            document.getElementById('diagJsonPayload').textContent = ultimoJsonTexto;

            cargarDatos();
        } catch (err) {
            const msgBox = document.getElementById('diagMensajeBox');
            msgBox.className = 'alert alert-danger py-2 mb-3';
            msgBox.textContent = `Error de red al ejecutar prueba: ${err.message}`;
            ultimoJsonTexto = JSON.stringify({ error: err.message }, null, 2);
            document.getElementById('diagJsonPayload').textContent = ultimoJsonTexto;
        } finally {
            loading.classList.add('d-none');
            resultado.classList.remove('d-none');
            btnRetry.disabled = false;
        }
    }

    async function cargarLogs() {
        const consoleBox = document.getElementById('gpsLogConsole');
        const infoBox = document.getElementById('logArchivoInfo');
        consoleBox.innerHTML = '<div class="text-muted">Leyendo últimas líneas GPS del log...</div>';

        const params = new URLSearchParams({
            proveedor: document.getElementById('logFiltroProveedor')?.value || '',
            nivel: document.getElementById('logFiltroNivel')?.value || 'ALL',
            limite: document.getElementById('logFiltroLimite')?.value || '150',
            q: document.getElementById('logFiltroTexto')?.value || '',
        });

        try {
            const resp = await fetch(`${routes.logs}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await resp.json();

            infoBox.textContent = data.archivo
                ? `Archivo: ${data.archivo} (${data.tamano_mb} MB) — Mostrando ${data.lineas.length} líneas`
                : 'No se encontró archivo de log en storage/logs/';

            if (!data.lineas || !data.lineas.length) {
                ultimosLogs = [];
                consoleBox.innerHTML = '<div class="text-muted">Sin registros GPS que coincidan con los filtros seleccionados.</div>';
                return;
            }

            ultimosLogs = data.lineas;
            consoleBox.innerHTML = data.lineas.map((l) =>
                `<div class="gps-log-line gps-log-${esc(l.nivel)}">${esc(l.texto)}</div>`
            ).join('');
        } catch (err) {
            ultimosLogs = [];
            consoleBox.innerHTML = `<div class="text-danger">Error al leer logs: ${esc(err.message)}</div>`;
        }
    }

    function timestampArchivo() {
        const d = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}_${pad(d.getHours())}${pad(d.getMinutes())}`;
    }

    function csvCell(val, forzarTexto = false) {
        const s = String(val ?? '').replace(/\r?\n/g, ' ').trim();
        if (forzarTexto && s !== '' && s !== '-') {
            return `"=""${s.replace(/"/g, '""')}"""`;
        }
        return `"${s.replace(/"/g, '""')}"`;
    }

    function descargarArchivo(contenido, nombreArchivo, mimeType) {
        const blob = new Blob([contenido], { type: mimeType });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = nombreArchivo;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
    }

    function notificarSinDatos(mensaje) {
        if (window.Swal) {
            Swal.fire('Sin datos para exportar', mensaje, 'info');
        } else {
            alert(mensaje);
        }
    }

    function exportarTabActivo() {
        const ts = timestampArchivo();
        const tabGlobalesActivo = document.getElementById('tab-globales')?.classList.contains('active');
        const tabEquiposActivo = document.getElementById('tab-equipos')?.classList.contains('active');
        const tabLogsActivo = document.getElementById('tab-logs')?.classList.contains('active');

        if (tabGlobalesActivo) {
            if (!ultimosGlobales.length) {
                notificarSinDatos('No hay cuentas globales cargadas con los filtros actuales.');
                return;
            }
            const headers = [
                'Compañía GPS',
                'Proveedor',
                'Empresa',
                'Usuarios ligados',
                'Cuenta / AppID',
                'Estado BD',
                'Caché Token',
                'Actualizado',
            ];
            const filas = ultimosGlobales.map((r) => [
                csvCell(r.gps_nombre),
                csvCell(r.proveedor),
                csvCell(r.empresa),
                csvCell(Array.isArray(r.usuarios) && r.usuarios.length ? r.usuarios.join(' | ') : 'Sin usuario vinculado'),
                csvCell(r.cuenta_publica),
                csvCell(r.estado_bd ? 'Activo' : 'Inactivo'),
                csvCell(r.token_detalle || (r.token_vigente ? 'Vigente' : 'Sin caché')),
                csvCell(r.updated_at || '-'),
            ].join(','));

            const csv = '\uFEFF' + [headers.map((h) => csvCell(h)).join(','), ...filas].join('\r\n');
            descargarArchivo(csv, `gps_cuentas_globales_${ts}.csv`, 'text/csv;charset=utf-8;');
            return;
        }

        if (tabEquiposActivo) {
            if (!ultimosEquipos.length) {
                notificarSinDatos('No hay equipos personalizados cargados con los filtros actuales.');
                return;
            }
            const headers = [
                'Compañía GPS',
                'Equipo',
                'Tipo',
                'Placas',
                'IMEI',
                'Empresa',
                'Usuario',
                'Cuenta / AppID',
                'Caché Token',
                'Actualizado',
            ];
            const filas = ultimosEquipos.map((r) => [
                csvCell(r.gps_nombre),
                csvCell(r.id_equipo),
                csvCell(r.tipo),
                csvCell(r.placas),
                csvCell(r.imei, true),
                csvCell(r.empresa),
                csvCell(r.usuario),
                csvCell(r.cuenta_publica),
                csvCell(r.token_detalle || (r.token_vigente ? 'Vigente' : 'Sin caché')),
                csvCell(r.updated_at || '-'),
            ].join(','));

            const csv = '\uFEFF' + [headers.map((h) => csvCell(h)).join(','), ...filas].join('\r\n');
            descargarArchivo(csv, `gps_equipos_personalizados_${ts}.csv`, 'text/csv;charset=utf-8;');
            return;
        }

        if (tabLogsActivo) {
            if (!ultimosLogs.length) {
                notificarSinDatos('No hay líneas de log cargadas para exportar.');
                return;
            }
            const texto = ultimosLogs.map((l) => l.texto || '').join('\r\n');
            descargarArchivo('\uFEFF' + texto, `gps_logs_en_vivo_${ts}.txt`, 'text/plain;charset=utf-8;');
        }
    }

    async function limpiarCooldown() {
        try {
            const resp = await fetch(routes.limpiarCooldown, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': routes.csrf,
                },
            });
            const data = await resp.json();
            if (window.Swal) {
                Swal.fire('Listo', data.message || 'Cooldown reiniciado', 'success');
            }
            cargarDatos();
        } catch (err) {
            console.error(err);
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const modalEl = document.getElementById('modalDiagnosticoGps');
        if (modalEl && window.bootstrap) {
            modalInstancia = bootstrap.Modal.getOrCreateInstance(modalEl);
        }

        document.getElementById('btnExportarTabActivo')?.addEventListener('click', exportarTabActivo);
        document.getElementById('btnAplicarFiltros')?.addEventListener('click', cargarDatos);
        document.getElementById('btnRefrescarTodo')?.addEventListener('click', () => {
            cargarDatos();
            if (document.getElementById('tab-logs')?.classList.contains('active')) {
                cargarLogs();
            }
        });
        document.getElementById('filtroGpsCompany')?.addEventListener('change', cargarDatos);
        document.getElementById('filtroEstado')?.addEventListener('change', cargarDatos);
        document.getElementById('filtroBusqueda')?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') cargarDatos();
        });

        document.getElementById('btnLimpiarCooldown')?.addEventListener('click', limpiarCooldown);
        document.getElementById('btnCargarLogs')?.addEventListener('click', cargarLogs);
        document.getElementById('tab-logs-btn')?.addEventListener('shown.bs.tab', cargarLogs);
        document.getElementById('logFiltroTexto')?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') cargarLogs();
        });

        document.getElementById('btnReintentarPrueba')?.addEventListener('click', ejecutarPruebaConexion);
        document.getElementById('btnCopiarDiagJson')?.addEventListener('click', () => {
            navigator.clipboard?.writeText(ultimoJsonTexto);
        });

        document.addEventListener('click', (e) => {
            const btn = e.target.closest('.btn-probar-gps');
            if (!btn) return;
            pruebaActual = {
                origen: btn.dataset.origen,
                id: btn.dataset.id,
            };
            document.getElementById('diagTitulo').textContent = btn.dataset.titulo || 'Prueba GPS';
            document.getElementById('diagSubtitulo').textContent = btn.dataset.subtitulo || '';
            const chk = document.getElementById('chkForzarRefresh');
            if (chk) chk.checked = false;

            if (modalInstancia) modalInstancia.show();
            ejecutarPruebaConexion();
        });

        cargarDatos();
    });
})();
