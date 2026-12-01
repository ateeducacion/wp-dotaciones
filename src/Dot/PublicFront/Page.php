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
 * —centro, CEP, isla, municipio, material, búsqueda, orden— se toma como un **deseo** que se
 * recorta contra el ámbito de quien consulta: pedir un centro ajeno da el
 * mismo aviso que pedir uno que no existe, y nunca sus datos.
 */
final class Page {

    public const SHORTCODE = 'dot_allocations';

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
            'base'      => $base,
            'label'     => Settings::get( 'label' ),
            'synced_at' => (int) ( $snapshot['synced_at'] ?? 0 ),
            'lines'     => (array) ( $snapshot['lines'] ?? array() ),
            'state'     => 'empty',
            'message'   => '',
            'notices'   => array(),
            'can_sync'  => Guard::can_sync( $user_id ),
            'login_url' => wp_login_url( $base ),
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

        return array_merge( $model, self::list_model( $centres, $query, $model['lines'] ) );
    }

    /**
     * The centres of the scope that match the filters, with their quantities.
     *
     * Sale entera, sin paginar: el total de cada material y el autocompletado
     * del buscador cuentan con todas las filas.
     *
     * @param array<string, array<string, mixed>> $centres Centres in scope.
     * @param array<string, mixed>                $query   Query arguments.
     * @param array<string, array<string, mixed>> $lines   Lines of the action.
     * @return array<string, mixed>
     */
    private static function list_model( array $centres, array $query, array $lines ): array {
        // Encadenados: la isla acota los CEP y el CEP, los municipios. Lo que
        // no está entre las opciones que deja el paso anterior se ignora.
        $chain   = array(
            'isla'      => array( 'island', 'island' ),
            'cep'       => array( 'cep', 'cep_name' ),
            'municipio' => array( 'municipality', 'municipality' ),
        );
        $filters = array();
        $options = array();
        $fixed   = array();
        $area    = $centres;
        foreach ( $chain as $name => $field ) {
            $options[ $name ] = self::options( $area, $field[0], $field[1] );
            $filters[ $name ] = self::among( $query, $name, $options[ $name ] );
            // Una sola opción que ya cumplen todos no es un filtro: sale elegida.
            if ( 1 === count( $options[ $name ] ) && count( self::having( $area, $field[0], (string) key( $options[ $name ] ) ) ) === count( $area ) ) {
                $fixed[]          = $name;
                $filters[ $name ] = '';
            }
            $area = self::having( $area, $field[0], $filters[ $name ] );
        }
        $filters['material'] = self::among( $query, 'material', $lines );
        $filters['dotados']  = '1' === self::arg( $query, 'dotados' ) ? '1' : '';
        $filters['q']        = mb_substr( self::arg( $query, 'q' ), 0, 80 );

        $sort = self::sort_order( $query, $lines );
        $rows = self::matching( $area, $filters, $sort );

        // Cuántos no reciben nada, para ofrecer esconderlos solo cuando los hay.
        $with    = array_filter(
            $rows,
            static function ( $row ) {
                return $row['lines'] > 0;
            }
        );
        $without = count( $rows ) - count( $with );
        if ( '' !== $filters['dotados'] ) {
            $rows = $with;
        }

        $totals = array_fill_keys( array_keys( $lines ), 0 );
        foreach ( $rows as $row ) {
            foreach ( array_intersect_key( $row['quantities'], $totals ) as $key => $quantity ) {
                $totals[ $key ] += (int) $quantity;
            }
        }

        return array(
            'state'          => 'list',
            'filters'        => $filters,
            'islands'        => $options['isla'],
            'ceps'           => $options['cep'],
            'municipalities' => $options['municipio'],
            'fixed'          => $fixed,
            'rows'           => $rows,
            'total'          => count( $rows ),
            'totals'         => $totals,
            'sort'           => $sort,
            'without'        => $without,
        );
    }

    /**
     * The column the table is sorted by, and which way.
     *
     * Sin pedir nada, por nombre de la A a la Z. Una columna de material
     * empieza de más a menos, que es lo que se suele buscar.
     *
     * @param array<string, mixed>                $query Query arguments.
     * @param array<string, array<string, mixed>> $lines Lines of the action.
     * @return array{by:string, dir:string}
     */
    private static function sort_order( array $query, array $lines ): array {
        $by  = self::among( $query, 'orden', $lines );
        $dir = self::arg( $query, 'dir' );
        if ( '' === $by ) {
            return array(
                'by'  => 'nombre',
                'dir' => 'desc' === $dir ? 'desc' : 'asc',
            );
        }
        return array(
            'by'  => $by,
            'dir' => 'asc' === $dir ? 'asc' : 'desc',
        );
    }

    /**
     * A query argument, only if it is one of the options; else ''.
     *
     * @param array<string, mixed> $query   Query arguments.
     * @param string               $key     Key.
     * @param array<string, mixed> $options Options the scope offers, by value.
     * @return string
     */
    private static function among( array $query, string $key, array $options ): string {
        $value = self::arg( $query, $key );
        return isset( $options[ $value ] ) ? $value : '';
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
     * The centres with a value in a field; all of them when no value is asked.
     *
     * @param array<string, array<string, mixed>> $centres Centres.
     * @param string                              $field   Field.
     * @param string                              $value   Value, or ''.
     * @return array<string, array<string, mixed>>
     */
    private static function having( array $centres, string $field, string $value ): array {
        if ( '' === $value ) {
            return $centres;
        }
        return array_filter(
            $centres,
            static function ( $centre ) use ( $field, $value ) {
                return (string) $centre[ $field ] === $value;
            }
        );
    }

    /**
     * Rows of the centres that match the filters, sorted.
     *
     * @param array<string, array<string, mixed>> $centres Centres of the chosen island, CEP and municipality.
     * @param array<string, string>               $filters Filters, already restricted to the scope.
     * @param array{by:string, dir:string}        $sort    Column and direction.
     * @return array<string, array<string, mixed>>
     */
    private static function matching( array $centres, array $filters, array $sort ): array {
        $needle = Codes::fold( $filters['q'] );
        $rows   = array();
        foreach ( $centres as $code => $centre ) {
            $haystack = Codes::fold( $code . ' ' . $centre['name'] . ' ' . $centre['municipality'] );
            if ( ( '' !== $filters['material'] && (int) ( $centre['quantities'][ $filters['material'] ] ?? 0 ) <= 0 )
                || ( '' !== $needle && false === strpos( $haystack, $needle ) ) ) {
                continue;
            }
            $rows[ $code ] = self::row( $centre );
        }
        $sign = 'desc' === $sort['dir'] ? -1 : 1;
        uasort(
            $rows,
            static function ( $a, $b ) use ( $sort, $sign ) {
                $by_name = strcmp( Codes::fold( $a['name'] ), Codes::fold( $b['name'] ) );
                if ( 'nombre' === $sort['by'] ) {
                    return $sign * $by_name;
                }
                // Sin dato va detrás del cero; a igual cantidad, por nombre.
                $diff = (int) ( $a['quantities'][ $sort['by'] ] ?? -1 ) <=> (int) ( $b['quantities'][ $sort['by'] ] ?? -1 );
                return 0 !== $diff ? $sign * $diff : $by_name;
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
            'cep_name'     => $centre['cep_name'],
            'quantities'   => $quantities,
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
