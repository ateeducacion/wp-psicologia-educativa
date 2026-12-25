# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y versionado [SemVer](https://semver.org/lang/es/).

La versión de este fichero es la **única** fuente de verdad: `make bundle` la
lee de la cabecera superior y la escribe en el `@version` del bundle.
`make release` crea el tag y la release en GitHub; el despliegue de los snippets
en el sitio de destino se hace después.

## [Unreleased]

## [0.5.0] — 2026-12-25

### Añadido

- **El asunto de una solicitud se puede corregir**, con un perfil nuevo, «Corrección de asuntos», que se da además del de coordinación: en el listado de todas las solicitudes, «Corregir» abre la lista de asuntos. La fila dice quién lo corrigió por última vez, cuándo y qué ponía antes. El centro, quien atiende y la coordinación sin ese perfil no pueden cambiarlo (ADR-0005, adenda)

## [0.4.2] — 2026-12-25

### Añadido

- **Historial de las listas de «Zonas»**: cada guardado que cambia algo guarda antes la versión que sustituye, con quién la sustituyó y cuándo; se conservan las veinte últimas. La pantalla dice quién hizo la última modificación y, en «Versiones anteriores», cuántas líneas tenía cada lista y un botón «Restaurar esta versión», que también queda en el historial (ADR-0014)

### Corregido

- **Una lista de «Zonas» ya no se vacía sin querer**: si al guardar una lista que tenía líneas llega vacía o con menos de la mitad, no se guarda; la pantalla avisa, devuelve lo que se pegó y pide marcar «Sí, quiero sustituir la lista» (ADR-0014)

## [0.4.1] — 2026-12-24

### Cambiado

- El kit se encarga de Plugin Check y de validar el informe. `make check-kit` verifica las referencias y los archivos generados. `make check-wp-env` aprovecha la provisión de PHPUnit. En Psicología también corre la suite con `WP_MULTISITE=1`. Así se prueba el alta de una persona que aún no pertenece al sitio. La cobertura se sigue midiendo en sitio único.
- **El desarrollo pasa al kit `wp-snippet-app-kit`**. El empaquetador, la sincronización con Code Snippets, el `Makefile` común, los presets de PHPCS, PHPMD y PHPUnit y el workflow de CI son los compartidos (ADR-0013). El bundle cambia solo donde ya estaba previsto: una línea en blanco antes de la guarda de doble carga, un espacio al final de una línea y la descripción de la cabecera. El nombre, el ámbito, la prioridad, la etiqueta y el estado en Code Snippets no cambian.
- PHP mínimo 8.3 en `composer.json`, `.phpcs.xml.dist` y la documentación.
- `summary` exige también el informe SARIF de PHPMD. Se conserva el análisis semanal y la comparación con `main` en Code Scanning.

### Eliminado

- `build/pack-snippet.php`, `scripts/sync-snippets.php`, `scripts/snippet-check.php`, `scripts/lib/snippet-sync.php` y su test: los hace la CLI del kit (`make bundle`, `make sync-snippets`, `make check-snippets`).
- El workflow de actualización de skills (las del kit vienen con el kit).

## [0.4.0] — 2026-12-09

### Añadido

- **Personas autorizadas a solicitar, en «Zonas»**: una cuarta lista, «persona; código del centro», con la que la coordinación da permiso para solicitar por un centro a quien no es su dirección según el acceso: la dirección que el acceso no reconoce o la persona en quien la dirección delega. La persona se escribe por su usuario o su correo, y para darla de baja se borra su línea. La pantalla avisa de quién de la lista no tiene cuenta todavía (ADR-0012)

## [0.3.1] — 2026-12-04

### Corregido

- **Un centro asignado de otro equipo ya no abre ese equipo entero**: quien tiene en «Profesional de cada centro» un centro de otra zona ve y atiende las solicitudes de ese centro, no las de toda su zona. Su propia zona la sigue viendo entera (ADR-0011, adenda)

## [0.3.0] — 2026-12-03

### Cambiado

- **El aviso va a quien atiende el centro**: en «Zonas» hay una tercera lista, «Profesional de cada centro» (código del centro; correo). El aviso de una solicitud llega solo a quien atiende ese centro y, si el centro no está en la lista, a toda su zona, como hasta ahora. Quien figura en ella ve las solicitudes de la zona de sus centros y recibe el perfil de psicología (ADR-0011)

### Añadido

- **Comentarios en las listas de «Zonas»**: lo que va tras # no cuenta y se conserva al guardar, para agrupar por equipo o anotar algo (ADR-0011)

## [0.2.2] — 2026-12-01

### Añadido

- **Perfil automático para quien atiende**: quien figura en «Zonas» con el correo de su cuenta recibe el perfil de psicología al entrar, y lo pierde al salir de la lista si se lo dio la lista. El perfil dado a mano en Usuarios no se toca (ADR-0010)
- **Aviso a la cuenta del centro**: quien entra con la cuenta compartida de un centro ve que con ella no se solicita, que lo hace la dirección con su propio usuario y a quién se comunica una delegación, en lugar del mensaje genérico de «Sin acceso» (ADR-0010)

## [0.2.1] — 2026-11-25

### Cambiado

- Con la redacción de la coordinación: el estado «No realizada» pasa a llamarse **«Baja»**, y las opciones de la autorización, a «Se cuenta con la autorización familiar firmada (alumnado menor de edad)» y «No requiere autorización familiar (alumnado mayor de edad)». Las solicitudes ya registradas conservan su valor

## [0.2.0] — 2026-11-25

### Añadido

- **Tipo de intervención**: al solicitar, el centro indica si la intervención es individual o grupal. Sale en los listados, se puede filtrar y se cuenta en «Estadísticas»
- **Autorización**: al solicitar, el centro declara si tiene la autorización de la familia (menor de edad) o si no la precisa (mayor de edad), junto a un texto de declaración responsable. Sin autorización no se puede solicitar; el documento lo guarda el centro y no se sube al aplicativo
- **Estado «No realizada»**, para la intervención que no se llega a hacer, por ejemplo porque la familia retira la autorización
- El CSV exportado lleva dos columnas más al final: tipo y autorización

### Cambiado

- **Asuntos por defecto**: «Violencia de género» e «Identidad de género» pasan a ser dos asuntos, e «Intervención grupal o preventiva» deja de ser un asunto, porque ahora es el tipo. El orden de la lista es el de prioridad
- Las solicitudes anteriores a esta versión muestran «—» en tipo y autorización

### Pendiente antes de desplegar

- La lista definitiva de asuntos de la coordinación, en el filtro `pse_subjects` del snippet de despliegue
- El texto legal de la declaración de autorización, en el filtro `pse_authorization_statement`, si se quiere cambiar el que trae por defecto
- Borrar las solicitudes de prueba del sitio: las que usan los asuntos antiguos mostrarían el identificador del asunto en vez de su nombre

## [0.1.2] — 2026-11-16

### Cambiado

- **Quien está en la lista de «Zonas» atiende su zona aunque no tenga el perfil de psicología.** Una baja se resuelve desde «Zonas», cambiando el correo de quien está de baja por el de quien la sustituye, sin pedir a la administración que le dé el perfil

## [0.1.1] — 2026-11-10

### Cambiado

- **La zona de cada centro sale del catálogo de centros**, de su equipo de orientación de zona, en cuanto la copia del catálogo lo trae. La coordinación ya solo tiene que decir quién atiende cada zona; la lista de centros queda para los que el catálogo deja sin zona o la tienen distinta
- En «Zonas», una zona se puede escribir por su nombre o por el código de su equipo, y la pantalla enseña las zonas que conoce el catálogo

## [0.1.0] — 2026-11-10

### Añadido

- **Solicitar una intervención**: la dirección del centro entra, el aplicativo pone su centro y la fecha, y solo elige un asunto de una lista cerrada. No hay ningún campo de texto libre: la solicitud no guarda datos de personas atendidas
- **Solicitudes de mi centro**: cada solicitud con su número, su asunto y su estado
- **Solicitudes de mi zona**: quien atiende una zona ve las de sus centros y cambia su estado —pendiente, en atención o atendida—
- **Aviso por correo** a quien atiende la zona, con el número y el centro pero sin el asunto
- **Solicitudes**: la coordinación las ve todas, las filtra por estado, asunto, zona y municipio, y las exporta en CSV
- **Estadísticas**: cuántas solicitudes por mes, asunto, zona, municipio e isla
- **Zonas**: la coordinación pega qué centros tiene cada zona y el correo de quien la atiende
- Tres roles —dirección de centro, psicología educativa y coordinación—, con filtros para que quien despliega use los roles y la meta de centro que ya tenga
- La plataforma de los aplicativos hermanos: empaquetado para Code Snippets, entorno con `wp-env`, vista previa en WordPress Playground, datos de demostración inventados y comprobaciones
