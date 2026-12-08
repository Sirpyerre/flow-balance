# Spec Delta

## Purpose
Permitir que quien olvidó su contraseña recupere el acceso con su correo, sin revelar qué correos tienen cuenta.

## ADDED Requirements

### Requirement: Solicitud de recuperación sin revelar cuentas
`POST /api/auth/password-reset` MUST responder 202 con el mismo cuerpo exista o no el correo. Si la cuenta existe y no superó el límite por correo (uno por minuto, cinco por hora), MUST enviar un enlace válido por 60 minutos. Un correo con formato inválido MUST recibir 422 `validation_failed`.

#### Scenario: Correo con cuenta
- **WHEN** se pide recuperar la contraseña de una cuenta existente
- **THEN** la respuesta es 202 y se envía un correo con un enlace a `/reset-password`

#### Scenario: Correo sin cuenta
- **WHEN** se pide recuperar la contraseña de un correo sin cuenta
- **THEN** la respuesta es idéntica, no se envía nada y el tiempo de respuesta no depende de que exista la cuenta

### Requirement: Nueva contraseña con un enlace de un solo uso
`POST /api/auth/password-reset/confirm` con un token vigente y una contraseña válida (12 a 128 caracteres y confirmación igual, las mismas reglas del registro) MUST guardar el nuevo hash. Un token desconocido, usado o con más de 60 minutos MUST recibir 422 `invalid_token`. Errores de contraseña MUST recibir 422 `validation_failed` con `fields` sin consumir el token.

#### Scenario: Cambio exitoso
- **WHEN** la persona envía una contraseña válida con un token vigente
- **THEN** recibe 200, ve «Tu contraseña se actualizó» con el enlace «Iniciar sesión» y puede entrar con la nueva contraseña

#### Scenario: Enlace vencido
- **WHEN** el token tiene más de 60 minutos
- **THEN** recibe 422 `invalid_token` y la página ofrece pedir un enlace nuevo

### Requirement: Pantallas de recuperación
`/login` MUST mostrar el enlace «¿Olvidaste tu contraseña?» hacia `/forgot-password`, que pide el correo con el botón «Enviar enlace» y luego muestra el mismo mensaje en cualquier caso. `/reset-password` MUST leer el token del fragmento, quitarlo de la barra de direcciones y mostrar «Nueva contraseña» y «Confirma tu contraseña» con el botón «Guardar contraseña», a 360 y 1080 px en ambos temas.

#### Scenario: Olvidé mi contraseña
- **WHEN** la persona pulsa «¿Olvidaste tu contraseña?» y envía su correo
- **THEN** ve el mensaje genérico de que, si hay una cuenta, le llegará un enlace

### Requirement: Efectos del cambio de contraseña
Al cambiar la contraseña con un enlace, el sistema MUST: confirmar el correo si no lo estaba, revocar todas las sesiones de la cuenta, invalidar todos los enlaces pendientes de la cuenta (de recuperación y de confirmación) y enviar un aviso en es-MX de que la contraseña cambió, con la fecha en hora del centro de México y qué hacer si no fue la persona.

#### Scenario: Sesiones abiertas
- **WHEN** la cuenta tenía una sesión abierta en otro dispositivo
- **THEN** esa sesión recibe 401 en su siguiente solicitud

#### Scenario: Cuenta sin confirmar
- **WHEN** alguien registró una cuenta con un correo ajeno sin confirmarla y la persona dueña del correo usa la recuperación
- **THEN** la persona dueña fija su contraseña, el correo queda confirmado y puede entrar

#### Scenario: Aviso
- **WHEN** la contraseña cambia
- **THEN** se envía al correo de la cuenta el aviso «Tu contraseña de Flow Balance cambió»
