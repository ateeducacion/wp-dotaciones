# Makefile del aplicativo. Los objetivos comunes vienen del kit, en
# vendor/ateeducacion/wp-snippet-app-kit/make/common.mk, y `make help` los
# lista. El montaje y los puertos de wp-env salen de snippet-app.json.
#
# Para redefinir un objetivo del kit, nómbrelo en SNIPPET_APP_OVERRIDES y
# escriba su receta después del include. SNIPPET_APP_CHECK son los objetivos
# propios que `make check` lanza antes de los tests.
#
# El destino puede ser un subsitio de un multisitio, y en una red wp-cli manda
# al sitio principal salvo que se le diga a cuál. El wp-env local es de un solo
# sitio, así que APP_URL va vacío y no se añade nada; contra una red se pasa la
# dirección del subsitio:
#
#   make provision APP_URL=http://localhost:8598/subsitio

# La versión de wp-env es la de package.json: npx usa la instalada en
# node_modules, que es la que ya usaban los workflows del aplicativo. El kit
# trae otra fijada por defecto; aquí manda la del aplicativo.
WP_ENV = npx @wordpress/env

SNIPPET_APP_OVERRIDES =
SNIPPET_APP_CHECK = check-public check-provision test-js test-plugin-check

include vendor/ateeducacion/wp-snippet-app-kit/make/common.mk

# Desde un clon limpio, sin vendor/, make instala las dependencias, rehace este
# include y vuelve a empezar.
vendor/ateeducacion/wp-snippet-app-kit/make/common.mk:
	composer install

# ─── Lo propio del aplicativo ────────────────────────────────────────────────

up-info::
	@echo "  Aplicativo:       http://localhost:$(APP_PORT)/dotaciones/"
	@echo "  Demo (password):  responsable | mentoria | mentoria2 | asesoria | direccion | direccion2 | sinpermisos"

clean: check-docker ## Resetea los entornos (desarrollo y tests) y los vuelve a provisionar
	$(WP_ENV) reset development
	$(WP_ENV) reset tests
	@$(MAKE) provision

destroy: ## Destruye por completo los entornos de wp-env
	$(WP_ENV) destroy

logs: ## Muestra los logs del entorno
	$(WP_ENV) logs

shell: ## Abre una shell bash en el contenedor CLI
	$(WP_ENV) run cli bash

seed-demo: start-if-not-running ## Rehace los datos de demostración: usuarios, página y dotaciones inventadas
	@$(WP_ENV) run cli wp $(WP_URL) eval-file $(APP_MOUNT)/scripts/seed-demo.php

# Los guiones de assets/js con Vitest y jsdom: sin wp-env ni navegador, así que
# entra en `check`. La cobertura queda en artifacts/coverage-js/.
test-js: ## Ejecuta los tests unitarios de los guiones de assets/js (Vitest)
	npm run test:js

test-plugin-check: ## Prueba el veredicto de Plugin Check sin arrancar wp-env
	sh tests/shell/test-check-plugin-report.sh

check-public: ## Comprueba que no se filtra nada que no pueda ir a un repositorio público
	node scripts/check-public.mjs

check-provision: ## Comprueba que la provisión propaga los fallos obligatorios
	node scripts/check-provision.mjs

# ─── Capturas ───────────────────────────────────────────────────────────────

# Playwright contra el entorno local: entra con cada perfil de demostración y
# guarda capturas de escritorio y móvil en capturas/ (no se versiona).
capturas: start-if-not-running ## Capturas de escritorio y móvil con cada perfil (Playwright → capturas/)
	npx playwright install chromium > /dev/null
	node scripts/capturas.mjs

# La misma recorrida sin guardar imágenes: comprueba que ningún perfil ve un
# centro fuera de su ámbito (ni por la URL), que es lo que hace condicional la
# captura. Corre en el job obligatorio que ya tiene wp-env arrancado.
PLAYWRIGHT_INSTALL ?= npx playwright install chromium

check-scope: start-if-not-running ## Comprueba los ámbitos de cada perfil sin guardar capturas (Playwright)
	$(PLAYWRIGHT_INSTALL) > /dev/null
	ONLY_CHECK=1 node scripts/capturas.mjs

# ─── Plugin Check ─────────────────────────────────────────────────────────────
#
# Plugin Check son las comprobaciones con las que WordPress.org revisa un
# plugin: escapado tardío, saneado, consultas directas, i18n, encolados. Este
# repositorio **no es un plugin** (ADR-0001) y no va a serlo, pero el código sí
# es el mismo que corre dentro de WordPress, así que las comprobaciones valen.
#
# Para poder pasarlas se monta un envoltorio **desechable**: una carpeta de
# plugin con una cabecera de mentira y los snippets dentro, que se crea, se
# revisa y se borra. Nada de eso entra en el repositorio ni se despliega.
#
# Dos comprobaciones quedan fuera, y por escrito:
#
#   plugin_readme     No hay readme.txt ni lo va a haber: esto no se sube al
#                     directorio de WordPress.org. AGENTS.md lo prohíbe.
#   offloading_files  Las librerías se cargan desde jsDelivr con SRI, y es una
#                     decisión tomada (ADR-0002), no un descuido.
#
# **Los avisos también tumban.** No se pasa `--ignore-warnings`: con esas dos
# exclusiones el código sale a cero avisos, así que tragárselos solo serviría
# para que el primero que aparezca no lo vea nadie. El informe se pide en CTRF
# (JSON), que se lee sin depender del texto ni del idioma, y su veredicto lo
# decide scripts/check-plugin-report.sh, que también falla si el comando o el
# informe fallan. Solo se guarda la salida estándar: los mensajes de wp-env van
# a stderr y no contaminan el JSON.

PLUGIN_CHECK_SLUG = dot-dotaciones
PLUGIN_CHECK_DIR = .dot-plugin-check

check-plugin: start-if-not-running bundle ## Pasa WordPress Plugin Check sobre el código de los snippets
	@$(WP_ENV) run cli wp plugin is-installed plugin-check || $(WP_ENV) run cli wp plugin install plugin-check --color
	@$(WP_ENV) run cli wp plugin is-active plugin-check || $(WP_ENV) run cli wp plugin activate plugin-check --color
	@rm -rf $(PLUGIN_CHECK_DIR)
	@mkdir -p $(PLUGIN_CHECK_DIR)/$(PLUGIN_CHECK_SLUG)
	@cp snippets/*.php $(PLUGIN_CHECK_DIR)/$(PLUGIN_CHECK_SLUG)/
	@php build/plugin-check-wrapper.php $(PLUGIN_CHECK_DIR)/$(PLUGIN_CHECK_SLUG)/$(PLUGIN_CHECK_SLUG).php
	@$(WP_ENV) run cli sh -c "rm -rf wp-content/plugins/$(PLUGIN_CHECK_SLUG) && cp -R $(APP_MOUNT)/$(PLUGIN_CHECK_DIR)/$(PLUGIN_CHECK_SLUG) wp-content/plugins/$(PLUGIN_CHECK_SLUG)" > /dev/null
	@echo "Pasando WordPress Plugin Check..."
	@INFORME=$$(mktemp); \
	$(WP_ENV) run cli wp plugin check $(PLUGIN_CHECK_SLUG) \
		--exclude-checks=plugin_readme,offloading_files \
		--format=ctrf > "$$INFORME"; \
	ESTADO=$$?; \
	cat "$$INFORME"; \
	php scripts/check-plugin-report.php "$$ESTADO" "$$INFORME"; \
	VEREDICTO=$$?; \
	rm -f "$$INFORME"; \
	$(WP_ENV) run cli rm -rf wp-content/plugins/$(PLUGIN_CHECK_SLUG) > /dev/null 2>&1 || true; \
	rm -rf $(PLUGIN_CHECK_DIR); \
	exit $$VEREDICTO

# ─── Publicación ─────────────────────────────────────────────────────────────

# Version comes from the CHANGELOG heading, never from the tag: the bundle is
# committed before tagging, so a tag-derived version could never match it.
# The '#' must be escaped: in a variable assignment make would treat it as a
# comment and swallow the rest of the $(shell ...) call.
DOT_VERSION = $(shell grep -m1 -o '^\#\# \[[0-9.]*\]' CHANGELOG.md | sed 's/[^0-9.]//g')

release: ## Etiqueta la versión del CHANGELOG y publica la release en GitHub
	@test -n "$(DOT_VERSION)" || { echo "Sin cabecera '## [X.Y.Z]' en CHANGELOG.md"; exit 1; }
	@git diff --quiet && git diff --cached --quiet || { echo "Árbol sucio: haz commit antes de publicar."; exit 1; }
	@$(MAKE) --no-print-directory bundle
	@git diff --quiet -- snippets/ || { echo "El bundle no estaba regenerado: haz commit de snippets/ y repite."; exit 1; }
	@grep -q "@version $(DOT_VERSION)" snippets/dot-dotaciones-app.bundle.php \
		|| { echo "El bundle no lleva la versión $(DOT_VERSION)."; exit 1; }
	@git rev-parse -q --verify "refs/tags/v$(DOT_VERSION)" >/dev/null \
		&& { echo "El tag v$(DOT_VERSION) ya existe: sube la versión en CHANGELOG.md."; exit 1; } || true
	@echo "Publicando v$(DOT_VERSION)..."
	@awk '/^## \[/{if (n++) exit} n' CHANGELOG.md | tail -n +2 > /tmp/dot-release-notes.md
	git tag -a "v$(DOT_VERSION)" -m "v$(DOT_VERSION)"
	git push origin "v$(DOT_VERSION)"
	gh release create "v$(DOT_VERSION)" --title "v$(DOT_VERSION)" --notes-file /tmp/dot-release-notes.md
	@echo "Publicada v$(DOT_VERSION). Los snippets se despliegan después en el sitio de destino."
