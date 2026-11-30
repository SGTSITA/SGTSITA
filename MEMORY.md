# MEMORY.md — SGTSITA
Memoria viva del proyecto entre sesiones (máximo ~100 líneas).

## Estado actual
- **Spec 030 (Columna Proveedor y Copiado en Seguimiento + Reporte Unificado y Reclasificación de Gastos):**
  - Columna PROVEEDOR agregada en `/cotizaciones/index` (AG Grid) inmediatamente después de `Destino`, visible exclusivamente para usuarios con permiso `'ver-proveedor-seguimiento'` (con migración de permiso Spatie).
  - Copiado de celdas habilitado en AG Grid (`enableCellTextSelection: true`, `ensureDomOrder: true`, CSS `user-select: text !important`) más botón de copiado rápido al portapapeles en `# Contenedor` con feedback Toast; ancho ampliado a `width: 230, minWidth: 215` y `white-space: nowrap` para dar holgura a folios largos (como `TCNU5981912-IS340` y superiores) evitando desbordes o saltos de línea indeseados en la grilla.
  - Reporte Unificado de Gastos en Matriz Pivote en vista dedicada estandarizada Metronic (`/gastos/reporte-unificado`), abierta en nueva pestaña con sincronización automática del periodo activo en pantalla; calendario unificado con `initSgtDateRange` (exactas mismas opciones, rangos rápidos 'Últimos 7 días', 'Últimos 30 días', 'Este mes', 'Mes anterior', 'Personalizado' y límites de BD que en `/gastos`); switch interactivo `checkOmitirVacias` para ocultar columnas en cero (mostrando solo categorías con movimientos como en el Excel del contador) o alternar a ver todas; selector de agrupación dinámica (`Subcategorías`, `Concepto libre`, y modo compacto `Solo Categorías` de 2 columnas: Categoría e Importe Total tanto en web como en Excel sin columnas redundantes); empty-state con botones de acción rápida y exportación Excel 100% sincronizada con los filtros.
  - Catálogo interactivo de Categorías y Subcategorías en `/gastos` con creación y edición in-situ (`CategoriasGastos` y `GastoConcepto`); desactivado el focus-trap de Bootstrap (`data-bs-focus="false"`) para permitir foco y escritura fluida en los prompts de edición de SweetAlert2.
  - Módulo y endpoints de Reclasificación de Gastos individuales y masivos (`reclasificarGasto` y `reclasificarMultiple`).
- **Spec 029 (Columna Cliente y Filtro Multi-Check Sincronizado — `/cotizaciones/costos-multiple`):**
  - Columna CLIENTE añadida después de `# CONTENEDOR` en ambas pestañas Handsontable con renderizador truncado (`width: 170px`) y fijación izquierda (`fixedColumnsLeft: 2`).
  - Barra de Filtros compacta en una sola fila continua; checkboxes nítidos (`19x19px` azul con palomita blanca), resaltado integral de fila seleccionada (`#ebf5ff`, borde `#b9dcff`).
  - Sincronización bi-tabular reactiva: cambios en `#dropdownContenedoresWrapper` o en filtros de columna `# CONTENEDOR` se replican en ambas grillas con prevención de bucles.
  - Botón condicional "Guardar Todo" en el tab header si ambas grillas tienen cambios; modal SweetAlert estandarizado para prevenir pérdida de datos en `keydown` (F5, Ctrl+R), links `<a>`, consultar/limpiar y navegación atrás (`popstate`).
- **Spec 028 (Gestión Inteligente y Reasignación de Gastos al Deshacer Planeación — `/planeaciones`):**
  - Detección elemental vs completa: si no hay movimientos bancarios, desprograma directo.
  - Agregado método `asignacionElemental` en `PlaneacionController` que delega a `PlaneacionService::asignacionElemental` para evitar 500 al programar elemental.
  - Blindado `DayPilot/helpers/v2/app.js` contra null pointer en `this.content.dataset.path` al no existir elemento `#content`.
  - Terminología en futuro en modal de cancelación: preguntas y opciones conjugadas en tiempo futuro ("¿El operador devolverá...?", "No devolverá...", "¿Qué destino tendrá este combustible?", "Permanecerá en el tanque...").
  - Centrado perfecto del punto blanco (`::after`) en radio buttons marcados/seleccionados (`top: 50%`, `left: 50%`, `transform: translate(-50%, -50%)`, `position: relative !important`).
  - Dinero para viaje a Préstamo: si el operador no devolvió el anticipo, se preserva el movimiento bancario y se crea `Prestamo` a su nombre con póliza contable (`1.1.2.3.001` vs `Bancos`) para amortización en liquidación.
  - Diésel en tanque como precarga: marcado con `es_precarga_combustible = true`, `id_equipo_precarga` y trazabilidad histórica en JSON (`historial_reasignaciones`).
  - Detección y absorción de precarga en nueva planeación (`GET /planeaciones/equipos/{id}/combustible-precargado` y `/resumen-gastos-cancelacion`) tanto en step como en edit sin generar nueva salida bancaria.
  - Corregido botón "Vista previa" en `/reporteria/cotizaciones/cxc` usando `$(this).data('filetype')` en lugar de `event.target.id`.
  - Fallback a `img/logo_f.png` en sidebar cuando `$configuracion->logo` está vacío, eliminando HTTP 403 global en `/logo/`. Corregido `buscar.png` a `buscar.webp` en cobranza.
- **Segregación y Gestión de Comprobaciones en Editar Planeación (`/planeaciones/viajes/editar/{id}`):**
  - Comprobaciones del chofer (`tipo_gasto = 'operador'` o comprobaciones legacy) segregadas de campos editables de planeación; no exigen banco. Botón de eliminación/rechazo (`/cotizaciones/gastos-operador/eliminar`) sincronizado con `gastos`, `viaticos_operadores` y `gastos_operadores`. Sueldo y Dinero de viaje excluidos de esta tabla. Acceso flexibilizado para empresa asignada o cliente.
- **Preservación y SoftDeletes de Viáticos del Operador (`viaticos_operadores`):**
  - Creada migración `2026_11_28_160000_add_deleted_at_to_viaticos_operadores_table.php` incorporando `deleted_at` (`softDeletes`).
  - Habilitado trait `SoftDeletes` en modelo `ViaticosOperador` para que eliminaciones individuales (tanto en Liquidaciones como en Planeación al rechazar/eliminar comprobaciones) sean lógicas y recuperables.
  - Subconsultas directas (`DB::table('viaticos_operadores as vo')`) en `LiquidacionesService` protegidas con `->whereNull('vo.deleted_at')`.
  - En `ReporteriaService::reporteUtilidad` (Reporte de Resultados y Utilidad), se blindaron las consultas de gastos (`gastosExtra`, `gastosOperador`, `gastosUnidad`, `getGastosGeneralesPeriodo`) agregando filtro estricto `where('estatus', '!=', 'cancelado')` y exclusión de registros soft-deleted para que los gastos cancelados o viáticos eliminados no afecten la utilidad neta.
  - En `Asignaciones`, se configuró la relación `Justificaciones()` con alias para garantizar exclusión automática de viáticos borrados.
  - En `LiquidacionesService::deleteHistorialPago`, se removió el borrado de `ViaticosOperador` y el `forceDelete()` de `Gasto`, reintegrando el total pagado al saldo restante del operador (`restante_pago_operador += total_pagado`). Al reliquidar, los viáticos se mantienen disponibles sin recapturar.
- **Spec 027 (Filtro y Mapeo Amigable de Modelos en Auditoría — `/admin/auditoria`):**
  - Servicio `AuditoriaModelMapperService` creado para mapear nombres de modelos Eloquent técnicos (ej. `Asignaciones`, `DocumCotizacion`, `ViajesCostos`, `Gasto`, `CatalogoContenedores`, `Liquidacion`) a categorías funcionales y etiquetas amigables ("Planeación de Viajes", "Documentación de Viajes", etc.).
  - En `AuditoriaController`, inyectado `AuditoriaModelMapperService` y actualizado `index`, `data`, `show` y `exportPdf` para pasar `$modulosAgrupados`, filtrar por `modulo` (abarcando modelos mapeados individuales o agrupados) e inyectar `modelo_label`.
  - En `resources/views/auditoria/index.blade.php`, añadido selector dropdown agrupado con `<optgroup>` para "Módulo / Entidad", envío dinámico del parámetro `modulo` en `cargarDatos`, visualización del nombre amigable en AG Grid y en el modal de detalle.
  - En `resources/views/auditoria/pdf.blade.php`, desplegado el nombre amigable en el encabezado del reporte impreso.
- Formato Seguro de Fechas en Vista Previa de Liquidaciones (`/liquidaciones/show/{id}`):
  - En `LiquidacionesService::getVistaPreviaLiqu`, se formatea explícitamente `fecha_entrega_monto` (`dinero_viaje`) y `fecha_prestamo` (`prestamosadelantosDetalles`) con `Carbon::setTimezone('America/Mexico_City')->format('d-m-Y')` evitando que la serialización Eloquent de casts `date` devuelva marcas de tiempo UTC en formato ISO (`YYYY-MM-DDTHH:mm:ss.000000Z`). Frontend `liquidar-viajes.js` cuenta además con parser defensivo `formatearFechaSgt`.
- **Formato Unificado de Mensaje WhatsApp al Planear y en Modal Info Viaje (`/planeaciones`):**
  - Homologado el formato del mensaje de WhatsApp generado al planear (`PlaneacionService::construirMensajeWhatsApp`) con el estándar de producción utilizado en el modal de Info Viaje del DayPilot Board (`/planeaciones/monitor/board/info-viaje`): saludo según horario (`Buenos días / tardes / noches`), "Comparto los datos de salida del día de hoy:", contenedor con unidad económica (`{contenedor}-{unidadEco}` o lista con guiones si es Full), puerto/lugar de salida, domicilio de entrega, mapa de Google, contacto, fecha de entrega, hora de llegada a bodega, hora de salida y comentarios.
  - Se restauró el método faltante `PlaneacionController::guardarMensajeWhatsApp` (asociado a la ruta `planeacion.guardar_mensaje_wa`), permitiendo persistir ediciones del mensaje antes de compartir.
- **Captura Ágil de Campos Numéricos y Moneda en Planeación (Step Propios y Editar Planeación):**
  - Implementada la misma estrategia ágil de captura de cotizaciones en `public/js/sgt/common.js`: al enfocar (`focus`) un campo con valor `0`, `0.00`, `$0.00` o vacío, se limpia automáticamente para teclear directo sin tener que borrar; si contiene un valor mayor a cero, se desformatea a número limpio y se selecciona todo el texto (`select()`) con prevención de deselección en `mouseup` para sustitución inmediata.
  - Al desenfocar (`blur`), se restaura el formato correspondiente (`moneyFormat` para `.moneyformat` y formato decimal para litros y montos).
  - Removidos listeners locales obsoletos/conflictivos de `.moneyformat` en `public/js/sgt/cotizaciones/aprobadas_list.js` que sobrescribían valores vacíos con `$NaN`.
  - Robustecidas `moneyFormat` y `reverseMoneyFormat` en `common.js` para limpiar defensivamente `NaN` y valores vacíos hacia `0` (`$0.00`), garantizando que `#txtSueldoOperador` y `#txtDineroViaje` en `/planeaciones/programar-viaje` nunca muestren `$NaN`. En `PlaneacionService` se blindó la recepción de valores monetarios con limpieza regex defensiva.
- **Spec 019 (Thin Controllers & Reusable Services) — VALIDADA EN DEMO (SGT, MEC y MEP):**
  - `PlaneacionService`, `CotizacionesService`, `CuentasCobrarService`, `MepService`, `EquipoService` y `OperadorService` centralizan lógica de negocio.
  - Unicidad de `id_viaje` por cotización en `resolverViajeDesdeRequest` y `CoordenadasService::baseQuery` evitando duplicados en rastreo.
  - Conversión Full / Local-Foráneo con normalización de IDs; validación defensiva de CURP y carpetas en operadores; desacople de WhatsApp y blindaje null-safe en `ExternosController`.
- **Persistencia de Estados de Cuenta en CXC (`/reporteria/cotizaciones/cxc`):**
  - Renombre in-situ al editar folio completo (`update(['numero' => $nuevo])`); creación de grupo al seleccionar subconjunto; limpieza automática de registros con 0 cotizaciones (`doesntHave('cotizaciones')->delete()`).
- **Spec 012 (Separación por Unidades en Reportería):**
  - Switch `separar_unidades` operativo en CXC, Viajes, GXP, Utilidad, Documentos (`/reporteria/documentos`), Liquidados CxC (`/reporteria/liquidados/cxc`) y Liquidados CxP (`/reporteria/liquidados/cxp`).
  - En Liquidados CxC y CxP: interruptor agregado tanto junto a "Seleccionar todo" como en barra de exportación para empresas globales (`requiere_unidad_gasto == 1`), sincronizados por JS y con fallback desmarcado por defecto.
  - En CxP (`ReporteriaService::exportLiquidadosCxp`, `LiquidadosCxpExport` y `pdf.blade.php`), soporta `$separarUnidades` para agrupar por unidad, mostrar "Unidad / Tracto" en lugar de contratista y totalizar por unidades distintas.
  - Corregido `pdf.blade.php` de documentos para evaluar `$esEmpresaGlobal = !empty($separarUnidades)` en lugar de hardcodear `esGlobalMultiEquipo()`, respetando cuando el switch está desmarcado.
  - Comando `php artisan empresa:reset-pruebas` para reestablecer contenedores a Aprobada, limpiar gastos, liquidaciones (`liquidaciones`, `liquidaciones_contenedores`, `liquidacion_ajustes`), asignaciones y contabilidad operativa conservando saldos iniciales de bancos.
- **Modal Detalle Planeación (`/planeaciones/monitor/board/info-viaje`):**
  - Mapeo de proveedor, transportista, operador, teléfono, marca e IMEI en consulta SQL por `docum_cotizacion.id` con fallbacks automáticos mediante relaciones Eloquent (`Asignaciones` -> `Operador`, `Camion`, `Chasis`, `Proveedor`).
  - Variables de frontend blindadas en `boardCarpos.js` y `boardClient.js` con soporte para `Transporte Propio` y `response.nombre`.
- **Specs operativas activas:** Spec 002–018 (`/liquidaciones/ajustes`, `#filtro_unidad`, Reporte Personalizado CXC, Naanix GPS, Multi-equipo `requiere_unidad_gasto == 1`).

## Decisiones arquitectónicas (y por qué)
- Thin Controllers estrictos: los controladores solo reciben requests, validan con FormRequests y delegan a Services bajo `DB::transaction()`.
- Precargas de Diésel y Préstamos: el combustible físico permanece en la unidad y el anticipo se convierte en pasivo del chofer sin duplicar salidas de banco.
- Deduplicación de Viáticos y Aislamiento de Sueldos: `tipo_gasto = 'operador'` se filtra fuera de gastos de planeación.
- Multi-equipo H00 Global: activado estrictamente con `requiere_unidad_gasto == 1`.

## Aprendizajes y errores a evitar
- En la tabla `cotizaciones`, `jerarquia` debe ser `'Principal'` (nunca `null`), ya que cláusulas `where('jerarquia', '!=', 'Secundario')` excluyen registros con `null` en SQL.
- La tabla `prestamos` no tiene `id_empresa`; se vincula mediante `id_operador`, `id_banco` o `origen_asignacion_id`.
- En la tabla `prestamos`, la columna `pagos` no tiene default; asignar siempre `pagos => 0` y `saldo_actual` explícitos.
- En la tabla `cotizaciones`, la clave primaria es `id` (no `id_cotizacion`) y se vincula a través de `docum_cotizacion.id_cotizacion`.
- NUNCA alterar la firma JSON de rutas en `routes/api.php` consumidas por la app Flutter `operador_appsgt`.
- Prohibido `migrate:fresh` o `db:wipe` en cualquier entorno.
