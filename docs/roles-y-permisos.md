# Roles y permisos

## Matriz

| Perfil | Rol propio | Capacidades | Ámbito | Sincroniza | Configura |
|---|---|---|---|---|---|
| Sin sesión | — | — | Ninguno | No | No |
| Con sesión, sin permiso | — | — | Ninguno | No | No |
| Equipo directivo | `dot_school_head` | `dot_view_own_centre` | Su centro | No | No |
| Mentoría | `dot_mentor` | `dot_view_cep_centres` | Centros de su CEP o, si está en la lista de centros, solo esos (ADR-0017) | No | No |
| Asesoría de CEP | `dot_cep_adviser` | `dot_view_cep_centres` | Centros de su CEP | No | No |
| Responsable del programa | `dot_programme_manager` | `dot_view_all`, `dot_sync`, `dot_manage_roster` | Todos | Sí | Las listas de mentorías (ADR-0018) |
| Administración | `administrator` | las seis | Todos | Sí | Sí |

Provisional hasta confirmar los roles del sitio de destino (PLAN-0001, fase 5).

## Cómo se resuelve el ámbito

- **Centro de la persona**: meta de usuario `codigo` (filtro
  `dot_centre_code_meta_key`), normalizada a ocho cifras.
- **CEP de referencia** (uno por persona): el fijado por la administración en
  el perfil (por sitio) o, si no hay, el centro de su cuenta cuando ese centro
  es un CEP de la hoja.
- **Centros de un CEP**: los de la hoja cuyo «Ámbito de CEP» es ese CEP.

## Reglas de combinación

- Se **suman** los ámbitos de todas las capacidades de la persona.
- Cada parte falla en cerrado por su cuenta: sin centro o sin CEP no suma
  nada; un perfil sin resolver no impide que otro funcione.
- `dot_view_all` da todos los centros publicados.
- `dot_manage_settings` solo la tiene la administración; el filtro
  `dot_role_caps` no puede dársela a otro rol.

## Un centro nunca ve otro

Es el requisito más importante (ADR-0014):

- El ámbito se resuelve en el servidor antes de leer datos, y lo que no está en
  él no llega al navegador (ni oculto, ni en un atributo, ni en el JavaScript).
- Pedir otro centro por la URL, por la búsqueda o por los filtros da el mismo
  aviso que pedir uno inexistente.
- **Nadie puede cambiar su propio centro ni su CEP**: `CentreLock` descarta
  cualquier escritura de esos datos que no venga del inicio de sesión
  corporativo, de un proceso sin sesión o de la administración, aunque el
  campo `codigo` sea editable en el perfil o lo escriba un formulario.
- Lo prueban `tests/unit/test-isolation.php` (cada perfil contra cada centro
  ajeno, en cada pestaña) y `make capturas` en un navegador.

## Qué protege cada cosa

| Superficie | Protección |
|---|---|
| Pantalla (`[dot_allocations]`) | Ámbito resuelto en el servidor; los parámetros de la URL se recortan contra él |
| Ficha de un centro (`?centro=`) | Mismo aviso para «ajeno» y «no existe» |
| Formularios de sincronización | `admin-post.php`, solo con sesión, nonce y `dot_sync` |
| Ajustes de la fuente | nonce y `dot_manage_settings` |
| CEP de referencia en el perfil | nonce, `dot_manage_settings` y `edit_user` |
| Listas de mentorías y asesorías (pestaña «Mentorías» y Herramientas → Dotaciones) | nonce y `dot_manage_roster` o `dot_manage_settings`; solo dan `dot_mentor` o `dot_cep_adviser` |
| Código de centro, CEP y marca de la lista de altas | `CentreLock`: solo inicio de sesión, procesos sin sesión o administración |
| REST, AJAX, feeds, sitemaps, búsqueda | No existen: las dotaciones no son contenido de WordPress |
| Cachés | Página `private, no-store`, `DONOTCACHEPAGE` y `noindex` |

## Asignar perfiles en el sitio

ADR-0016:

- **Equipos directivos**: los da y los retira un snippet de despliegue que
  consulta el directorio corporativo al iniciar sesión, y que escribe el
  código de centro. No está en este repositorio.
- **Mentorías y asesorías, de golpe**: en Herramientas → Dotaciones →
  «Mentorías y asesorías», una línea por persona con su usuario de inicio de
  sesión y, si hace falta, el código de su CEP (`usuario;90700001`). Reciben el
  perfil la próxima vez que entran, aunque todavía no tengan cuenta en el
  sitio, y lo pierden al salir de la lista.
- **A mano**: dar a una persona el rol en Usuarios y, si el centro de su cuenta
  no es su CEP, fijar el «CEP de referencia» en su perfil (sección
  «Dotaciones»). Las listas no tocan los perfiles dados así.
- **Con roles que ya existen**: un snippet de despliegue con
  `add_filter( 'dot_role_caps', … )`.
