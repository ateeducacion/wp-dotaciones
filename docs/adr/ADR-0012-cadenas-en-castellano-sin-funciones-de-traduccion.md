---
id: ADR-0012
title: "Cadenas de la interfaz en castellano, sin funciones de traducción"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: []
  adrs: [ADR-0002]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0012: Cadenas de la interfaz en castellano, sin funciones de traducción

## Estado

Propuesta

## Contexto

El encargo pedía internacionalizar las cadenas con las funciones de
WordPress. Ninguno de los aplicativos hermanos lo hace: escriben las cadenas
en castellano y las escapan al pintarlas. Un bundle de Code Snippets no tiene
dónde cargar un fichero de traducciones, y el aplicativo solo se usa en
castellano.

## Problema

¿`__()` y un dominio de texto, o castellano directo como los hermanos?

## Decisión

Castellano directo, escapado con `esc_html()` / `esc_attr()` al escribirse,
como los hermanos. Si un día hiciera falta otro idioma, las cadenas están en
`PublicFront/Views.php`, `Access/Guard.php`, `Sync/*` y `Admin/*`, y se
envolverían en `__( …, 'dot' )`, que es el dominio reservado.

## Consecuencias

### Positivas

- Coherente con el resto de aplicativos y sin ficheros de idioma que no se
  podrían desplegar.

### Negativas

- Traducir requeriría tocar esas clases.
