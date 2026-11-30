---
id: ADR-0008
title: "Sangría con cuatro espacios"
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

# ADR-0008: Sangría con cuatro espacios

## Estado

Propuesta

## Contexto

El estándar de WordPress (WPCS) exige tabuladores, y los aplicativos
hermanos los usan. Quien mantiene el equipo prefiere espacios en el código
nuevo. Mezclar los dos en un mismo repositorio, o desactivar la comprobación,
no es aceptable.

## Problema

¿Tabuladores, como los hermanos, o espacios, como prefiere quien mantiene?

## Decisión

Cuatro espacios en todo el PHP de este repositorio, comprobado por PHPCS: se
desactiva `Generic.WhiteSpace.DisallowSpaceIndent` y se exige
`Generic.WhiteSpace.DisallowTabIndent`, con `ScopeIndent`,
`ArrayIndentation` y `FunctionCallSignature` ajustados a cuatro espacios
(`.phpcs.xml.dist`). `.editorconfig` dice lo mismo para PHP, JavaScript y
CSS. Los scripts heredados de los hermanos se convirtieron con PHPCBF.

## Consecuencias

### Positivas

- Un único formato en todo el repositorio, comprobado en CI.

### Negativas

- Copiar código de un hermano exige pasar `make fix`.

### Neutras

- Las skills de terceros de `.agents/skills/` se dejan tal cual vienen.
