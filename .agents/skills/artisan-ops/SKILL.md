---
name: artisan-ops
description: Protocolo seguro para la ejecución de comandos Artisan, gestión de migraciones y limpieza de caché en SGTSITA (local o Docker).
---

# Procedimiento de Operaciones Artisan

Utiliza este procedimiento cuando se requiera ejecutar comandos de Laravel Artisan, crear migraciones o limpiar cachés del sistema.

## 1. Detección de Entorno
Verificar si el entorno está corriendo directamente en el host o dentro del contenedor de Docker:
- **En Host:** `php artisan <comando>`
- **En Docker:** `docker compose exec app php artisan <comando>`

## 2. Protocolo para Migraciones
1. **Inspección Previa:** Revisar siempre el archivo de migración generado antes de aplicar `migrate`.
2. **Reversibilidad:** Comprobar que el método `down()` contenga la acción inversa exacta (ej: `dropIfExists`, `dropColumn`).
3. **Ejecución Segura:**
   ```bash
   php artisan migrate --pretend
   php artisan migrate
   ```
4. **Prohibición Estricta:** NUNCA ejecutar `migrate:fresh` ni `migrate:rollback --step=99` sin confirmación previa del usuario.

## 3. Limpieza y Optimización de Caché (Regla Crítica GPS)
> **PROHIBIDO** ejecutar `php artisan optimize:clear` o `php artisan cache:clear` en cualquier entorno conectado a GPS (QA / Producción): borra los tokens y guards de rate-limit de Global GPS / Sitrack / Telcel y provoca bloqueo de IP del servidor.

Cuando se modifiquen rutas, configuraciones o vistas, limpiar **únicamente** los cachés estructurales:
```bash
php artisan route:clear
php artisan view:clear
php artisan config:clear
```
*(Refresca rutas, vistas Blade y configuración sin tocar el caché de aplicación donde viven los tokens y ubicaciones GPS).*
