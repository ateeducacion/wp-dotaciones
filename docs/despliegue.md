# Despliegue en el sitio de destino

El destino es un sitio (o un subsitio de un multisitio) con Code Snippets. Cuál
es, y sus datos de acceso, son de quien despliega: van en `.env` y en `.local/`,
nunca en el repositorio. **Nada de esto se ejecuta sin autorización expresa de
producción.** La skill `desplegar-en-produccion` resume las reglas.

## 0. Requisitos previos (PLAN-0001, fase 5)

- Roles decididos y, si hace falta, el snippet de despliegue con
  `dot_role_caps` (no se versiona aquí).
- Cuenta de servicio creada y la hoja compartida con ella, o decidido que se
  trabajará con el CSV.
- `.env` local completado a partir de `.env.dist` (no se versiona).

## 1. Construcción

```bash
git pull
make install
make bundle            # snippets/dot-dotaciones-app.bundle.php con la versión del CHANGELOG
```

## 2. Validación

```bash
make up
make check             # lint, phpmd, check-public, check-provision, skills, Vitest y PHPUnit
make check-plugin      # Plugin Check sin errores ni avisos
make snippet-check     # los snippets sobreviven al guardado de Code Snippets
make capturas          # cada perfil ve solo lo suyo (falla si no)
make release           # etiqueta y release, con el bundle regenerado
```

## 3. Comparación

```bash
npm run snippets -- list                 # IDs por nombre exacto
npm run snippets -- pull <id> …          # copia a .local/backups/AAAA-MM-DD/
npm run snippets -- diff <id> --file snippets/dot-dotaciones-app.bundle.php
```

Si el remoto tiene cambios que no están en el repositorio, **parar** y
preguntar.

> La sintaxis exacta depende de la configuración del cliente: consulte la skill
> `wp-code-snippets` y `npm run snippets -- --help`.

## 4. Comprobación previa (dry-run)

```bash
npm run snippets -- push <id-roles> --file snippets/roles-and-profiles.php --dry-run
npm run snippets -- push <id-bundle> --file snippets/dot-dotaciones-app.bundle.php --dry-run
```

La primera vez, `add … --file … --scope global --disable --dry-run`.

## 5. Copia de seguridad

La copia del paso 3 (`pull`) es la vuelta atrás del **código**. Guardarla en
`.local/backups/AAAA-MM-DD/`, que no se versiona.

La de los **datos** se hace justo antes de cada `push --yes`:

```bash
npm run backup        # → .local/backups/datos-AAAAMMDD-HHMM.json
```

Llama a `GET /wp-json/dot/v1/backup` con la sesión de `npm run snippets`
(administración del sitio) y guarda las opciones `dot_` del sitio y las
opciones de usuario `dot_` de este sitio (el CEP fijado a mano y el perfil dado
por las listas). La clave privada de la cuenta de servicio sale como
«omitida»: tras restaurar, se vuelve a pegar en Herramientas → Dotaciones.
Comprobar que el fichero existe y no está vacío; **si el comando falla, no se
despliega**.

El primer despliegue de la 0.0.10, la versión que trae el endpoint, da 404:
ese se respalda solo con el `pull` del paso 3, como hasta entonces.

## 6. Despliegue autorizado

Con la autorización por escrito:

1. Snippet de roles (prioridad 5), después el bundle (prioridad 15), con
   `--yes`. La primera vez, crearlos desactivados y activarlos al final.
2. Crear una página con el shortcode `[dot_allocations]`.
3. La administración configura la hoja en Herramientas → Dotaciones.
4. Un responsable sincroniza.
5. Perfiles (ADR-0016): el snippet del directorio corporativo para los equipos
   directivos, que no está en este repositorio, y las listas de «Mentorías y
   asesorías» en Herramientas → Dotaciones.

## 7. Verificación funcional

Con una cuenta de cada perfil:

- equipo directivo → entra directo en la ficha de su centro y no abre otro con
  `?centro=`;
- mentoría y asesoría → solo los centros de su CEP;
- responsable → todos, y sincroniza;
- sin permisos → el aviso, sin datos;
- la página responde con `Cache-Control: private, no-store`.

## 8. Vuelta atrás

- **Desactivar** «DOT — Consulta de dotaciones»: la página muestra el
  shortcode en texto y no se ven datos. Los datos sincronizados se quedan en
  las opciones `dot_*`.
- O **restaurar** el código de la copia del paso 5 con `push <id> --file
  .local/backups/…`.
- Las opciones `dot_snapshot`, `dot_pending_snapshot`, `dot_sync_status`,
  `dot_sync_lock` y `dot_source_settings` se pueden borrar sin afectar a nada
  más. `dot_roster` son las listas de altas: vaciarlas retira esos perfiles en
  la siguiente visita de cada persona.

## Otros snippets del sitio de destino

Si el sitio tiene snippets antiguos de corrección de datos, **no se activan**
como parte de este despliegue: este aplicativo no depende de ninguno.
