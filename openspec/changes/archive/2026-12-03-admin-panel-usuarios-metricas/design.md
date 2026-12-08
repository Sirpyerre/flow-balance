# Design

## Context

- No existe concepto de rol: `users` solo tiene `name`, `email`, `email_normalized`, `password_hash` y fechas (`db/migrations/20261118000100_create_users.php`). Producción ya está desplegada y el cambio activo de despliegue sigue abierto, así que conviene evitar migraciones.
- Los endpoints privados comparten el middleware `$private` (`config/routes.php:109`), que ya devuelve 401 sin sesión. `/api/auth/session` (`config/routes.php:93`) entrega `user` y `session` y lo consume `frontend/src/lib/private-session.ts:34`.
- La navegación privada es un componente Astro estático con enlaces fijos (`frontend/src/components/PrivateNavigation.astro:3-8`) y `AppLayout.astro:5` decide qué rutas son privadas con una expresión regular.
- La actividad de sesión ya se guarda en `server_sessions.last_activity_at` con índice por `user_id` (`db/migrations/20261118000200_create_authentication_state.php`), y `SqlSessionPersistence` la actualiza (`src/Identity/Infrastructure/SqlSessionPersistence.php:65`). Solo `payments` tiene `deleted_at`; clientes y proyectos no.
- La configuración se lee de variables de entorno en `AppSettings::fromEnvironment` (`src/Shared/Configuration/AppSettings.php:20`).
- `RouteTableTest` fija la superficie de la API; añadir rutas obliga a editar su lista.

## Goals / Non-Goals

**Goals:**
- Una vista de solo lectura para el responsable del producto, sin tocar el esquema.
- Que un usuario común no pueda descubrir que el panel existe.
- Consultas baratas que no degraden el pool de PHP-FPM compartido con Drupal.

**Non-Goals:**
- Gestión de usuarios (suspender, borrar, restablecer), roles múltiples, bitácora de auditoría.
- Importes o detalle financiero; analítica de navegación.

## Decisions

**D1. Administrador por `ADMIN_EMAILS`, no por columna.** Se parsea en `AppSettings` (lista separada por comas, `trim` y minúsculas, mismo normalizado que `EmailAddress`) y se compara con `email_normalized` del usuario de la sesión. Alternativa: columna `is_admin` (descartada por el usuario: toca el esquema de producción). Costo: cambiar de administrador exige editar `shared/.env` y recargar PHP-FPM; es aceptable con uno o dos administradores. Sin valor → nadie es administrador (falla cerrada).

**D2. 404 para no administradores.** Un middleware `$admin` va después de `$private`: consulta el correo del usuario y devuelve 404 genérico si no coincide. Evita confirmar la existencia de `/api/admin/*`. En el frontend, `/admin` muestra el estado «No encontrado» al recibir 404.

**D3. Módulo `src/Admin/`.** `Http/` con `AdminUsersHandler` y `AdminMetricsHandler`; `Infrastructure/SqlAdminUserReader` y `SqlAdminMetricsReader` con PDO preparado, igual que `SqlAccountDataReader`. La política (`AdminPolicy`) vive en `src/Identity/Domain/` y recibe la lista ya normalizada, para probarla sin base de datos.

**D4. Dos endpoints GET.**
- `GET /api/admin/users?page=1` (tamaño fijo 25, orden `id DESC`) → `{users:[{id,name,email,createdAt,lastActivityAt,clientCount,projectCount,paymentCount}], page, pageCount, total}`.
- `GET /api/admin/metrics` → `{totalUsers, registeredToday, registered7d, registered30d, active7d, active30d, dailyRegistrations:[{date,count}]}`.
Los conteos usan subconsultas agrupadas solo para los 25 usuarios de la página (`WHERE user_id IN (...)`), no un `JOIN` global. `lastActivityAt` es `MAX(server_sessions.last_activity_at)` por usuario. «Activo» = tiene una sesión con `authenticated_at` no nulo y `last_activity_at` dentro del periodo, sin importar si la sesión sigue vigente. Alternativa de `created_at` de cobros: descartada porque mide captura, no uso.

**D5. Zona horaria.** Los cortes de día usan `America/Mexico_City` como `SqlAccountDataReader` (`LOCAL_ZONE`). Las fechas se guardan en UTC en `DATETIME(6)`: se calculan en PHP los límites UTC de cada día local y se agrupa con ellos. La serie de 30 días se rellena con ceros en PHP.

**D6. `isAdmin` en `/api/auth/session`.** Cambio aditivo del contrato, necesario para que el frontend muestre el enlace. `private-session.ts` ya lee esta respuesta; al recibir `user.isAdmin === true` **inserta** el enlace «Administración» en la navegación, sin una segunda petición; así el destino no existe en el DOM para usuarios comunes. Alternativa: renderizar en servidor, descartada porque Astro se sirve estático.

**D7. Respuestas privadas.** Mismas cabeceras sin caché que el resto de la API privada; el service worker ya excluye `/api/` (verificar en `pwa-privacy.spec.ts`).

**D8. Interfaz.** Página `frontend/src/pages/admin.astro` con `PageHeader` y una isla React `AdminPanel.tsx` (carga, vacío, error, paginación). Métricas en tarjetas `card panel` como el tablero; serie diaria como barras CSS accesibles (lista con texto alternativo), sin librería de gráficas nueva. Lista: tabla a ≥ 700 px y tarjetas por debajo, reutilizando el patrón `records` de las listas existentes. Se agrega `admin` a la expresión regular de `AppLayout.astro:5`.

## Risks / Trade-offs

- [Correo de administrador mal escrito en `.env`] → nadie accede (falla cerrada); el despliegue documenta cómo verificar y la prueba cubre la normalización.
- [Exposición de PII (nombre y correo) al administrador] → solo lectura, sin hashes ni importes, 404 a los demás; se acota con D1 y la prueba de que las respuestas no contienen campos sensibles.
- [Consulta de usuarios activos escanea `server_sessions`] → `DISTINCT user_id` sobre `last_activity_at >= ?`; la tabla es pequeña y expira por política; si crece, añadir índice en un cambio aparte.
- [`lastActivityAt` solo se actualiza con actividad no pasiva] → es la misma definición de actividad que usa el cierre por inactividad; se documenta en la interfaz como «Última actividad».
- [Superficie de API crece] → `RouteTableTest` se actualiza a propósito.

## Migration Plan

1. Implementar y probar en local con `ADMIN_EMAILS` en `.env`.
2. Desplegar con el pipeline existente; sin migraciones.
3. El usuario añade `ADMIN_EMAILS=<su correo>` a `shared/.env` en el servidor y recarga PHP-FPM (comando y revisión en `deploy/README.md`).
4. Rollback: quitar la variable cierra el acceso de inmediato; revertir el release elimina el panel. No hay datos que deshacer.
