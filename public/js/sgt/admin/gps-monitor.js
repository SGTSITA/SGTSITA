(function () {
    const routes = window.GPS_ADMIN_ROUTES || {};
    let pruebaActual = null;
    let ultimoJsonTexto = '{}';
    let modalInstancia = null;
    let ultimosGlobales = [];
    let ultimosEquipos = [];
    let ultimosLogs = [];
    let ultimasPosicionesPush = [];
    let ultimosEventosPush = [];
    let pushConfigActual = null;
    let pushTokenVisible = false;
    let pushTokenPlanoTemp = '';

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
            return;
        }

        const tabPushActivo = document.getElementById('tab-push')?.classList.contains('active');
        if (tabPushActivo) {
            if (ultimasPosicionesPush.length) {
                const headers = [
                    'IMEI',
                    'Equipo',
                    'Placas',
                    'Empresa',
                    'Lat',
                    'Lng',
                    'Velocidad (km/h)',
                    'Tipo Fix',
                    'Voltaje',
                    'Batería %',
                    'ACC',
                    'Última Posición',
                    'Último Heartbeat',
                    'Estado',
                ];
                const filas = ultimasPosicionesPush.map((p) => [
                    csvCell(p.imei, true),
                    csvCell(p.id_equipo),
                    csvCell(p.placas),
                    csvCell(p.empresa),
                    csvCell(p.lat ?? ''),
                    csvCell(p.lng ?? ''),
                    csvCell(p.speed ?? ''),
                    csvCell(p.position_type),
                    csvCell(p.external_voltage ?? ''),
                    csvCell(p.battery_capacity ?? ''),
                    csvCell(p.acc_status === null ? '-' : (p.acc_status ? 'ON' : 'OFF')),
                    csvCell(p.event_time_iso),
                    csvCell(p.heartbeat_iso),
                    csvCell(p.fresco ? 'Fresco' : 'Expirado'),
                ].join(','));
                const csv = '\uFEFF' + [headers.map((h) => csvCell(h)).join(','), ...filas].join('\r\n');
                descargarArchivo(csv, `gps_http_push_posiciones_${ts}.csv`, 'text/csv;charset=utf-8;');
                return;
            }

            if (ultimosEventosPush.length) {
                const headers = ['Fecha', 'Tipo', 'IMEI', 'Alarma', 'Geocerca', 'IP Origen', 'HTTP', 'Detalle'];
                const filas = ultimosEventosPush.map((ev) => [
                    csvCell(ev.created_at),
                    csvCell(ev.data_type),
                    csvCell(ev.imei, true),
                    csvCell(ev.alarm_code),
                    csvCell(ev.fence_name),
                    csvCell(ev.source_ip),
                    csvCell(ev.http_status),
                    csvCell(ev.status_detail),
                ].join(','));
                const csv = '\uFEFF' + [headers.map((h) => csvCell(h)).join(','), ...filas].join('\r\n');
                descargarArchivo(csv, `gps_http_push_eventos_${ts}.csv`, 'text/csv;charset=utf-8;');
                return;
            }

            notificarSinDatos('No hay posiciones ni eventos HTTP Push cargados para exportar.');
        }
    }

    async function cargarResumenPush() {
        if (!routes.pushResumen) return;
        const params = new URLSearchParams({
            q: document.getElementById('pushFiltroBusqueda')?.value || '',
            tipo_evento: document.getElementById('pushFiltroTipoEvento')?.value || '',
        });

        try {
            const resp = await fetch(`${routes.pushResumen}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await resp.json();
            pushConfigActual = data.config || {};
            renderPushConfig(pushConfigActual);
            renderPushKpis(data.kpis || {}, pushConfigActual);
            renderPushPosiciones(data.posiciones || []);
            renderPushEventos(data.eventos || []);
        } catch (err) {
            console.error('Error cargando resumen HTTP Push:', err);
        }
    }

    function renderPushConfig(cfg) {
        const setVal = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.value = val ?? '';
        };
        const setChk = (id, val) => {
            const el = document.getElementById(id);
            if (el) el.checked = Boolean(val);
        };

        setVal('pushWebhookUrl', cfg.webhook_url || '');
        setVal('pushHeaderName', cfg.header_name || 'accessToken');
        setVal('pushFreshnessTtl', cfg.freshness_ttl_minutes ?? 15);
        setVal('pushRetentionDays', cfg.retention_days ?? 15);
        setVal('pushAllowedIps', Array.isArray(cfg.allowed_ips) ? cfg.allowed_ips.join(', ') : '');

        setChk('pushEnabled', cfg.enabled);
        setChk('pushFallbackRest', cfg.fallback_rest_enabled);
        setChk('pushEnforceIp', cfg.enforce_ip_whitelist);

        const types = Array.isArray(cfg.accepted_data_types) ? cfg.accepted_data_types : ['gps', 'heartbeat', 'alarm'];
        document.querySelectorAll('.push-dtype-chk').forEach((chk) => {
            chk.checked = types.includes(chk.value);
        });

        const tokenInput = document.getElementById('pushTokenDisplay');
        if (tokenInput) {
            if (pushTokenVisible && pushTokenPlanoTemp) {
                tokenInput.value = pushTokenPlanoTemp;
            } else {
                tokenInput.value = cfg.has_token ? (cfg.token_masked || '••••••••••••') : '';
            }
        }

        const origenEl = document.getElementById('pushTokenOrigenLabel');
        if (origenEl) {
            const mapOrigen = {
                bd: 'guardado cifrado en BD',
                env: 'desde .env (GLOBAL_GPS_PUSH_TOKEN)',
                sin_configurar: 'sin configurar',
            };
            origenEl.textContent = mapOrigen[cfg.token_origen] || cfg.token_origen || '';
        }

        const badgeTab = document.getElementById('badgePushEstado');
        if (badgeTab) {
            badgeTab.className = cfg.enabled ? 'badge bg-success ms-1' : 'badge bg-secondary ms-1';
            badgeTab.textContent = cfg.enabled ? 'Activo' : 'Inactivo';
        }
    }

    function renderPushKpis(kpis, cfg) {
        const estadoBadge = document.getElementById('pushKpiEstadoBadge');
        if (estadoBadge) {
            if (cfg.enabled) {
                estadoBadge.className = 'badge bg-success';
                estadoBadge.textContent = cfg.fallback_rest_enabled ? 'Push-First + Fallback REST' : 'Solo HTTP Push';
            } else {
                estadoBadge.className = 'badge bg-secondary';
                estadoBadge.textContent = 'Receptor listo (Push-First apagado)';
            }
        }
        const ult = document.getElementById('pushKpiUltimoPaquete');
        if (ult) {
            ult.textContent = cfg.last_received_at
                ? `Último: ${cfg.last_received_hace} (${cfg.last_data_type} · ${cfg.last_received_ip})`
                : 'Último paquete: sin recepción aún';
        }

        const setText = (id, text) => {
            const el = document.getElementById(id);
            if (el) el.textContent = text;
        };
        setText('pushKpiImeis', kpis.total_imeis ?? 0);
        setText('pushKpiImeisFrescos', `Frescos (en TTL): ${kpis.imeis_frescos ?? 0}`);
        setText('pushKpiGps24h', `${kpis.gps_24h ?? 0} GPS`);
        setText('pushKpiHb24h', `Heartbeat: ${kpis.heartbeat_24h ?? 0}`);
        setText('pushKpiAlarmas24h', kpis.alarmas_24h ?? 0);
        setText('pushKpiRechazos24h', kpis.rechazos_24h ?? 0);
        setText('pushKpiQueueDriver', `Cola: ${cfg.queue_connection || 'sync'}`);
    }

    function renderPushPosiciones(rows) {
        ultimasPosicionesPush = Array.isArray(rows) ? rows : [];
        const tbody = document.getElementById('tbodyPushPosiciones');
        if (!tbody) return;

        if (!ultimasPosicionesPush.length) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center py-3 text-muted">Aún no se han recibido posiciones HTTP Push.</td></tr>';
            return;
        }

        tbody.innerHTML = ultimasPosicionesPush.map((p) => {
            const coordsHtml = (p.lat !== null && p.lng !== null)
                ? `<a href="https://www.google.com/maps?q=${encodeURIComponent(p.lat + ',' + p.lng)}" target="_blank" rel="noopener" class="text-primary text-xs">${esc(p.lat.toFixed(5))}, ${esc(p.lng.toFixed(5))}</a> <span class="badge bg-light text-dark border">${esc(p.position_type)}</span>`
                : '<span class="text-muted text-xs">Solo heartbeat</span>';

            const tele = [];
            if (p.external_voltage !== null) tele.push(`${p.external_voltage}V`);
            if (p.battery_capacity !== null) tele.push(`Bat ${p.battery_capacity}%`);
            if (p.acc_status !== null) tele.push(`ACC ${p.acc_status ? 'ON' : 'OFF'}`);

            const estadoBadge = p.fresco
                ? '<span class="badge bg-success">Fresco</span>'
                : '<span class="badge bg-secondary">Expirado</span>';

            return `
                <tr>
                    <td><code>${esc(p.imei)}</code></td>
                    <td class="fw-semibold">${esc(p.id_equipo)} <small class="text-muted">${esc(p.placas)}</small></td>
                    <td class="text-xs">${esc(p.empresa)}</td>
                    <td>${coordsHtml}</td>
                    <td>${p.speed !== null ? esc(p.speed) + ' km/h' : '-'}</td>
                    <td class="text-xs">${esc(tele.join(' · ') || '-')}</td>
                    <td class="text-xs text-muted">${esc(p.event_time_iso)}</td>
                    <td class="text-xs text-muted">${esc(p.heartbeat_iso)}</td>
                    <td>${estadoBadge}</td>
                </tr>
            `;
        }).join('');
    }

    function renderPushEventos(rows) {
        ultimosEventosPush = Array.isArray(rows) ? rows : [];
        const tbody = document.getElementById('tbodyPushEventos');
        if (!tbody) return;

        if (!ultimosEventosPush.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center py-3 text-muted">Sin alarmas ni rechazos recientes.</td></tr>';
            return;
        }

        tbody.innerHTML = ultimosEventosPush.map((ev) => {
            const tipoBadge = ev.data_type === 'rejected'
                ? '<span class="badge bg-danger">RECHAZADO</span>'
                : `<span class="badge bg-warning text-dark">${esc(ev.data_type.toUpperCase())}</span>`;

            const alarmaInfo = ev.alarm_code && ev.alarm_code !== '-'
                ? `<code>${esc(ev.alarm_code)}</code>${ev.fence_name && ev.fence_name !== '-' ? ' · ' + esc(ev.fence_name) : ''}`
                : '-';

            return `
                <tr>
                    <td class="text-xs text-muted">${esc(ev.created_at)}</td>
                    <td>${tipoBadge}</td>
                    <td><code>${esc(ev.imei)}</code></td>
                    <td class="text-xs">${alarmaInfo}</td>
                    <td class="text-xs"><code>${esc(ev.source_ip)}</code></td>
                    <td><span class="badge ${ev.http_status >= 400 ? 'bg-danger' : 'bg-success'}">${esc(ev.http_status)}</span></td>
                    <td class="text-xs">${esc(ev.status_detail)}</td>
                </tr>
            `;
        }).join('');
    }

    async function guardarPushConfig() {
        const types = Array.from(document.querySelectorAll('.push-dtype-chk:checked')).map((c) => c.value);
        const payload = {
            enabled: Boolean(document.getElementById('pushEnabled')?.checked),
            fallback_rest_enabled: Boolean(document.getElementById('pushFallbackRest')?.checked),
            header_name: (document.getElementById('pushHeaderName')?.value || 'accessToken').trim(),
            enforce_ip_whitelist: Boolean(document.getElementById('pushEnforceIp')?.checked),
            allowed_ips: document.getElementById('pushAllowedIps')?.value || '',
            accepted_data_types: types.length ? types : ['gps'],
            freshness_ttl_minutes: Number(document.getElementById('pushFreshnessTtl')?.value || 15),
            retention_days: Number(document.getElementById('pushRetentionDays')?.value || 15),
        };

        try {
            const resp = await fetch(routes.pushConfig, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': routes.csrf,
                },
                body: JSON.stringify(payload),
            });
            const data = await resp.json();
            if (!resp.ok) {
                const msg = data.message || 'Error al guardar configuración.';
                if (window.Swal) Swal.fire('Error', msg, 'error');
                return;
            }
            if (window.Swal) Swal.fire('Guardado', data.message || 'Configuración actualizada.', 'success');
            cargarResumenPush();
        } catch (err) {
            console.error(err);
        }
    }

    async function rotarPushToken() {
        if (window.Swal) {
            const conf = await Swal.fire({
                title: '¿Generar nuevo token permanente?',
                text: 'Si Global Móvil ya tenía configurado un token anterior, deberás entregarles el nuevo token para mantener el Push activo.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Sí, generar',
                cancelButtonText: 'Cancelar',
            });
            if (!conf.isConfirmed) return;
        }

        try {
            const resp = await fetch(routes.pushRotarToken, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': routes.csrf,
                },
            });
            const data = await resp.json();
            if (data.success && data.token) {
                pushTokenPlanoTemp = data.token;
                pushTokenVisible = true;
                const el = document.getElementById('pushTokenDisplay');
                if (el) el.value = data.token;
                if (window.Swal) {
                    Swal.fire('Token generado', 'El nuevo token permanente se guardó cifrado y ya está visible para copiarlo.', 'success');
                }
                cargarResumenPush();
            }
        } catch (err) {
            console.error(err);
        }
    }

    async function toggleRevelarPushToken() {
        const input = document.getElementById('pushTokenDisplay');
        if (!input) return;

        if (pushTokenVisible) {
            pushTokenVisible = false;
            pushTokenPlanoTemp = '';
            input.value = pushConfigActual?.has_token ? (pushConfigActual.token_masked || '••••••••••••') : '';
            return;
        }

        try {
            const resp = await fetch(routes.pushRevelarToken, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': routes.csrf,
                },
            });
            const data = await resp.json();
            if (!data.success || !data.token) {
                if (window.Swal) Swal.fire('Sin token', data.message || 'Genera un token primero.', 'info');
                return;
            }
            pushTokenPlanoTemp = data.token;
            pushTokenVisible = true;
            input.value = data.token;
        } catch (err) {
            console.error(err);
        }
    }

    async function copiarPushToken() {
        let token = pushTokenPlanoTemp;
        if (!token) {
            const resp = await fetch(routes.pushRevelarToken, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': routes.csrf,
                },
            });
            const data = await resp.json();
            if (!data.success || !data.token) {
                if (window.Swal) Swal.fire('Sin token', 'Primero genera un token permanente.', 'info');
                return;
            }
            token = data.token;
        }
        await navigator.clipboard?.writeText(token);
        if (window.Swal) Swal.fire('Copiado', 'Token permanente copiado al portapapeles.', 'success');
    }

    async function copiarFichaGlobalMovil() {
        const resp = await fetch(routes.pushRevelarToken, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': routes.csrf,
            },
        });
        const data = await resp.json();
        const token = data.token || '<GENERAR_TOKEN_EN_PANEL>';
        const header = data.header_name || document.getElementById('pushHeaderName')?.value || 'accessToken';
        const url = data.webhook_url || document.getElementById('pushWebhookUrl')?.value || '';
        const types = Array.from(document.querySelectorAll('.push-dtype-chk:checked')).map((c) => c.value).join(', ');

        const ficha = [
            'Datos técnicos para activar HTTP Push v1.1 (SGTSITA):',
            `- Endpoint URL (POST): ${url}`,
            `- Data types: ${types || 'gps, heartbeat, alarm'}`,
            `- Header de autenticación: ${header}`,
            `- Token permanente: ${token}`,
            '- Formato esperado: JSON array UTF-8, respuesta HTTP 200 {"code":0,"message":"success"}',
            '- IPs oficiales autorizadas: 163.53.170.38 (Test) / 119.13.102.160 (Producción)',
        ].join('\n');

        await navigator.clipboard?.writeText(ficha);
        if (window.Swal) Swal.fire('Ficha copiada', 'Lista para pegar y enviar al equipo técnico de Global Móvil.', 'success');
    }

    async function ejecutarSimulacionPush() {
        const btn = document.getElementById('btnSimularPush');
        const box = document.getElementById('simPushResultado');
        if (btn) btn.disabled = true;
        if (box) box.textContent = 'Ejecutando simulación HTTP Push v1.1...';

        try {
            const resp = await fetch(routes.pushSimular, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': routes.csrf,
                },
                body: JSON.stringify({
                    data_type: document.getElementById('simPushDataType')?.value || 'gps',
                    imei: (document.getElementById('simPushImei')?.value || '').trim(),
                    alarm_code: document.getElementById('simPushAlarmCode')?.value || null,
                }),
            });
            const data = await resp.json();
            if (box) box.textContent = JSON.stringify(data, null, 2);
            cargarResumenPush();
        } catch (err) {
            if (box) box.textContent = JSON.stringify({ error: err.message }, null, 2);
        } finally {
            if (btn) btn.disabled = false;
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
            if (document.getElementById('tab-push')?.classList.contains('active')) {
                cargarResumenPush();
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
        document.getElementById('tab-push-btn')?.addEventListener('shown.bs.tab', cargarResumenPush);
        document.getElementById('btnGuardarPushConfig')?.addEventListener('click', guardarPushConfig);
        document.getElementById('btnRotarPushToken')?.addEventListener('click', rotarPushToken);
        document.getElementById('btnRevelarPushToken')?.addEventListener('click', toggleRevelarPushToken);
        document.getElementById('btnCopiarPushToken')?.addEventListener('click', copiarPushToken);
        document.getElementById('btnCopiarFichaPush')?.addEventListener('click', copiarFichaGlobalMovil);
        document.getElementById('btnCopiarPushUrl')?.addEventListener('click', async () => {
            const url = document.getElementById('pushWebhookUrl')?.value || '';
            await navigator.clipboard?.writeText(url);
            if (window.Swal) Swal.fire('Copiado', 'URL del webhook copiada al portapapeles.', 'success');
        });
        document.getElementById('btnSimularPush')?.addEventListener('click', ejecutarSimulacionPush);
        document.getElementById('btnRefrescarPush')?.addEventListener('click', cargarResumenPush);
        document.getElementById('pushFiltroTipoEvento')?.addEventListener('change', cargarResumenPush);
        document.getElementById('pushFiltroBusqueda')?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') cargarResumenPush();
        });
        document.getElementById('simPushDataType')?.addEventListener('change', (e) => {
            const row = document.getElementById('simPushAlarmRow');
            if (row) row.classList.toggle('d-none', e.target.value !== 'alarm');
        });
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
        cargarResumenPush();
    });
})();
