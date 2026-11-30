<?php
/**
 * A synchronisation failure with a message safe to show.
 *
 * @package Dot
 */

namespace Dot\Sync;

/**
 * El mensaje de esta excepción se enseña a quien sincroniza y se guarda en el
 * registro de sincronizaciones: nunca lleva credenciales, tokens, cabeceras
 * ni contenido de la hoja. Quien la lanza escribe un texto pensado para eso.
 */
final class SyncException extends \RuntimeException {
}
