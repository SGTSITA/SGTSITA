# AGENTS.md — SGTSITA

Sistema ERP de Gestión de Transporte, Logística y Contenedores (JoseMXN / Gologi Pro). Incluye cotizaciones, monitoreo, API para operadores móviles y bot de WhatsApp.

## Stack y estructura
- Laravel 9.x (PHP 8.1 / 8.2), MySQL 8, Docker Compose (`docker-compose.yml`, `Dockerfile`).
- `whatsapp-bot/`: microservicio en Node.js para notificaciones automáticas por WhatsApp.
- `routes/web.php`: panel administrativo con tema Metronic.
- `routes/api.php`: API REST consumida por la app móvil Flutter `operador_appsgt`.
- `docs/constitution.md`: 6 principios innegociables del proyecto.
- `MEMORY.md`: memoria viva del proyecto entre sesiones.
- `specs/`: especificaciones funcionales bajo metodología SDD.

## Comandos
- Iniciar Docker: `docker compose up -d`
- Artisan en Host: `php artisan <comando>`
- Artisan en Docker: `docker compose exec app php artisan <comando>`
- Limpiar cachés (seguro para GPS): `php artisan route:clear`, `php artisan view:clear`, `php artisan config:clear` *(PROHIBIDO `optimize:clear` o `cache:clear` porque borra tokens y guards de rate-limit GPS y provoca bloqueo de IP)*
- Pruebas unitarias: `vendor/bin/phpunit`

## Convenciones
- Thin Controllers estrictos: cero lógica de negocio o consultas directas a BD en Controllers. El controlador actúa exclusivamente como orquestador HTTP (valida, delega al Service y retorna respuesta). Toda query, mutación y transacción (`DB::transaction()`) reside en `app/Services/`.
- Reutilización de métodos: si un método de servicio ya resuelve una consulta, filtrado o sincronización, debe reutilizarse en lugar de crear métodos o queries paralelas redundantes.
- Validaciones estrictas en FormRequests (`app/Http/Requests/`).
- Código y modelos en inglés o español según módulo existente; vistas y mensajes de usuario en español.
- Diseño consistente con el tema Metronic.

## Reglas de dominio / trampas conocidas
- La app móvil `operador_appsgt` depende de `routes/api.php`. Nunca cambiar nombres de parámetros ni formato JSON sin sincronizar con la app móvil.
- Toda operación de cotizaciones, partidas o viajes debe ejecutarse dentro de `DB::transaction()`.
- Prohibido `php artisan migrate:fresh` o `db:wipe` en cualquier entorno.

## Forma de trabajar
- Para cambios pequeños: editar directamente y probar.
- Para nuevas funcionalidades o módulos: seguir el flujo SDD en `specs/NNN-nombre/` con `spec.md`, `plan.md` y `tasks.md`.
- No toques código hasta que el usuario apruebe la spec y el plan.

## Memoria
- Al empezar, lee `MEMORY.md` para conocer el estado del proyecto y las decisiones tomadas.
- Al terminar una tarea, actualízalo: estado actual, decisiones importantes (con su porqué) y errores a evitar.
- Mantenlo breve (máximo ~50 líneas): resume o elimina lo que ya no aporte.
- Si algo se convierte en una regla permanente, propón moverlo a `AGENTS.md` en lugar de dejarlo en la memoria.
- No guardes nunca datos sensibles (claves, tokens de WhatsApp).

## Límites
- ✅ Siempre: actualizar `MEMORY.md` al terminar cada tarea, usar `DB::transaction()`, validar con FormRequests.
- ⚠️ Pregunta antes: crear migraciones que alteren tablas existentes de cotizaciones o viajes, instalar paquetes nuevos.
- 🚫 Nunca: ejecutar `migrate:fresh`, ejecutar `optimize:clear` o `cache:clear` (borra caché de tokens/rate-limit GPS y bloquea la IP del servidor), quemar secretos en código o romper endpoints de la API móvil.

## Verificación
- Después de cada cambio web, verifica con el MCP de Chrome DevTools: abre la URL local, prueba la funcionalidad y revisa la consola de errores.
- En cambios a endpoints de API: verificar con curl o pruebas HTTP el código de respuesta y estructura JSON.

## Reglas SDD
- Lee `docs/constitution.md` y la spec activa (`specs/NNN-*/`) antes de tocar código en nuevas funcionalidades.
