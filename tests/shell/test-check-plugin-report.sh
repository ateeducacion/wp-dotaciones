#!/usr/bin/env sh
# Prueba el veredicto de Plugin Check sin arrancar wp-env: se le dan a
# scripts/check-plugin-report.sh un estado de salida y un informe CTRF falsos
# y se comprueba qué decide. Cubre lo que el recuento solo no veía: que un
# fallo del entorno, un informe que falta, que no se puede leer o que no se
# puede procesar no se lean como «sin errores ni avisos».
set -u

raiz=$(CDPATH= cd -- "$(dirname "$0")/../.." && pwd)
guion="$raiz/scripts/check-plugin-report.sh"
temporal=$(mktemp -d)
trap 'chmod -R u+rwX "$temporal" 2>/dev/null; rm -rf "$temporal"' EXIT
fallos=0

# ruta <nombre> <salida esperada> <estado del comando> <ruta del informe>
ruta() {
	nombre=$1
	esperado=$2
	estado=$3
	informe=$4
	sh "$guion" "$estado" "$informe" > "$temporal/salida" 2>&1
	real=$?
	if [ "$real" -ne "$esperado" ]; then
		echo "FALLO: $nombre: se esperaba $esperado y salió $real"
		sed 's/^/    /' "$temporal/salida"
		fallos=$((fallos + 1))
	else
		echo "ok: $nombre"
	fi
}

# caso <nombre> <salida esperada> <estado del comando> <informe>
caso() {
	printf '%s\n' "$4" > "$temporal/informe"
	ruta "$1" "$2" "$3" "$temporal/informe"
}

# Un CTRF mínimo: <n> hallazgos, cada uno con su severidad.
ctrf() {
	echo "{\"results\":{\"summary\":{\"tests\":$1},\"tests\":[${2:-}]}}"
}

HALLAZGO_AVISO='{"rawStatus":"WARNING","filePath":"a.php","line":3,"message":"algo que revisar"}'
HALLAZGO_ERROR='{"rawStatus":"ERROR","filePath":"a.php","line":4,"message":"algo prohibido"}'

caso "sin errores ni avisos" 0 0 "$(ctrf 0)"
caso "un aviso" 1 0 "$(ctrf 1 "$HALLAZGO_AVISO")"
caso "un error" 1 0 "$(ctrf 1 "$HALLAZGO_ERROR")"
caso "aviso con color" 0 0 "$(printf '\033[32m')$(ctrf 0)$(printf '\033[0m')"
caso "wp-env no arranca" 1 1 "$(ctrf 0)"
caso "estado que no es un número" 1 "x" "$(ctrf 0)"
caso "informe vacío" 1 0 ""
caso "informe con solo espacios" 1 0 "$(printf '  \n\t\n')"
caso "línea de estado sin hallazgos" 0 0 "Success: No errors found."
caso "línea de estado en otro idioma" 0 0 "Éxito: comprobación terminada sin errores."
caso "texto con un error" 1 0 "ERROR | algo prohibido"
caso "texto con un fatal" 1 0 "PHP Fatal error: Uncaught Error"
caso "texto de fallo en castellano" 1 0 "Error: no se pudo conectar"
caso "texto de varias líneas" 1 0 "$(printf 'linea uno\nlinea dos')"
caso "JSON truncado" 1 0 '{"results":'
caso "JSON escalar" 1 0 '"Success: No errors found."'
caso "JSON nulo" 1 0 'null'
caso "resumen que no cuadra con los hallazgos" 1 0 '{"results":{"summary":{"tests":3},"tests":[]}}'
caso "hallazgos que no son una lista" 1 0 '{"results":{"summary":{"tests":1},"tests":"uno"}}'
caso "severidad desconocida" 1 0 "$(ctrf 1 '{"rawStatus":"NOTICE","filePath":"a.php","line":1,"message":"otra cosa"}')"
caso "hallazgo con campos que no son texto" 1 0 '{"results":{"summary":{"tests":1},"tests":[{"rawStatus":"ERROR","filePath":[],"line":1,"message":"x"}]}}'

printf 'basura \000 sin avisos' > "$temporal/binario"
ruta "informe binario" 1 0 "$temporal/binario"

ruta "informe que falta" 1 0 "$temporal/no-existe"
mkdir -p "$temporal/directorio"
ruta "informe que es un directorio" 1 0 "$temporal/directorio"

printf '%s\n' "$(ctrf 0)" > "$temporal/sin-permiso"
chmod 000 "$temporal/sin-permiso"
if [ -r "$temporal/sin-permiso" ]; then
	echo "omitido: informe sin permiso de lectura (se ejecuta como root)"
else
	ruta "informe sin permiso de lectura" 1 0 "$temporal/sin-permiso"
fi

# El mensaje cuenta errores y avisos, no solo dice que hay.
printf '%s\n' "$(ctrf 2 "$HALLAZGO_AVISO,$HALLAZGO_ERROR")" > "$temporal/informe"
sh "$guion" 0 "$temporal/informe" > "$temporal/salida" 2>&1
if grep -q '1 error(es) y 1 aviso(s)' "$temporal/salida"; then
	echo "ok: cuenta el error y el aviso"
else
	echo "FALLO: el mensaje no cuenta el error y el aviso"
	sed 's/^/    /' "$temporal/salida"
	fallos=$((fallos + 1))
fi

[ "$fallos" -eq 0 ] || { echo "$fallos caso(s) fallido(s)."; exit 1; }
echo "El veredicto de Plugin Check se comporta como se espera."
