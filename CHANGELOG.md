# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y versionado [SemVer](https://semver.org/lang/es/).

La versión de este fichero es la **única** fuente de verdad: `make bundle` la
lee de la cabecera superior y la escribe en el `@version` del bundle.
`make release` crea el tag y la release en GitHub; el despliegue de los snippets
en el sitio de destino se hace después.

## [0.1.0] — 2026-11-30

### Añadido

- **La apariencia de los aplicativos hermanos**: cabecera con el nombre del aplicativo, menú de la cuenta con su perfil, pestañas (la consulta, «Sincronización» y «Ayuda»), título y pie
- **Un centro no puede consultar otro**: nadie puede cambiar su propio centro ni su CEP de referencia desde su perfil ni con un formulario
- **Ver como otro perfil** desde la propia vista: la administración cambia de usuario en la barra de arriba y vuelve
- **Consulta de dotaciones de la actuación**: cada perfil ve solo los centros de su ámbito, con buscador por nombre, código o municipio, filtros por CEP e isla cuando tiene más de uno, y la ficha de cada centro con el material asignado, el modelo, el lote y la cantidad
- **Equipos directivos**: entran directamente en la ficha de su centro
- **Mentorías y asesorías de CEP**: ven los centros de su CEP de referencia
- **Responsables del programa**: ven todos los centros y sincronizan sin necesidad de administrar el sitio
- **Sincronización manual** desde la hoja de cálculo, de solo lectura, con una cuenta de servicio de Google, o subiendo el CSV de la pestaña. Valida la forma de la hoja, conserva los últimos datos buenos si algo falla, no deja sincronizar dos veces a la vez y pide confirmación antes de quitar muchos centros o alguna línea
- **Registro de sincronizaciones**: la última correcta, el último intento con sus avisos y un historial de las diez últimas
- **Herramientas → Dotaciones** en el escritorio: el mismo panel y, para la administración, la conexión con la hoja
- **CEP de referencia** en el perfil de cada persona, para la administración
- Cuatro roles —equipo directivo, mentoría, asesoría de CEP y responsable del programa— y el filtro `dot_role_caps` para dar las capacidades a roles que ya existan en el sitio

### Pendiente antes de desplegar

- Confirmar con el programa qué columnas de la hoja son la actuación y configurarlas en Herramientas → Dotaciones
- Decidir qué roles del sitio de destino reciben cada capacidad y cómo se marca a las direcciones y a las mentorías
- Crear la cuenta de servicio de Google, compartir la hoja con ella como lectora y comprobar que el servidor tiene salida hacia Google
