---
id: ADR-0011
title: "Los datos de cada centro salen de la hoja; no se duplica el catálogo institucional"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0005, ADR-0010]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0011: Los datos de cada centro salen de la hoja; no se duplica el catálogo institucional

## Estado

Propuesta

## Contexto

El equipo publica un catálogo abierto de centros, con su CEP, que varios
aplicativos hermanos copian a una opción y sincronizan a diario. La propia
hoja de dotaciones ya importa ese catálogo en una pestaña y escribe en cada
fila del mapa el nombre, la etapa, el municipio, la isla y el ámbito de CEP
del centro.

## Problema

¿Se copia también el catálogo institucional en este aplicativo?

## Alternativas consideradas

### Opción 1: copiar y sincronizar el catálogo, como los hermanos

Un segundo origen para los mismos datos, otra sincronización y otro punto de
fallo, para una pantalla que solo enseña centros que están en la hoja.

### Opción 2: tomar los datos del centro de la propia fila de la hoja

## Decisión

Opción 2. La instantánea guarda, de cada centro de la hoja, lo que la fila
trae. El CEP de referencia que decide el ámbito es el de la hoja, la misma
que el equipo del programa revisa.

## Consecuencias

### Positivas

- Una sola fuente y una sola sincronización.
- Lo que ve cada perfil coincide con lo que el programa ve en la hoja.

### Negativas

- Si la hoja tuviera un CEP mal puesto, el aplicativo lo reproduce. La
  sincronización avisa de los centros sin CEP.

### Neutras

- Si se quisiera contrastar con el catálogo (por ejemplo, para avisar de
  diferencias), cabe como un aviso más de la sincronización, sin cambiar el
  modelo.
