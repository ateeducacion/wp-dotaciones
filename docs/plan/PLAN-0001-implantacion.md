---
id: PLAN-0001
title: "Implantación"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  adrs: [ADR-0006, ADR-0009, ADR-0010]
  sdds: [SDD-0001]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# PLAN-0001: Implantación

| Fase | Contenido | Estado |
|---|---|---|
| 0 | Investigación (análisis privado, en `.local/`) | Hecha |
| 1 | Diseño: REQ-0001, SDD-0001, ADR-0001…0012 | Hecha (propuesta) |
| 2 | Repositorio: plataforma, CI, skills, entorno local, Playground | Hecha |
| 3 | Aplicativo: importación, sincronización, ámbitos, pantallas, demostración | Hecha |
| 4 | Verificación local: tests, Plugin Check, `snippet-check`, capturas por perfil | Hecha |
| 5 | Decisiones del programa (abajo) | **Pendiente** |
| 6 | Puesta en marcha en el sitio de destino ([despliegue](../despliegue.md)) | **Pendiente** |

## Fase 5: lo que hay que decidir o conseguir fuera del código

1. **Confirmar** qué columnas de la hoja son la actuación (el valor de
   «Proyecto/Programa de inversión» que se configura) y que se quieren ver
   también las que están en estado «Previsto».
2. **Roles.** Decidir qué rol del sitio de destino recibe cada capacidad: los
   cuatro roles propios del snippet de roles, o los que ya existan con el
   filtro `dot_role_caps` en un snippet de despliegue.
3. **Quién es dirección.** El subsitio no lee hoy el directorio corporativo. O
   se asigna el rol a mano, o se adapta allí el snippet de inicio de sesión que
   ya usan otros subsitios de la red para que dé el rol de equipo directivo
   (y rellene `codigo`).
4. **Mentorías y asesorías.** Asignarles su rol. Si el centro de su cuenta es
   su CEP, no hay que hacer nada más; si no, la administración fija el CEP de
   referencia en su perfil.
5. **Conexión con la hoja.** Crear una cuenta de servicio de Google en un
   proyecto institucional, con la API de Sheets habilitada; compartir la hoja
   con ella **como lectora**; comprobar que el servidor llega a
   `oauth2.googleapis.com` y `sheets.googleapis.com`. Si no hay salida, se
   trabaja con el CSV.
6. **Responsables.** Quién tiene el rol de responsable del programa.
7. **Código de centro en el perfil.** Comprobar en el sitio si el campo ACF
   `codigo` es editable por la propia persona. El aplicativo ya impide que ese
   cambio surta efecto (ADR-0014), pero conviene que el campo sea de solo
   lectura también para no confundir a nadie.

## Fase 6: puesta en marcha

1. `make release` de la versión.
2. Snippet de roles y bundle, desactivados primero, siguiendo
   [`docs/despliegue.md`](../despliegue.md) y la skill
   `desplegar-en-produccion`.
3. Página con `[dot_allocations]`.
4. La administración configura la hoja en Herramientas → Dotaciones.
5. Un responsable sincroniza.
6. Verificación con una cuenta de cada perfil.
