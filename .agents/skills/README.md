# Skills de agentes

Las copias canónicas de las skills viven aquí, y `.claude/skills/` lleva una
**copia** de cada una, no un enlace.

Copia y no enlace por una razón concreta: **en Windows los enlaces simbólicos no
funcionan** salvo que se habiliten a mano —modo desarrollador o privilegio de
creación—, y parte del equipo trabaja ahí. `gh skill` tampoco enlaza: copia. Así
el árbol es el mismo en macOS, Linux y Windows, y quien clone el repositorio ve
las skills sin configurar nada.

El precio es que cada skill está dos veces y las dos hay que mantenerlas a la
vez. De eso se encargan dos parejas de objetivos, que no se sustituyen entre sí:

- `vendor/bin/snippet-app skills:sync` (o `make skills-sync`) copia las skills
  de terceros que trae el kit y hace igual la copia de `.claude/skills/` a las
  propias de `.agents/skills/`. `skills:check` (dentro de `snippet-app check`)
  comprueba las dos cosas.
- Las skills propias se editan solo en `.agents/skills/`; la copia de
  `.claude/skills/` sale de la sincronización.

La regla al elegirlas: **una skill copiada y no usada envejece en silencio y
acaba dando instrucciones falsas**, así que aquí solo están las que este
repositorio va a abrir de verdad. Y las de terceros van **verbatim**: no se
reformatean ni se corrigen aquí, porque una skill que diverge de su origen ya no
se puede actualizar. Si una necesita un cambio, se propone en su repositorio.

## Añadir una skill propia

```bash
mkdir -p .agents/skills/<nombre>
$EDITOR .agents/skills/<nombre>/SKILL.md
make skills-sync
```

## Actualizar las de terceros

Las gestiona el kit: al subir `ateeducacion/wp-snippet-app-kit` con Composer,
las versiones nuevas llegan a `vendor/ateeducacion/wp-snippet-app-kit/skills/`,
y `make skills-sync` las copia. **No se ejecuta `gh skill update --all`** sobre
ellas: las sacaría de la versión que trae el kit.

## Las que hay

### Seguridad

| Skill | Léela antes de | Origen |
|---|---|---|
| `wp-plugin-security` | Entrada, salida, nonces, capacidades, formularios, ficheros | [`fernandotellado/ai-skills`](https://github.com/fernandotellado/ai-skills) |
| `github-actions-hardening` | Tocar `.github/workflows/*.yml`: permisos del `GITHUB_TOKEN`, acciones sin fijar, inyección por `pull_request_target` | [`github/awesome-copilot`](https://github.com/github/awesome-copilot) |

Las dos se leen juntas con la política de permisos de la casa: toda decisión de
«puede o no puede» pasa por `Access/Guard`, y esconder algo en la pantalla
**no es protegerlo**: lo que protege es recortar contra el ámbito en el servidor
antes de leer los datos.

### WordPress

| Skill | Léela antes de | Origen |
|---|---|---|
| `wp-plugin-development` | Hooks, CPT, admin, shortcodes, capacidades, enqueue — **no** empaquetado | [`WordPress/agent-skills`](https://github.com/WordPress/agent-skills) |
| `wp-performance` | Perfilar consultas, listados y frontal | ídem |
| `wp-wpcli-and-ops` | Escribir o tocar algo de `scripts/`, que corre con `wp eval-file` | ídem |
| `wp-playground` / `blueprint` | Editar `blueprint*.json` o usar `make playground` | ídem |

### Pruebas

| Skill | Léela antes de | Origen |
|---|---|---|
| `playwright-cli` | Tocar `tests/browser/` o `make test-browser` | [`microsoft/playwright-cli`](https://github.com/microsoft/playwright-cli) |

### Despliegue y propias

| Skill | Para | Origen |
|---|---|---|
| `wp-code-snippets` | Llevar snippets al sitio de destino | [`erseco/code-snippets-client`](https://github.com/erseco/code-snippets-client) |
| `desplegar-en-produccion` | El despliegue autorizado | Propia |
| `changelog` | Cerrar el bloque de versión del CHANGELOG | Propia |

Las de terceros que trae el kit llevan su `LICENSE` al lado, porque se
distribuyen y sincronizan solas fuera del repositorio donde está el `LICENSE`
del kit. Las propias no lo necesitan: están en este repositorio, con el suyo.

## Las que se quitaron

`wp-project-triage` se retiró al migrar al kit: no reconoce un aplicativo de
snippets y el kit ya no la distribuye. `security-audit` se había retirado antes
por genérica.
