@extends('layouts.app')

@section('template_title', 'Administrar Movimientos Bancarios')

@section('content')
    <div class="container-fluid py-3">
        {{-- Encabezado --}}
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h4 class="mb-0 fw-bold">
                    <i class="fa fa-shield-alt text-danger me-2"></i>Administración de Movimientos Bancarios
                </h4>
                <small class="text-muted">
                    Control exclusivo de Administrador para consultar y eliminar con auditoría (<code>activity_log</code>) movimientos de tipo <strong>manual</strong> o <strong>ajuste</strong> junto con su póliza contable.
                </small>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('index.bancosv2') }}" class="btn btn-sm btn-outline-secondary mb-0">
                    <i class="fa fa-arrow-left me-1"></i> Volver a Bancos
                </a>
            </div>
        </div>

        {{-- Alerta informativa de seguridad --}}
        <div class="alert alert-warning py-2 px-3 mb-3 d-flex align-items-center gap-2 text-xs">
            <i class="fa fa-lock fs-5"></i>
            <div>
                <strong>Protección de integridad:</strong> Solo se permite eliminar movimientos con origen <code>manual</code> o <code>ajuste</code> sin vínculos a procesos del sistema (CxC, CxP, Gastos, Liquidaciones, Anticipos o Transferencias). Toda eliminación borra también su póliza/asientos contables y queda registrada con motivo obligatorio en <code>activity_log</code>.
            </div>
        </div>

        {{-- KPIs --}}
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body py-2 px-3">
                        <p class="text-xs text-uppercase text-muted fw-bold mb-1">Movimientos Encontrados</p>
                        <h4 class="mb-0 fw-bold" id="kpiTotalMovs">—</h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body py-2 px-3">
                        <p class="text-xs text-uppercase text-muted fw-bold mb-1">Eliminables (Manual / Ajuste)</p>
                        <h4 class="mb-0 fw-bold text-danger" id="kpiEliminables">—</h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card shadow-sm h-100">
                    <div class="card-body py-2 px-3">
                        <p class="text-xs text-uppercase text-muted fw-bold mb-1">Protegidos (Sistema)</p>
                        <h4 class="mb-0 fw-bold text-secondary" id="kpiProtegidos">—</h4>
                    </div>
                </div>
            </div>
        </div>

        {{-- Control Multi-empresa de Saldo Negativo por Cuenta (SDD-042) --}}
        <div class="card shadow-sm mb-3">
            <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h6 class="mb-0 fw-bold">
                        <i class="fa fa-university text-primary me-1"></i>Permiso de Saldo Negativo por Cuenta (Multi-empresa)
                    </h6>
                    <small class="text-muted">Activa o desactiva el sobregiro controlado cuenta por cuenta (sincronizado con el filtro de Empresa).</small>
                </div>
                <button class="btn btn-xs btn-outline-primary mb-0" type="button" data-bs-toggle="collapse" data-bs-target="#collapseCuentasNegativo">
                    <i class="fa fa-sliders-h me-1"></i> Mostrar / Ocultar cuentas
                </button>
            </div>
            <div class="collapse show" id="collapseCuentasNegativo">
                <div class="card-body py-2 px-3">
                    <div class="table-responsive" style="max-height: 240px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0" style="font-size: 12px;">
                            <thead class="table-light" style="position: sticky; top: 0; z-index: 1;">
                                <tr>
                                    <th>Empresa</th>
                                    <th>Cuenta Bancaria</th>
                                    <th class="text-center" style="width: 110px;">Estado</th>
                                    <th class="text-center" style="width: 180px;">Permitir Saldo Negativo</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyCuentasSaldoNegativo"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- Filtros y Tabla --}}
        <div class="card shadow-sm">
            <div class="card-header pb-3">
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label for="filtroEmpresa" class="form-label text-xs fw-bold mb-1">Empresa</label>
                        <select id="filtroEmpresa" class="form-select form-select-sm">
                            <option value="all">Todas las empresas</option>
                            @foreach ($empresas as $emp)
                                <option value="{{ $emp['id'] }}" {{ (int) $emp['id'] === (int) $empresaActualId ? 'selected' : '' }}>
                                    {{ $emp['nombre'] }}{{ $emp['estatus'] === 0 ? ' (Inactiva)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="filtroCuenta" class="form-label text-xs fw-bold mb-1">Cuenta Bancaria (opcional)</label>
                        <select id="filtroCuenta" class="form-select form-select-sm">
                            <option value="">Todas las cuentas</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="filtroFechaInicio" class="form-label text-xs fw-bold mb-1">Desde</label>
                        <input type="date" id="filtroFechaInicio" class="form-control form-control-sm"
                            value="{{ now()->subDays(30)->format('Y-m-d') }}">
                    </div>
                    <div class="col-md-2">
                        <label for="filtroFechaFin" class="form-label text-xs fw-bold mb-1">Hasta</label>
                        <input type="date" id="filtroFechaFin" class="form-control form-control-sm"
                            value="{{ now()->format('Y-m-d') }}">
                    </div>
                    <div class="col-md-2">
                        <label for="filtroSoloEliminables" class="form-label text-xs fw-bold mb-1">Mostrar</label>
                        <select id="filtroSoloEliminables" class="form-select form-select-sm">
                            <option value="1" selected>Solo Manual / Ajuste</option>
                            <option value="0">Todos (incl. sistema)</option>
                        </select>
                    </div>
                    <div class="col-md-9">
                        <label for="filtroBusqueda" class="form-label text-xs fw-bold mb-1">Buscar</label>
                        <input type="text" id="filtroBusqueda" class="form-control form-control-sm"
                            placeholder="ID, concepto, referencia, cuenta bancaria, folio de póliza o empresa...">
                    </div>
                    <div class="col-md-3 d-grid">
                        <button type="button" id="btnConsultarMovs" class="btn btn-sm btn-dark mb-0">
                            <i class="fa fa-search me-1"></i> Consultar Movimientos
                        </button>
                    </div>
                </div>
            </div>

            <div class="card-body pt-2">
                <div class="table-responsive">
                    <table class="table table-hover table-sm align-middle mb-0" style="font-size: 0.82rem;">
                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>Empresa</th>
                                <th>Fecha</th>
                                <th>Cuenta Bancaria</th>
                                <th>Tipo</th>
                                <th class="text-end">Monto</th>
                                <th>Concepto</th>
                                <th>Origen</th>
                                <th>Póliza</th>
                                <th>Usuario</th>
                                <th class="text-end">Acción</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyAdminMovimientos">
                            <tr>
                                <td colspan="11" class="text-center py-4 text-muted">Cargando movimientos...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal de Vista Previa de Impacto y Confirmación de Eliminación --}}
    <div class="modal fade" id="modalImpactoEliminacion" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white py-2">
                    <h5 class="modal-title text-white fs-6 mb-0">
                        <i class="fa fa-exclamation-triangle me-2"></i>Confirmar Eliminación de Movimiento Bancario
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="impactoLoading" class="text-center py-4">
                        <div class="spinner-border text-danger" role="status"></div>
                        <p class="text-muted mt-2 mb-0">Analizando impacto bancario y contable...</p>
                    </div>

                    <div id="impactoContenido" class="d-none">
                        <div class="alert alert-danger py-2 px-3 mb-3 text-xs">
                            <strong>Se eliminarán permanentemente los siguientes registros:</strong>
                            <ul class="mb-0 mt-1" id="impactoResumenLista"></ul>
                            <div class="mt-1 fw-semibold" id="impactoEfectoSaldo"></div>
                        </div>

                        {{-- Detalle del movimiento --}}
                        <div class="card border shadow-none mb-3">
                            <div class="card-header bg-light py-2 fw-bold text-xs text-uppercase">
                                1. Movimiento Bancario a Eliminar
                            </div>
                            <div class="card-body py-2 px-3 text-xs" id="impactoMovimientoDetalle"></div>
                        </div>

                        {{-- Detalle de contabilidad / pólizas --}}
                        <div class="card border shadow-none mb-3">
                            <div class="card-header bg-light py-2 fw-bold text-xs text-uppercase">
                                2. Contabilidad Asociada (Pólizas y Asientos)
                            </div>
                            <div class="card-body py-2 px-3 text-xs" id="impactoPolizasDetalle"></div>
                        </div>

                        {{-- Motivo obligatorio --}}
                        <div class="mb-2">
                            <label for="txtMotivoEliminacion" class="form-label fw-bold text-xs">
                                Motivo de la eliminación <span class="text-danger">*</span> (se guardará en <code>activity_log</code>)
                            </label>
                            <textarea id="txtMotivoEliminacion" class="form-control form-control-sm" rows="3"
                                minlength="10" maxlength="500"
                                placeholder="Ej. Movimiento manual duplicado por error de captura en el monto..."></textarea>
                            <div class="d-flex justify-content-between mt-1">
                                <small class="text-muted text-xs">Mínimo 10 caracteres requeridos.</small>
                                <small class="text-muted text-xs" id="contadorMotivo">0 / 500</small>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary mb-0" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" id="btnConfirmarEliminacion" class="btn btn-sm btn-danger mb-0" disabled>
                        <i class="fa fa-trash-alt me-1"></i> Eliminar definitivamente y auditar
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('custom-javascript')
    <script>
        (function () {
            const TODAS_LAS_CUENTAS = @json($cuentas);
            const ROUTES = {
                data: @json(route('bancos.admin.movimientos.data')),
                impactoBase: @json(url('/bancos/admin-movimientos')),
                csrf: @json(csrf_token()),
            };

            let movIdSeleccionado = null;
            let modalInstancia = null;

            function esc(str) {
                return String(str ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;');
            }

            function fmtMoney(val) {
                const n = Number(val || 0);
                return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function poblarCuentasPorEmpresa() {
                const empVal = document.getElementById('filtroEmpresa')?.value || 'all';
                const selCuenta = document.getElementById('filtroCuenta');
                if (!selCuenta) return;

                const previa = selCuenta.value;
                const filtradas = empVal === 'all'
                    ? TODAS_LAS_CUENTAS
                    : TODAS_LAS_CUENTAS.filter((c) => String(c.id_empresa) === String(empVal));

                selCuenta.innerHTML = '<option value="">Todas las cuentas</option>' + filtradas.map((c) => {
                    const pref = empVal === 'all' ? `[${c.empresa}] ` : '';
                    return `<option value="${c.id}">${esc(pref + c.label)}</option>`;
                }).join('');

                if (filtradas.some((c) => String(c.id) === String(previa))) {
                    selCuenta.value = previa;
                }
            }

            async function cargarMovimientos() {
                const tbody = document.getElementById('tbodyAdminMovimientos');
                if (tbody) {
                    tbody.innerHTML = '<tr><td colspan="11" class="text-center py-4 text-muted">Consultando movimientos...</td></tr>';
                }

                const params = new URLSearchParams({
                    empresa_id: document.getElementById('filtroEmpresa')?.value || 'all',
                    cuenta_bancaria_id: document.getElementById('filtroCuenta')?.value || '',
                    fecha_inicio: document.getElementById('filtroFechaInicio')?.value || '',
                    fecha_fin: document.getElementById('filtroFechaFin')?.value || '',
                    solo_eliminables: document.getElementById('filtroSoloEliminables')?.value || '1',
                    q: document.getElementById('filtroBusqueda')?.value || '',
                });

                try {
                    const resp = await fetch(`${ROUTES.data}?${params.toString()}`, {
                        headers: { Accept: 'application/json' },
                    });
                    const data = await resp.json();

                    document.getElementById('kpiTotalMovs').textContent = data.kpis?.total ?? 0;
                    document.getElementById('kpiEliminables').textContent = data.kpis?.eliminables ?? 0;
                    document.getElementById('kpiProtegidos').textContent = data.kpis?.protegidos ?? 0;

                    renderTabla(data.movimientos || []);
                } catch (err) {
                    if (tbody) {
                        tbody.innerHTML = `<tr><td colspan="11" class="text-center py-4 text-danger">Error al cargar movimientos: ${esc(err.message)}</td></tr>`;
                    }
                }
            }

            function renderTabla(rows) {
                const tbody = document.getElementById('tbodyAdminMovimientos');
                if (!rows.length) {
                    tbody.innerHTML = '<tr><td colspan="11" class="text-center py-4 text-muted">No se encontraron movimientos con los filtros seleccionados.</td></tr>';
                    return;
                }

                tbody.innerHTML = rows.map((m) => {
                    const tipoBadge = m.tipo === 'abono'
                        ? '<span class="badge bg-success">Abono</span>'
                        : '<span class="badge bg-danger">Cargo</span>';

                    const origenBadge = m.eliminable
                        ? `<span class="badge bg-warning text-dark">${esc(m.origen)}</span>`
                        : `<span class="badge bg-secondary">${esc(m.origen || 'sistema')}</span>`;

                    const polizaHtml = m.poliza_folio
                        ? `<code>${esc(m.poliza_folio)}</code>`
                        : (m.poliza_id ? `<code>#${m.poliza_id}</code>` : '<span class="text-muted">Sin póliza</span>');

                    const accionHtml = m.eliminable
                        ? `<button type="button" class="btn btn-xs btn-outline-danger mb-0 btn-abrir-impacto" data-id="${m.id}">
                                <i class="fa fa-trash-alt me-1"></i> Eliminar
                           </button>`
                        : `<span class="badge bg-light text-muted border" title="${esc(m.motivo_bloqueo || 'Proceso de sistema')}">
                                <i class="fa fa-lock me-1"></i> Protegido
                           </span>`;

                    return `
                        <tr>
                            <td><code>#${m.id}</code></td>
                            <td class="text-xs fw-semibold">${esc(m.empresa)}</td>
                            <td class="text-nowrap">${esc(m.fecha)}</td>
                            <td class="text-xs">${esc(m.cuenta_label)}</td>
                            <td>${tipoBadge}</td>
                            <td class="text-end fw-bold text-nowrap">${fmtMoney(m.monto)}</td>
                            <td style="max-width: 240px;">${esc(m.concepto)}${m.referencia ? '<br><small class="text-muted">Ref: ' + esc(m.referencia) + '</small>' : ''}</td>
                            <td>${origenBadge}</td>
                            <td>${polizaHtml}</td>
                            <td class="text-xs text-muted">${esc(m.usuario)}</td>
                            <td class="text-end text-nowrap">${accionHtml}</td>
                        </tr>
                    `;
                }).join('');
            }

            async function abrirModalImpacto(id) {
                movIdSeleccionado = id;
                const loading = document.getElementById('impactoLoading');
                const contenido = document.getElementById('impactoContenido');
                const txtMotivo = document.getElementById('txtMotivoEliminacion');
                const btnConfirmar = document.getElementById('btnConfirmarEliminacion');

                loading.classList.remove('d-none');
                contenido.classList.add('d-none');
                txtMotivo.value = '';
                document.getElementById('contadorMotivo').textContent = '0 / 500';
                btnConfirmar.disabled = true;

                if (modalInstancia) modalInstancia.show();

                try {
                    const resp = await fetch(`${ROUTES.impactoBase}/${id}/impacto`, {
                        headers: { Accept: 'application/json' },
                    });
                    const data = await resp.json();

                    if (!resp.ok) {
                        if (modalInstancia) modalInstancia.hide();
                        const msg = data.message || (data.errors?.movimiento?.[0]) || 'Este movimiento no puede eliminarse.';
                        if (window.Swal) Swal.fire('Movimiento protegido', msg, 'warning');
                        return;
                    }

                    const res = data.resumen_borrado || {};
                    document.getElementById('impactoResumenLista').innerHTML = `
                        <li><strong>${res.movimientos_bancarios ?? 1}</strong> movimiento bancario en <code>cat_bancos_cuentas_movimientos</code></li>
                        <li><strong>${res.polizas_contables ?? 0}</strong> póliza(s) contable(s) en <code>polizas</code></li>
                        <li><strong>${res.asientos_contables ?? 0}</strong> asiento(s) contable(s) en <code>poliza_movimientos</code></li>
                    `;
                    document.getElementById('impactoEfectoSaldo').textContent = data.movimiento?.efecto_saldo || '';

                    const m = data.movimiento || {};
                    document.getElementById('impactoMovimientoDetalle').innerHTML = `
                        <div class="row g-2">
                            <div class="col-md-4"><strong>ID:</strong> #${esc(m.id)}</div>
                            <div class="col-md-4"><strong>Empresa:</strong> ${esc(m.empresa)}</div>
                            <div class="col-md-4"><strong>Fecha:</strong> ${esc(m.fecha)}</div>
                            <div class="col-md-6"><strong>Cuenta:</strong> ${esc(m.cuenta_label)}</div>
                            <div class="col-md-3"><strong>Tipo / Origen:</strong> ${esc(m.tipo)} / ${esc(m.origen)}</div>
                            <div class="col-md-3"><strong>Monto:</strong> <span class="fw-bold text-danger">${fmtMoney(m.monto)}</span></div>
                            <div class="col-12"><strong>Concepto:</strong> ${esc(m.concepto)}</div>
                        </div>
                    `;

                    const polizas = data.polizas || [];
                    const polBox = document.getElementById('impactoPolizasDetalle');
                    if (!polizas.length) {
                        polBox.innerHTML = '<span class="text-muted">Este movimiento no tiene póliza contable asociada. Solo se eliminará el registro bancario.</span>';
                    } else {
                        polBox.innerHTML = polizas.map((pol) => `
                            <div class="mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span><strong>Póliza ${esc(pol.folio)}</strong> (${esc(pol.tipo)}) · Fecha: ${esc(pol.fecha)}</span>
                                    <span>Debe: <strong>${fmtMoney(pol.total_debe)}</strong> | Haber: <strong>${fmtMoney(pol.total_haber)}</strong></span>
                                </div>
                                <table class="table table-bordered table-sm mb-0" style="font-size: 0.75rem;">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Código</th>
                                            <th>Cuenta Contable</th>
                                            <th class="text-end">Debe</th>
                                            <th class="text-end">Haber</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${(pol.asientos || []).map((a) => `
                                            <tr>
                                                <td><code>${esc(a.codigo)}</code></td>
                                                <td>${esc(a.cuenta)}</td>
                                                <td class="text-end">${fmtMoney(a.debe)}</td>
                                                <td class="text-end">${fmtMoney(a.haber)}</td>
                                            </tr>
                                        `).join('')}
                                    </tbody>
                                </table>
                            </div>
                        `).join('');
                    }

                    loading.classList.add('d-none');
                    contenido.classList.remove('d-none');
                } catch (err) {
                    if (modalInstancia) modalInstancia.hide();
                    if (window.Swal) Swal.fire('Error', 'No se pudo consultar el impacto del movimiento.', 'error');
                }
            }

            async function ejecutarEliminacion() {
                if (!movIdSeleccionado) return;
                const motivo = (document.getElementById('txtMotivoEliminacion')?.value || '').trim();
                if (motivo.length < 10) return;

                const btn = document.getElementById('btnConfirmarEliminacion');
                btn.disabled = true;

                try {
                    const resp = await fetch(`${ROUTES.impactoBase}/${movIdSeleccionado}`, {
                        method: 'DELETE',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': ROUTES.csrf,
                        },
                        body: JSON.stringify({ motivo }),
                    });
                    const data = await resp.json();

                    if (!resp.ok) {
                        const msg = data.message || (data.errors?.motivo?.[0]) || (data.errors?.movimiento?.[0]) || 'No se pudo eliminar el movimiento.';
                        if (window.Swal) Swal.fire('No se eliminó', msg, 'error');
                        btn.disabled = false;
                        return;
                    }

                    if (modalInstancia) modalInstancia.hide();
                    if (window.Swal) {
                        Swal.fire('Eliminado y auditado', data.message || 'Movimiento eliminado correctamente.', 'success');
                    }
                    cargarMovimientos();
                } catch (err) {
                    if (window.Swal) Swal.fire('Error', 'Ocurrió un error de red al eliminar.', 'error');
                    btn.disabled = false;
                }
            }

            document.addEventListener('DOMContentLoaded', () => {
                const modalEl = document.getElementById('modalImpactoEliminacion');
                if (modalEl && window.bootstrap) {
                    modalInstancia = bootstrap.Modal.getOrCreateInstance(modalEl);
                }

                poblarCuentasPorEmpresa();
                renderTablaCuentasSaldoNegativo();

                document.getElementById('filtroEmpresa')?.addEventListener('change', () => {
                    poblarCuentasPorEmpresa();
                    renderTablaCuentasSaldoNegativo();
                    cargarMovimientos();
                });
                document.getElementById('filtroCuenta')?.addEventListener('change', cargarMovimientos);
                document.getElementById('filtroSoloEliminables')?.addEventListener('change', cargarMovimientos);
                document.getElementById('btnConsultarMovs')?.addEventListener('click', cargarMovimientos);
                document.getElementById('filtroBusqueda')?.addEventListener('keydown', (e) => {
                    if (e.key === 'Enter') cargarMovimientos();
                });

                document.getElementById('txtMotivoEliminacion')?.addEventListener('input', (e) => {
                    const len = e.target.value.trim().length;
                    document.getElementById('contadorMotivo').textContent = `${e.target.value.length} / 500`;
                    document.getElementById('btnConfirmarEliminacion').disabled = len < 10;
                });

                document.getElementById('btnConfirmarEliminacion')?.addEventListener('click', ejecutarEliminacion);

                document.addEventListener('click', (e) => {
                    const btn = e.target.closest('.btn-abrir-impacto');
                    if (!btn) return;
                    abrirModalImpacto(btn.dataset.id);
                });

                document.addEventListener('change', async (e) => {
                    const sw = e.target.closest('.switch-saldo-negativo-cuenta');
                    if (!sw) return;

                    const cuentaId = parseInt(sw.dataset.id, 10);
                    const nuevoValor = sw.checked;
                    sw.disabled = true;

                    try {
                        const resp = await fetch(`{{ url('/bancos/admin-movimientos/cuentas') }}/${cuentaId}/saldo-negativo`, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                            },
                            body: JSON.stringify({ permite_saldo_negativo: nuevoValor }),
                        });
                        const data = await resp.json();
                        if (!resp.ok || !data.ok) {
                            sw.checked = !nuevoValor;
                            if (window.Swal) Swal.fire('Error', data.message || 'No se pudo actualizar el permiso.', 'error');
                        } else {
                            const ref = TODAS_LAS_CUENTAS.find(c => parseInt(c.id, 10) === cuentaId);
                            if (ref) ref.permite_saldo_negativo = nuevoValor;
                            if (window.Swal) {
                                Swal.fire({
                                    toast: true,
                                    position: 'top-end',
                                    icon: 'success',
                                    title: data.message,
                                    showConfirmButton: false,
                                    timer: 2200,
                                });
                            }
                        }
                    } catch (err) {
                        sw.checked = !nuevoValor;
                        if (window.Swal) Swal.fire('Error', 'Error de red al actualizar la cuenta.', 'error');
                    } finally {
                        sw.disabled = false;
                    }
                });

                cargarMovimientos();
            });

            function renderTablaCuentasSaldoNegativo() {
                const tbody = document.getElementById('tbodyCuentasSaldoNegativo');
                if (!tbody) return;
                const empVal = document.getElementById('filtroEmpresa')?.value || 'all';
                const filtradas = empVal === 'all'
                    ? TODAS_LAS_CUENTAS
                    : TODAS_LAS_CUENTAS.filter(c => String(c.id_empresa) === String(empVal));

                if (!filtradas.length) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">No hay cuentas bancarias para la empresa seleccionada.</td></tr>';
                    return;
                }

                tbody.innerHTML = filtradas.map(c => `
                    <tr>
                        <td class="fw-semibold">${String(c.empresa || '').replace(/</g, '&lt;')}</td>
                        <td>${String(c.label || '').replace(/</g, '&lt;')}</td>
                        <td class="text-center">
                            ${c.estado === 1 ? '<span class="badge bg-success">Activa</span>' : '<span class="badge bg-secondary">Inactiva</span>'}
                        </td>
                        <td class="text-center">
                            <div class="form-check form-switch d-inline-flex align-items-center justify-content-center mb-0">
                                <input class="form-check-input switch-saldo-negativo-cuenta" type="checkbox"
                                    data-id="${c.id}" ${c.permite_saldo_negativo ? 'checked' : ''}
                                    style="cursor: pointer;">
                            </div>
                        </td>
                    </tr>
                `).join('');
            }
        })();
    </script>
@endpush
