---
id: ADR-0010
title: "El ámbito sale del centro de la cuenta y del CEP de referencia"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0004, ADR-0009]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0010: El ámbito sale del centro de la cuenta y del CEP de referencia

## Estado

Propuesta

## Contexto

- El inicio de sesión corporativo guarda en la cuenta de cada persona el
  código de su centro, en la meta de usuario `codigo`, que es de toda la red.
  A una mentoría o una asesoría le pone el código del CEP donde tiene su sede.
- **Las mentorías van por CEP de referencia y tienen un único CEP**
  (confirmado por el programa). No existe en ningún sistema una lista de
  centros asignados a cada mentoría: los formularios de visitas dicen quién
  visitó qué centro, que es otra cosa.
- La hoja dice el CEP de referencia de cada centro en «Ámbito de CEP».

## Problema

¿De dónde sale el centro de un equipo directivo y el CEP de una mentoría o
una asesoría, sin inventar asignaciones?

## Decisión

(`Dot\Access\UserScope`)

- **Centro**: la meta de usuario que diga el filtro `dot_centre_code_meta_key`
  (`codigo` por defecto), normalizada como código (ADR-0004).
- **CEP de referencia**, en este orden:
  1. el fijado a mano por la administración en el perfil de la persona, que
     se guarda **por sitio** con `update_user_option()` (`dot_cep_code`);
  2. si no hay, el centro de su cuenta **cuando ese centro es un CEP** de la
     hoja.
  El filtro `dot_user_cep_code` permite otra fuente; lo que no sea un código
  de ocho cifras se descarta.
- **Ámbito de una mentoría o una asesoría**: los centros cuyo CEP de
  referencia en la hoja es el suyo. Los centros «Sin ámbito» no los ve
  ninguna.

## Consecuencias

### Positivas

- No hay lista de asignaciones que mantener: cambia el CEP de un centro en la
  hoja y, tras sincronizar, cambia quién lo ve.
- Funciona con el dato que el inicio de sesión ya escribe.

### Negativas

- En el subsitio de destino ningún snippet rellena `codigo` todavía: hoy lo
  hacen otros subsitios de la misma red. Si una persona no ha entrado nunca en
  ellos, no tendrá centro hasta que se añada esa lectura aquí (PLAN-0001).

### Neutras

- Si el programa decidiera en el futuro asignar centros sueltos a una
  mentoría, sería una capacidad y una fuente más que se suman en la guarda.
