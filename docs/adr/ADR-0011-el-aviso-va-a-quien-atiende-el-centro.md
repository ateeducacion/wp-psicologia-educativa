---
id: ADR-0011
title: "El aviso va a quien atiende el centro, y las listas admiten comentarios"
status: Propuesta
date: 2026-12-03
related:
  issues: []
  prs: []
  sdds: []
  adrs: [ADR-0004, ADR-0006, ADR-0010]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0011: El aviso va a quien atiende el centro, y las listas admiten comentarios

## Estado

Propuesta

## Contexto

El aviso de una solicitud nueva iba a todos los correos de la zona del centro
(`Mailer::message()` con `Zones::emails()`, ADR-0004 y ADR-0006). Una zona es
un equipo de orientación de zona y en un mismo equipo hay varias personas de
psicología, cada una con sus centros. Con el aplicativo en uso, cada
profesional recibía también los avisos de los centros de sus compañeras y
compañeros. La coordinación del programa ha pedido que el aviso llegue
**solo** al profesional asociado al centro que solicita.

Ninguna de las dos listas de «Zonas» dice qué profesional atiende qué centro:
una dice la zona de cada centro y la otra quién atiende cada zona.

Además, las listas se guardaban ya interpretadas y se volvían a escribir a
partir de los datos, así que no había forma de anotar nada en ellas (a qué
equipo pertenece un bloque de líneas, por qué un centro tiene otra zona).

## Problema

¿Cómo se sabe a quién avisar de una solicitud, sin perder avisos mientras la
coordinación no haya pegado el reparto por centro? ¿Cómo se anotan las listas?

## Factores de decisión

- Que el aviso llegue a quien va a atender la solicitud, y a nadie más.
- Que ninguna solicitud se quede sin aviso mientras falte el reparto.
- No cambiar quién ve qué: las solicitudes de la zona siguen a la vista de
  todo el equipo, que puede cubrir una ausencia.
- Una sola pantalla, la de «Zonas», que ya mantiene la coordinación.

## Alternativas consideradas

### Opción 1: Partir las zonas en una por profesional

Cada profesional sería su propia «zona», y la lista «código; zona» diría sus
centros. Funciona sin código nuevo, pero rompe la zona como equipo: las
estadísticas «Por zona» contarían personas, y quien cubre a un compañero
dejaría de ver sus solicitudes.

### Opción 2: Una tercera lista, «código de centro; correo»

Dice qué profesional atiende cada centro. El aviso va a los correos del centro
y, si el centro no está en la lista, a toda la zona, como hasta ahora. Quien
está en esta lista ve la zona de sus centros aunque no esté en la de la zona,
para que no haga falta escribirle dos veces.
En contra: una lista más que mantener, y mientras no esté completa algunos
avisos seguirán yendo a toda la zona.

### Opción 3: Sin aviso si el centro no tiene profesional

Cumple al pie de la letra «solo al profesional del centro», pero mientras no
se pegue el reparto ninguna solicitud avisaría a nadie.

## Decisión

Haremos la opción 2:

- `Zones::OPTION_CENTRE_STAFF` guarda «código => correos», que se pega en
  «Profesional de cada centro» (`Zones::parse_centre_staff()`).
- `Zones::recipients()` decide el aviso: los correos del centro o, sin ellos,
  los de la zona. Lo usan `Mailer::message()` y el mensaje que ve el centro al
  solicitar.
- `Zones::of_email()` suma la zona de los centros que atiende cada correo, así
  que esta lista también da el perfil y el permiso de atender (ADR-0010).

Y en las tres listas, lo que va tras `#` es un comentario: no cuenta al
interpretarlas, y el texto se guarda tal como se pegó
(`Zones::OPTION_TEXTS`), para que el comentario siga ahí la próxima vez. Sin
texto guardado, la lista se rehace a partir de los datos, como antes.

## Consecuencias

### Positivas

- Cada profesional recibe solo los avisos de sus centros.
- Mientras falte el reparto de un centro, el aviso sigue llegando a la zona.
- Las listas se pueden agrupar y anotar.

### Negativas

- Si un centro cambia de profesional y nadie actualiza la lista, el aviso va a
  quien ya no lo atiende. La solicitud sigue a la vista de toda la zona.
- Un `#` dentro de una línea corta lo que sigue; ni los códigos ni los correos
  lo llevan.

## Adenda — 2026-12-04

La decisión decía que `Zones::of_email()` suma la zona de los centros que
atiende cada correo. No tuvo en cuenta que el reparto por centro puede dar a una
profesional un centro de **otro** equipo, que atiende por cercanía. Con la suma,
esa persona veía todas las solicitudes del otro equipo, y podía cambiar su
estado, aunque solo tuviera asignado uno de sus centros. Lo comunicó una de las
profesionales afectadas y se comprobó entrando con su cuenta.

Lo que cambia (versión 0.3.1):

- `Zones::of_email()` devuelve solo las zonas de la lista «zona; correo».
- `Zones::centres_of_email()` devuelve los centros de «Profesional de cada
  centro», **sueltos**: un centro asignado da ese centro, no su zona.
- «Solicitudes de mi zona» y el permiso de atender (`Access::attends()`) miran
  las dos cosas: la zona de la solicitud o su centro (`Requests::query()` con
  `centres`).
- El perfil y el permiso de atender salen de cualquiera de las dos listas
  (`Zones::listed()`), como hasta ahora.

Quien solo figura en la lista por centro ve ya solo sus centros, no la zona
entera. Dentro de un equipo nada cambia: quien está en la lista de la zona sigue
viendo todas sus solicitudes y puede cubrir una ausencia.
