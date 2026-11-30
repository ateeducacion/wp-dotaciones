---
id: ADR-0007
title: "La copia local es una instantánea en una opción sin autocarga"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0003, ADR-0005, ADR-0006]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0007: La copia local es una instantánea en una opción sin autocarga

## Estado

Propuesta

## Contexto

Volumen medido sobre la hoja: del orden de un millar de centros y una decena
de líneas de material, la mayoría con cantidad. La instantánea normalizada
ocupa del orden de cientos de kilobytes serializada. Se sincroniza a mano,
unas pocas veces por curso. Las consultas son siempre «los centros de este
ámbito» y «la ficha de este centro», y se filtran en memoria.

## Problema

¿Dónde se guarda la copia local para consultarla deprisa y sustituirla de
una vez?

## Factores de decisión

- Sustitución atómica: nadie debe ver media sincronización.
- Conservar la última versión buena si algo falla.
- Nada que migrar en producción (no hay activación de plugin).
- No crear contenido indexable ni expuesto por la API REST.

## Alternativas consideradas

### Opción 1: una opción sin autocarga con la instantánea entera

Una escritura publica todo. Se lee una vez por petición. Sin esquema.

### Opción 2: tabla propia

Consultas SQL, pero hay que crearla y migrarla sin hook de activación, y la
sustitución atómica exige tablas temporales y renombrados. Más código para
un volumen que cabe en memoria.

### Opción 3: tipo de contenido y metadatos

Un millar de entradas con once metadatos: escrituras lentas, sustitución no
atómica, y entradas que acaban en la API REST, los feeds o los sitemaps si
se descuida algo. Descartada.

## Decisión

Opción 1 (`Dot\Repository\Store`): la opción `dot_snapshot`, sin autocarga,
con la instantánea normalizada y su hash de contenido. Junto a ella, sin
autocarga también:

- `dot_pending_snapshot`: la que espera confirmación;
- `dot_sync_status`: último intento, último éxito y las diez últimas;
- `dot_sync_lock`: un candado con `add_option()`, que la clave única de la
  tabla hace atómico, y que caduca a los cinco minutos.

La instantánea nueva se construye y se valida entera antes de publicarla; si
quitaría más del 10 % de los centros (y más de cinco) o alguna línea, se
aparta y espera confirmación. Publicar es un `update_option()`.

## Consecuencias

### Positivas

- Simple, atómico y sin migraciones.
- Nada de las dotaciones es contenido de WordPress: no sale en REST, feeds,
  buscadores ni sitemaps.

### Negativas

- Si la hoja creciera a decenas de miles de filas habría que pasar a una
  tabla. Hoy está dos órdenes de magnitud por debajo.

### Neutras

- Otras actuaciones serían otra instantánea con otra clave.
