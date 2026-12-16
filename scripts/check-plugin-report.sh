#!/usr/bin/env sh
# Veredicto de Plugin Check: sale con 0 solo si el comando terminó bien y el
# informe se pudo leer y no trae ningún ERROR ni WARNING.
#
# Uso: check-plugin-report.sh <estado> <informe>
#
# `wp plugin check` sale con 0 aunque encuentre errores o avisos, por eso se
# cuentan; pero wp-env, Docker o WP-CLI sí fallan con otro estado, y ese estado
# manda sobre lo que diga el informe. Un informe que no se puede leer o
# procesar tampoco es un «sin errores».
set -u

estado=$1
informe=$2

case $estado in
	'' | *[!0-9]*)
		echo "Plugin Check: el estado del comando no es un número ($estado)."
		exit 1
		;;
esac

if [ "$estado" -ne 0 ]; then
	echo "Plugin Check: wp-env o WP-CLI fallaron (código $estado)."
	exit 1
fi

if [ ! -f "$informe" ] || [ ! -r "$informe" ]; then
	echo "Plugin Check: no se puede leer el informe ($informe)."
	exit 1
fi

# Un byte NUL no sale de WP-CLI: el informe no es texto, y contarlo no diría nada.
if [ "$(tr -d '\000' < "$informe" | wc -c)" -ne "$(wc -c < "$informe")" ]; then
	echo "Plugin Check: el informe no es texto."
	exit 1
fi

# El color de WP-CLI mete secuencias ANSI antes de la palabra: fuera antes de
# contar. Con el carácter ESC literal, en vez de \x1B, el mismo sed vale en
# macOS y en Linux.
esc=$(printf '\033')
limpio=$(sed "s/${esc}\\[[0-9;]*[mK]//g" "$informe") || {
	echo "Plugin Check: no se pudo procesar el informe."
	exit 1
}

avisos=$(printf '%s\n' "$limpio" | grep -cE '\b(ERROR|WARNING)\b')
estado_grep=$?
# grep sale con 1 cuando no hay coincidencias, que es lo que se espera; 2 es un
# fallo suyo, y entonces el 0 de arriba no significa nada.
if [ "$estado_grep" -gt 1 ]; then
	echo "Plugin Check: no se pudo procesar el informe."
	exit 1
fi

if [ "$avisos" -gt 0 ]; then
	echo "Plugin Check: $avisos aviso(s) o error(es). El comando sale con 0 aunque los haya, así que lo que manda es este recuento."
	exit 1
fi

echo "Plugin Check: sin errores ni avisos."
