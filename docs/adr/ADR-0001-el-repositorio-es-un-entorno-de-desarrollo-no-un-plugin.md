---
id: ADR-0001
title: "El repositorio es un entorno de desarrollo, no un plugin"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0002]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0001: El repositorio es un entorno de desarrollo, no un plugin

## Estado

Propuesta

## Contexto

El aplicativo se despliega en un subsitio del multisitio institucional de
WordPress. En ese sitio solo se puede pegar código en el plugin Code
Snippets: no hay acceso al sistema de ficheros del servidor ni se pueden
instalar plugins propios. Los aplicativos hermanos del equipo, aunque sus
repositorios lleven el prefijo `wp-`, siguen el mismo modelo: código modular
en `src/`, empaquetado en un único snippet con `make bundle` y sincronizado
con Code Snippets.

## Problema

¿Cómo se organiza y se entrega el código si el destino no admite plugins?

## Factores de decisión

- Restricción real de producción: solo Code Snippets.
- Código legible, probado y revisable, no pegado a mano en el escritorio.
- Un único artefacto reproducible a partir del código fuente.
- Las mismas herramientas que los aplicativos hermanos.

## Alternativas consideradas

### Opción 1: plugin convencional

Cabecera de plugin, `register_activation_hook()`, rutas con
`plugin_dir_path()`. No se puede instalar en el destino: descartada mientras
no haya una autorización expresa para instalar plugins propios.

### Opción 2: snippets escritos a mano en el escritorio

Sin control de versiones, sin tests y sin revisión. Descartada.

### Opción 3: código modular empaquetado como snippet

`src/Dot/` con una clase por fichero, una lista de carga única
(`load-order.php`) que comparten el arranque de desarrollo y el empaquetador,
y un bundle autocontenido —con el CSS y el JavaScript dentro— que se pega en
Code Snippets.

## Decisión

Opción 3. El repositorio es el entorno de desarrollo; los artefactos de
producción son `snippets/dot-dotaciones-app.bundle.php` (generado, nunca se
edita) y `snippets/roles-and-profiles.php`. Sin cabecera de plugin, sin hooks
de activación y sin rutas de plugin. Las inicializaciones son idempotentes y
se hacen en `init`. Un mu-plugin de `scripts/mu-plugins/` existe solo en
desarrollo.

## Consecuencias

### Positivas

- Se puede desplegar donde se puede: en Code Snippets.
- El bundle se reconstruye siempre igual desde el código y lleva la versión
  del CHANGELOG.

### Negativas

- El empaquetador impone reglas: nada de `declare(strict_types=1)`, nada de
  interpolación `{$x}` y cada clase envuelta en `class_exists()`, porque
  Code Snippets vuelve a evaluar el código al guardar.
- Si algún día se autoriza instalar plugins, habrá que reempaquetar.

### Neutras

- `make check-snippets` comprueba que el bundle sobrevive al guardado de Code
  Snippets, que el mu-plugin no prueba.
