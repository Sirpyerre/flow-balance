# Flow Balance

Aplicación web para llevar el control de ingresos de un freelance: clientes, proyectos, cobros y saldos pendientes, en una sola vista y con cada importe en su moneda.

Producción: <https://flow.monoforms.com>

## Qué hace

- **Clientes y proyectos**: alta de clientes y de proyectos con su acuerdo económico (monto y moneda).
- **Entregas y cobros independientes**: el estado de entrega de un proyecto y su estado de cobro se manejan por separado.
- **Pagos**: registro, edición y eliminación de cobros, con vista previa, conversión de moneda, detección de excedentes y control de versiones para evitar ediciones simultáneas conflictivas. Los cobros son idempotentes y quedan trazados.
- **Tablero**: resumen del mes con selector de mes y saldos por proyecto.
- **Reportes**: reporte mensual, saldos por proyecto y exportación.
- **Panel de administración**: usuarios y métricas de uso, solo para administradores.
- **PWA**: instalable, con service worker; tema oscuro por defecto y tema claro; interfaz en es-MX.

## Stack

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.3 (compatible con 8.4), Laminas Mezzio (FastRoute, sesión, CSRF) |
| Base de datos | MariaDB 10.11, migraciones con Phinx |
| Frontend | Astro 5 con islas de React 19, Inter Variable |
| Pruebas | PHPUnit 12 (`tests/`), Playwright (`frontend/tests/`) |
| Despliegue | Ansible acotado, GitHub Actions, Nginx + PHP-FPM, detrás de Cloudflare |

## Estructura

```
src/                 Backend por contexto: Finance, Identity, Admin, Shared
config/              Rutas y configuración de Mezzio
public/index.php     Punto de entrada de la API (/api/*)
db/                  Migraciones, seeders y bootstrap de MariaDB
frontend/            Astro + React (páginas, componentes, estilos con temas)
tests/               Unit, Integration y Characterization (golden files)
deploy/              Ansible, Nginx, PHP-FPM y scripts de empaquetado y release
openspec/            Especificaciones y cambios vigentes (OpenSpec)
specs/               Especificaciones históricas 001 a 006 (Spec Kit)
docs/                Documentación y referencias de diseño
```

En producción Nginx sirve el frontend estático desde `frontend/dist` y envía `/api/*` a PHP-FPM.

## API

Todas las rutas viven bajo `/api`:

| Grupo | Rutas |
|---|---|
| Salud | `GET /api/health` |
| Autenticación | `csrf`, `register`, `login`, `logout`, `session` (`/api/auth/*`) |
| Clientes y proyectos | `/api/clients`, `/api/projects`, `/api/projects/{id}/agreement-preview` |
| Pagos | `/api/payments`, `/api/payments/{id}`, `/api/payments/{id}/charges`, `/api/payments/preview` |
| Tablero y reportes | `/api/dashboard`, `/api/reports/monthly`, `/api/reports/monthly/export`, `/api/reports/project-balances` |
| Administración | `/api/admin/users`, `/api/admin/metrics` |

## Puesta en marcha local

Requisitos: [Laravel Herd](https://herd.laravel.com) (PHP, Composer y Node), Docker para MariaDB.

```bash
cp .env.example .env            # completa contraseñas y APP_SECRET
docker compose up -d mariadb    # MariaDB local en 127.0.0.1:33069

herd composer install
herd composer db:migrate
herd composer db:seed           # usuario demo (opcional)

cd frontend
herd npm install
herd npm run dev
```

Usa `herd php` y `herd composer` (no el `php` global): producción corre PHP 8.3.

## Pruebas

```bash
# Exporta TEST_DB_*, MIGRATION_TEST_DB_* y TEST_APP_SECRET desde .env primero;
# sin ellas las pruebas de integración se saltan en silencio.
herd php vendor/bin/phpunit

cd frontend && herd npm run build && herd npm run test:e2e
```

Las pruebas usan una base de datos distinta a la de desarrollo. Las etiquetas accesibles de la interfaz («Guardar cliente», «Registrar cobro», etc.) son contrato: Playwright las usa como selectores.

## Invariantes del proyecto

- Los cálculos monetarios son decimales y viven fuera de los componentes visuales.
- Cada importe lleva su moneda.
- La entrega y el cobro son estados independientes.
- Los cobros son idempotentes y trazables.
- Todo recurso pertenece a una cuenta; hay protección CSRF y las respuestas privadas no se cachean.

## Despliegue

Un VPS compartido con otro sitio, con vhost, pool de PHP-FPM, usuario y base propios. El aprovisionamiento se hace una vez con `deploy/ansible/flow-balance.yml`; después, GitHub Actions (`.github/workflows/deploy.yml`) empaqueta, sube y activa cada release con respaldo, migración, activación atómica, chequeo de salud y reversión.

Los secretos (`APP_SECRET`, `DB_PASSWORD`) viven solo en `shared/.env` del servidor. Lee [`deploy/README.md`](deploy/README.md) antes de tocar el servidor.

## Flujo de trabajo

El proyecto usa [OpenSpec](https://github.com/Fission-AI/OpenSpec): los cambios nuevos se proponen en `openspec/changes/` y las especificaciones vigentes están en `openspec/specs/`. Consulta `openspec/config.yaml` y ejecuta `openspec list` para ver el cambio activo.
