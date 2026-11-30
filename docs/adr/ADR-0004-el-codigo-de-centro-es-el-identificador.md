---
id: ADR-0004
title: "El código de centro es el identificador, siempre como cadena de ocho cifras"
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

# ADR-0004: El código de centro es el identificador, siempre como cadena de ocho cifras

## Estado

Propuesta

## Contexto

La hoja identifica cada centro por su código oficial («CodCentro»), de ocho
cifras. Los nombres cambian (la propia hoja guarda las denominaciones
anteriores) y se repiten entre islas. El inicio de sesión corporativo escribe
el mismo código en la cuenta de cada persona, y los CEP también tienen su
código de centro.

Una API de hojas de cálculo devuelve el código como **número** cuando la
celda es numérica, y un número pierde los ceros a la izquierda.

## Problema

¿Con qué se identifica un centro, y cómo se evita perder información al
importarlo?

## Factores de decisión

- Un identificador estable, que no dependa del nombre ni de la fila.
- Que no se pierdan ceros iniciales.
- Que un valor dudoso no se convierta en otro centro.

## Alternativas consideradas

### Opción 1: el nombre

Cambia y se repite. Descartada.

### Opción 2: el número de fila

Cambia al ordenar o insertar. Descartada.

### Opción 3: el código, normalizado como cadena

## Decisión

Opción 3, con estas reglas (`Dot\Domain\Codes::centre()`):

- Se guarda como **cadena** de exactamente ocho cifras.
- Un valor **numérico** de siete cifras es un código que perdió el cero
  inicial: se completa.
- Una **cadena** de siete cifras, o cualquier otra cosa, se rechaza: no hay
  forma de saber qué cifra falta, y adivinar podría dar acceso a otro centro.
- El CEP de un centro se identifica igual, por su código de ocho cifras, que
  sale del principio de la celda «Ámbito de CEP».

## Consecuencias

### Positivas

- La ficha de un centro es `?centro=<código>`, estable y comparable con el
  código de la cuenta.

### Negativas

- Un centro con el código mal escrito en la hoja no aparece hasta que se
  corrige; la sincronización lo avisa con el número de fila.

### Neutras

- El número de fila solo aparece en los avisos de la sincronización; no se
  guarda.
