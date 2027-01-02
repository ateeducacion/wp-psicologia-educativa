---
id: ADR-0005
title: "Tres perfiles, y el centro sale de la cuenta"
status: Aceptada
date: 2026-11-10
related:
  issues: []
  prs: []
  sdds: []
  adrs: [ADR-0003, ADR-0004]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-fable-5-2"
---

# ADR-0005: Tres perfiles, y el centro sale de la cuenta

## Estado

Aceptada

## Contexto

Usan el aplicativo las direcciones de los centros, el personal de psicología educativa y quien coordina. En el sitio de destino, el inicio de sesión ya crea las cuentas de las direcciones con su rol y guarda el código de su centro.

## Problema

¿Quién puede hacer qué, y cómo se sabe de qué centro es quien solicita?

## Factores de decisión

- El código del centro no puede venir del formulario.
- Los roles del sitio de destino no son los de este repositorio.
- Esconder una fila no es protegerla.

## Alternativas consideradas

### Opción 1: Comprobar roles

Ata el código a los nombres de rol de un despliegue.

### Opción 2: Comprobar capacidades, repartidas por un mapa que se puede filtrar

Cada cosa que se hace tiene su capacidad; el mapa rol → capacidades tiene un valor por defecto y el filtro `pse_role_caps`.

## Decisión

Haremos la opción 2. Las capacidades son `pse_request_intervention` (solicitar y ver las de su centro), `pse_attend_requests` (ver las de sus zonas y cambiar el estado), `pse_oversee_requests` (verlas todas, la estadística y la exportación) y `pse_manage_zones`. Por defecto las tienen los roles `pse_school_head`, `pse_psychologist` y `pse_coordinator`.

El centro de quien solicita se lee de la meta de usuario que diga el filtro `pse_centre_code_meta_key` (por defecto `pse_centre_code`). Sin un código de ocho cifras no se solicita ni se ve nada. Todo pasa por `Access\Access`: lo que se pinta y lo que se cambia.

## Consecuencias

### Positivas

- Quien despliega da la capacidad de solicitar al rol que ya tienen sus direcciones, sin tocar el código.
- Un solo sitio donde mirar quién ve qué.

### Negativas

- La delegación de la dirección en otra persona del centro se hace dándole a esa cuenta el rol y el código del centro; el aplicativo no la gestiona.

### Neutras

- La coordinación no cambia estados: eso es de quien atiende. La administración sí puede.
- En el escritorio, las solicitudes solo las ve la administración (`pse_manage_app`).

## Adenda — 2026-11-16

Las bajas del personal de psicología se cubren con sustituciones durante el
curso, y quien coordina no puede dar perfiles: eso es de la administración. Con
la decisión original, una sustituta en la lista de «Zonas» recibía el aviso pero
no podía entrar a atenderlo hasta que alguien le diese el rol.

Desde ahora, **estar en la lista «zona; correo» da `pse_attend_requests`**
aunque la cuenta no tenga el rol (`Access::attend_by_zones_list()`, en el filtro
`user_has_cap`). Solo esa capacidad: ver todo, las estadísticas y las zonas
siguen saliendo del rol.

- Una baja se resuelve en «Zonas»: se cambia el correo de quien está de baja por
  el de quien la sustituye. Las solicitudes van a la zona, no a la persona, así
  que la sustituta ve también las anteriores.
- Se descartó un estado por persona («en activo», «baja», «sustituto»): añade un
  dato que mantener y no cambia quién atiende, que ya lo dice la lista.
- Contra: quien tiene `pse_manage_zones` decide quién atiende. Ya lo decidía al
  elegir a quién llega el aviso; ahora también quién lo abre.

## Adenda — 2026-12-09

La delegación de la dirección ya no se hace a mano en la cuenta: la gestiona
el aplicativo con la lista «Personas autorizadas a solicitar» de «Zonas»,
que da el permiso de solicitar y el centro por el que se solicita
([ADR-0012](ADR-0012-quien-mas-solicita-lo-dice-una-lista-de-zonas.md)). El
centro sigue saliendo de la cuenta o de esa lista, nunca del formulario.

## Adenda — 2026-12-23

Los centros se equivocan a veces de asunto y no pueden cambiarlo. Hasta ahora
lo corregía la administración, y la solicitud no decía que se había corregido.

Desde ahora lo corrige, eligiendo de la misma lista cerrada (ADR-0003), quien
ve todas (`pse_oversee_requests`) **y además tiene la capacidad nueva
`pse_correct_subject`** (`Access::can_set_subject()`). La llevan la
administración y un perfil nuevo, `pse_subject_editor`, «Corrección de asuntos»,
que se da a la cuenta además del de coordinación.
Cada corrección añade una fila en `pse_subject_log`: quién, cuándo, qué ponía y
qué pone. Guardar el mismo asunto no anota nada.

- Se descartó que lo corrija el centro: una solicitud ya avisada y quizá en
  atención cambiaría sin que lo supiera quien coordina.
- Se descartó que lo corrija quien atiende: el asunto cuenta en la estadística,
  que es de la coordinación, y de quien atiende sigue siendo solo el estado.
- Se descartó que baste `pse_oversee_requests`: el perfil de coordinación lo
  tiene también quien solo consulta o mantiene las listas, y corregir un dato
  de la solicitud es otra cosa.
- Se descartó pedir a la vez coordinación y psicología: ataría el permiso a dos
  perfiles que se dan por otros motivos.
- Contra: hay un perfil más que dar en Usuarios, y al desplegar no corrige nadie
  salvo la administración hasta que se dé.
- Contra: no se avisa a nadie de la corrección. El aviso de la solicitud tampoco
  dice el asunto (ADR-0006), y quien atiende lo ve corregido en su listado.
