# Convenciones del repositorio

El detalle de las convenciones que resume [AGENTS.md](../AGENTS.md): idiomas, registro de decisiones y CI.
Las demás —permisos, qué no se publica, reglas duras— están enteras allí.

## Idiomas

Qué va en cada idioma. Si algo no está en esta tabla, va en castellano: es lo
que lee una persona.

| Qué | Idioma |
|--|--|
| Identificadores que se llaman: clases, métodos, funciones, nombres de fichero | **inglés** |
| Variables y parámetros locales | **inglés** |
| Slugs, claves de meta y sus valores, roles, opciones y hooks | **inglés** |
| Nombres de test | **inglés** (son funciones) |
| Docblocks (`/** … */`) | **inglés** |
| Comentarios sueltos (`// …`) | **castellano** si explican una regla del dominio o una decisión; inglés si son puramente técnicos |
| Cadenas de la interfaz, etiquetas, mensajes de error y avisos | **castellano** |
| ADR, SDD, requisitos, planes, `CHANGELOG`, `README`, este fichero | **castellano** |
| Mensajes de commit, títulos y descripciones de PR | **castellano** |
| `Makefile`: `help` y comentarios | **castellano** |
| URL de las páginas | **castellano** |

**La raya está entre lo que lee una máquina y lo que lee una persona**: en
inglés el slug del tipo de contenido, las claves de
meta y sus valores (`pse_status`, `in_progress`), los roles
(`pse_psychologist`), las opciones, los hooks y las clases que los reflejan. En
castellano las cadenas, las etiquetas, los rótulos de rol y las URL de las
páginas, que se comparten y se teclean.

Los nombres de las zonas son **datos**, no identificadores: van como los
escriba quien coordina.

**Por qué los comentarios del dominio van en castellano:** quien los lee
—persona o agente— tiene que enlazarlos con el requisito y con la cadena que
sale en pantalla, y ambos están en castellano. Los docblocks no: describen la
API, sus etiquetas ya son inglesas y las revisa WPCS.

## Política ADR/SDD

Toda decisión no trivial de IA se registra en `docs/adr/` o `docs/sdd/` con
`ai_assistance` (tool, model). Plantillas e índices en esos directorios; el ID
es `max(existentes) + 1`, con ceros a la izquierda, y nunca se reutiliza.

Una ADR aceptada **no se reescribe**: se le añade una `## Adenda — AAAA-MM-DD`,
o se crea una ADR nueva con `supersedes` / `superseded_by` y se actualiza
`registro.md`.

La raya está en **publicado**. Mientras una ADR no haya salido del repositorio
—sin commit, sin enlace compartido— no es todavía la dirección de nadie y se
corrige en su propio texto; ahí es donde se consolida y se renumera. En cuanto
hay commit, el identificador y el texto se congelan y toda corrección es adenda
o ADR nueva.

Evidencia antes que preferencia: cada afirmación técnica lleva su fuente
verificable (ruta del repo con línea, documentación oficial, experimento
reproducible, PR o ADR previa). Los contras se escriben con la misma dureza
que los pros.

## Workflows y CI

- **CI:** `ci.yml` llama a `app-ci.yml` del kit ([ADR-0013](adr/ADR-0013-el-kit-solo-se-instala-en-desarrollo.md)).
  `make check-kit` verifica las referencias de Composer, CI y Playground,
  las skills y los bundles. Durante el borrador se fija un commit integrado.
  `ci / test` ejecuta `make check-wp-env` tras provisionar y antes de medir
  la cobertura. Cualquier error o aviso de Plugin Check hace fallar el job.
  PHPUnit también se ejecuta en multisitio antes de la cobertura en sitio único.
  Los controles propios incluyen privacidad, provisión y JavaScript.
  PHPMD corre en el workflow común. Además, `phpmd.yml` guarda el informe SARIF
  en cada ejecución y los viernes. Un job aislado lo envía a Code Scanning en
  los PR del repositorio y en la rama principal. El informe es obligatorio y
  el envío es informativo.
- **`main` está protegida** por un ruleset de GitHub
  (ADR-0002):
  solo se mezcla por PR y con el check `summary` en verde, que agrupa
  `ci / lint`, `ci / test`, `Comprobaciones propias` y el informe PHPMD. Codecov
  es informativo y no bloquea. Es el mismo modelo que el kit, sin
  aprobaciones obligatorias porque el repositorio lo mantiene una sola
  persona. Es configuración del repositorio, no código. `ci.yml` corre en
  todos los PR, también en los de solo documentación, para que `summary`
  siempre exista.
