# Arquitectura

```
 Hoja de cálculo (fuente de verdad, solo lectura)
        │  API de Sheets con cuenta de servicio  ─o─  CSV subido a mano
        ▼
 Source\GoogleSheetsSource / Source\CsvSource / Source\DemoSource
        │  rejilla de celdas
        ▼
 Sync\GridParser ── valida y normaliza ──► instantánea
        │
 Sync\Synchronizer ── candado, compara, confirma ──► Repository\Store
        │                                                (opciones sin autocarga)
        ▼
 Access\Guard + Access\UserScope ── ámbito de cada persona
        │
 PublicFront\Page ([dot_allocations]) ──► PublicFront\Views
 PublicFront\SyncPanel + SyncActions (admin-post.php)
 Admin\AdminPage (Herramientas → Dotaciones) · Admin\UserFields (CEP de referencia)
```

## Piezas

| Fichero | Responsabilidad |
|---|---|
| `Domain/Codes.php` | Códigos de centro y CEP; comparación de rótulos |
| `Sync/SyncException.php` | Error de sincronización con mensaje que se puede enseñar |
| `Sync/Settings.php` | Hoja, pestaña, programa, rótulo y credencial |
| `Sync/GridParser.php` | Rejilla → instantánea validada (ADR-0005) |
| `Source/CsvSource.php` | CSV → rejilla |
| `Source/DemoSource.php` | Rejilla inventada con la forma de la real |
| `Source/GoogleSheetsSource.php` | JWT con OpenSSL, token, lectura de la pestaña (ADR-0006) |
| `Repository/Store.php` | Instantánea, pendiente, registro y candado (ADR-0007) |
| `Sync/Synchronizer.php` | El proceso completo de sincronización |
| `Access/Capabilities.php` | Las seis capacidades y su reparto (ADR-0009, ADR-0018) |
| `Access/UserScope.php` | Centro y CEP de una persona (ADR-0010) |
| `Access/Guard.php` | La única guarda |
| `Access/CentreLock.php` | Nadie cambia su propio centro ni su CEP (ADR-0014) |
| `Access/Roster.php` | Las listas que dan de alta a mentorías y asesorías (ADR-0016) |
| `PublicFront/Assets.php` | CSS y JS inlineados en el bundle |
| `PublicFront/SyncPanel.php` | Modelo del panel de sincronización |
| `PublicFront/SyncActions.php` | Los cuatro formularios |
| `PublicFront/Views.php` | El HTML de la consulta: la tabla de centros por materiales y la ficha (ADR-0015) |
| `PublicFront/SyncViews.php` | El HTML del panel de sincronización |
| `PublicFront/Page.php` | El shortcode, la protección de la página y el modelo |
| `PublicFront/Screen.php` | El documento propio: cabecera, cuenta, pestañas, barra de WordPress (ADR-0013) |
| `Admin/AdminPage.php` | Herramientas → Dotaciones |
| `Admin/UserFields.php` | El CEP de referencia en el perfil |
| `App.php` | Engancha todo una vez |

`load-order.php` es la lista única que usan el arranque de desarrollo y el
empaquetador.

## Artefactos de producción

| Snippet | Prioridad | Qué es |
|---|---|---|
| `DOT — Roles` (`snippets/roles-and-profiles.php`) | 5 | Los cuatro roles propios |
| `DOT — Consulta de dotaciones` (`snippets/dot-dotaciones-app.bundle.php`) | 15 | Todo el aplicativo, generado con `make bundle` |

## Hooks y filtros

| Nombre | Tipo | Para qué |
|---|---|---|
| `dot_centre_code_meta_key` | filtro | Meta de usuario con el código de centro (`codigo`) |
| `dot_user_cep_code` | filtro | Otra fuente para el CEP de una persona |
| `dot_role_caps` | filtro | Qué roles reciben cada capacidad |
| `dot_role_labels` | filtro | Rótulo de los roles propios |
| `dot_demo_source` | filtro | Permitir los datos de demostración (solo desarrollo) |
| `dot_allow_centre_change` | filtro | Permitir escribir el centro o el CEP en una petición con sesión |
| `dot_standalone_page` | filtro | `false` pinta la consulta dentro del tema |
| `dot_chrome` | filtro | Logotipo, cabecera y pie de quien despliega |
| `dot_is_uploaded_file` | filtro | Solo para los tests |
| `dot_snapshot_published` | acción | Tras publicar una instantánea |
