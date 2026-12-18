---
id: ADR-0020
title: "Publicar y retirar las capturas en un runner aislado"
status: Propuesta
date: 2026-12-18
related:
  issues: []
  prs: [18]
  sdds: []
  adrs: [ADR-0019]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Codex"
  model: "GPT-6"
---

# ADR-0020. Publicar y retirar las capturas en un runner aislado

## Estado

Propuesta

## Contexto

[El PR 18](https://github.com/ateeducacion/wp-dotaciones/pull/18) conserva las
capturas de las vistas de cada perfil. En `285a893`, los workflows de
publicación y retirada podían reutilizar un runner propio que hubiera
ejecutado la provisión del PR. El enlace del informe usaba el identificador de
la publicación. El ZIP pertenece a la ejecución de captura.

## Problema

La captura ejecuta código de la propuesta. Publicar o retirar imágenes y
editar la descripción requiere permisos de escritura. GitHub documenta los
[riesgos de compartir runners y artefactos](https://docs.github.com/en/actions/reference/security/secure-use)
y el [contexto de workflow_run](https://docs.github.com/en/actions/reference/workflows-and-actions/events-that-trigger-workflows#workflow_run).

## Factores de decisión

Hay que conservar los enlaces de Playground y el texto de quien escribe el PR.
Un cambio de rama o un cierre pueden llegar durante el trabajo. Las pruebas
de ámbito deben fallar en la CI aunque se omita la captura.

## Alternativas consideradas

Publicar desde el job que captura daría permisos de escritura al código del
PR. Separar los jobs y conservar el mismo runner persistente dejaría estado
compartido. Un segundo grupo de runners propios aislados exigiría configurar y
mantener infraestructura adicional.

## Decisión

`capturas.yml` usa solo lectura. `capturas-publicar.yml` y
`limpiar-capturas.yml` usan runners de GitHub, la rama predeterminada y un
grupo de concurrencia por PR. Se comprueba de nuevo el estado del PR antes de
escribir en la rama y en la descripción. Para cada PR solo se reemplaza el
bloque entre sus dos marcadores. Al cerrar se retiran imágenes y bloque.

`scripts/check-capturas-artifact.mjs` limita el tamaño y acepta solo los
ficheros esperados. Comprueba el índice, los nombres, la firma PNG, dimensiones,
bloques de cabecera, datos y fin, y el CRC de cada bloque. La rama de galería
recibe solo las imágenes. El informe HTML sigue en la ejecución de captura.

## Consecuencias

### Positivas

Las pruebas de `tests/js/gallery.test.js` cubren el rechazo de artefactos
incoherentes, la edición de la descripción y la limpieza con dos PR en un
remoto Git temporal. `make check-scope` sigue formando parte de la CI obligatoria.

### Negativas

Estas comprobaciones no descomprimen ni interpretan los píxeles. La lectura y
la escritura del PR son dos llamadas y una edición simultánea puede coincidir
con ellas. Un evento ambiguo se descarta. La limpieza necesita permiso para
editar la descripción además de escribir en la rama de galería.

### Neutras

El evento `workflow_run` solo activa este workflow cuando está en la rama por
defecto. La prueba local deja pendiente la primera ejecución real después de
que se integre el cambio.
