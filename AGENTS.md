# AGENTS.md — Consulta de dotaciones: instrucciones para agentes

Guía para cualquier agente (o persona) que toque este repositorio. Léela entera
antes de escribir código. `CLAUDE.md` solo remite aquí.

---

## Qué es este proyecto (y qué NO es)

Un aplicativo pequeño para WordPress con el que **cada perfil consulta el
material de la actuación 1 asignado a los centros de su ámbito**: el equipo
directivo, su centro; las mentorías y las asesorías, los centros de su CEP de
referencia; quien responde del programa, todos, y además sincroniza los datos
desde la hoja de cálculo.

Qué pide cada perfil está en
[REQ-0001](docs/requisitos/REQ-0001-consulta-de-dotaciones.md); cómo se
construye, en [SDD-0001](docs/sdd/SDD-0001-diseno-del-aplicativo.md); y por
dónde va la implantación, en [PLAN-0001](docs/plan/PLAN-0001-implantacion.md).

- **No es un plugin.** En producción solo se puede pegar código en Code
  Snippets ([ADR-0001](docs/adr/ADR-0001-el-repositorio-es-un-entorno-de-desarrollo-no-un-plugin.md)).
- **No es un inventario.** La hoja de cálculo es la fuente de verdad; aquí solo
  se consulta una copia ([ADR-0003](docs/adr/ADR-0003-la-hoja-de-calculo-es-la-fuente-de-verdad.md)).
  Si una petición empuja a editar dotaciones desde WordPress, **se para y se
  pregunta**.
- **Hereda la plataforma de los aplicativos hermanos**
  ([ADR-0002](docs/adr/ADR-0002-se-hereda-la-plataforma-de-los-aplicativos-hermanos.md)).
  El andamiaje de desarrollo (empaquetador, sincronización de snippets,
  `Makefile`, presets de calidad, CI y skills compartidas) viene de
  [`wp-snippet-app-kit`](https://github.com/ateeducacion/wp-snippet-app-kit)
  ([ADR-0019](docs/adr/ADR-0019-el-andamiaje-de-desarrollo-viene-del-kit.md)).

---

## Mapa del repositorio

```
src/Dot/                 El aplicativo, modular. Lo único que se edita a mano.
snippet-app.json         El manifiesto del kit: fuente, bundles, wp-env, provisión y comprobaciones.
snippets/                Lo que se pega en Code Snippets: el bundle generado y el snippet de roles.
scripts/                 Provisión, demostración, capturas y comprobaciones.
scripts/mu-plugins/      Solo desarrollo: cuentas de prueba, cambio de usuario y datos inventados.
assets/                  La hoja de estilos y el guion, que el bundle lleva dentro.
tests/unit/, tests/js/   PHPUnit contra WordPress y Vitest.
docs/                    ADR, SDD, requisitos, plan, guías y el análisis inicial.
.local/                  Material privado de quien despliega. No se versiona.
```

### Anatomía de `src/Dot/`

```
src/Dot/
├── load-order.php               El orden de carga: lo usan `bootstrap.php` y el empaquetador del kit
├── bootstrap.php                Carga para desarrollo y tests
├── App.php                      Engancha cada módulo, una sola vez
├── Domain/Codes.php             Códigos de centro y de CEP (ADR-0004)
├── Sync/Settings.php            Hoja, pestaña, programa y credencial (ADR-0006)
├── Sync/GridParser.php          La hoja → una instantánea validada (ADR-0005)
├── Sync/Synchronizer.php        Candado, lectura, validación, confirmación y registro
├── Source/                      Google Sheets, CSV y la demostración inventada
├── Repository/Store.php         La copia local en opciones sin autocarga (ADR-0007)
├── Access/Capabilities.php      Las seis capacidades y su reparto (ADR-0009, ADR-0018)
├── Access/UserScope.php         El centro y el CEP de una persona (ADR-0010)
├── Access/Guard.php             La única guarda: qué centros ve cada cual
├── Access/CentreLock.php        Nadie cambia su propio centro ni su CEP (ADR-0014)
├── Access/Roster.php            Las listas que dan de alta a mentorías y asesorías (ADR-0016)
├── Admin/                       Herramientas → Dotaciones y el CEP en el perfil
└── PublicFront/                 El documento con sus pestañas (Screen), el shortcode, la sincronización y el HTML
```

Ni una capa más. Si crees que hace falta otra, escribe la ADR primero.

---

## Qué comando ejecutar

| Situación | Comando |
|-----------|---------|
| Primera vez | `make install && make up` |
| Cambio en `src/Dot/` | `make bundle && make sync-snippets` (+ `make lint` / `make test`) |
| Cambio en un snippet suelto | `make sync-snippets` |
| Tras `make bundle`, con wp-env arrancado | `make check-snippets` |
| Manifiesto, bundles, wp-env y skills | `vendor/bin/snippet-app check` (o `make check-bundles`) |
| Un test concreto | `make test FILE=tests/unit/test-access.php` o `make test FILTER=nombre_del_metodo` |
| Cambio en `assets/js/` | `make test-js` |
| Cobertura | `make coverage` (reinicia wp-env con Xdebug) |
| Ver cada perfil en el navegador | `make capturas` (falla si alguien ve un centro ajeno) |
| Comprobar los ámbitos sin guardar capturas | `make check-scope` (lo corre el CI obligatorio en el job de wp-env) |
| Entorno raro | `make clean` |
| Empezar de cero | `make destroy && make up` |
| Probar sin Docker | `make playground` |
| Antes de commit/PR | `make check` |
| Comprobar como WordPress.org | `make check-plugin` |
| Verificar referencias, skills y bundles | `make check-kit` |
| Controles de CI sobre el sitio ya provisionado | `make check-wp-env` |
| Publicar una versión | `make release` (tras cerrar el bloque del CHANGELOG) |
| Llevar los snippets al destino | Skill `desplegar-en-produccion` y [`docs/despliegue.md`](docs/despliegue.md), **solo con autorización expresa** |

Aplicativo local: <http://localhost:8598/dotaciones/> (`admin` / `password`).
Tests en el 8599. Cuentas de prueba (`password`): `responsable`, `mentoria`,
`mentoria2`, `asesoria`, `direccion`, `direccion2` y `sinpermisos`.

---

## Cuando quien te dirige no viene de desarrollo

Para esa persona está
[`docs/desarrollo-para-empezar.md`](docs/desarrollo-para-empezar.md).
Explica en castellano llano qué has tocado, por qué y qué tiene que ver en
pantalla. No propongas ni ejecutes nada que se salte la revisión: ni `push` a
`main`, ni fusionar el PR, ni desactivar una comprobación para que `make check`
pase.

---

## Añadir código al aplicativo

1. El código va en `src/Dot/`. Un fichero nuevo se añade a
   `src/Dot/load-order.php`, o el empaquetador falla. Clases `final` con
   métodos estáticos; sin `declare(strict_types=1)` y sin interpolación
   `{$x}` en cadenas. **Ningún método puede llamarse como una función nativa
   de PHP** (`hash`, `date`, `header`…): el validador de Code Snippets lo toma
   por una redeclaración y desactiva el snippet (`test-bundle.php` lo vigila).
2. `make bundle && make sync-snippets` para verlo en local.
3. **Permisos:** todo lo que se pinta o se cambia pasa por `Access\Guard`.
   Esconder algo en la pantalla no protege nada. El ámbito se resuelve antes de
   leer los datos, y lo que llega por la URL se recorta contra él.
4. **Formularios:** por POST a `admin-post.php`, con nonce y la capacidad
   comprobada en el manejador. POST → redirección → GET.
5. **Datos de la hoja:** son entrada no fiable. Se validan en `GridParser` y se
   escapan al pintarse. No se importa nada que no se enseñe.
6. Tests en `tests/unit/` y `tests/js/`. Los de permisos comprueban también lo
   que **no** debe salir en el HTML.

---

## Convenciones

- **Idiomas:** identificadores, docblocks, slugs, opciones, metas, hooks y roles
  en **inglés**; todo lo que lee una persona (interfaz, mensajes, documentación,
  commits y PR) en **castellano**. Las cadenas de la interfaz van en castellano
  directo, escapadas, sin `__()` (ADR-0012).
- **Prefijo:** `dot_` / `DOT_`; namespace `Dot`; snippets `DOT — …`.
- **Estilo:** WPCS con **cuatro espacios** (ADR-0008). `make lint` / `make fix`.
- **Aplicativo:** no editar a mano `snippets/*.bundle.php`.
- **La página es un documento propio** (`PublicFront/Screen.php`, ADR-0013):
  cabecera, menú de la cuenta con el perfil, pestañas (`?dot_tab=`), título y
  pie, con la piel de los hermanos. Bootstrap 5.3.8 y Bootstrap Icons 1.13.2
  desde jsDelivr con SRI, con la misma versión en `package.json`; no se
  inlinean en el bundle. Solo esa página, no la portada del sitio.
- **Cambiar de perfil**: la barra de WordPress sale en el documento para la
  administración, con «DOT: Cambiar a…» (desarrollo) y el «Volver» de WPFront.
- **Workflows:** `USE_SELFHOSTED_RUNNER=true` selecciona un runner propio
  para los jobs que lo permiten. Los forks solo usan runners de GitHub.
  Las acciones de terceros se fijan por SHA. `make check-kit` comprueba
  las referencias de Composer, CI y Playground, las skills y los bundles.
  El borrador usa el mismo commit integrado en los tres sitios.
  `ci / test` ejecuta `make check-wp-env` con Plugin Check y `make check-scope`
  después de provisionar y antes de medir la cobertura. `summary` exige el
  workflow común, las comprobaciones propias y el informe PHPMD. Codecov es
  informativo. Ningún workflow despliega.
  En cada PR, `playground-preview.yml` deja el enlace para
  probarlo en Playground; `capturas.yml` captura con permisos de lectura y
  publica el artefacto, y `capturas-publicar.yml` pone la galería en la
  descripción del PR. La publicación (`workflow_run`) y la limpieza al cerrar
  (`limpiar-capturas.yml`) siempre usan runners aislados de GitHub y código de
  la rama por defecto (ADR-0020). La rama `capturas` solo recibe los PNG
  validados. El HTML se consulta en el artefacto de la ejecución de captura.
  Los jobs que arrancan wp-env comparten grupo de concurrencia en un runner
  propio, donde los puertos son fijos.
- **Scripts de `scripts/`:** idempotentes, sin `WP_CLI`, y lanzan
  `RuntimeException` cuando algo falla.

---

## Política ADR/SDD

Toda decisión no trivial se registra en `docs/adr/` o `docs/sdd/` con
`ai_assistance` (tool, model). El ID es `max(existentes) + 1` y nunca se
reutiliza. Una ADR publicada **no se reescribe**: adenda o ADR nueva con
`supersedes` / `superseded_by`, y se actualiza `registro.md`. Cada afirmación
técnica lleva su fuente verificable.

---

## Qué no se versiona

| Qué | Dónde va |
|---|---|
| El identificador de la hoja, la credencial de la cuenta de servicio | Herramientas → Dotaciones, o constantes en `wp-config.php` |
| Datos de la hoja: centros con sus cantidades, exportaciones, capturas con datos reales | En ningún sitio del repositorio |
| Usuarios, contraseñas, tokens, `.env` | `.env` (no se sube); `.env.dist` va vacío |
| Copias de seguridad de snippets y material de análisis | `.local/` |
| Datos de personas (nombres, correos, DNI) | En ningún sitio |
| Centros, CEP, municipios o islas reales en demostración o tests | En ningún sitio: se inventan (`9xxxxxxx`, «ISLA UNO»…) |

Sí se pueden nombrar el programa y el sitio de destino, que son públicos, en la
documentación de despliegue (ADR-0002). `make check-public` aplica las reglas
genéricas; las propias van en `.local/check-public.rules.json`.

---

## Reglas duras

- **No convertir el repo en plugin de producción.** Ni cabecera, ni
  `readme.txt`, ni hooks de activación, ni rutas de plugin.
- **No escribir nunca en la hoja de cálculo.** Ni con la API, ni pidiendo más
  ámbito que `spreadsheets.readonly`.
- **No tocar nada del WordPress de producción** sin autorización expresa: ni
  `push`, ni `enable`, ni `disable`.
- **No ejecutar los snippets históricos** de corrección de datos del sitio de
  destino.
- **Un centro nunca ve otro centro.** Es el requisito más importante. Todo
  cambio en pantallas, permisos o metas pasa `tests/unit/test-isolation.php` y
  `make capturas` sin fugas. Nadie cambia su propio centro ni su CEP
  (`Access\CentreLock`, ADR-0014): no se rebaja ese bloqueo.
- **Fallo en cerrado:** la ausencia de un dato nunca da acceso a todo.
- **No modificar los repositorios hermanos.**
- El mu-plugin de `scripts/mu-plugins/` es solo desarrollo.
- Diffs pequeños y enfocados.

---

## Definición de hecho

1. `make lint` y `make phpmd` sin errores.
2. `make test` sin fallos y `make check-plugin` sin errores ni avisos.
3. `make bundle` pasa `php -l` y `make check-snippets` pasa con el entorno
   arrancado.
4. `make capturas` sin fugas entre perfiles si se tocaron pantallas o permisos.
5. Docs actualizadas; ADR/SDD con `ai_assistance` si hubo decisión.

---

## Referencia de herramientas

- `make help` y el `Makefile` son la referencia de targets; los comunes vienen
  del kit (`vendor/ateeducacion/wp-snippet-app-kit/make/common.mk`).
- Hace falta PHP 8.3 o posterior y Composer 2; el CI usa PHP 8.3.
- wp-env: **Code Snippets + WPFront User Role Editor + SQL Buddy**. Puertos
  `8598` / `8599`.
- El destino es un **subsitio de un multisitio**. La meta de usuario es de toda
  la red: el centro de la persona (`codigo`) va ahí; lo que es de este sitio
  —el CEP fijado a mano— va con `update_user_option()`.

---

## Skills (`.agents/skills/`)

Las canónicas viven en `.agents/skills/` (OpenCode, Copilot, Codex, Cursor) y
`.claude/skills/` lleva una **copia** (Claude Code). Las de terceros llegan con
el kit y se sincronizan con `vendor/bin/snippet-app skills:sync` (o
`make skills-sync`); `make check` falla si difieren. Las propias se quedan como
están. El índice y el origen de cada una están en
[`.agents/skills/README.md`](.agents/skills/README.md).

| Para | Skills |
|---|---|
| Seguridad | `wp-plugin-security`, `github-actions-hardening` |
| WordPress | `wp-plugin-development`, `wp-performance`, `wp-wpcli-and-ops`, `wp-playground`, `blueprint` |
| Pruebas | `playwright-cli` |
| Despliegue | `wp-code-snippets`, `desplegar-en-produccion` (propia) |
| Propia | `changelog` |

Las de terceros van **verbatim**: no se reformatean ni se corrigen aquí. Las
que gestiona el kit se actualizan al subir el kit con Composer y volver a
sincronizar; **no** se pasan por `gh skill update --all`, que las sacaría de la
versión que trae el kit. Una skill propia se actualiza a mano. Las excepciones
locales se escriben aquí, nunca en una skill de terceros.

### Compatibilidad de skills

La arquitectura de este repositorio prevalece sobre lo que recomiende una skill
genérica de WordPress: sin bootstrap ni cabecera de plugin, sin `readme.txt`,
sin hooks de activación y sin `plugin_dir_path()`, `plugin_dir_url()`,
`plugins_url()` ni `register_activation_hook()`. `wp-plugin-development` se
usa para patrones (hooks, shortcodes, capacidades, enqueue), no para
empaquetar.
