---
id: ADR-0002
title: "Se hereda la plataforma de los aplicativos hermanos"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0001, ADR-0008, ADR-0012]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0002: Se hereda la plataforma de los aplicativos hermanos

## Estado

Propuesta

## Contexto

El equipo mantiene varios aplicativos con la misma plataforma: wp-env,
PHPUnit contra WordPress real, Vitest, PHPCS con WPCS, PHPMD, Plugin Check
sobre un envoltorio desechable, empaquetador, sincronización de snippets,
WordPress Playground, workflows de CI y skills de agentes. La versión más
reciente y genérica de esa plataforma estaba en uno de ellos; el Makefile más
completo, en otro; las
dependencias más nuevas, en el de eventos.

## Problema

¿Se monta una plataforma nueva o se hereda la existente? Y si se hereda, ¿de
dónde sale cada pieza?

## Factores de decisión

- Quien mantiene un aplicativo mantiene los demás: lo distinto cuesta.
- Las soluciones ya probadas (doble evaluación de Code Snippets, guardas por
  clase, provisión que propaga fallos) no se tienen que redescubrir.
- No arrastrar lo que no aplica: CPT, taxonomías, correos, PDF.

## Alternativas consideradas

### Opción 1: plataforma nueva desde cero

Más trabajo y más divergencia. Descartada.

### Opción 2: copiar un repositorio hermano entero

Arrastra dominio ajeno (tipos de contenido, pantallas, skills de negocio).
Descartada.

### Opción 3: heredar la plataforma pieza a pieza

Configuración, CI, documentación y scripts genéricos del aplicativo más
reciente; Makefile con `capturas`; dependencias de desarrollo actualizadas;
el patrón de acceso centralizado y fallo en cerrado del de procedimientos; y
el código de dominio, escrito para este aplicativo.

## Decisión

Opción 3, con estas diferencias deliberadas respecto a los hermanos:

- **Runner de CI**: la variable `USE_SELFHOSTED_RUNNER` (`true` → runner
  propio), y los PR que vienen de un fork van siempre a los runners de
  GitHub, porque su código no es de confianza.
- **Sangría con cuatro espacios** (ADR-0008).
- **Documento propio solo en la página del aplicativo**, no en la portada,
  porque el sitio de destino tiene más contenido (ADR-0013).
- **Nombres del destino**: este repositorio nombra el programa y el sitio de
  destino, que son públicos, en la documentación de despliegue. Nunca
  versiona el identificador de la hoja, credenciales, datos de la hoja ni
  datos de personas (ver AGENTS.md).

## Consecuencias

### Positivas

- `make install && make up && make check` funciona como en los hermanos.
- Las mismas skills y el mismo mecanismo para actualizarlas.

### Negativas

- Las mejoras de la plataforma hay que llevarlas a mano entre repositorios.

### Neutras

- Los puertos locales son 8598/8599 para poder tener los hermanos arrancados
  a la vez.
