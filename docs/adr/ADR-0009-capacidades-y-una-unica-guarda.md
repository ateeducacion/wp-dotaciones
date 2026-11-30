---
id: ADR-0009
title: "Cinco capacidades y una única guarda que falla en cerrado"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0010]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0009: Cinco capacidades y una única guarda que falla en cerrado

## Estado

Propuesta

## Contexto

Cinco perfiles: equipo directivo (su centro), mentoría (los centros de su
CEP), asesoría de CEP (los de su CEP), responsable del programa (todos y
sincroniza) y administración (todo y configura). No está confirmado qué
roles existen en el sitio de destino ni cómo se marcan las direcciones y las
mentorías: en ese subsitio ningún snippet registra roles ni lee el directorio
corporativo.

## Problema

¿Cómo se autoriza sin depender de nombres de roles que no sabemos, y sin que
una configuración incompleta dé acceso de más?

## Factores de decisión

- Separar **qué se puede hacer** de **sobre qué centros**.
- Que el despliegue pueda usar los roles que ya existan.
- Una sola puerta, comprobada en el servidor antes de leer los datos.
- Fallo en cerrado.

## Decisión

Capacidades, nunca roles (`Dot\Access\Capabilities`):

| Capacidad | Qué permite |
|---|---|
| `dot_view_own_centre` | Consultar el centro de su cuenta |
| `dot_view_cep_centres` | Consultar los centros de su CEP de referencia |
| `dot_view_all` | Consultar todos los centros |
| `dot_sync` | Sincronizar |
| `dot_manage_settings` | Configurar la fuente (solo administración) |

El snippet de roles crea cuatro roles propios con esas capacidades, y el
filtro `dot_role_caps` permite dárselas a roles que ya existan; aditivo, y
`dot_manage_settings` nunca sale de la administración.

Una sola guarda (`Dot\Access\Guard::scope()`) devuelve los códigos que una
persona puede consultar: la **unión** de lo que le da cada capacidad. Cada
parte falla en cerrado por su cuenta: sin centro, sin CEP o sin datos no
suma nada, y nunca se convierte en «todos». La pantalla recorta cualquier
parámetro de la URL contra ese ámbito y pedir un centro ajeno da el mismo
aviso que pedir uno inexistente. No hay endpoints REST ni AJAX que proteger:
la consulta es una página renderizada en el servidor, y los formularios de
sincronización van por `admin-post.php`, con nonce y capacidad comprobados
en el manejador.

## Consecuencias

### Positivas

- Se adapta a los roles del sitio sin tocar código.
- Lo que no está en el ámbito no llega al navegador.

### Negativas

- Hay que asignar los roles a mano o automatizarlo en el inicio de sesión
  (PLAN-0001).

### Neutras

- Un superadministrador de la red tiene todas las capacidades, como en
  cualquier WordPress.
