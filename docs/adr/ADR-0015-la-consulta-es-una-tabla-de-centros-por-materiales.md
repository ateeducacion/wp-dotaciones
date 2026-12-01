---
id: ADR-0015
title: "La consulta es una tabla de centros por materiales; la ficha, una tarjeta por material"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0005, ADR-0011, ADR-0013]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-fable-5-2"
---

# ADR-0015: La consulta es una tabla de centros por materiales; la ficha, una tarjeta por material

## Estado

Propuesta

## Contexto

La primera versión pintaba la lista como una tabla de centros con su código,
municipio, isla, CEP y «N tipos de material», y la ficha como una tabla de
líneas con modelo, lote, estado y cantidad, precedida de los datos del centro.
Vista con la forma de la hoja real —un CEP reúne decenas de centros y la
actuación, una decena de materiales—, una mentoría tenía que abrir los centros
uno a uno para saber qué recibe cada cual, y no podía preguntar qué centros
reciben un material. Un centro veía mezclado lo que recibe con lo que no, tras
una tarjeta con datos que ya conoce.

## Problema

¿Cómo se enseñan las cantidades para que cada perfil responda su pregunta sin
pasos intermedios?

## Factores de decisión

- La pregunta de la mentoría es por el ámbito entero; la del centro, por lo
  suyo.
- El profesorado conoce el material por su modelo («Marca» en la hoja), no por
  la descripción del expediente.
- Sin guion todo tiene que seguir funcionando, y el ámbito se resuelve en el
  servidor (ADR-0009).

## Alternativas consideradas

### Opción 1: dejar lista y ficha como estaban y añadir filtros

No resuelve que la lista no enseñe cantidades.

### Opción 2: tabla de centros por materiales y ficha en tarjetas

### Opción 3: traer además el catálogo abierto de centros para los filtros

Los filtros solo necesitan los centros de la hoja que están en el ámbito, y la
fila de cada uno ya trae su municipio (ADR-0011). El catálogo añadiría otra
copia y otra sincronización para ofrecer centros sin dotación.

## Decisión

Opción 2.

- **Lista** (`Views::centre_list()`): una fila por centro y una columna por
  material, con la cantidad en cada celda y el total de cada material al pie.
  Sale entera, sin paginar: el total y el autocompletado cuentan con todas las
  filas (`Page::list_model()`, `test_long_lists_are_not_paginated`).
- **Filtros**, todos recortados contra el ámbito en `Page::list_model()`:
  texto, CEP, isla, municipio —los del CEP y la isla elegidos— y material, que
  deja los centros que lo reciben y resalta su columna. Los materiales son
  enlaces, para que funcionen sin guion. El buscador autocompleta con un
  `datalist` de los centros de la tabla.
- **Pantallas estrechas**: las columnas de cantidades se esconden por CSS y
  cada fila enseña su resumen; el detalle está en la ficha.
- **Ficha** (`Views::centre()`): una tarjeta por material que el centro recibe
  —cantidad, modelo, descripción, estado y criterio de reparto— y, aparte y
  plegados, los que no se le asignan. El código, el municipio, la isla y el CEP
  van en una línea bajo el nombre. El lote no se enseña.
- **Sin dato**: el analizador sigue distinguiéndolo del cero (ADR-0005); en
  pantalla solo se dice cuando ocurre («?» en la tabla, «Sin dato en la hoja»
  en la ficha).
- **Sin pestaña «Ayuda»** (ADR-0013): lo que explicaba va en una línea al pie
  de la consulta. Con una sola sección no se pintan pestañas.

## Consecuencias

### Positivas

- Una mentoría ve su CEP entero de un vistazo y filtra por material o
  municipio; un centro ve primero lo que recibe.
- Menos piezas: desaparecen la paginación, la pestaña de ayuda, las cifras de
  resumen y la tarjeta de datos del centro.

### Negativas

- Quien responde del programa recibe la tabla entera de la actuación en una
  página. Si pesara, el filtro de CEP ya la acota; paginar obligaría a calcular
  los totales aparte.
- En pantallas estrechas la tabla no enseña las cantidades de todos los
  materiales a la vez: hay que elegir uno o abrir la ficha.

### Neutras

- `Views` se parte en dos por tamaño: `SyncViews` pinta el panel de
  sincronización. No es una capa nueva.
- El icono de cada tarjeta sale de «Dispositivo» por palabras (`robot`,
  `impresora`, `cortadora`); lo que no reconoce lleva una caja.

## Adenda (2026-12-01)

- **Orden**: cada cabecera de la tabla es un enlace que la ordena por esa
  columna (`orden` y `dir` en la dirección, recortados en `Page::sort_order()`): los
  nombres de la A a la Z y las cantidades de más a menos al primer clic, al
  revés al segundo. Es un enlace y no un guion por lo mismo que los materiales:
  funciona sin JavaScript y el total y el autocompletado siguen cuadrando.
- **Centros sin dotación**: una casilla del formulario (`dotados`) los esconde.
  Solo se ofrece cuando en el ámbito hay alguno, y dice cuántos son.

## Adenda (2026-12-01): filtros encadenados

Pedido por quien mantiene el aplicativo al verlo con los datos reales.

- **Orden y encadenado**: isla, CEP, municipio y, al final, el texto. Cada uno
  acota al siguiente: la isla deja los CEP que tienen centros en ella, y la
  isla y el CEP dejan sus municipios (`Page::list_model()`). Un valor que no
  está entre las opciones que deja el paso anterior se ignora, igual que uno
  de fuera del ámbito (`test_the_filters_are_chained`).
- **Lo que no se puede elegir sale ya elegido**: un desplegable con una sola
  opción que cumplen todos los centros —la isla y el CEP de una mentoría o una
  asesoría— se pinta desactivado con ese valor, en vez de esconderse como
  hasta ahora. No es un filtro: no va en la dirección ni cuenta para «Quitar
  filtros» (`test_a_single_choice_comes_already_selected`). Va solo con su
  nombre, sin el código: el del CEP es también el de un centro, y una
  dirección no ve códigos ajenos (`test-isolation.php`). Si la única opción
  no la cumplen todos —una isla con un solo CEP y algún centro sin CEP—, sigue
  siendo una elección.
- **Con guion**, cambiar un desplegable vacía los que dependen de él y busca
  sin pulsar el botón (`assets/js/dot-app.js`). Sin guion se busca con el
  botón y el servidor descarta lo que ya no encaja.
