#!/usr/bin/env sh
# Prueba el veredicto de Plugin Check sin arrancar wp-env: se le dan a
# scripts/check-plugin-report.sh un estado de salida y un informe falsos y se
# comprueba qué decide. Cubre lo que el recuento solo no veía: que un fallo del
# entorno, un informe que falta, que no se puede leer o que no se puede
# procesar no se lean como «sin errores ni avisos».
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

caso "sin errores ni avisos" 0 0 "Success: No errors found."
caso "un aviso" 1 0 "WARNING | Algo que revisar"
caso "un error" 1 0 "ERROR | Algo prohibido"
caso "aviso con color" 1 0 "$(printf '\033[33mWARNING\033[0m | Algo que revisar')"
caso "wp-env no arranca" 1 1 "Error: Docker no está en marcha."
caso "fallo sin informe" 1 2 ""
caso "estado que no es un número" 1 "x" "Success: No errors found."

ruta "informe que falta" 1 0 "$temporal/no-existe"
mkdir -p "$temporal/directorio"
ruta "informe que es un directorio" 1 0 "$temporal/directorio"

printf 'WARNING | uno\n' > "$temporal/sin-permiso"
chmod 000 "$temporal/sin-permiso"
if [ -r "$temporal/sin-permiso" ]; then
	echo "omitido: informe sin permiso de lectura (se ejecuta como root)"
else
	ruta "informe sin permiso de lectura" 1 0 "$temporal/sin-permiso"
fi

# Un informe binario no es texto que se pueda contar: o sale un número, o el
# grep falla, pero nunca un 0 silencioso.
printf 'basura \000 sin avisos\n' > "$temporal/binario"
ruta "informe binario" 1 0 "$temporal/binario"

# El mensaje de avisos cuenta los encontrados, no solo dice que hay.
printf 'WARNING | uno\nERROR | otro\n' > "$temporal/informe"
sh "$guion" 0 "$temporal/informe" > "$temporal/salida" 2>&1
if grep -q '2 aviso' "$temporal/salida"; then
	echo "ok: cuenta dos avisos"
else
	echo "FALLO: el mensaje no cuenta los dos avisos"
	sed 's/^/    /' "$temporal/salida"
	fallos=$((fallos + 1))
fi

[ "$fallos" -eq 0 ] || { echo "$fallos caso(s) fallido(s)."; exit 1; }
echo "El veredicto de Plugin Check se comporta como se espera."
