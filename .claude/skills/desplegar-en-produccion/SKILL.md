---
name: desplegar-en-produccion
description: Despliega los snippets del aplicativo en el sitio de destino cuando se pida expresamente publicar en producción. Construir, comprobar, comparar, dry-run, copia, publicación autorizada, verificación y vuelta atrás.
metadata:
  author: ateeducacion
  version: "1.0.0"
---

# Desplegar en el subsitio de destino

Usar **solo** ante una petición expresa de despliegue. El procedimiento completo,
con los pasos y las comprobaciones, está en
[`docs/despliegue.md`](../../../docs/despliegue.md); leerlo antes de ejecutar nada.

- Partir de una versión cerrada en el CHANGELOG y etiquetada (`make release`),
  con `make check` y `make check-snippets` en verde.
- Usar `npm run snippets -- …` desde este repositorio, con su `.env` local
  (`.env.dist` lo explica). No leer, copiar ni mostrar credenciales.
- Resolver los IDs de «DOT — Consulta de dotaciones» y «DOT — Roles» por su
  nombre exacto con `list`; actualizar siempre con `--id`.
- Antes de publicar: `pull` del estado remoto a `.local/backups/AAAA-MM-DD/`
  (la copia para volver atrás), `npm run backup` para los datos, `diff` contra
  el fichero local y `push --dry-run`. Si el remoto tiene ediciones que no están
  en el repositorio, **detenerse** y preguntar.
- Enseñar el cambio concreto y obtener la autorización de producción antes de
  `push --yes`, `add --yes` o `enable --yes`. Una revisión de código no la
  implica.
- Orden: primero el snippet de roles (prioridad 5), después el bundle
  (prioridad 15). En la primera instalación, crearlos desactivados y activarlos
  después de comprobar.
- Verificar tras cada cambio: el snippet sigue activo, la página carga con un
  perfil de cada tipo y nadie ve centros ajenos. Ante un fallo, desactivar el
  bundle o volver a la copia, y detener el lote.
- No tocar la configuración de la hoja ni las credenciales: eso lo hace la
  administración del sitio desde Herramientas → Dotaciones.
