---
id: ADR-0014
title: "Las listas de «Zonas» guardan historial y avisan antes de vaciarse"
status: Propuesta
date: 2026-12-18
related:
  issues: []
  prs: []
  sdds: []
  adrs: [ADR-0004, ADR-0008, ADR-0011, ADR-0012]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0014: Las listas de «Zonas» guardan historial y avisan antes de vaciarse

## Estado

Propuesta

## Contexto

Las cuatro listas de «Zonas» deciden quién ve cada solicitud, a quién se avisa
y quién más puede solicitar (ADR-0004, ADR-0011, ADR-0012). Se guardan juntas
con un solo botón y cada guardado sustituye lo anterior
(`Zones::save()` y `Requesters::save()`, en `src/Pse/Centre/Zones.php` y
`src/Pse/Access/Requesters.php`).

En uso, alguien con permiso para «Zonas» guardó la pantalla con la lista
«Profesional de cada centro» vacía. Quien atiende los centros dejó de ver sus
solicitudes. No quedaba rastro de quién ni de cuándo, y lo anterior solo se
pudo recuperar de una copia de la base de datos de días antes.

## Problema

¿Cómo se evita que un guardado vacíe una lista sin querer, y cómo se sabe quién
cambió las listas y se vuelve a una versión anterior sin tocar la base de
datos?

## Factores de decisión

- Que lo resuelva quien coordina, desde la misma pantalla.
- Que no cambie cómo se pegan las listas ni lo que ya funciona.
- Que no cargue cada página: el historial solo se lee en «Zonas».
- Lo del sitio va en una opción del sitio (ADR-0008).

## Alternativas consideradas

### Opción 1: confiar en las copias de la base de datos

Sin código. Pero no dice quién hizo el cambio, la copia puede ser de días antes
y restaurarla pasa por la administración.

### Opción 2: un registro de auditoría general

Una tabla o un tipo de contenido con cada cambio del aplicativo. Más de lo que
hace falta: lo único que se puede romper así son estas listas.

### Opción 3: historial de las listas en una opción, y aviso antes de vaciar

Antes de cada guardado que cambia algo, la versión que se sustituye se guarda
con quién la sustituyó y cuándo, en una opción que no se autocarga, con las
veinte últimas. La pantalla dice quién hizo el último cambio, lista las
versiones y permite restaurar una. Y si una lista que tenía líneas llega vacía
o con menos de la mitad, no se guarda sin marcar «Sí, quiero sustituir la
lista».

## Decisión

Haremos la opción 3. Restaurar pasa por el mismo guardado, así que también
queda en el historial y se puede deshacer. Lo que se pegó y el aviso retuvo se
guarda unos minutos en un transitorio de quien lo pegó, para devolvérselo en el
formulario sin que tenga que volver a pegarlo.

## Consecuencias

### Positivas

- Un vaciado por error se para antes de guardarse, y si se confirma se deshace
  desde la pantalla.
- Se sabe quién cambió las listas y cuándo.

### Negativas

- La opción del historial crece con el tamaño de las listas: veinte veces las
  cuatro listas. Con listas de cientos de líneas sigue siendo poco.
- Dos guardados en el mismo segundo comparten la hora con la que se restaura;
  se restaura el más reciente.

### Neutras

- El historial no guarda datos de personas atendidas (ADR-0003): solo las
  listas de profesionales, centros y cuentas que ya estaban en el sitio.
