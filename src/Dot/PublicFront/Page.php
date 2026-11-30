<?php
/**
 * The allocation consultation screen: [dot_allocations].
 *
 * @package Dot
 */

namespace Dot\PublicFront;

use Dot\Access\Guard;
use Dot\Domain\Codes;
use Dot\Repository\Store;
use Dot\Sync\Settings;

/**
 * La pantalla de consulta (REQ-0001). Un shortcode en una página cualquiera
 * del sitio, que se integra en el tema.
 *
 * `model()` lee la petición, pregunta a la guarda y prepara lo que se va a
 * pintar; no escribe ni pinta. `Views` solo pinta. Lo que llega por la URL
 * —centro, CEP, isla, búsqueda, página— se toma como un **deseo** que se
 * recorta contra el ámbito de quien consulta: pedir un centro ajeno da el
 * mismo aviso que pedir uno que no existe, y nunca sus datos.
 */
final class Page {

    public const SHORTCODE = 'dot_allocations';
    public const PER_PAGE  = 25;

    /**
     * Hook the shortcode and the page-level protections.
     *
     * @return void
     */
    public static function register(): void {
        add_shortcode( self::SHORTCODE, array( self::class, 'render' ) );
        Screen::register();
        add_action( 'template_redirect', array( self::class, 'protect' ) );
        add_action( 'wp_enqueue_scripts', array( self::class, 'maybe_enqueue' ) );
    }

    /**
     * Whether the current request shows the application page.
     *
     * @return bool
     */
    public static function is_app_page(): bool {
        $post = get_queried_object();
        return $post instanceof \WP_Post && has_shortcode( (string) $post->post_content, self::SHORTCODE );
    }

    /**
     * Keep the page out of shared caches and search engines.
     *
     * La página cambia según quién la mira: una caché compartida podría
     * servir a una persona lo que vio otra. Se marca como privada y sin
     * almacenar, y se pide a los buscadores que no la indexen.
     *
     * @return void
     */
    public static function protect(): void {
        if ( ! self::is_app_page() ) {
            return;
        }
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true );
        }
        if ( ! headers_sent() ) {
            nocache_headers();
            header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
        }
        add_filter( 'wp_robots', 'wp_robots_no_robots' );
    }

    /**
     * Enqueue the assets early on the application page.
     *
     * @return void
     */
    public static function maybe_enqueue(): void {
        if ( self::is_app_page() ) {
            Assets::enqueue();
        }
    }

    /**
     * Shortcode callback.
     *
     * @return string
     */
    public static function render(): string {
        Assets::enqueue();
        $base = get_permalink();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- consulta de solo lectura; cada parámetro se recorta contra el ámbito.
        $query = wp_unslash( $_GET );
        return Views::page( self::model( get_current_user_id(), is_array( $query ) ? $query : array(), is_string( $base ) ? $base : home_url( '/' ) ) );
    }

    /**
     * Everything the screen needs, already restricted to the person's scope.
     *
     * @param int                  $user_id User ID.
     * @param array<string, mixed> $query   Query arguments (unslashed).
     * @param string               $base    URL of the page.
     * @param bool                 $sync    Whether to add the synchronisation panel (embedded mode).
     * @return array<string, mixed>
     */
    public static function model( int $user_id, array $query, string $base, bool $sync = true ): array {
        $snapshot = Store::snapshot();
        $model    = array(
            'base'       => $base,
            'label'      => Settings::get( 'label' ),
            'synced_at'  => (int) ( $snapshot['synced_at'] ?? 0 ),
            'lines'      => (array) ( $snapshot['lines'] ?? array() ),
            'state'      => 'empty',
            'message'    => '',
            'notices'    => array(),
            'can_sync'   => Guard::can_sync( $user_id ),
            'login_url'  => wp_login_url( $base ),
            'scope_size' => 0,
        );

        if ( $sync && $model['can_sync'] ) {
            $model['sync'] = SyncPanel::model( $user_id, $base );
        }

        $scope = Guard::scope( $user_id );
        if ( '' !== $scope['reason'] ) {
            $model['state']   = 'login' === $scope['reason'] ? 'login' : 'empty';
            $model['message'] = Guard::reason_message( $scope['reason'] );
            return $model;
        }

        $centres = array_intersect_key( (array) $snapshot['centres'], array_flip( $scope['codes'] ) );

        $model['scope_size'] = count( $centres );
        $model['all']        = $scope['all'];

        $requested = self::arg( $query, 'centro' );
        if ( '' !== $requested ) {
            $code = Codes::centre( $requested );
            if ( '' !== $code && isset( $centres[ $code ] ) ) {
                return array_merge( $model, self::centre_model( $centres[ $code ], count( $centres ) > 1 ) );
            }
            $model['notices'][] = array(
                'type' => 'warning',
                'text' => 'No se puede mostrar ese centro: no existe en las dotaciones o no está en su ámbito.',
            );
        } elseif ( 1 === count( $centres ) ) {
            return array_merge( $model, self::centre_model( reset( $centres ), false ) );
        }

        return array_merge( $model, self::list_model( $centres, $query ) );
    }

    /**
     * The list of centres, filtered and paginated.
     *
     * @param array<string, array<string, mixed>> $centres Centres in scope.
     * @param array<string, mixed>                $query   Query arguments.
     * @return array<string, mixed>
     */
    private static function list_model( array $centres, array $query ): array {
        $ceps    = self::options( $centres, 'cep', 'cep_name' );
        $islands = self::options( $centres, 'island', 'island' );
        ksort( $islands );

        $filters = array(
            'cep'  => self::arg( $query, 'cep' ),
            'isla' => self::arg( $query, 'isla' ),
            'q'    => mb_substr( self::arg( $query, 'q' ), 0, 80 ),
        );
        // Un filtro que no está entre las opciones del ámbito se ignora.
        $filters['cep']  = isset( $ceps[ $filters['cep'] ] ) ? $filters['cep'] : '';
        $filters['isla'] = isset( $islands[ $filters['isla'] ] ) ? $filters['isla'] : '';

        $rows  = self::matching( $centres, $filters );
        $total = count( $rows );
        $pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
        $page  = min( $pages, max( 1, (int) self::arg( $query, 'pagina' ) ) );

        return array(
            'state'     => 'list',
            'filters'   => $filters,
            'ceps'      => $ceps,
            'islands'   => $islands,
            'rows'      => array_slice( $rows, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE, true ),
            'total'     => $total,
            'page'      => $page,
            'pages'     => $pages,
            'allocated' => count(
                array_filter(
                    $centres,
                    static function ( $centre ) {
                        return array() !== array_filter( (array) $centre['quantities'] );
                    }
                )
            ),
        );
    }

    /**
     * Distinct values of a field among the centres in scope: value => label.
     *
     * @param array<string, array<string, mixed>> $centres Centres in scope.
     * @param string                              $field   Field with the value.
     * @param string                              $label   Field with the label.
     * @return array<string, string>
     */
    private static function options( array $centres, string $field, string $label ): array {
        $options = array();
        foreach ( $centres as $centre ) {
            if ( '' !== $centre[ $field ] ) {
                $options[ $centre[ $field ] ] = '' !== $centre[ $label ] ? $centre[ $label ] : $centre[ $field ];
            }
        }
        asort( $options );
        return $options;
    }

    /**
     * Rows of the centres that match the filters, sorted by name.
     *
     * @param array<string, array<string, mixed>>      $centres Centres in scope.
     * @param array{cep:string, isla:string, q:string} $filters Filters, already restricted to the scope.
     * @return array<string, array<string, mixed>>
     */
    private static function matching( array $centres, array $filters ): array {
        $needle = Codes::fold( $filters['q'] );
        $rows   = array();
        foreach ( $centres as $code => $centre ) {
            $haystack = Codes::fold( $code . ' ' . $centre['name'] . ' ' . $centre['municipality'] );
            if ( ( '' !== $filters['cep'] && $centre['cep'] !== $filters['cep'] )
                || ( '' !== $filters['isla'] && $centre['island'] !== $filters['isla'] )
                || ( '' !== $needle && false === strpos( $haystack, $needle ) ) ) {
                continue;
            }
            $rows[ $code ] = self::row( $centre );
        }
        uasort(
            $rows,
            static function ( $a, $b ) {
                return strcmp( Codes::fold( $a['name'] ), Codes::fold( $b['name'] ) );
            }
        );
        return $rows;
    }

    /**
     * One row of the list.
     *
     * @param array<string, mixed> $centre Centre.
     * @return array<string, mixed>
     */
    private static function row( array $centre ): array {
        $quantities = (array) $centre['quantities'];
        return array(
            'code'         => $centre['code'],
            'name'         => $centre['name'],
            'municipality' => $centre['municipality'],
            'island'       => $centre['island'],
            'cep_name'     => $centre['cep_name'],
            'lines'        => count( array_filter( $quantities ) ),
            'has_data'     => array() !== $quantities,
        );
    }

    /**
     * One centre with its allocation lines.
     *
     * @param array<string, mixed> $centre   Centre.
     * @param bool                 $can_back Whether there is a list to go back to.
     * @return array<string, mixed>
     */
    private static function centre_model( array $centre, bool $can_back ): array {
        $snapshot = Store::snapshot();
        $items    = array();
        foreach ( (array) $snapshot['lines'] as $key => $line ) {
            $items[] = array_merge(
                $line,
                array( 'quantity' => array_key_exists( $key, (array) $centre['quantities'] ) ? (int) $centre['quantities'][ $key ] : null )
            );
        }
        return array(
            'state'    => 'centre',
            'centre'   => $centre,
            'items'    => $items,
            'can_back' => $can_back,
        );
    }

    /**
     * A query argument as a trimmed plain string.
     *
     * @param array<string, mixed> $query Query arguments.
     * @param string               $key   Key.
     * @return string
     */
    private static function arg( array $query, string $key ): string {
        $value = $query[ $key ] ?? '';
        return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
    }
}
