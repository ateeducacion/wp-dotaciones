---
id: ADR-0019
title: "El andamiaje de desarrollo viene del kit wp-snippet-app-kit"
status: Propuesta
date: 2026-12-16
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0001, ADR-0002, ADR-0008]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "subq-savant-1.4-free"
---

# ADR-0019: El andamiaje de desarrollo viene del kit wp-snippet-app-kit

## Estado

Propuesta

## Contexto

Este aplicativo comparte con los hermanos el mismo andamiaje: un empaquetador
que convierte `src/Dot/` en un snippet de Code Snippets, la sincronización de
`snippets/` con el plugin, el `Makefile`, los presets de PHPCS, PHPMD y PHPUnit,
el CI y las skills de agentes. Cada aplicativo lo tenía copiado y cada
corrección había que llevarla a mano a todos.

[`wp-snippet-app-kit`](https://github.com/ateeducacion/wp-snippet-app-kit) es
la base de desarrollo compartida que el equipo publicó como paquete de Composer
de desarrollo, en la etiqueta `v1.0.0`. No es un plugin: en producción no queda
nada de él, solo el snippet generado.

## Problema

¿Se sigue manteniendo el andamiaje copiado en este repositorio o se adopta el
kit?

## Factores de decisión

- Quien mantiene un aplicativo mantiene los demás: lo distinto cuesta.
- Las soluciones ya probadas (doble evaluación de Code Snippets, guardas por
  clase y por función, sincronización por contenido) no se redescubren.
- El kit es la referencia común del CI, las skills y los presets; divergir
  significa revisar por separado cada corrección.
- Este aplicativo tiene cosas propias que el kit no puede decidir: la sangría
  de cuatro espacios (ADR-0008), las capturas por perfil, Plugin Check, la
  provisión de roles y demo, y las reglas de privacidad.

## Alternativas consideradas

### Opción 1: dejar el andamiaje copiado

Es lo que había. Nada se rompe hoy, pero cada corrección del empaquetador o del
sincronizador hay que llevarla a mano y los aplicativos divergen en silencio.

### Opción 2: copiar el andamiaje de un hermano migrado

Trae el dominio y las decisiones de ese aplicativo, y no resuelve el problema:
la copia vuelve a envejecer.

### Opción 3: adoptar el kit como dependencia de desarrollo

El kit se instala en `require-dev` desde su repositorio de GitHub, con `^1.0`,
y el aplicativo declara en `snippet-app.json` lo que es suyo. Los objetivos
comunes vienen de `make/common.mk`; los propios, de este `Makefile`.

## Decisión

Adoptaremos `ateeducacion/wp-snippet-app-kit` `^1.0` como dependencia de
desarrollo de Composer, con PHP 8.3 como mínimo, y borraremos el empaquetador y
el sincronizador propios. Lo que el aplicativo hace distinto se nombra en
`SNIPPET_APP_OVERRIDES` o se escribe después del `include`; lo que `make check`
debe correr además se pone en `SNIPPET_APP_CHECK`.

## Consecuencias

### Positivas

- Un solo empaquetador, un solo sincronizador y un solo CI compartido con los
  hermanos.
- Las correcciones del kit llegan con una actualización de Composer.
- Las skills de terceros llegan versionadas y con su licencia.

### Negativas

- El bundle no es byte a byte el del empaquetador antiguo: el kit quita el
  espacio al final de línea antes de un comentario, deja una línea en blanco
  menos antes de la guarda y escribe la descripción de la cabecera tal como dice
  el manifiesto. Se revisó el diff completo y no hay ninguna otra diferencia.
- Hay que actualizar el kit, el workflow de CI y el zip del blueprint a la vez
  (issue #75 del kit).
- El manifiesto no sabe comprobar shortcodes: `[dot_allocations]` se sigue
  comprobando con `scripts/check-shortcode.php`, dentro de la provisión.

### Neutras

- Producción no cambia: sigue siendo un único snippet en Code Snippets, con el
  mismo nombre, ámbito, prioridad y comportamiento.
- El CI del kit define los jobs `lint` y `test`; la regla de la rama tendrá que
  pedirlos con su nombre nuevo y el `summary` (ver el PR de la migración).

## Adenda propuesta el 2026-12-18 · Comprobaciones del kit

```yaml
ai_assistance:
  tool: "Codex"
  model: "GPT-6"
```

La primera propuesta refleja las limitaciones de v1.0.0. Esta adenda
sustituye el guion para el shortcode y la recomendación de exigir por
separado los nombres de los jobs. La regla propuesta exige `summary` y
conserva la aprobación existente. Los controles de ámbitos y de Plugin
Check forman parte de `ci / test`, también en PR sin capturas.

El borrador fija en Composer, el workflow y el ZIP el mismo
[commit integrado del kit](https://github.com/ateeducacion/wp-snippet-app-kit/commit/d31c1deb4ebed52a5e88c09f1b371421ce058470e798dbf37f274d201887682b).
La [prueba de instalación limpia](https://github.com/ateeducacion/wp-snippet-app-kit/actions/runs/50303134224)
comprueba las tres referencias. La excepción a las etiquetas acaba con el
borrador. `make check-kit` detecta discrepancias y archivos pendientes de
regenerar, pero no determina si se ha publicado una versión.

El envoltorio, la instalación y la lectura del informe de Plugin Check se
mantienen en el kit. Cambiar el veredicto exige actualizar el kit. Se
conservan las exclusiones `plugin_readme` y `offloading_files` por el formato
de snippet y el uso de jsDelivr con SRI, como documenta `5e87434:Makefile`.
Cualquier error o aviso hace fallar el job. `make check-wp-env` usa el entorno
ya provisionado. Si falla, la cobertura no se ejecuta y `summary` falla.
La cobertura puede reconfigurar Xdebug.

En Dotaciones se exige también `make check-scope`, aunque se omita la
captura de imágenes. El manifiesto declara la clase de la página y el
shortcode `dot_allocations`.

## Adenda — 2026-12-18 · Nombre del envoltorio de Plugin Check

```yaml
ai_assistance:
  tool: "Codex"
  model: "GPT-6"
```

El [PR 85 del kit](https://github.com/ateeducacion/wp-snippet-app-kit/pull/85)
corrige el nombre del envoltorio temporal cuando el identificador tiene pocas
letras. Se conservan el identificador y la política de avisos de este aplicativo.
Tras la [prueba de instalación](https://github.com/ateeducacion/wp-snippet-app-kit/actions/runs/50324613159),
el borrador actualiza Composer, el workflow y el ZIP al
[commit integrado](https://github.com/ateeducacion/wp-snippet-app-kit/commit/d0bbc6b0cb1f532fc01c765050e65ad9932d7e0e1d57664a3ac95cd19c4dc5ed).
