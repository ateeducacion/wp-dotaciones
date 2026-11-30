<?php
/**
 * Demo users, page and allocations for the local environment (wp eval-file / Playground).
 *
 * Idempotente: el usuario que ya existe se deja, la página se crea una vez y
 * las dotaciones de demostración solo se sincronizan si no hay datos. Todo
 * inventado: centros, CEP, municipios, islas, materiales y cantidades.
 *
 * @package Dot
 */

use Dot\Access\UserScope;
use Dot\PublicFront\Page;
use Dot\Repository\Store;
use Dot\Source\DemoSource;
use Dot\Sync\Settings;
use Dot\Sync\Synchronizer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( Synchronizer::class ) ) {
    throw new RuntimeException( 'El aplicativo no está cargado: ejecute antes `make bundle && make sync-snippets`.' );
}

/**
 * Ensure a demo user exists with a role and, optionally, a centre and a CEP.
 *
 * @param string $login  Login.
 * @param string $role   Role slug.
 * @param string $name   Display name.
 * @param string $centre Centre code written by the corporate login, or ''.
 * @param string $cep    CEP set by hand on this site, or ''.
 * @return int User ID.
 * @throws RuntimeException If the user cannot be created.
 */
function dot_seed_user( string $login, string $role, string $name, string $centre = '', string $cep = '' ): int {
    $user = get_user_by( 'login', $login );
    $id   = $user ? (int) $user->ID : wp_insert_user(
        array(
            'user_login'   => $login,
            'user_pass'    => 'password',
            'user_email'   => $login . '@example.org',
            'display_name' => $name,
            'role'         => $role,
        )
    );
    if ( is_wp_error( $id ) ) {
        throw new RuntimeException( esc_html( $id->get_error_message() ) );
    }
    if ( '' !== $centre ) {
        update_user_meta( (int) $id, UserScope::centre_meta_key(), $centre );
    }
    if ( '' !== $cep ) {
        UserScope::set_assigned_cep( (int) $id, $cep );
    }
    if ( ! $user ) {
        echo esc_html( 'Usuario ' . $login . ' (' . $role . ').' ) . "\n";
    }
    return (int) $id;
}

// Equipo directivo: su centro lo trae la cuenta.
dot_seed_user( 'direccion', 'dot_school_head', 'Dirección Centro Alfa', '90000001' );
dot_seed_user( 'direccion2', 'dot_school_head', 'Dirección Centro Theta', '90000008' );
// Mentoría: su cuenta tiene como centro el CEP de su sede, y de ahí sale su ámbito.
dot_seed_user( 'mentoria', 'dot_mentor', 'Mentoría CEP Ejemplo Norte', '90700001' );
// Mentoría con el CEP fijado a mano en su perfil.
dot_seed_user( 'mentoria2', 'dot_mentor', 'Mentoría CEP Ejemplo Isla Menor', '', '90700003' );
// Asesoría de CEP.
dot_seed_user( 'asesoria', 'dot_cep_adviser', 'Asesoría CEP Ejemplo Sur', '', '90700002' );
// Responsable del programa: ve todo y sincroniza.
dot_seed_user( 'responsable', 'dot_programme_manager', 'Responsable del programa' );
// Una cuenta sin ningún permiso del aplicativo.
dot_seed_user( 'sinpermisos', 'subscriber', 'Cuenta sin permisos' );

// Enlaces con nombre, para que /dotaciones/ funcione también en Playground.
if ( '' === (string) get_option( 'permalink_structure' ) ) {
    update_option( 'permalink_structure', '/%postname%/' );
    flush_rewrite_rules( false );
}

// La página del aplicativo.
$dot_page = get_page_by_path( 'dotaciones' );
if ( ! $dot_page ) {
    $dot_page_id = wp_insert_post(
        array(
            'post_type'    => 'page',
            'post_status'  => 'publish',
            'post_title'   => 'Dotaciones',
            'post_name'    => 'dotaciones',
            'post_content' => '<!-- wp:shortcode -->[' . Page::SHORTCODE . ']<!-- /wp:shortcode -->',
        ),
        true
    );
    if ( is_wp_error( $dot_page_id ) ) {
        throw new RuntimeException( esc_html( $dot_page_id->get_error_message() ) );
    }
    echo "Página «Dotaciones» (/dotaciones/).\n";
}

// La pestaña y el programa de la demostración, si nadie ha configurado otros.
if ( '' === Settings::get( 'programme' ) ) {
    $dot_settings = get_option( Settings::OPTION, array() );
    update_option(
        Settings::OPTION,
        array_merge(
            is_array( $dot_settings ) ? $dot_settings : array(),
            array(
                'sheet'     => 'Hoja de ejemplo',
                'programme' => DemoSource::PROGRAMME,
            )
        ),
        false
    );
}

// Las dotaciones de demostración, solo si no hay datos.
if ( null === Store::snapshot() ) {
    add_filter( 'dot_demo_source', '__return_true' );
    $dot_admin  = get_user_by( 'login', 'admin' );
    $dot_result = Synchronizer::from_demo( $dot_admin ? (int) $dot_admin->ID : 0 );
    if ( 'ok' !== $dot_result['result'] ) {
        throw new RuntimeException( esc_html( 'No se pudieron cargar las dotaciones de demostración: ' . $dot_result['message'] ) );
    }
    echo esc_html( 'Dotaciones de demostración: ' . $dot_result['counts']['centres'] . ' centros.' ) . "\n";
}
