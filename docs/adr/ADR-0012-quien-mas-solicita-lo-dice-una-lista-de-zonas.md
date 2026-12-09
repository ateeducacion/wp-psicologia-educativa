---
id: ADR-0012
title: "Quién más puede solicitar lo dice una lista de «Zonas»"
status: Propuesta
date: 2026-12-09
related:
  issues: []
  prs: []
  sdds: []
  adrs: [ADR-0004, ADR-0005, ADR-0008, ADR-0010, ADR-0011]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0012: Quién más puede solicitar lo dice una lista de «Zonas»

## Estado

Propuesta

## Contexto

Solicita la dirección del centro, y el aplicativo la reconoce por su cuenta:
el rol de dirección y el código del centro los pone el inicio de sesión
(ADR-0005). Pero hay dos casos en que eso no basta:

- **Centros cuya dirección el inicio de sesión no reconoce**, porque el
  directorio del que sale no dice quién los dirige.
- **Delegaciones.** La dirección puede delegar las solicitudes en otra persona
  del centro: otro miembro del equipo directivo, la orientación o la
  coordinación de bienestar.

ADR-0005 dejó la delegación fuera del aplicativo: se hacía dando a esa cuenta
el rol y el código del centro. En la práctica eso pasa por la administración
del sitio cada vez: la dirección avisa a la coordinación del programa, la
coordinación a la administración, y la administración toca la cuenta. Con el
aplicativo en uso esas peticiones llegan cada semana, y mientras tanto la
persona ve «Su cuenta no tiene ningún perfil».

Quien recibe las delegaciones y sabe cuándo alguien deja el centro es la
coordinación del programa, que ya mantiene las listas de «Zonas» (ADR-0004,
ADR-0011).

## Problema

¿Cómo da la coordinación permiso para solicitar a quien no es dirección según
el inicio de sesión, por un centro concreto, y cómo se lo quita?

## Factores de decisión

- Que no haga falta la administración del sitio para dar o quitar el permiso.
- Que el permiso sea por un centro, el que dice quien delega, y nada más.
- Que la baja sea tan fácil como el alta.
- Una sola pantalla, la de «Zonas».
- Que funcione aunque la cuenta todavía no exista: muchas personas no han
  entrado nunca cuando se comunica la delegación.

## Alternativas consideradas

### Opción 1: Seguir como hasta ahora

Rol y código a mano en Usuarios, o una lista en la configuración del
despliegue. No cambia nada en el aplicativo, pero todo alta y toda baja pasa
por la administración, y una baja olvidada deja el permiso puesto.

### Opción 2: Una cuarta lista en «Zonas», «persona; código del centro»

La persona se nombra por su usuario o por su correo, que la coordinación conoce
sin entrar en Usuarios. Quien figura en la lista tiene el permiso de solicitar
por ese centro; al borrar la línea, lo pierde.
En contra: la coordinación maneja datos de cuentas que antes no veía, y un
usuario mal escrito no da error, simplemente no casa con nadie.

### Opción 3: Que la dirección delegue desde el propio aplicativo

Sería lo más directo, pero añade una pantalla y un flujo nuevos para algo que
la coordinación ya recibe por escrito, y la dirección de los centros que el
inicio de sesión no reconoce no podría usarlo.

## Decisión

Haremos la opción 2:

- `Access\Requesters` guarda la lista: `pse_requesters` («persona => código»)
  y `pse_requesters_text`, el texto tal como se pegó, con sus comentarios tras
  `#` (ADR-0011). La persona va en minúsculas; si se repite, vale su primera
  línea.
- Una línea nombra una cuenta por su usuario o por su correo. El filtro
  `pse_requester_keys` deja a quien despliega añadir otras formas, como el
  usuario corporativo que va antes de la arroba.
- `Access::request_by_list()` (en `user_has_cap`) da el permiso de solicitar a
  quien está en la lista, aunque no tenga el rol, igual que la lista de zonas
  da el de atender (ADR-0010).
- `Access::centre_code()` devuelve el centro de la lista antes que el de la
  cuenta: quien delega dice por qué centro se solicita.
- `Access::sync_requester_role()` da el rol de dirección al entrar y lo quita
  cuando sale de la lista, solo si se lo dio la lista. La marca es una opción
  de usuario, porque es de este sitio (ADR-0008).
- La pantalla de «Zonas» lista a quien no tiene cuenta todavía, para que un
  dato mal escrito se vea. El filtro `pse_requester_account` deja a quien
  despliega reconocer otras formas de nombrar una cuenta.
- Un envío del formulario sin el campo de la lista no la toca.

## Consecuencias

### Positivas

- La coordinación da y quita el permiso el mismo día, sin pasar por la
  administración.
- La baja es borrar una línea, y el permiso desaparece en la siguiente visita.
- Cada línea puede llevar su porqué en un comentario.

### Negativas

- Quien tenga la pestaña «Zonas» puede dar permiso de solicitar por cualquier
  centro. Es el mismo perfil que ya decide quién atiende cada zona.
- La lista guarda identificadores de personal de los centros. No son datos de
  personas atendidas (ADR-0003), y solo los ve ese perfil.
- Un usuario mal escrito no da error: sale entre los que no tienen cuenta,
  junto a quienes aún no han entrado nunca.
