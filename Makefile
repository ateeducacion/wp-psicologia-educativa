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
#   make provision APP_URL=http://localhost:8958/solicitudes

# La versión de wp-env es la de package.json: npx usa la instalada en
# node_modules, que es la que ya usaban los workflows del aplicativo. El kit
# trae otra fijada por defecto; aquí manda la del aplicativo.
WP_ENV = npx @wordpress/env

SNIPPET_APP_OVERRIDES =
SNIPPET_APP_CHECK = check-public check-provision test-js
PLUGIN_CHECK_SLUG = pse-psicologia

include vendor/ateeducacion/wp-snippet-app-kit/make/common.mk

# Desde un clon limpio, sin vendor/, make instala las dependencias, rehace este
# include y vuelve a empezar.
vendor/ateeducacion/wp-snippet-app-kit/make/common.mk:
	composer install

# ─── Lo propio del aplicativo ────────────────────────────────────────────────

up-info::
	@echo "  Demo:             direccion | direccion2 | psicologia | psicologia2 | coordinacion  (password)"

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

seed-demo: start-if-not-running ## Rehace los datos de demostración: usuarios, centros, zonas y solicitudes
	@$(WP_ENV) run cli wp $(WP_URL) eval-file $(APP_MOUNT)/scripts/seed-demo.php

# Los guiones de assets/js con Vitest y jsdom: sin wp-env ni navegador, así que
# entra en `check`. Mientras no haya guiones pasa en vacío (`passWithNoTests`).
# La cobertura queda en artifacts/coverage-js/.
test-js: ## Ejecuta los tests unitarios de los guiones de assets/js (Vitest)
	npm run test:js

check-public: ## Comprueba que no se filtra nada que no pueda ir a un repositorio público
	node scripts/check-public.mjs

check-provision: ## Comprueba que la provisión propaga los fallos obligatorios
	node scripts/check-provision.mjs

.PHONY: check-wp-env
check-wp-env: check-plugin
	@# The non-member requester case needs a multisite network.
	$(WP_ENV) run tests-cli --env-cwd="$(APP_MOUNT)" env WP_MULTISITE=1 ./vendor/bin/phpunit

# ─── Publicación ─────────────────────────────────────────────────────────────

# Version comes from the CHANGELOG heading, never from the tag: the bundle is
# committed before tagging, so a tag-derived version could never match it.
# The '#' must be escaped: in a variable assignment make would treat it as a
# comment and swallow the rest of the $(shell ...) call.
PSE_VERSION = $(shell grep -m1 -o '^\#\# \[[0-9.]*\]' CHANGELOG.md | sed 's/[^0-9.]//g')

release: ## Etiqueta la versión del CHANGELOG y publica la release en GitHub
	@test -n "$(PSE_VERSION)" || { echo "Sin cabecera '## [X.Y.Z]' en CHANGELOG.md"; exit 1; }
	@git diff --quiet && git diff --cached --quiet || { echo "Árbol sucio: haz commit antes de publicar."; exit 1; }
	@$(MAKE) --no-print-directory bundle
	@git diff --quiet -- snippets/ || { echo "El bundle no estaba regenerado: haz commit de snippets/ y repite."; exit 1; }
	@grep -q "@version $(PSE_VERSION)" snippets/pse-psicologia-app.bundle.php \
		|| { echo "El bundle no lleva la versión $(PSE_VERSION)."; exit 1; }
	@git rev-parse -q --verify "refs/tags/v$(PSE_VERSION)" >/dev/null \
		&& { echo "El tag v$(PSE_VERSION) ya existe: sube la versión en CHANGELOG.md."; exit 1; } || true
	@echo "Publicando v$(PSE_VERSION)..."
	@awk '/^## \[/{if (n++) exit} n' CHANGELOG.md | tail -n +2 > /tmp/pse-release-notes.md
	git tag -a "v$(PSE_VERSION)" -m "v$(PSE_VERSION)"
	git push origin "v$(PSE_VERSION)"
	gh release create "v$(PSE_VERSION)" --title "v$(PSE_VERSION)" --notes-file /tmp/pse-release-notes.md
	@echo "Publicada v$(PSE_VERSION). Los snippets se despliegan después en el sitio de destino."
