---
id: ADR-0017
title: "Las mentorías con centros asignados ven esos centros, no los de su CEP"
status: Propuesta
date: 2026-12-03
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0009, ADR-0010, ADR-0016]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "Claude Code"
  model: "claude-opus-5-5"
---

# ADR-0017: Las mentorías con centros asignados ven esos centros, no los de su CEP

## Estado

Propuesta

## Contexto

- Una mentoría ve los centros de su CEP de referencia, uno por persona
  (ADR-0010).
- Hay mentorías que no trabajan por CEP. Cada una tiene una lista propia de
  centros, y esa lista ya existe, centro a centro, en la hoja que manda el
  programa. De las 40 personas de la primera hoja, 9 llevan centros de más de
  un CEP.
- Con un CEP por persona, esas mentorías verían centros que no llevan y no
  verían otros que sí llevan.

## Problema

¿Cómo ve una mentoría exactamente sus centros, sin otro mecanismo de altas?

## Alternativas consideradas

### Opción 1: varios CEP por persona

Sigue dejando ver centros que no son suyos.

### Opción 2: un perfil nuevo con su capacidad

Pide un rol, una capacidad, otra pestaña y otra fila en cada matriz para
algo que hace una mentoría.

### Opción 3: una tercera lista en las altas, con centros en vez de CEP

## Decisión

Opción 3.

- Herramientas → Dotaciones tiene una tercera lista, «Mentorías con centros
  asignados», que da `dot_mentor`. Cada línea es «usuario;centro» (o el
  correo de la cuenta, ADR-0016). La misma persona se repite, una vez por
  centro, y los centros se suman. Así cabe un comentario con el nombre de
  cada centro.
- Los centros se guardan en la misma opción `dot_roster`, en la entrada de la
  persona (`centres`). No hay meta de usuario nueva, así que nadie puede
  escribirse centros: la lista solo la escribe la administración.
- `Guard` no mira el CEP de quien está en esa lista: su ámbito son sus
  centros que estén en la hoja. Si no hay ninguno, no ve nada
  (`assigned_without_centres`). Fuera de la lista no tiene el perfil ni los
  centros.
- La pestaña dice «Mis centros» en vez de «Centros de mi CEP».

## Consecuencias

### Positivas

- Cada mentoría ve justo los centros que lleva, crucen o no CEP.
- La lista se pega desde la hoja del programa, con el nombre del centro de
  comentario.
- Comprobado en `test-roster.php`: ve sus centros y no los demás de su CEP.

### Negativas

- La opción `dot_roster`, con autocarga, crece con un código por centro
  asignado (unos mil, decenas de kB).
- Cambiar los centros de una persona es editar su bloque de líneas.

### Neutras

- Una persona solo puede estar en una lista: si aparece en la de CEP y en
  la de centros, la segunda línea se descarta.
