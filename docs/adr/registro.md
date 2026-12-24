---
id: REGISTRO-ADR
title: "Índice de estados de las ADR"
status: Aceptada
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: []
  adrs: [ADR-0001, ADR-0002, ADR-0003, ADR-0004, ADR-0005, ADR-0006, ADR-0007, ADR-0008, ADR-0009, ADR-0010, ADR-0011, ADR-0012, ADR-0013, ADR-0014]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# Índice de ADR

La tabla es el registro único de estados; no se duplican listas por estado.
Ver la [guía](README.md) y la [plantilla](plantilla.md).

Las primeras se redactaron el 2026-11-30, al montar el aplicativo sobre la
plataforma de los aplicativos hermanos. El análisis del que salen es de quien
despliega y vive en `.local/`.

| ID | Título | Estado |
|----|--------|--------|
| [ADR-0001](ADR-0001-el-repositorio-es-un-entorno-de-desarrollo-no-un-plugin.md) | El repositorio es un entorno de desarrollo, no un plugin | Propuesta |
| [ADR-0002](ADR-0002-se-hereda-la-plataforma-de-los-aplicativos-hermanos.md) | Se hereda la plataforma de los aplicativos hermanos | Propuesta |
| [ADR-0003](ADR-0003-la-hoja-de-calculo-es-la-fuente-de-verdad.md) | La hoja de cálculo es la fuente de verdad; el aplicativo solo consulta | Propuesta |
| [ADR-0004](ADR-0004-el-codigo-de-centro-es-el-identificador.md) | El código de centro es el identificador, siempre como cadena de ocho cifras | Propuesta |
| [ADR-0005](ADR-0005-que-se-importa-de-la-hoja.md) | Qué se importa de la hoja: las columnas del programa configurado | Propuesta |
| [ADR-0006](ADR-0006-sincronizacion-manual-de-solo-lectura.md) | Sincronización manual y de solo lectura, con el CSV como alternativa | Propuesta |
| [ADR-0007](ADR-0007-la-copia-local-es-una-instantanea-en-una-opcion.md) | La copia local es una instantánea en una opción sin autocarga | Propuesta |
| [ADR-0008](ADR-0008-sangria-con-cuatro-espacios.md) | Sangría con cuatro espacios | Propuesta |
| [ADR-0009](ADR-0009-capacidades-y-una-unica-guarda.md) | Cinco capacidades y una única guarda que falla en cerrado | Propuesta |
| [ADR-0010](ADR-0010-ambito-centro-de-la-cuenta-y-cep-de-referencia.md) | El ámbito sale del centro de la cuenta y del CEP de referencia | Propuesta |
| [ADR-0011](ADR-0011-los-datos-del-centro-salen-de-la-hoja.md) | Los datos de cada centro salen de la hoja; no se duplica el catálogo institucional | Propuesta |
| [ADR-0012](ADR-0012-cadenas-en-castellano-sin-funciones-de-traduccion.md) | Cadenas de la interfaz en castellano, sin funciones de traducción | Propuesta |
| [ADR-0013](ADR-0013-documento-propio-con-la-piel-de-los-hermanos.md) | La página del aplicativo es un documento propio con la piel de los hermanos | Propuesta |
| [ADR-0014](ADR-0014-nadie-puede-cambiar-su-propio-ambito.md) | Un centro nunca ve otro: nadie puede cambiar el dato que decide su ámbito | Propuesta |
| [ADR-0015](ADR-0015-la-consulta-es-una-tabla-de-centros-por-materiales.md) | La consulta es una tabla de centros por materiales; la ficha, una tarjeta por material | Propuesta |
| [ADR-0016](ADR-0016-altas-por-el-directorio-y-por-listas.md) | Las direcciones reciben su perfil del directorio corporativo; mentorías y asesorías, de dos listas | Propuesta |
| [ADR-0017](ADR-0017-mentorias-con-centros-asignados.md) | Las mentorías con centros asignados ven esos centros, no los de su CEP | Propuesta |
| [ADR-0018](ADR-0018-los-responsables-mantienen-las-listas-de-altas.md) | Quien responde del programa mantiene las listas de mentorías y asesorías | Propuesta |
| [ADR-0019](ADR-0019-el-andamiaje-de-desarrollo-viene-del-kit.md) | El andamiaje de desarrollo viene del kit wp-snippet-app-kit | Propuesta |
| [ADR-0020](ADR-0020-publicar-las-capturas-en-un-runner-aislado.md) | Publicar y retirar las capturas en un runner aislado | Propuesta |
