# Spec Delta

## ADDED Requirements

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
