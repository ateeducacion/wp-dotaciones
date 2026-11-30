---
id: ADR-0003
title: "La hoja de cálculo es la fuente de verdad; el aplicativo solo consulta"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0005, ADR-0006, ADR-0007]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0003: La hoja de cálculo es la fuente de verdad; el aplicativo solo consulta

## Estado

Propuesta

## Contexto

Las dotaciones se planifican y se registran en una hoja de cálculo de Google
que el equipo del programa ya mantiene, con muchas más pestañas y proyectos
que los de esta actuación. La petición es que las mentorías, las asesorías y
los equipos directivos **consulten** lo asignado a sus centros. Hubo antes una
solución que publicaba la misma hoja en WordPress (ver SDD-0001, §2); no
llegó a resolver quién veía qué.

## Problema

¿Dónde viven los datos de las dotaciones y quién los cambia?

## Factores de decisión

- No duplicar el proceso de gestión ni crear una segunda fuente que diverja.
- Que el aplicativo funcione aunque Google no esté disponible.
- Que no se pueda cambiar la hoja desde WordPress, ni por error.

## Alternativas consideradas

### Opción 1: WordPress como herramienta de gestión del inventario

Dos fuentes, dos procesos. Fuera del encargo. Descartada.

### Opción 2: leer la hoja en cada visita

Cada página dependería de Google y de una credencial en cada petición; lento
y frágil. Descartada.

### Opción 3: la hoja manda y WordPress guarda una copia de consulta

Una sincronización manual, de solo lectura, deja en WordPress una copia
validada (ADR-0006, ADR-0007). Las pantallas solo leen esa copia.

## Decisión

Opción 3. El aplicativo no escribe nunca en la hoja: la cuenta de servicio
solo tiene el ámbito `spreadsheets.readonly` y se comparte la hoja con ella
como lectora. Ninguna pantalla ofrece editar una dotación.

## Consecuencias

### Positivas

- Un solo sitio donde se corrige un dato: la hoja.
- Si Google no responde, se siguen consultando los últimos datos buenos.

### Negativas

- Los datos van con el retraso de la última sincronización. La pantalla dice
  siempre cuándo fue.

### Neutras

- Añadir una sincronización periódica es posible (SDD-0001, §8), pero no se
  hace en esta versión.
