---
id: ADR-0013
title: "El kit solo se instala en desarrollo"
status: Propuesta
date: 2026-12-18
related:
  issues: [33]
  prs: [37]
  sdds: []
  adrs: [ADR-0002]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Codex"
  model: "GPT-6"
---

# ADR-0013. El kit solo se instala en desarrollo

## Estado

Propuesta en el [PR 37](https://github.com/ateeducacion/wp-psicologia-educativa/pull/37).

## Contexto

La ADR-0002 explica por qué se copió la infraestructura de Formación.
En `2efb321` se mantienen aquí el empaquetador de `build/`, la sincronización de
`scripts/` y las recetas de `Makefile`. La primera migración (`cc46949`) usa la
versión 1.0.0 del kit y todavía mantiene aquí el veredicto de Plugin Check.

## Problema

Un fallo al interpretar el informe del analizador obliga a corregir y probar
cada copia. A la vez, pasar todas las recetas al kit perdería decisiones del
aplicativo que comprueba `scripts/check-provision.mjs`.

## Factores de decisión

- El sitio recibe `snippets/pse-psicologia-app.bundle.php` y
  `snippets/roles-and-profiles.php`. Debe seguir funcionando sin Composer.
- La solicitud de demostración necesita que se registre `pse_request` antes de
  crear datos. La provisión crea primero los perfiles y después las solicitudes.
- En `2efb321:.github/workflows/phpmd.yml` la comparación de informes con la
  rama principal y el análisis semanal complementan la ejecución de PHPMD.

## Alternativas consideradas

Conservar las copias evita coordinar actualizaciones pero mantiene varios
analizadores y sincronizadores. Cargar una biblioteca desde el snippet
obligaría a distribuir ficheros adicionales a cada sitio.

## Decisión

Usar `ateeducacion/wp-snippet-app-kit` en `require-dev`. Declarar las salidas,
los registros de WordPress y la provisión en `snippet-app.json`. Mantener
aquí los perfiles, las zonas, los datos de ejemplo y la comprobación de privacidad.
En ambos blueprints, `Sync::run` y `Check::run` van en peticiones consecutivas
para que Code Snippets cargue lo guardado antes de comprobarlo.

El job `summary` de `.github/workflows/ci.yml` exige el éxito del workflow
común, los controles del aplicativo y el informe SARIF. La generación de
cobertura y los artefactos son obligatorios. La entrega a Codecov y a Code
Scanning es informativa. El envío del SARIF corre en GitHub sin descargar
el código del PR. El enlace de Playground fija los directorios y el
manifiesto al mismo commit.

## Consecuencias

### Positivas

- El mismo proceso de instalación sirve en local y en el CI. El comando
  `make check-provision` simula un fallo en cada paso, incluido el control
  posterior a la sincronización. Solo puede fallar la instalación del idioma.
- Se puede comprobar con `make bundle` y `vendor/bin/snippet-app bundle --check`
  que otra generación reproduce el resultado revisado.

### Negativas

- Se coordinan la dependencia, el lock, el workflow y el ZIP del blueprint.
  Un PR que use funciones posteriores a la última versión publicada debe
  probar las tres descargas con el mismo commit integrado antes de adoptarlo
  temporalmente, según [R-10.4 del kit](https://github.com/ateeducacion/wp-snippet-app-kit/blob/5bbc9d61d7a3da99d76ba7b36a1da5de1c6a2015f5cb1e3c6e70211d3746d0de/REQUIREMENTS.md).
- Con puertos compartidos se serializa wp-env y una ejecución pendiente
  sustituida por otra puede requerir un nuevo lanzamiento.

### Neutras

- `git diff 2efb321 cc46949 -- snippets` muestra el ajuste de la descripción y
  los espacios del bundle del aplicativo. Se revisan también el nombre, el
  ámbito, la prioridad y la activación en Code Snippets. El fichero de
  perfiles se conserva íntegro.
