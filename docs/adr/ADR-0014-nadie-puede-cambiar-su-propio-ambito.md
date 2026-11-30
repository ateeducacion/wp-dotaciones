---
id: ADR-0014
title: "Un centro nunca ve otro: nadie puede cambiar el dato que decide su ámbito"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0009, ADR-0010]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0014: Un centro nunca ve otro: nadie puede cambiar el dato que decide su ámbito

## Estado

Propuesta

## Contexto

El requisito más importante del aplicativo es que **un centro no pueda
consultar la información de otro**. La guarda (ADR-0009) ya resuelve el ámbito
en el servidor y recorta todo lo que llega por la URL. Pero el ámbito sale de
un dato de la cuenta (ADR-0010): el código de centro, en la meta `codigo`, y
el CEP de referencia. En el sitio de destino `codigo` es además un **campo ACF
del perfil**, que también usan formularios. Si una persona pudiera cambiarlo,
la guarda le enseñaría, correctamente, el centro que ha escrito.

## Problema

¿Cómo se impide que alguien amplíe su ámbito cambiando su propia cuenta, sin
depender de cómo esté configurado ACF o un formulario en el sitio?

## Decisión

`Dot\Access\CentreLock` intercepta toda escritura de metas de usuario (`add`,
`update` y `delete`) de la clave del centro y del CEP de referencia (por
sitio y global) y solo la deja pasar si:

- no hay sesión (inicio de sesión corporativo, WP-CLI, tareas programadas);
- ocurre durante `wp_login`, donde el inicio de sesión corporativo rellena el
  código;
- quien escribe administra usuarios (`edit_users`) o el aplicativo
  (`dot_manage_settings`);
- o el filtro `dot_allow_centre_change` lo permite expresamente.

Cualquier otro intento —la persona desde su perfil, un campo ACF, un
formulario, otro plugin con su sesión— se descarta sin escribir.

Se prueba por fuerza bruta (`tests/unit/test-isolation.php`): cada equipo
directivo y cada mentoría, contra cada centro ajeno, en cada pestaña y con
cada parámetro de la URL, sobre el documento completo que recibe el
navegador; y los intentos de cambiar el centro o el CEP propios.
`make capturas` lo repite en un navegador de verdad.

## Consecuencias

### Positivas

- La garantía no depende de la configuración de ACF ni de los formularios.

### Negativas

- Si en el sitio se añade un snippet que relea el directorio corporativo en
  `init` (con la sesión de la persona), tiene que permitirlo con
  `dot_allow_centre_change`.

### Neutras

- Las demás metas de la persona no se tocan.
