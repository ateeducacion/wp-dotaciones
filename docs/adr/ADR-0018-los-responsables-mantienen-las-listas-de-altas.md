---
id: ADR-0018
title: "Quien responde del programa mantiene las listas de mentorías y asesorías"
status: Propuesta
date: 2026-12-03
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0009, ADR-0016, ADR-0017]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0018: Quien responde del programa mantiene las listas de mentorías y asesorías

## Estado

Propuesta

## Contexto

- Las listas de altas (ADR-0016, ADR-0017) solo las podía guardar la
  administración (`dot_manage_settings`), desde el escritorio.
- Quien sabe quién es mentoría, ATEdu o asesoría, y quien recibe los cambios
  de cada curso, es quien responde del programa. Así, cada cambio pasaba por
  pedírselo a la administración.
- Las listas solo dan dos perfiles de consulta, `dot_mentor` y
  `dot_cep_adviser` (`Roster::ROLES`, fijo en el código). No dan permiso para
  sincronizar, configurar ni administrar.

## Problema

¿Puede quien responde del programa mantener las listas sin tener la
administración del sitio?

## Alternativas consideradas

### Opción 1: dejarlas en la administración

Es lo que había, y obliga a hacer cada cambio a través de otra persona.

### Opción 2: que valga `dot_sync`

Mezcla dos permisos distintos: traer los datos de la hoja y decidir quién los
ve. Quien despliega no podría separarlos con `dot_role_caps`.

### Opción 3: una capacidad propia y una pestaña en la página

## Decisión

Opción 3.

- Capacidad nueva `dot_manage_roster`, que por defecto tienen
  `dot_programme_manager` y la administración. Como las demás, se reparte con
  `dot_role_caps` y se añade a los roles en `init`.
- `Guard::can_manage_roster()` la comprueba (o `dot_manage_settings`). El
  manejador del formulario la exige junto al nonce.
- La página del aplicativo tiene una pestaña «Mentorías» (`?dot_tab=mentorias`)
  con el mismo formulario. Al guardar se vuelve a ella. Herramientas →
  Dotaciones también lo enseña a quien tenga la capacidad.
- La credencial y la hoja siguen siendo solo de la administración.

## Consecuencias

### Positivas

- Quien responde del programa da de alta o de baja mentorías sin pedírselo a
  nadie.
- Lo que puede dar está acotado: solo perfiles de consulta, con el ámbito que
  diga la lista. Un responsable ya ve todos los centros.

### Negativas

- Quien responde del programa puede añadir al sitio a cualquier cuenta de la
  red con un perfil de consulta (ADR-0016). Es justo para lo que sirve la
  lista, pero amplía quién puede hacerlo.
- La pestaña muestra los correos de las listas a quien tiene la capacidad.

### Neutras

- Comprobado en `test-roster.php`: el responsable guarda desde su pestaña, y
  las mentorías, las asesorías y las direcciones no pueden.
