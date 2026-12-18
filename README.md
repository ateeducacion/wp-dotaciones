# Visor de inventario por ámbitos

[![CI](https://github.com/ateeducacion/wp-dotaciones/actions/workflows/ci.yml/badge.svg)](https://github.com/ateeducacion/wp-dotaciones/actions/workflows/ci.yml)
[![codecov](https://codecov.io/gh/ateeducacion/wp-dotaciones/graph/badge.svg)](https://codecov.io/gh/ateeducacion/wp-dotaciones)
[![Probar en WordPress Playground](https://img.shields.io/badge/Probar%20en%20WordPress%20Playground-3858E9?logo=wordpress&logoColor=white)](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/ateeducacion/wp-dotaciones/main/blueprint.json)

Aplicativo para WordPress que publica un **inventario** mantenido en una hoja de
cálculo y deja que **cada persona vea solo la parte de su ámbito**:

- quien responde de una unidad ve **su unidad**;
- quien atiende una zona ve **las unidades de su zona**;
- quien coordina ve **todo** y además sincroniza los datos.

La **hoja de cálculo** sigue siendo la fuente de verdad. WordPress guarda una
copia validada para consultarla aunque la hoja no esté disponible, y no escribe
nunca en ella. Nadie ve, ni pidiéndolo por la URL, lo que queda fuera de su
ámbito.

No es un plugin: se despliega como **Code Snippets**
([ADR-0001](docs/adr/ADR-0001-el-repositorio-es-un-entorno-de-desarrollo-no-un-plugin.md)).

## Empezar

Requisitos: Docker, PHP ≥ 8.3 con Composer, y Node.js ≥ 22.14.

```bash
make install   # dependencias de Composer y npm
make up        # WordPress local con el aplicativo y datos inventados
make check     # lint, PHPMD, comprobaciones, Vitest y PHPUnit
```

Abre <http://localhost:8598/dotaciones/> (`admin` / `password`).
Sin Docker: `make playground`.

El andamiaje de desarrollo (empaquetado, sincronización de snippets, `Makefile`,
CI y skills compartidas) viene del kit
[`ateeducacion/wp-snippet-app-kit`](https://github.com/ateeducacion/wp-snippet-app-kit),
instalado con Composer en `require-dev` (ADR-0019).

`make check-kit` comprueba el lock de Composer, el workflow, el ZIP de
Playground, las skills y los bundles. Durante el borrador se fija el mismo
commit en los tres sitios. Cuando se publique la versión del kit, vuelve a
`^1.0`, ejecuta `composer update ateeducacion/wp-snippet-app-kit`, fija la
etiqueta del workflow y el ZIP de la versión del lock y repite
`make skills-sync`, `make bundle` y `make check-kit`.

Después de `make up`, ejecuta `make check-wp-env` para repetir los controles
de CI sobre el sitio de demostración. Plugin Check exige cero errores y
avisos.

En Dotaciones se exige también `make check-scope`, aunque se omita la
captura de imágenes. El manifiesto declara la clase de la página y el
shortcode `dot_allocations`.

## Usuarios de prueba

Todos con la contraseña `password`. Los datos de demostración son inventados.

| Usuario | Perfil | Ve |
|---|---|---|
| `responsable` | Coordinación | Todo; sincroniza |
| `mentoria` | Zona | Las unidades de su zona (la que trae su cuenta) |
| `mentoria2` | Zona | Las unidades de su zona (asignada en su perfil) |
| `asesoria` | Zona | Las unidades de su zona |
| `direccion` | Unidad | Solo su unidad |
| `direccion2` | Unidad | Solo su unidad |
| `sinpermisos` | Sin permisos | Nada |
| `admin` | Administración | Todo; configura la conexión con la hoja |

Entrando como `admin`, la barra de arriba tiene **«DOT: Cambiar a…»**: elige
una cuenta y la misma vista se recarga como la ve ese perfil; «User Switching
Active» vuelve a la administración.

## Uso

- **Shortcode:** `[dot_allocations]` en una página. Esa página se sirve con la
  cabecera y el perfil de la cuenta; quien coordina tiene además la pestaña
  «Sincronización».
- **Sincronizar:** botón de sincronización en la propia página o en el
  escritorio; o subir el CSV de la pestaña. Ver la
  [guía para responsables](docs/guia-responsables.md).
- **Configurar la hoja:** en el escritorio, solo la administración. Ver
  [sincronización](docs/sincronizacion.md).
- **Asignar perfiles:** ver [roles y permisos](docs/roles-y-permisos.md).

## Documentación

- [Requisitos](docs/requisitos/REQ-0001-consulta-de-dotaciones.md),
  [diseño](docs/sdd/SDD-0001-diseno-del-aplicativo.md) y
  [plan de implantación](docs/plan/PLAN-0001-implantacion.md)
- [Arquitectura](docs/arquitectura.md), [modelo de datos](docs/modelo-de-datos.md),
  [sincronización](docs/sincronizacion.md) y
  [roles y permisos](docs/roles-y-permisos.md)
- [Despliegue](docs/despliegue.md)
- [Decisiones (ADR)](docs/adr/registro.md)
- [Para quien empieza](docs/desarrollo-para-empezar.md)
- [AGENTS.md](AGENTS.md): instrucciones para agentes

## Licencia

GPL-3.0-or-later. Ver [LICENSE](LICENSE).
