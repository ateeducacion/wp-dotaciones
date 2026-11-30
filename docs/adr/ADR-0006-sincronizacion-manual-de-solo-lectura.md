---
id: ADR-0006
title: "Sincronización manual y de solo lectura, con el CSV como alternativa"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  sdds: [SDD-0001]
  adrs: [ADR-0003, ADR-0007]
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# ADR-0006: Sincronización manual y de solo lectura, con el CSV como alternativa

## Estado

Propuesta

## Contexto

La hoja es privada. En producción no se puede ejecutar Composer, ni subir
ficheros de credenciales, ni instalar librerías; sí se dispone de la API HTTP
de WordPress y de la extensión OpenSSL de PHP. No está comprobado que el
servidor tenga salida hacia Google.

## Problema

¿Cómo llega la hoja a WordPress sin publicarla, sin permisos de escritura y
sin dependencias en el servidor?

## Factores de decisión

- No publicar la hoja («Publicar en la web» la haría pública).
- Credencial de mínimo privilegio y que no se pueda leer de vuelta.
- Sin librerías en el servidor.
- Un camino alternativo si no hay salida hacia Google.
- Que quien responde del programa pueda sincronizar sin administrar el sitio.

## Alternativas consideradas

| Opción | Publica la hoja | Credencial | Librerías | Sin salida a Google |
|---|---|---|---|---|
| Publicar como CSV | Sí | No | No | No funciona |
| OAuth de una persona | No | Token de una persona, con caducidad | No | No funciona |
| Cuenta de servicio de solo lectura | No | Clave de la cuenta, solo lectura | No (OpenSSL) | No funciona |
| Subir el CSV a mano | No | Ninguna | No | Funciona |

## Decisión

Dos caminos, la misma validación:

1. **Cuenta de servicio de Google** con el ámbito
   `spreadsheets.readonly`, con la que se comparte la hoja como lectora. El
   token se pide firmando un JWT con OpenSSL (`Dot\Source\GoogleSheetsSource`).
   Solo se habla con dos direcciones fijas en el código, sin redirecciones, con
   tiempo y tamaño máximos. La credencial la guarda la administración en
   **Herramientas → Dotaciones** (opción sin autocarga; o en las constantes
   `DOT_GOOGLE_SERVICE_ACCOUNT` y `DOT_GOOGLE_SPREADSHEET_ID` si se puede tocar
   `wp-config.php`) y **no se vuelve a mostrar**; solo se enseña la dirección
   de la cuenta.
2. **Subir el CSV** de la pestaña, para quien sincroniza, si la conexión no
   funciona o no está configurada.

La sincronización es **manual**, con el botón «Sincronizar dotaciones», y la
puede hacer quien tenga `dot_sync` sin ser administrador. Para el entorno
local y Playground hay una tercera fuente, inventada, que solo existe si el
filtro `dot_demo_source` lo permite.

## Consecuencias

### Positivas

- La hoja no se publica y no se puede modificar desde WordPress.
- Sin dependencias en el servidor.

### Negativas

- Hay que crear la cuenta de servicio en un proyecto de Google Cloud y
  compartir la hoja con ella. Requiere autorización institucional.
- La clave de la cuenta vive en la base de datos si no se usan constantes.

### Neutras

- Si el servidor no tiene salida hacia Google, el CSV basta; se comprueba en
  la puesta en marcha (PLAN-0001).
