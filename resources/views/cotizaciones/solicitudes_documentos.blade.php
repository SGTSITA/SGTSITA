@extends('layouts.app')

@section('template_title')
    Documentos — {{ $solicitud['contenedores'] }}
@endsection

@section('content')
    <div class="container-fluid py-3">
        {{-- Encabezado --}}
        <div class="card shadow-sm mb-3">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                <div>
                    <h5 class="mb-1 fw-bold">
                        <i class="fas fa-folder-open text-primary me-2"></i>
                        Documentos del Contenedor: <span class="text-primary">{{ $solicitud['contenedores'] }}</span>
                        @if ($solicitud['es_full'])
                            <span class="badge bg-info ms-1">FULL</span>
                        @endif
                    </h5>
                    <div class="text-muted small d-flex flex-wrap gap-3">
                        <span><strong>Cliente:</strong> {{ $solicitud['cliente'] }}</span>
                        <span><strong>Subcliente:</strong> {{ $solicitud['subcliente'] }}</span>
                        <span><strong>Ruta:</strong> {{ $solicitud['origen'] }} → {{ $solicitud['destino'] }}</span>
                        <span><strong>Peso contenedor:</strong> {{ is_numeric($solicitud['peso_total']) ? number_format((float) $solicitud['peso_total'], 2) . ' t' : ($solicitud['peso_total'] ?: '-') }}</span>
                        <span><strong>Estatus:</strong> <span class="badge bg-secondary">{{ $solicitud['estatus'] }}</span></span>
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <a href="{{ route('cotizaciones.entrantes') }}" class="btn btn-sm btn-outline-secondary mb-0">
                        <i class="fas fa-arrow-left me-1"></i> Volver a Solicitudes
                    </a>
                    @if (count($documentos) > 0)
                        <a href="{{ route('cotizaciones.solicitudes.documentos.zip', ['id' => $solicitud['id']]) }}"
                            class="btn btn-sm btn-success mb-0">
                            <i class="fas fa-file-archive me-1"></i> Descargar todo en ZIP ({{ count($documentos) }})
                        </a>
                    @else
                        <button type="button" class="btn btn-sm btn-success mb-0" disabled>
                            <i class="fas fa-file-archive me-1"></i> Descargar todo en ZIP (0)
                        </button>
                    @endif
                </div>
            </div>

            <div class="card-body">
                @if (count($documentos) === 0)
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-file-excel fa-3x mb-3 opacity-50"></i>
                        <h6 class="fw-bold">No hay documentos cargados para este contenedor</h6>
                        <p class="small mb-0">Cuando el cliente o el equipo cargue archivos, aparecerán listados aquí.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 90px;">Tipo</th>
                                    <th>Título / Folio</th>
                                    <th style="width: 210px;">Fecha</th>
                                    <th style="width: 110px;">Peso</th>
                                    <th class="text-end" style="width: 220px;">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($documentos as $doc)
                                    @php
                                        $badgeColor = match (true) {
                                            $doc['es_pdf'] => 'bg-danger',
                                            $doc['es_imagen'] => 'bg-info',
                                            $doc['tipo'] === 'XML' => 'bg-warning text-dark',
                                            default => 'bg-secondary',
                                        };
                                        $urlVer = route('cotizaciones.solicitudes.documentos.ver', [
                                            'id' => $solicitud['id'],
                                            'archivo' => $doc['nombre_archivo'],
                                            'folder' => $doc['folder_id'],
                                        ]);
                                        $urlDescargar = route('cotizaciones.solicitudes.documentos.descargar', [
                                            'id' => $solicitud['id'],
                                            'archivo' => $doc['nombre_archivo'],
                                            'folder' => $doc['folder_id'],
                                        ]);
                                    @endphp
                                    <tr>
                                        <td>
                                            <span class="badge {{ $badgeColor }} px-2 py-1">{{ $doc['tipo'] }}</span>
                                        </td>
                                        <td>
                                            <div class="fw-semibold text-dark">
                                                {{ $doc['titulo'] }}
                                                @if ($solicitud['es_full'])
                                                    <span class="badge bg-light text-dark border ms-1">{{ $doc['contenedor'] }}</span>
                                                @endif
                                            </div>
                                            <div class="small text-muted">
                                                @if (!empty($doc['folio']))
                                                    <span class="me-2"><strong>Folio:</strong> <code>{{ $doc['folio'] }}</code></span>
                                                @endif
                                                <span>{{ $doc['nombre_archivo'] }}</span>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="small fw-semibold">{{ $doc['fecha_letra'] }}</div>
                                            <div class="text-muted" style="font-size: 0.75rem;">{{ $doc['fecha'] }}</div>
                                        </td>
                                        <td class="text-nowrap fw-semibold">{{ $doc['peso'] }}</td>
                                        <td class="text-end text-nowrap">
                                            <button type="button"
                                                class="btn btn-xs btn-outline-primary mb-0 me-1 btn-ver-documento-grande"
                                                data-url-ver="{{ $urlVer }}"
                                                data-url-descargar="{{ $urlDescargar }}"
                                                data-titulo="{{ $doc['titulo'] }}{{ $doc['folio'] ? ' — Folio: ' . $doc['folio'] : '' }}"
                                                data-es-pdf="{{ $doc['es_pdf'] ? '1' : '0' }}"
                                                data-es-imagen="{{ $doc['es_imagen'] ? '1' : '0' }}">
                                                <i class="fas fa-expand me-1"></i> Ver en grande
                                            </button>
                                            <a href="{{ $urlDescargar }}" class="btn btn-xs btn-outline-success mb-0">
                                                <i class="fas fa-download me-1"></i> Descargar
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Modal Visor en Grande --}}
    <div class="modal fade" id="modalVisorDocumentoGrande" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-bold mb-0" id="visorDocTitulo">Documento</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-2 bg-dark bg-opacity-10 text-center" id="visorDocContenido"
                    style="min-height: 70vh; display: flex; align-items: center; justify-content: center;">
                </div>
                <div class="modal-footer py-2">
                    <a id="visorBtnNuevaPestana" href="#" target="_blank" rel="noopener"
                        class="btn btn-sm btn-outline-primary mb-0">
                        <i class="fas fa-external-link-alt me-1"></i> Abrir en nueva pestaña
                    </a>
                    <a id="visorBtnDescargar" href="#" class="btn btn-sm btn-success mb-0">
                        <i class="fas fa-download me-1"></i> Descargar
                    </a>
                    <button type="button" class="btn btn-sm btn-secondary mb-0" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('custom-javascript')
    <script>
        (function () {
            let modalVisor = null;

            document.addEventListener('DOMContentLoaded', function () {
                const modalEl = document.getElementById('modalVisorDocumentoGrande');
                if (modalEl && window.bootstrap) {
                    modalVisor = bootstrap.Modal.getOrCreateInstance(modalEl);
                    modalEl.addEventListener('hidden.bs.modal', function () {
                        const cont = document.getElementById('visorDocContenido');
                        if (cont) cont.innerHTML = '';
                    });
                }

                document.addEventListener('click', function (e) {
                    const btn = e.target.closest('.btn-ver-documento-grande');
                    if (!btn) return;

                    const urlVer = btn.dataset.urlVer || '#';
                    const urlDescargar = btn.dataset.urlDescargar || '#';
                    const titulo = btn.dataset.titulo || 'Documento';
                    const esPdf = btn.dataset.esPdf === '1';
                    const esImagen = btn.dataset.esImagen === '1';

                    document.getElementById('visorDocTitulo').textContent = titulo;
                    document.getElementById('visorBtnNuevaPestana').href = urlVer;
                    document.getElementById('visorBtnDescargar').href = urlDescargar;

                    const cont = document.getElementById('visorDocContenido');
                    if (esPdf) {
                        cont.innerHTML = `<iframe src="${urlVer}" style="width: 100%; height: 75vh; border: 0; background: #fff;"></iframe>`;
                    } else if (esImagen) {
                        cont.innerHTML = `<img src="${urlVer}" alt="${titulo.replace(/"/g, '&quot;')}" class="img-fluid rounded shadow-sm" style="max-height: 75vh;">`;
                    } else {
                        cont.innerHTML = `
                            <div class="p-4 text-center">
                                <i class="fas fa-file-code fa-3x text-muted mb-3"></i>
                                <p class="mb-2">Este tipo de archivo no se previsualiza directamente en el modal.</p>
                                <a href="${urlDescargar}" class="btn btn-sm btn-success">
                                    <i class="fas fa-download me-1"></i> Descargar archivo
                                </a>
                            </div>
                        `;
                    }

                    if (modalVisor) modalVisor.show();
                });
            });
        })();
    </script>
@endpush
