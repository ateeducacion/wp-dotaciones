---
id: SDD-0001
title: "Diseño del aplicativo de consulta de dotaciones"
status: Propuesta
date: 2026-11-30
related:
  issues: []
  prs: []
  adrs: [ADR-0001, ADR-0003, ADR-0004, ADR-0005, ADR-0006, ADR-0007, ADR-0009, ADR-0010, ADR-0011]
  sdds: []
supersedes: []
superseded_by: []
ai_assistance:
  tool: "OpenCode"
  model: "claude-opus-5-5"
---

# SDD-0001: Diseño del aplicativo de consulta de dotaciones

## 1. Alcance

Implementa [REQ-0001](../requisitos/REQ-0001-consulta-de-dotaciones.md). Las
piezas y su relación están en [`docs/arquitectura.md`](../arquitectura.md); el
modelo de datos, en [`docs/modelo-de-datos.md`](../modelo-de-datos.md); la
sincronización, en [`docs/sincronizacion.md`](../sincronizacion.md); y los
permisos, en [`docs/roles-y-permisos.md`](../roles-y-permisos.md).

## 2. Antecedentes

Hubo una solución anterior que publicaba el mismo mapa en WordPress. Sirve como
conocimiento del dominio y confirma la forma de la hoja; no se reutiliza su
código (el análisis está en `.local/`).

## 3. La hoja

La pestaña de datos (su nombre es configuración):

```
fila 1                  nº de proyecto de cada columna
filas 2–23              descripción de cada columna (rótulo en la columna A):
                        Actuación, Estado, Proyecto/Programa de inversión,
                        Financiado, Expediente, Lote, Presupuesto, Año de ejecución,
                        Nº de centros dotados, Total de dispositivos,
                        Criterios de reparto, Tipo de dotación, Agrupamiento,
                        Observaciones, Dispositivo, Marca, URL…
fila «CodCentro»        CodCentro | (seguimiento) | Isla | Municipio | Ámbito de CEP |
                        Naturaleza | DesEtapaCentro | Centro | Denominación completa |
                        CER | cantidad de cada columna…
una fila por centro     del orden de un millar
fila de subtotales      sin código
```

- Las columnas de la actuación tienen el programa configurado en
  «Proyecto/Programa de inversión» y un lote (`L1P1`…).
- «Ámbito de CEP» es «código - nombre», o «Sin ámbito».
- Las cantidades son valores escritos a mano, no fórmulas.
- Otras pestañas de la hoja que solo son vistas con fórmulas no se leen.

## 4. Flujo de una consulta

1. `Page::render()` (shortcode `[dot_allocations]`) toma la petición GET.
2. `Guard::scope()` resuelve los códigos de la persona contra la instantánea.
3. `Page::model()` recorta `centro`, `cep`, `isla`, `municipio`, `material`,
   `dotados`, `orden`, `dir` y `q` contra ese ámbito y prepara la tabla de centros o la ficha (ADR-0015).
4. `Views::page()` pinta, escapando cada valor.

En `template_redirect` la página se marca como no almacenable y `noindex`.

## 5. Flujo de una sincronización

1. Formulario por POST a `admin-post.php` (`dot_sync`, `dot_sync_csv`,
   `dot_sync_confirm`, `dot_sync_discard`).
2. `SyncActions::handle()` comprueba nonce y `Guard::can_sync()`.
3. `Synchronizer::run()`: candado → lectura (Google o CSV) → `GridParser` →
   comparación con lo publicado → publicar, «sin cambios» o apartar para
   confirmar → registro → soltar el candado.
4. Redirección a la página con el resultado guardado para la persona.

## 6. Pantallas

| Estado | Cuándo |
|---|---|
| `login` | Sin sesión |
| `empty` | Sin permiso, sin centro/CEP, sin datos: mensaje del motivo |
| `list` | Más de un centro en el ámbito |
| `centre` | Un centro pedido y permitido, o el único del ámbito |

La página se sirve como documento propio (ADR-0013). Quien tiene `dot_sync` ve
dos pestañas, la consulta y «Sincronización»; los demás, solo la consulta, sin
pestañas (ADR-0015). El panel de sincronización es el mismo en Herramientas →
Dotaciones.

## 7. Seguridad

- Toda decisión pasa por `Guard`; el ámbito se resuelve antes de leer datos.
- Sin REST ni AJAX propios; los formularios con nonce y capacidad.
- Salida escapada; la hoja se trata como entrada no fiable.
- Dos destinos HTTP fijos, sin redirecciones, con tiempo y tamaño máximos.
- La credencial es de escritura sola y nunca se pinta ni se registra.
- Los errores mostrados no llevan tokens, respuestas de Google ni contenido de
  la hoja.
- Opciones sin autocarga; la meta por sitio para el CEP asignado.

## 8. Ampliaciones previstas (no implementadas)

- **Sincronización periódica**: un evento de WP-Cron diario que llame a
  `Synchronizer::from_google( 0 )`, con el mismo candado y la misma
  confirmación; si la confirmación se necesitara, quedaría pendiente para que
  la vea quien responde del programa.
- **Otras actuaciones**: otro valor de programa y otra opción de instantánea;
  el shortcode aceptaría un atributo.
- **Contraste con el catálogo de centros**: avisos de CEP distintos en la
  sincronización (ADR-0011).

## 9. Pruebas

| Área | Fichero |
|---|---|
| Códigos, analizador, CSV | `tests/unit/test-import.php` |
| Google Sheets (HTTP simulado) y ajustes | `tests/unit/test-google-source.php` |
| Sincronización | `tests/unit/test-synchronizer.php` |
| Ámbitos y permisos | `tests/unit/test-access.php` |
| Pantalla | `tests/unit/test-page.php` |
| Formularios y escritorio | `tests/unit/test-sync-actions.php` |
| Roles, orden de carga, bundle, sincronización de snippets | `tests/unit/test-roles-and-profiles.php`, `test-load-order.php`, `test-bundle.php`, `test-snippet-sync.php` |
| Guion | `tests/js/dot-app.test.js` |
| Navegador, perfiles y aislamiento | `scripts/capturas.mjs` (`make capturas`) |
