---
id: ADR-0010
title: "El listado de zonas da el perfil, y la cuenta del centro no solicita"
status: Propuesta
date: 2026-12-01
related:
  issues: []
  prs: []
  sdds: []
  adrs: [ADR-0004, ADR-0005, ADR-0008]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0010: El listado de zonas da el perfil, y la cuenta del centro no solicita

## Estado

Propuesta

## Contexto

En la primera semana de uso aparecieron dos situaciones que el aplicativo no
explicaba:

1. **Quien atiende una zona no tenía el perfil.** El permiso para atender ya
   sale de la lista de «Zonas»: `Access::attend_by_zones_list()` lo da a quien
   figura en ella con el correo de su cuenta (`src/Pse/Access/Access.php`,
   ADR-0004). Pero la cuenta que crea el inicio de sesión corporativo la
   primera vez que alguien entra es la de un suscriptor sin perfil. Atiende,
   pero en Usuarios no se distingue de nadie, y la administración tenía que
   darle el perfil a mano.
2. **Se entraba con la cuenta del centro.** Cada centro tiene una cuenta
   compartida cuyo usuario, o el correo antes de la arroba, es su código.
   Quien entraba con ella veía «Su cuenta no tiene ningún perfil…» y escribía
   pidiendo acceso, sin saber que la solicitud la hace la dirección con su
   propio usuario. Las instrucciones del programa dicen quién solicita: la
   dirección, o la persona en quien delegue, comunicada por la coordinación
   del programa.

## Problema

¿Cómo se da el perfil a quien atiende sin trabajo manual, y qué se hace con la
cuenta del centro?

## Factores de decisión

- Una sola fuente de quién atiende: la lista de «Zonas» (ADR-0004).
- Lo que da la lista lo quita la lista, pero no lo que alguien dio a mano.
- Saber quién hizo cada solicitud: una cuenta compartida no es de nadie.
- Que quien se equivoca de cuenta sepa qué hacer sin escribir a soporte.
- Nada de la organización en el código (ADR-0002).

## Alternativas consideradas

### Opción 1: Perfil a mano en Usuarios

Es lo que había. Cada alta y cada sustitución son trabajo de administración,
y se olvida.

### Opción 2: La lista da el perfil al entrar, con marca

Al entrar, si el correo de la cuenta está en «Zonas», se añade el perfil de
psicología y se deja una marca en una opción de usuario (es de este sitio,
ADR-0008). Si la persona sale de la lista y tiene la marca, se le quita. Si el
perfil se lo dio alguien a mano, no hay marca y no se toca.
En contra: el perfil
cambia en la siguiente visita, no al guardar «Zonas».

### Opción 3: Permitir solicitar con la cuenta del centro

Quita el atasco, pero las solicitudes quedarían a nombre de una cuenta que usa
cualquiera con la contraseña del centro: no se sabe quién pidió la
intervención ni quién cambió su estado, y se salta la delegación que las
instrucciones encargan a la coordinación.

### Opción 4: No dejar solicitar con la cuenta del centro, y decírselo

Se reconoce la cuenta del centro porque su usuario, o el correo antes de la
arroba, es un código de ocho cifras que está en el catálogo de centros
(ADR-0007). En lugar del mensaje genérico, se le dice que ha entrado con la
cuenta del centro, que solicita la dirección con su propio usuario y que una
delegación se comunica a la coordinación, nombrada con el rótulo de su perfil.

## Decisión

Haremos las opciones 2 y 4:

- `Access::sync_zone_role()`, en `init` 12, da y quita el perfil
  `pse_psychologist` según la lista, con la marca `pse_role_from_zones`
  (`update_user_option()`).
- `Access::centre_account_code()` reconoce la cuenta del centro, y
  `Views::screen()` le muestra por qué no tiene acceso.

## Consecuencias

### Positivas

- En Usuarios se ve quién atiende sin tocar nada a mano.
- Quien entra con la cuenta del centro sabe qué hacer, y deja de escribir a
  soporte.
- Cada solicitud sigue siendo de una persona concreta.

### Negativas

- El perfil aparece o desaparece en la siguiente visita de la persona, no al
  guardar «Zonas».
- Si un centro usa como usuario algo que no es su código, su cuenta no se
  reconoce y ve el mensaje genérico.
