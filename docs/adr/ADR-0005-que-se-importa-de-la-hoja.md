---
id: ADR-0005
title: "Qué se importa de la hoja: las columnas del programa configurado"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0003, ADR-0004, ADR-0007]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0005: Qué se importa de la hoja: las columnas del programa configurado

## Estado

Propuesta

## Contexto

Se ha analizado la hoja en modo de solo lectura (SDD-0001, §3; el detalle de
la hoja real está en `.local/`). Algunas pestañas son solo **vistas** hechas
con fórmulas, sin datos propios, que además pueden ocultar líneas según su
estado. Los datos están en una pestaña con dos secciones:

- **Arriba**, una columna por línea de dotación. La primera columna dice qué
  describe cada fila: «Actuación», «Estado», «Proyecto/Programa de inversión»,
  «Lote», «Dispositivo», «Marca», «Criterios de reparto», etc.
- **Abajo**, una fila de cabecera que empieza por «CodCentro» y una fila por
  centro con «Isla», «Municipio», «Ámbito de CEP», «DesEtapaCentro»,
  «Denominación completa» y la cantidad de cada línea.

Las líneas de la actuación son las columnas cuyo «Proyecto/Programa de
inversión» tiene un valor concreto, que se configura. Cuál es en la hoja real
está **deducido** y pendiente de confirmar con el programa.

## Problema

¿Qué pestaña, qué columnas y qué campos se importan, y cómo se reconocen?

## Factores de decisión

- No depender de posiciones: la hoja la editan personas y cambia.
- Importar solo lo necesario.
- Que un cambio de forma pare la importación en vez de producir datos
  equivocados.

## Alternativas consideradas

### Opción 1: leer una pestaña de vista

Enseña un centro cada vez y puede ocultar líneas. Descartada.

### Opción 2: columnas fijas por letra

Se rompe en cuanto alguien inserta una columna. Descartada.

### Opción 3: la pestaña de datos, reconociendo filas y columnas por su rótulo

## Decisión

Opción 3 (`Dot\Sync\GridParser`):

- La cabecera de los centros es la fila cuya primera celda es «CodCentro».
- Las filas de descripción se reconocen por el rótulo de su primera celda,
  sin tildes ni mayúsculas y sin lo que va entre paréntesis.
- Se importan las columnas cuyo programa coincide con el configurado (sin
  valor por defecto: es configuración de quien despliega); las «Cancelado» se
  omiten avisando.
- La clave de cada línea es su **lote** (`L1P1`…); si no lo hay, el número de
  proyecto de la primera fila.
- De cada centro: código, nombre, etapa, municipio, isla, código y nombre del
  CEP y las cantidades. Nada más: ni la columna de seguimiento interno, ni
  presupuestos, ni expedientes.
- **Celda vacía ≠ cero**: vacía es «sin dato»; cero, «no se le asigna».
- Faltan rótulos obligatorios, no hay columnas del programa, hay centros o
  lotes repetidos o más de un 5 % de cantidades ilegibles → la importación se
  para con un mensaje y no se publica nada.

## Consecuencias

### Positivas

- Si la hoja añade columnas o filas, la importación sigue funcionando.
- Otras actuaciones serían otro valor de programa, no otro código.

### Negativas

- Si se cambia el texto de un rótulo obligatorio hay que avisar al aplicativo
  (o volver a nombrarlo como estaba).

### Neutras

- El nombre de la pestaña y el programa son ajustes de la administración.
