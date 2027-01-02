# Integración continua

Qué hace cada workflow y dónde corre. El porqué de publicar las capturas aparte está en
[ADR-0020](adr/ADR-0020-publicar-las-capturas-en-un-runner-aislado.md).

`USE_SELFHOSTED_RUNNER=true` selecciona un runner propio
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
