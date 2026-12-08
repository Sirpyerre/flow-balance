# Proposal

## Why

Hoy no hay forma de saber quién se ha registrado en Flow Balance ni cómo se usa: los registros solo existen en la tabla `users` y hay que consultarla por SQL en el servidor. Con la app ya en producción (flow.monoforms.com) hace falta una vista para el responsable del producto.

## What Changes

- Nuevo **panel de administración** en `/admin` (Astro + isla React), con la navegación privada existente, que muestra:
  - Lista de usuarios registrados: nombre, correo, fecha de alta, última actividad y conteos de clientes, proyectos y cobros.
  - Métricas de uso: total de usuarios, registros de hoy / 7 días / 30 días, usuarios activos en 7 y 30 días y registros por día de los últimos 30 días.
- Nuevos endpoints de solo lectura `GET /api/admin/users` y `GET /api/admin/metrics`, accesibles únicamente a administradores.
- Un usuario es administrador si su correo normalizado está en la variable de entorno `ADMIN_EMAILS` (lista separada por comas). Sin migración ni columna nueva. Sin la variable, nadie es administrador y el panel no existe para nadie.
- `GET /api/auth/session` añade el campo `isAdmin` (aditivo) para que el frontend muestre el enlace «Administración» solo a administradores.
- Plantilla `deploy/env.production.example` y `.env.example` documentan `ADMIN_EMAILS`.
- Se actualiza `RouteTableTest` porque la superficie de la API crece a propósito (2 rutas GET nuevas bajo `/api/admin/`).

Fuera de alcance: cambios de esquema de datos, roles o permisos en base de datos, acciones de escritura sobre usuarios (suspender, borrar, restablecer contraseña), importes o datos financieros de los usuarios, exportaciones, analítica de terceros, cookies de seguimiento y gráficas interactivas avanzadas.

## Capabilities

### New Capabilities
- `admin-panel`: acceso restringido a administradores, lista de usuarios registrados y métricas agregadas de uso, con privacidad de los datos financieros.

### Modified Capabilities
- `app-shell`: la navegación privada muestra un destino «Administración» solo a administradores, con las mismas reglas de contraste, área segura y `aria-current`.

## Impact

- Backend: `src/Identity/` (política de administrador), `src/Admin/` nuevo (lectores SQL y handlers), `src/Shared/Configuration/AppSettings.php` (`ADMIN_EMAILS`), `config/routes.php`.
- Frontend: `frontend/src/pages/admin.astro`, componente nuevo, `PrivateNavigation.astro`, `AppLayout.astro` (regex de página privada), estilos en `theme.css`.
- Pruebas: PHPUnit (unidad e integración con MariaDB), `RouteTableTest`, Playwright.
- Despliegue: añadir `ADMIN_EMAILS` a `shared/.env` del servidor (lo hace el usuario; no es secreto pero es configuración de servidor). Sin migraciones.
- Privacidad: se expone correo y nombre de usuarios al administrador; se documenta en el diseño.
