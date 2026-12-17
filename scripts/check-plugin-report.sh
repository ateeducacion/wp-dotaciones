#!/usr/bin/env sh
# Veredicto de Plugin Check: sale con 0 solo si el comando terminó bien y el
# informe se pudo leer y no trae ningún ERROR ni WARNING.
#
# Uso: check-plugin-report.sh <estado> <informe>
#
# `wp plugin check` sale con 0 aunque encuentre errores o avisos, por eso el
# informe manda; pero wp-env, Docker o WP-CLI sí fallan con otro estado, y ese
# estado manda sobre el informe. El informe se pide con `--format=ctrf` (JSON
# con resumen y un elemento por hallazgo): cuando hay hallazgos se leen de ahí,
# sin depender del texto ni del idioma. Cuando no los hay, WP-CLI imprime una
# línea de estado, y tampoco se le exige el texto.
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

# PHP ya es requisito del proyecto. Sale con 0 sin hallazgos, 1 con errores o
# avisos, y 2 si el informe no se entiende: vacío, binario, JSON roto o con una
# forma que no es la de CTRF ni la línea de estado de WP-CLI.
INFORME="$informe" php <<'PHP'
<?php
$path = (string) getenv( 'INFORME' );
$text = is_readable( $path ) ? file_get_contents( $path ) : false;
if ( false === $text ) {
	exit( 2 );
}
// El color de WP-CLI no debería estar aquí, pero si se cuela no rompe nada.
$text = preg_replace( '/\x1b\[[0-9;]*[mK]/', '', $text );
// Un byte NUL no sale de WP-CLI: el informe no es texto.
if ( str_contains( $text, "\0" ) ) {
	exit( 2 );
}
if ( '' === trim( $text ) ) {
	exit( 2 );
}
$data = json_decode( $text, true );
if ( JSON_ERROR_NONE === json_last_error() ) {
	// JSON válido que no es un objeto CTRF tampoco se entiende: un escalar no
	// es la línea de estado, y darlo por bueno sería un «sin errores» falso.
	if ( ! is_array( $data ) ) {
		exit( 2 );
	}
	$res = $data['results'] ?? null;
	if ( ! is_array( $res ) || ! is_array( $res['tests'] ?? null ) || ! is_array( $res['summary'] ?? null ) ) {
		exit( 2 );
	}
	if ( (int) ( $res['summary']['tests'] ?? -1 ) !== count( $res['tests'] ) ) {
		exit( 2 );
	}
	$errors   = 0;
	$warnings = 0;
	$other    = 0;
	foreach ( $res['tests'] as $test ) {
		// Un hallazgo que no tiene la forma de CTRF no se interpreta a medias.
		if ( ! is_array( $test ) ) {
			exit( 2 );
		}
		$type    = $test['rawStatus'] ?? null;
		$file    = $test['filePath'] ?? null;
		$line    = $test['line'] ?? null;
		$message = $test['message'] ?? null;
		if ( ! is_string( $type ) || ! is_string( $file ) || ! is_string( $message )
			|| ! ( is_int( $line ) || ( is_string( $line ) && ctype_digit( $line ) ) ) ) {
			exit( 2 );
		}
		if ( 'ERROR' === $type ) {
			++$errors;
		} elseif ( 'WARNING' === $type ) {
			++$warnings;
		} else {
			++$other;
		}
		printf( "%s | %s:%d | %s\n", $type, $file, (int) $line, $message );
	}
	// Una severidad que no se conoce no es un «sin errores»: es un informe que no se entiende.
	if ( $other > 0 ) {
		exit( 2 );
	}
	if ( $errors + $warnings > 0 ) {
		printf( "Plugin Check: %d error(es) y %d aviso(s).\n", $errors, $warnings );
		exit( 1 );
	}
	exit( 0 );
}
// No es JSON. Algo que empieza como JSON y no lo es está roto; el resto puede
// ser la línea de estado de WP-CLI, que es una sola línea.
if ( preg_match( '/^[\[\{]/', trim( $text ) ) ) {
	exit( 2 );
}
$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', trim( $text ) ) ), static fn( $line ) => '' !== $line ) );
if ( 1 !== count( $lines ) ) {
	exit( 2 );
}
// Palabras de error, sin depender del idioma ni de mayúsculas: la línea de
// estado de un éxito no las lleva, y una que las lleve no es un éxito aunque
// `wp plugin check` haya salido con 0.
if ( preg_match( '/\b(?:error|warning|fatal|failed|failure|fallo|exception|excepción)\b/iu', $lines[0] ) ) {
	echo $text;
	echo "Plugin Check: la salida no es un veredicto sin errores.\n";
	exit( 1 );
}
exit( 0 );
PHP

case $? in
	0) echo "Plugin Check: sin errores ni avisos." ;;
	1) exit 1 ;;
	*)
		echo "Plugin Check: no se pudo procesar el informe (vacío, binario, JSON roto o PHP no pudo leerlo)."
		exit 1
		;;
esac
