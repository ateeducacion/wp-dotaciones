---
id: REQ-0001
title: "Consulta de las dotaciones de la actuación 1"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  adrs: [ADR-0003, ADR-0009, ADR-0010]
  sdds: [SDD-0001]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# REQ-0001: Consulta de las dotaciones de la actuación 1

## 1. Objetivo

> Crear una web para que las mentorías puedan consultar la dotación de la
> actuación 1 de sus centros.

Una pantalla de **solo consulta** para que cada perfil vea el material de la
actuación 1 asignado a los centros de su ámbito, sin sustituir la hoja de
cálculo en la que el programa planifica las dotaciones.

## 2. Perfiles

| Perfil | Ve | Sincroniza | Configura |
|---|---|---|---|
| Sin sesión | Nada: invitación a entrar | No | No |
| Con sesión, sin permiso | Nada: aviso | No | No |
| Equipo directivo | Su centro | No | No |
| Mentoría | Los centros de su CEP de referencia (uno) | No | No |
| Asesoría de CEP | Los centros de su CEP | No | No |
| Responsable del programa | Todos los centros | Sí | No |
| Administración | Todos los centros | Sí | Sí |

Quien tenga varios perfiles ve la suma de sus ámbitos. Si no se puede
identificar el centro o el CEP de una persona, no ve ninguno.

## 3. Pantalla de consulta

- **R1.** Título «Consulta de dotaciones — ACT1», una frase sobre la finalidad y
  la fecha de la última actualización de los datos.
- **R2.** Lista de los centros del ámbito con nombre, código, municipio, isla,
  CEP y cuántos tipos de material tiene asignados.
- **R3.** Buscador por nombre, código o municipio, sin distinguir mayúsculas ni
  tildes.
- **R4.** Filtro por CEP y por isla, solo cuando el ámbito tiene más de uno.
- **R5.** Resumen: centros del ámbito, cuántos tienen material y cuántos tipos
  de material tiene la actuación. No se suman unidades de materiales distintos.
- **R6.** Paginación a partir de 25 centros.
- **R7.** Ficha del centro: código, nombre, etapa, municipio, isla, CEP de
  referencia, actuación y la tabla de materiales con modelo, lote, estado y
  cantidad, y el criterio de reparto desplegable.
- **R8.** «0» (no se le asigna) y «Sin dato» (la hoja no lo indica) se
  distinguen.
- **R9.** Quien solo tiene un centro entra directamente en su ficha.
- **R10.** Pedir por la URL un centro fuera del ámbito da el mismo aviso que
  pedir uno que no existe, y nunca sus datos.

## 4. Datos

- **R11.** La hoja es la fuente de verdad. WordPress guarda una copia de
  consulta y no escribe nunca en la hoja.
- **R12.** Si Google no está disponible, se siguen consultando los últimos
  datos buenos.
- **R13.** No se importa ni se publica nada que no se enseñe: ni presupuestos,
  ni expedientes, ni columnas de seguimiento interno, ni datos de personas.

## 5. Sincronización

- **R14.** Botón «Sincronizar dotaciones» para responsables y administración,
  en la página y en Herramientas → Dotaciones.
- **R15.** Alternativa: subir el CSV de la pestaña.
- **R16.** Validar la estructura y los datos; si algo falla, conservar lo
  publicado y explicar por qué.
- **R17.** Pedir confirmación antes de publicar algo que quita muchos centros
  o alguna línea.
- **R18.** No permitir dos sincronizaciones a la vez.
- **R19.** Mostrar la última sincronización correcta (fecha y persona), el
  resultado del último intento con sus avisos, los centros y cantidades
  publicados, y el historial de las diez últimas.
- **R20.** La conexión con la hoja la configura la administración; la
  credencial no se vuelve a mostrar.

## 6. Requisitos no funcionales

- Accesible (HTML semántico, etiquetas, teclado, contraste, avisos con
  `role="status"`/`"alert"`), responsive y en castellano.
- La página no se guarda en cachés compartidas ni se indexa.
- Desplegable con Code Snippets, sin plugins propios.
