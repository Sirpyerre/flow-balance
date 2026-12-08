# Tasks

## 1. Configuración y política de administrador

- [x] 1.1 Añadir `ADMIN_EMAILS` a `src/Shared/Configuration/AppSettings.php` (lista normalizada con trim y minúsculas, vacía por defecto) y a `.env.example` y `deploy/env.production.example`. Verificación: `herd php vendor/bin/phpunit tests/Unit/AppSettingsTest.php` con casos nuevos (vacía, espacios, mayúsculas, valores repetidos).
- [x] 1.2 Crear `src/Identity/Domain/AdminPolicy.php` (`isAdmin(string $emailNormalized): bool`, falla cerrada con lista vacía). Verificación: `tests/Unit/AdminPolicyTest.php` pasa.

## 2. Lectores SQL de usuarios y métricas

- [x] 2.1 Crear `src/Admin/Infrastructure/SqlAdminUserReader.php` con paginación de 25 y conteos de clientes, proyectos y cobros no eliminados solo para la página, más `MAX(last_activity_at)`. Verificación: prueba de integración nueva `tests/Integration/AdminReadersTest.php` contra la base de pruebas (con `TEST_DB_*` exportadas): orden, paginación, conteos y ausencia de `password_hash`.
- [x] 2.2 Crear `src/Admin/Infrastructure/SqlAdminMetricsReader.php` (totales, hoy/7/30 días, activos 7/30, serie de 30 días con ceros, cortes en America/Mexico_City convertidos a UTC). Verificación: misma prueba de integración, incluyendo día sin registros, límite de medianoche local y base vacía.

## 3. API

- [x] 3.1 Crear `src/Admin/Http/AdminUsersHandler.php` y `AdminMetricsHandler.php` (solo lectura, cabeceras sin caché, parámetro `page` validado). Verificación: pruebas de integración con `tests/Support/AppClient.php`: 200 con forma esperada, `page` inválida → 422.
- [x] 3.2 Registrar `GET /api/admin/users` y `GET /api/admin/metrics` en `config/routes.php` tras `$transaction` y `$private`, con un middleware `$admin` que responde 404 a no administradores. Verificación: pruebas 401 sin sesión, 404 a usuario común, 404 con `ADMIN_EMAILS` vacía, 404/405 a POST/PATCH/DELETE y 200 a administrador.
- [x] 3.3 Añadir `isAdmin` a la respuesta de `GET /api/auth/session` (`config/routes.php:93`). Verificación: prueba de integración con y sin correo en `ADMIN_EMAILS`; sin otros cambios en la respuesta.
- [x] 3.4 Actualizar la lista de `tests/Unit/RouteTableTest.php` con las dos rutas nuevas y ajustar su comentario. Verificación: `herd php vendor/bin/phpunit tests/Unit/RouteTableTest.php` pasa; las pruebas de caracterización existentes siguen verdes sin regrabar los golden de otras rutas.

## 4. Interfaz

- [x] 4.1 Añadir `admin` a la expresión regular de `frontend/src/layouts/AppLayout.astro:5` y crear `frontend/src/pages/admin.astro` con `PageHeader` «Administración». Verificación: `herd npm run build` en `frontend/`; la página muestra navegación privada a 360 y 1080 px en tema claro y oscuro.
- [x] 4.2 Crear `frontend/src/components/AdminPanel.tsx`: tarjetas de métricas, barras accesibles de registros diarios, lista (tabla ≥ 700 px, tarjetas en móvil), paginación con «Anterior»/«Siguiente», estados de carga, vacío, error con «Reintentar panel» y «No encontrado» ante 404. Estilos en `frontend/src/styles/theme.css` con los tokens existentes. Verificación: revisión visual a 360 y 1080 px en ambos temas, sin desplazamiento horizontal y con contraste AA.
- [x] 4.3 Insertar el destino «Administración» en `PrivateNavigation.astro` desde `frontend/src/lib/private-session.ts` solo si `user.isAdmin` es verdadero (no debe existir en el DOM para usuarios comunes) y con `aria-current` en `/admin`. Verificación: la barra inferior a 360 px aloja cinco destinos sin cubrir contenido; no se renombra ningún nombre accesible existente.

## 5. Pruebas de extremo a extremo y cierre

- [x] 5.1 Crear `frontend/tests/admin-panel.spec.ts` (Playwright, base independiente): administrador ve métricas y lista; usuario común no ve el enlace y `/admin` muestra «No encontrado»; error con reintento; 360 y 1080 px en ambos temas. Verificación: `herd npx playwright test admin-panel` verde.
- [x] 5.2 Ejecutar la suite completa: `herd php vendor/bin/phpunit` (con `TEST_DB_*`, `MIGRATION_TEST_DB_*` y `TEST_APP_SECRET` exportadas), `herd npm run build` y las pruebas de Playwright afectadas (`app-shell`, `pwa-privacy`, `control-size`). Verificación: todas verdes, sin pruebas saltadas.
- [x] 5.3 Documentar en `deploy/README.md` cómo definir `ADMIN_EMAILS` en `shared/.env` y recargar PHP-FPM. Verificación: el texto coincide con la plantilla `deploy/env.production.example`; el comando contra el servidor real lo ejecuta el usuario.
