#!/usr/bin/env bash
# Publica y retira la galería de capturas de un pull request.
#
# Una sola rama para todos —`capturas`, con un `pr-<n>/` dentro por cada uno— y
# un único commit huérfano que se reescribe en cada publicación: la rama pesa lo
# que pesan las galerías vigentes y no arrastra su historia.
#
# Eso evita que crezca la historia, pero no el árbol: el directorio de un PR
# cerrado seguía referenciado para siempre, y quien hace `fetch` de la rama se
# los trae todos. De ahí `remove`, que el workflow llama al cerrarse el PR.
#
# Uso:
#   galeria-capturas.sh publish <pr> <sha> <directorio>
#   galeria-capturas.sh remove  <pr> [<pr>...]
#
# Entorno:
#   GITHUB_TOKEN         token con permiso de escritura en el repositorio
#   GITHUB_REPOSITORY    owner/repo
#   DOT_GALERIA_REMOTO   remoto alternativo; lo usan las pruebas
#   DOT_GALERIA_RAMA     rama de destino (por omisión, `capturas`)
#   DOT_GALERIA_INTENTOS reintentos del empujón (por omisión, 3)
set -euo pipefail

RAMA="${DOT_GALERIA_RAMA:-capturas}"
INTENTOS="${DOT_GALERIA_INTENTOS:-3}"

# Un solo directorio de trabajo para toda la ejecución, y se limpia al salir.
DESTINO="$(mktemp -d)"
trap 'rm -rf "${DESTINO}"' EXIT

# El remoto se compone aquí y no se imprime nunca: lleva el token dentro.
remoto() {
	if [ -n "${DOT_GALERIA_REMOTO:-}" ]; then
		printf '%s' "${DOT_GALERIA_REMOTO}"
		return
	fi
	: "${GITHUB_TOKEN:?falta GITHUB_TOKEN}"
	: "${GITHUB_REPOSITORY:?falta GITHUB_REPOSITORY}"
	printf 'https://x-access-token:%s@github.com/%s.git' "${GITHUB_TOKEN}" "${GITHUB_REPOSITORY}"
}

# Traer la rama, dejar que la llamante toque el árbol, y volver a empujarla como
# un solo commit raíz. El mutador devuelve 1 cuando no hay nada que cambiar.
#
# $1 mensaje del commit, $2 función que toca el árbol (recibe el directorio).
con_la_rama() {
	local mensaje="$1" mutar="$2"
	local destino="${DESTINO}" base intento espera codigo

	for (( intento = 1; intento <= INTENTOS; intento++ )); do
		rm -rf "${destino:?}"
		mkdir -p "${destino}"
		# Se pregunta antes de clonar para no confundir «la rama todavía no
		# existe» —normal la primera vez— con «el clon falló», que tragando el
		# stderr del `clone` se ven igual y convierten un error de red en un
		# «no había nada que retirar».
		# 0 la rama está, 2 todavía no —normal la primera vez—, y cualquier otro
		# es un remoto que no responde: eso no es «no había nada que retirar».
		codigo=0
		git ls-remote --exit-code --heads "$(remoto)" "${RAMA}" > /dev/null 2>&1 || codigo=$?
		if [ "${codigo}" -eq 0 ]; then
			git clone -q --depth 1 --branch "${RAMA}" "$(remoto)" "${destino}"
			base="$(git -C "${destino}" rev-parse HEAD)"
		elif [ "${codigo}" -eq 2 ]; then
			git -C "${destino}" init -q
			base=""
		else
			echo "No se pudo consultar «${RAMA}» en el remoto (git ls-remote: ${codigo})." >&2
			return 1
		fi

		# Distinguish an idempotent removal from a failed copy or deletion.
		codigo=0
		"${mutar}" "${destino}" || codigo=$?
		if [ "$codigo" -eq 1 ]; then
			return 0
		elif [ "$codigo" -ne 0 ]; then
			return "$codigo"
		fi

		git -C "${destino}" checkout -q --orphan publicar
		git -C "${destino}" add -A
		# `--allow-empty`: la rama sobrevive a quedarse sin ninguna galería.
		git -C "${destino}" \
			-c user.name='github-actions[bot]' \
			-c user.email='41898282+github-actions[bot]@users.noreply.github.com' \
			commit -q --allow-empty -m "${mensaje}"

		# Con `base` vacío el lease exige que la rama no exista todavía.
		if git -C "${destino}" push -q \
			--force-with-lease="refs/heads/${RAMA}:${base}" \
			"$(remoto)" "HEAD:refs/heads/${RAMA}"; then
			git -C "${destino}" rev-parse HEAD
			return 0
		fi

		# O la rama cambió bajo los pies —de eso va el lease— o parpadeó la red.
		# Sin esperar, los intentos se gastan en dos segundos y no dan tiempo a
		# que se recupere nada.
		espera=$(( intento * 5 ))
		echo "No se pudo publicar; reintento ${intento} en ${espera}s." >&2
		sleep "${espera}"
	done

	echo "No se pudo publicar en ${RAMA} tras ${INTENTOS} intentos." >&2
	return 1
}

publicar() {
	local pr="$1" sha="$2" origen="$3"
	[[ "$pr" =~ ^[1-9][0-9]*$ && "$sha" =~ ^[a-f0-9]{40}$ ]] || return 2
	if [ ! -d "${origen}/img" ]; then
		echo "No existe el directorio de capturas: ${origen}" >&2
		return 1
	fi
	poner() {
		rm -rf "${1:?}/pr-${pr}" || return 2
		mkdir -p "${1}/pr-${pr}/img" || return 2
		cp "${origen}"/img/*.png "${1}/pr-${pr}/img/" || return 2
	}
	con_la_rama "capturas: PR #${pr} en ${sha}" poner
}

retirar() {
	local prs=( "$@" )
	local retiradas=()
	quitar() {
		local destino="$1" pr
		retiradas=()
		for pr in "${prs[@]}"; do
			[[ "$pr" =~ ^[1-9][0-9]*$ ]] || return 2
			if [ -d "${destino}/pr-${pr}" ]; then
				rm -rf "${destino:?}/pr-${pr}" || return 2
				retiradas+=( "${pr}" )
			fi
		done
		# Decirlo: un «no había nada» callado es indistinguible de un acierto, y
		# con una lista mal pasada el guion se quedaba mudo y tan contento.
		if [ "${#retiradas[@]}" -eq 0 ]; then
			echo "Sin galería de: ${prs[*]}" >&2
			return 1
		fi
		echo "Retiradas las galerías de: ${retiradas[*]}" >&2
		return 0
	}
	con_la_rama "capturas: retiradas las galerías de ${prs[*]}" quitar
}

case "${1:-}" in
	publish)
		[ "$#" -eq 4 ] || { echo "Uso: $0 publish <pr> <sha> <directorio>" >&2; exit 2; }
		publicar "$2" "$3" "$4"
		;;
	remove)
		[ "$#" -ge 2 ] || { echo "Uso: $0 remove <pr> [<pr>...]" >&2; exit 2; }
		shift
		retirar "$@"
		;;
	*)
		echo "Uso: $0 {publish <pr> <sha> <directorio>|remove <pr> [<pr>...]}" >&2
		exit 2
		;;
esac
