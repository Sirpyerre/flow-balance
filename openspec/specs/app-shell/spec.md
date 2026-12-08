# app-shell Specification

## Purpose
Definir el marco de las pantallas privadas: navegación, encabezado de página y cambio de tema, de modo que el usuario siempre sepa dónde está y cómo avanzar.

## Requirements

### Requirement: Navegación adaptativa
Las pantallas privadas MUST mostrar navegación lateral en escritorio y barra inferior a 700 px o menos, con etiquetas visibles y la sección activa marcada con `aria-current` y un indicador visual. La barra inferior MUST respetar el área segura y MUST NOT cubrir el contenido.

#### Scenario: Sección activa
- **WHEN** el usuario está en el detalle de un proyecto
- **THEN** «Proyectos» aparece como sección activa

#### Scenario: Móvil con área segura
- **WHEN** la pantalla mide 360 px de ancho y tiene área segura inferior
- **THEN** el último elemento de la pantalla es alcanzable por encima de la barra

### Requirement: Contraste de la navegación en ambos temas
Los elementos de la navegación MUST cumplir contraste AA en estado normal, activo y de foco, en tema claro y oscuro, en escritorio y móvil.

#### Scenario: Tema claro en escritorio
- **WHEN** se muestra la navegación lateral en tema claro
- **THEN** texto e íconos tienen contraste AA contra su fondo

### Requirement: Encabezado de página uniforme
Cada pantalla privada MUST iniciar con un encabezado con título, contexto secundario opcional y acción principal alineada en un lugar predecible, que se reorganiza en una columna a 360 px.

#### Scenario: Listado con alta
- **WHEN** el usuario abre Clientes
- **THEN** ve el título, el conteo y la acción «Nuevo cliente» en el encabezado

### Requirement: Cambio de tema accesible
El control de tema MUST tener nombre accesible y estado, estar disponible en la landing y en las pantallas privadas, y conservar la preferencia sin mostrar el tema equivocado en el primer renderizado.

#### Scenario: Interruptor
- **WHEN** el usuario activa el control de tema
- **THEN** el control es un interruptor con rol `switch`, nombre «Modo oscuro» y `aria-checked`, mide al menos 44 px de alto y muestra un sol o una luna en la perilla según el tema

#### Scenario: Recarga
- **WHEN** el usuario recarga después de elegir tema claro
- **THEN** la página se muestra en claro desde el primer renderizado

### Requirement: Destino de administración solo para administradores
La navegación privada MUST incluir un destino con nombre accesible «Administración» (etiqueta visible corta «Admin» para caber en la barra inferior) que lleva a `/admin` únicamente cuando la sesión pertenece a un administrador. Para los demás usuarios el destino MUST NOT existir en el DOM. Cuando se muestra, MUST cumplir las mismas reglas de etiquetas visibles, `aria-current`, contraste AA y área segura que los demás destinos.

#### Scenario: Administrador
- **WHEN** un administrador abre el tablero
- **THEN** la navegación muestra el destino «Administración» y, en `/admin`, ese destino tiene `aria-current="page"`

#### Scenario: Usuario común
- **WHEN** un usuario que no es administrador abre cualquier pantalla privada
- **THEN** la navegación no contiene el destino «Administración»

#### Scenario: Móvil
- **WHEN** un administrador usa 360 px de ancho
- **THEN** los cinco destinos caben en la barra inferior con etiquetas visibles y sin cubrir el contenido
