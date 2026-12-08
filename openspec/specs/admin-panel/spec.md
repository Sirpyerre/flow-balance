# admin-panel Specification

## Purpose
Permitir a quien administra Flow Balance ver los usuarios registrados y métricas agregadas de uso desde la propia aplicación, sin exponer datos financieros ni dar acceso a otros usuarios.

## Requirements

### Requirement: Acceso restringido a administradores
El sistema MUST considerar administrador únicamente a la persona autenticada cuyo correo normalizado figure en la configuración `ADMIN_EMAILS`. Las rutas `/api/admin/*` MUST responder 401 sin sesión y 404 a cualquier usuario autenticado que no sea administrador. Si `ADMIN_EMAILS` está vacía o ausente, nadie MUST ser administrador.

#### Scenario: Administrador accede
- **WHEN** una persona autenticada con un correo incluido en `ADMIN_EMAILS` abre `/admin`
- **THEN** ve el panel con usuarios y métricas

#### Scenario: Usuario común
- **WHEN** una persona autenticada que no es administradora solicita `GET /api/admin/users`
- **THEN** recibe 404 sin indicio de que la ruta exista y `/admin` muestra el estado «No encontrado» sin datos

#### Scenario: Sin sesión
- **WHEN** una persona sin sesión solicita `GET /api/admin/metrics`
- **THEN** recibe 401 con el error estándar `authentication_required`

#### Scenario: Sin configuración
- **WHEN** `ADMIN_EMAILS` está vacía
- **THEN** ningún usuario recibe acceso al panel

#### Scenario: Comparación de correo
- **WHEN** `ADMIN_EMAILS` contiene `Ana@Ejemplo.com ` con mayúsculas o espacios y el usuario se registró como `ana@ejemplo.com`
- **THEN** el usuario es administrador

### Requirement: Lista de usuarios registrados
El panel MUST listar a todos los usuarios registrados, del más reciente al más antiguo, con nombre, correo, fecha de alta, fecha de última actividad (o «Sin actividad») y conteos de clientes, proyectos y cobros no eliminados. La lista MUST estar paginada y MUST NOT incluir hashes de contraseña, tokens de sesión ni importes.

#### Scenario: Lista con usuarios
- **WHEN** el administrador abre el panel y hay usuarios registrados
- **THEN** cada fila muestra nombre, correo, alta, última actividad y los tres conteos

#### Scenario: Paginación
- **WHEN** hay más usuarios que el tamaño de página
- **THEN** el panel ofrece «Anterior» y «Siguiente» con nombre accesible y conserva el orden

#### Scenario: Respuesta sin datos sensibles
- **WHEN** se inspeccionan las respuestas de `/api/admin/users`
- **THEN** no contienen `password_hash`, tokens de sesión ni importes de cobros

### Requirement: Métricas agregadas de uso
El panel MUST mostrar: total de usuarios, registros de hoy, de los últimos 7 y de los últimos 30 días, usuarios activos en los últimos 7 y 30 días (con sesión autenticada con actividad en ese periodo) y el número de registros por día de los últimos 30 días, incluyendo los días en cero. Los cortes de día MUST usar la zona America/Mexico_City.

#### Scenario: Registros recientes
- **WHEN** hay 2 usuarios registrados hoy y 5 en los últimos 7 días
- **THEN** el panel muestra «2» en hoy y «5» en 7 días

#### Scenario: Días sin registros
- **WHEN** un día de los últimos 30 no tuvo registros
- **THEN** la serie diaria incluye ese día con valor 0

#### Scenario: Sin usuarios
- **WHEN** no hay usuarios registrados
- **THEN** todas las métricas muestran 0 y la lista muestra un estado vacío

### Requirement: Privacidad y respuestas privadas
Las respuestas de `/api/admin/*` MUST ser privadas y sin caché, MUST ser de solo lectura y MUST NOT exponer importes, montos ni detalles de clientes, proyectos o cobros de los usuarios, solo conteos.

#### Scenario: Sin caché
- **WHEN** el administrador recibe una respuesta de `/api/admin/users`
- **THEN** incluye cabeceras que impiden almacenarla en caché compartida o del navegador

#### Scenario: Solo lectura
- **WHEN** se envía POST, PATCH o DELETE a `/api/admin/users`
- **THEN** la respuesta es 404 o 405 y no cambia ningún dato

### Requirement: Presentación accesible y responsiva
El panel MUST seguir el sistema de diseño vigente, tener estados de carga, vacío y error con reintento, y poder comprobarse a 360 px y a 1080 px en tema claro y oscuro. A 360 px la lista MUST mostrarse como tarjetas sin desplazamiento horizontal; a 1080 px, como tabla con encabezados asociados.

#### Scenario: Móvil
- **WHEN** el panel se abre a 360 px
- **THEN** las métricas se apilan, la lista son tarjetas y no hay desplazamiento horizontal

#### Scenario: Escritorio
- **WHEN** el panel se abre a 1080 px
- **THEN** las métricas aparecen en una fila y la lista es una tabla con `th scope="col"`

#### Scenario: Error de carga
- **WHEN** la petición falla
- **THEN** se muestra un mensaje con rol `alert` y el botón «Reintentar panel»
