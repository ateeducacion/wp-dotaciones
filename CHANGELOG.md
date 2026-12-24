# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/)
y versionado [SemVer](https://semver.org/lang/es/).

La versión de este fichero es la **única** fuente de verdad: `make bundle` la
lee de la cabecera superior y la escribe en el `@version` del bundle.
`make release` crea el tag y la release en GitHub; el despliegue de los snippets
en el sitio de destino se hace después.

## [Unreleased]

### Añadido

- `npm run backup` copia los datos del aplicativo antes de un despliegue, sin la credencial de la hoja. Usa la orden `backup` de `@erseco/code-snippets-client` 0.3.0 y un snippet de solo lectura en el sitio, que no forma parte del bundle.

## [0.0.10] — 2026-12-24

### Cambiado

- El kit se encarga de Plugin Check y de validar el informe. `make check-kit` verifica las referencias y los archivos generados. `make check-wp-env` aprovecha la provisión de PHPUnit. En Dotaciones se exige también `make check-scope`, aunque se omita la captura de imágenes. El manifiesto declara la clase de la página y el shortcode `dot_allocations`.
- El andamiaje de desarrollo (empaquetador, sincronización de snippets, `Makefile`, presets de PHPCS, PHPMD y PHPUnit, CI y skills compartidas) viene del kit `ateeducacion/wp-snippet-app-kit`, instalado como dependencia de desarrollo de Composer (ADR-0019). Se retiran `build/pack-snippet.php`, `scripts/sync-snippets.php`, `scripts/snippet-check.php` y `scripts/lib/snippet-sync.php`; sus relevos son `make bundle`, `make sync-snippets` y `make check-snippets`.
- PHP 8.3 pasa a ser el mínimo: el que exige el kit y el del entorno de desarrollo y el CI.
- El CI llama al workflow del kit y añade las comprobaciones propias. `summary` exige también el informe SARIF de PHPMD. Se conservan el análisis semanal y la comparación con `main` en Code Scanning. Codecov sigue siendo informativo.
- Las capturas esperan a que WordPress enfoque el campo de usuario antes de rellenar el formulario. Así se evita que el foco cambie mientras Playwright escribe en el segundo campo.
- La captura usa permisos de lectura. La publicación y la retirada de la galería usan runners aislados de GitHub y código de la rama predeterminada (ADR-0020). Solo se publican los PNG validados. El enlace al informe apunta a la ejecución que tomó las capturas.
- La comprobación del shortcode `[dot_allocations]` corre justo después de sincronizar los snippets y antes de tocar datos locales; si falta la clase o el shortcode, el mensaje lo dice y la provisión se para.
- Las skills de terceros se sincronizan desde el kit con Composer; se retira `wp-project-triage` y el workflow que las actualizaba por su cuenta. Ya no se ejecuta `gh skill update --all` sobre ellas.
- El bundle cambia tres cosas: la descripción de la cabecera dice `make bundle`, desaparece una línea en blanco antes de la guarda y se quitan los espacios al final de línea. Nombre, ámbito, prioridad y comportamiento no cambian.

## [0.0.9] — 2026-12-03

### Cambiado

- El menú de la cuenta muestra «Centros asignados» a quien está en la lista de centros asignados, en lugar de presentarlo como mentoría (#4)

## [0.0.8] — 2026-12-03

### Cambiado

- La lista «Mentorías con centros asignados» pasa a llamarse «Personas con centros asignados»: quienes están en ella no son solo mentorías (#3)

## [0.0.7] — 2026-12-03

### Cambiado

- Las listas de mentorías y asesorías ocupan todo el ancho, con el título y una línea de ayuda encima de cada caja, y cada persona se ve en una sola línea (#2)

## [0.0.6] — 2026-12-03

### Añadido

- Pestaña «Mentorías» en la página del aplicativo: quien responde del programa mantiene las listas de mentorías y asesorías sin pasar por la administración, con la capacidad nueva `dot_manage_roster` (ADR-0018, #1)

### Cambiado

- La ayuda de «Mentorías con centros asignados» explica que una línea lleva todos los centros de la persona

## [0.0.5] — 2026-12-03

### Añadido

- Tercera lista en Herramientas → Dotaciones, «Mentorías con centros asignados»: una línea por centro, y quien está en ella ve solo esos centros, no los de su CEP (ADR-0017)
- Las listas de altas admiten comentarios con `#` y guardan el texto tal cual se pegó, para agrupar por CEP o anotar el programa de cada persona
- Una línea de las listas puede llevar el correo de la cuenta en lugar del usuario, para los sitios donde el usuario es el DNI

## [0.0.4] — 2026-12-01

### Cambiado

- La ficha del centro ya no enseña el criterio de reparto de cada material
- Herramientas → Dotaciones avisa de que las listas de mentorías y asesorías de CEP son opcionales: solo ven las dotaciones quienes se añadan a ellas o reciban el perfil a mano

## [0.0.3] — 2026-12-01

### Cambiado

- Filtros encadenados y en este orden: isla, CEP de referencia, municipio y, al final, el buscador. La isla deja solo sus CEP, y el CEP sus municipios; al cambiar uno, los siguientes vuelven a empezar y la lista se actualiza sin pulsar «Buscar»
- Mentorías y asesorías ven su isla y su CEP ya elegidos en los filtros, en vez de no verlos

## [0.0.2] — 2026-12-01

### Añadido

- La tabla de centros se ordena por cualquier columna pulsando su cabecera: por nombre, o por la cantidad de un material de más a menos; volver a pulsar invierte el orden
- Casilla «Ocultar centros sin dotación» en los filtros, cuando en el ámbito hay centros que no reciben nada

### Cambiado

- Sincronización: cuando Google deniega el acceso, el aviso dice si falta habilitar la API de Google Sheets o compartir la hoja, y con qué dirección hay que compartirla

## [0.0.1] — 2026-11-30

### Añadido

- **La apariencia de los aplicativos hermanos**: cabecera con el nombre del aplicativo, menú de la cuenta con su perfil, pestañas para quien coordina (la consulta y «Sincronización»), título y pie
- **Un centro no puede consultar otro**: nadie puede cambiar su propio centro ni su CEP de referencia desde su perfil ni con un formulario
- **Ver como otro perfil** desde la propia vista: la administración cambia de usuario en la barra de arriba y vuelve
- **Consulta de dotaciones de la actuación**: cada perfil ve solo los centros de su ámbito, en una tabla con un centro por fila y un material por columna, con la cantidad de cada uno y el total
- **Filtros**: buscador por nombre, código o municipio que autocompleta con los centros del ámbito; por municipio, CEP e isla cuando hay más de uno; y por material, para ver qué centros lo reciben
- **Ficha de cada centro**: una tarjeta por material que recibe, con la cantidad, el modelo, el estado y el criterio de reparto, y aparte los materiales que no se le asignan
- **Equipos directivos**: entran directamente en la ficha de su centro
- **Mentorías y asesorías de CEP**: ven los centros de su CEP de referencia
- **Responsables del programa**: ven todos los centros y sincronizan sin necesidad de administrar el sitio
- **Sincronización manual** desde la hoja de cálculo, de solo lectura, con una cuenta de servicio de Google, o subiendo el CSV de la pestaña. Valida la forma de la hoja, conserva los últimos datos buenos si algo falla, no deja sincronizar dos veces a la vez y pide confirmación antes de quitar muchos centros o alguna línea
- **Registro de sincronizaciones**: la última correcta, el último intento con sus avisos y un historial de las diez últimas
- **Herramientas → Dotaciones** en el escritorio: el mismo panel y, para la administración, la conexión con la hoja
- **CEP de referencia** en el perfil de cada persona, para la administración
- **Altas de golpe de mentorías y asesorías**: dos listas en Herramientas → Dotaciones, una línea por persona con su usuario y su CEP; reciben el perfil al entrar y lo pierden al salir de la lista
- Cuatro roles —equipo directivo, mentoría, asesoría de CEP y responsable del programa— y el filtro `dot_role_caps` para dar las capacidades a roles que ya existan en el sitio

### Pendiente antes de desplegar

- Confirmar con el programa qué columnas de la hoja son la actuación y configurarlas en Herramientas → Dotaciones
- Decidir qué roles del sitio de destino reciben cada capacidad
- Desplegar el snippet que da el perfil de equipo directivo desde el directorio corporativo, y conseguir la relación de mentorías y asesorías con su CEP
- Crear la cuenta de servicio de Google, compartir la hoja con ella como lectora y comprobar que el servidor tiene salida hacia Google
