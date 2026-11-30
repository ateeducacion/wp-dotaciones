<?php
/**
 * The application page as its own document: header, profile, tabs and footer.
 *
 * @package Dot
 */

namespace Dot\PublicFront;

use Dot\Access\Capabilities;
use Dot\Access\Guard;
use Dot\Access\UserScope;
use Dot\Repository\Store;
use Dot\Sync\Settings;

/**
 * La piel de los aplicativos hermanos (ADR-0013).
 *
 * La página que lleva el shortcode no se pinta con el tema: se sirve como un
 * documento propio con la cabecera del aplicativo, el menú de la cuenta (con
 * su perfil), las pestañas de lo que esa persona puede hacer, el título de la
 * pantalla y el pie. Cada pestaña es un parámetro de la página (`?dot_tab=`).
 *
 * El sitio de destino tiene más contenido que este aplicativo, así que no se
 * toma la portada: solo la página donde se pone `[dot_allocations]`. Con el
 * filtro `dot_standalone_page` a `false`, el shortcode se pinta dentro del
 * tema como antes.
 *
 * La barra de WordPress se pinta a mano para la administración y para quien la
 * administración ha suplantado: por ahí se cambia de usuario para ver el
 * aplicativo como lo ve cada perfil, y se vuelve.
 */
final class Screen {

    public const ARG_TAB = 'dot_tab';

    public const APP_NAME = 'Consulta de dotaciones';

    /**
     * Bootstrap from jsDelivr, pinned with SRI, same version as `package.json`.
     */
    public const BOOTSTRAP = array(
        'css'     => 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css',
        'css_sri' => 'sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB',
    );

    /**
     * Bootstrap Icons from jsDelivr, pinned with SRI, same version as `package.json`.
     */
    public const BOOTSTRAP_ICONS = array(
        'css'     => 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css',
        'css_sri' => 'sha384-nWN3KqaaVcbEsCjLSV+2jMjh62Iny/+mN3srM8TZeM8N6aj7eDl5wwYggjAJ4/sJ',
    );

    /**
     * Hook registration.
     *
     * @return void
     */
    public static function register(): void {
        add_action( 'template_redirect', array( self::class, 'route' ), 1 );
        add_filter( 'show_admin_bar', array( self::class, 'show_admin_bar' ), 100 );
    }

    /**
     * Whether the application page is served as its own document.
     *
     * @return bool
     */
    public static function standalone(): bool {
        /**
         * Filters whether the application page skips the theme.
         *
         * @param bool $standalone True by default.
         */
        return (bool) apply_filters( 'dot_standalone_page', true );
    }

    /**
     * Tabs a user has something to do in, in order: key => label.
     *
     * @param int $user_id User ID.
     * @return array<string, string>
     */
    public static function tabs( int $user_id ): array {
        $tabs = array();
        if ( Guard::can_view( $user_id ) ) {
            $tabs['consulta'] = self::consultation_label( $user_id );
        }
        if ( Guard::can_sync( $user_id ) ) {
            $tabs['sincronizacion'] = 'Sincronización';
        }
        $tabs['ayuda'] = 'Ayuda';
        return $tabs;
    }

    /**
     * Label of the consultation tab, by the widest scope the user has.
     *
     * @param int $user_id User ID.
     * @return string
     */
    public static function consultation_label( int $user_id ): string {
        if ( user_can( $user_id, Capabilities::VIEW_ALL ) ) {
            return 'Todos los centros';
        }
        if ( user_can( $user_id, Capabilities::VIEW_CEP ) ) {
            return 'Centros de mi CEP';
        }
        return 'Mi centro';
    }

    /**
     * The active tab for a requested one.
     *
     * @param int    $user_id   User ID.
     * @param string $requested Requested tab.
     * @return string
     */
    public static function tab( int $user_id, string $requested ): string {
        $tabs = self::tabs( $user_id );
        return isset( $tabs[ $requested ] ) ? $requested : (string) array_key_first( $tabs );
    }

    /**
     * URL of a tab of the page.
     *
     * @param string               $base Page URL.
     * @param string               $tab  Tab.
     * @param array<string, mixed> $args More query args.
     * @return string
     */
    public static function url( string $base, string $tab = '', array $args = array() ): string {
        $args = array_merge( '' !== $tab && 'consulta' !== $tab ? array( self::ARG_TAB => $tab ) : array(), $args );
        return add_query_arg(
            array_filter(
                $args,
                static function ( $value ) {
                    return '' !== $value && null !== $value;
                }
            ),
            $base
        );
    }

    /**
     * Serve the application page.
     *
     * @return void
     */
    public static function route(): void {
        if ( ! Page::is_app_page() || ! self::standalone() ) {
            return;
        }
        $base = (string) get_permalink( get_queried_object() );
        if ( ! is_user_logged_in() ) {
            wp_safe_redirect( wp_login_url( $base ) );
            exit;
        }
        Page::protect();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navegación de solo lectura; cada parámetro se recorta contra el ámbito.
        $query = wp_unslash( $_GET );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- document() escapa, y cada pantalla se construye escapada.
        echo self::document( self::screen( get_current_user_id(), is_array( $query ) ? $query : array(), $base ), $base );
        exit;
    }

    /**
     * The screen of the requested tab.
     *
     * @param int                  $user_id User ID.
     * @param array<string, mixed> $query   Query arguments (unslashed).
     * @param string               $base    Page URL.
     * @return array{tab:string, title:string, subtitle:string, body:string}
     */
    public static function screen( int $user_id, array $query, string $base ): array {
        $requested = isset( $query[ self::ARG_TAB ] ) && is_scalar( $query[ self::ARG_TAB ] ) ? sanitize_key( (string) $query[ self::ARG_TAB ] ) : '';
        $tab       = self::tab( $user_id, $requested );
        $label     = Settings::get( 'label' );
        $synced    = (int) ( Store::snapshot()['synced_at'] ?? 0 );
        $updated   = $synced ? 'Datos actualizados el ' . wp_date( 'd/m/Y \a \l\a\s H:i', $synced ) : 'Todavía no hay datos sincronizados';

        if ( 'sincronizacion' === $tab ) {
            return array(
                'tab'      => $tab,
                'title'    => 'Sincronización',
                'subtitle' => 'La hoja de cálculo es la fuente de los datos. Aquí se trae su última versión, se comprueba y se publica.',
                'body'     => Views::sync_panel( SyncPanel::model( $user_id, self::url( $base, $tab ) ), false ),
            );
        }
        if ( 'ayuda' === $tab ) {
            return array(
                'tab'      => $tab,
                'title'    => 'Ayuda',
                'subtitle' => 'Qué muestra esta consulta y cómo leerla.',
                'body'     => Views::help( self::scope_summary( $user_id ), $label ),
            );
        }

        $model = Page::model( $user_id, $query, $base, false );
        $title = self::consultation_label( $user_id );
        if ( 'centre' === $model['state'] ) {
            $title = (string) $model['centre']['name'];
        }
        return array(
            'tab'      => $tab,
            'title'    => $title,
            'subtitle' => 'Dotación de la actuación ' . $label . ' · ' . $updated . '.',
            'body'     => Views::consultation( $model ),
        );
    }

    /**
     * What a user sees, in words, for the help tab.
     *
     * @param int $user_id User ID.
     * @return string
     */
    public static function scope_summary( int $user_id ): string {
        if ( user_can( $user_id, Capabilities::VIEW_ALL ) ) {
            return 'Usted ve todos los centros de la actuación.';
        }
        $parts = array();
        if ( user_can( $user_id, Capabilities::VIEW_OWN ) ) {
            $code    = UserScope::centre_code( $user_id );
            $parts[] = '' !== $code ? 'su centro (' . $code . ')' : 'su centro, pero su cuenta no tiene ninguno identificado';
        }
        if ( user_can( $user_id, Capabilities::VIEW_CEP ) ) {
            $cep     = UserScope::cep_code( $user_id );
            $name    = UserScope::known_ceps()[ $cep ] ?? $cep;
            $parts[] = '' !== $cep ? 'los centros de su CEP de referencia (' . $name . ')' : 'los centros de su CEP de referencia, pero su cuenta no tiene ninguno asignado';
        }
        return $parts ? 'Usted ve ' . implode( ' y ', $parts ) . '.' : 'Su cuenta no tiene permiso para consultar dotaciones.';
    }

    /**
     * The admin bar: administration, and an administrator who switched into someone.
     *
     * Como en los aplicativos hermanos: por la barra la administración vuelve al
     * escritorio y, con WPFront User Role Editor, se cambia a otro usuario para
     * ver el aplicativo con su perfil. A quien suplanta se le deja para que
     * pueda volver a su cuenta. Solo decide si se ve; no concede nada.
     *
     * @param bool $show Whether WordPress would show it.
     * @return bool
     */
    public static function show_admin_bar( $show = false ): bool {
        if ( ! is_user_logged_in() ) {
            return false;
        }
        if ( ! Page::is_app_page() || ! self::standalone() ) {
            return (bool) $show;
        }
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }
        return self::switched_by_admin();
    }

    /**
     * Whether an administrator switched into the current user with WPFront.
     *
     * @return bool
     */
    private static function switched_by_admin(): bool {
        $key = 'wpfront_ure_user_switching_stack_' . COOKIEHASH;
        if ( ! class_exists( '\\WPFront\\URE\\WPFront_User_Role_Editor_Utils' ) || ! isset( $_COOKIE[ $key ] ) || ! is_string( $_COOKIE[ $key ] ) ) {
            return false;
        }
        // La pila de WPFront: «COOKIEHASH-hora-id,id,…-recordar», cifrada; el primero es quien empezó.
        $stack = explode( '-', (string) \WPFront\URE\WPFront_User_Role_Editor_Utils::decrypt( sanitize_text_field( wp_unslash( $_COOKIE[ $key ] ) ) ), 4 );
        if ( count( $stack ) < 3 || COOKIEHASH !== $stack[0] || ! ctype_digit( $stack[1] ) ) {
            return false;
        }
        $age   = time() - (int) $stack[1];
        $users = explode( ',', $stack[2] );
        return $age >= 0 && $age <= 12 * HOUR_IN_SECONDS && ctype_digit( $users[0] ) && user_can( (int) $users[0], 'manage_options' );
    }

    /**
     * What the deployment adds around the app: `head`, `brand` and `footer`.
     *
     * Logotipo, analítica o enlaces legales de quien despliega llegan por el
     * filtro `dot_chrome`, vacío por defecto. Es HTML de quien administra el
     * código, así que no se escapa.
     *
     * @return array{head:string, brand:string, footer:string}
     */
    public static function deployment_chrome(): array {
        $chrome = (array) apply_filters(
            'dot_chrome',
            array(
                'head'   => '',
                'brand'  => '',
                'footer' => '',
            )
        );
        return array(
            'head'   => (string) ( $chrome['head'] ?? '' ),
            'brand'  => (string) ( $chrome['brand'] ?? '' ),
            'footer' => (string) ( $chrome['footer'] ?? '' ),
        );
    }

    /**
     * The whole HTML document around a screen.
     *
     * @param array{tab:string, title:string, subtitle:string, body:string} $screen Screen.
     * @param string                                                        $base   Page URL.
     * @return string
     */
    public static function document( array $screen, string $base ): string {
        $chrome = self::deployment_chrome();
        $bar    = self::admin_bar();
        $out    = '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow">';
        $out   .= '<title>' . esc_html( $screen['title'] . ' · ' . self::APP_NAME ) . '</title>';
        // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- documento propio, fuera del tema.
        $out .= '<link rel="stylesheet" href="' . esc_url( self::BOOTSTRAP['css'] ) . '" integrity="' . esc_attr( self::BOOTSTRAP['css_sri'] ) . '" crossorigin="anonymous">';
        // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- documento propio, fuera del tema.
        $out .= '<link rel="stylesheet" href="' . esc_url( self::BOOTSTRAP_ICONS['css'] ) . '" integrity="' . esc_attr( self::BOOTSTRAP_ICONS['css_sri'] ) . '" crossorigin="anonymous">';
        $out .= '<style>' . Assets::contents( 'css/dot-app.css' ) . '</style>' . $bar['head'] . $chrome['head'] . '</head>';
        $out .= '<body class="dot' . ( '' !== $bar['body'] ? ' admin-bar' : '' ) . '">' . $bar['body'];
        $out .= self::chrome( $screen['tab'], $base, $chrome['brand'] );

        $out .= '<div class="dot-head"><div class="container">';
        $out .= '<h1 class="dot-h1">' . esc_html( $screen['title'] ) . '</h1>';
        if ( '' !== $screen['subtitle'] ) {
            $out .= '<p class="dot-sub">' . esc_html( $screen['subtitle'] ) . '</p>';
        }
        $out .= '</div></div>';

        $out .= '<main class="container py-4 dot-app" id="dot-app">' . $screen['body'] . '</main>';
        $out .= '<footer class="dot-foot"><div class="container">' . $chrome['footer'] . '</div></footer>';
        $out .= '<script>' . Assets::contents( 'js/dot-app.js' ) . '</script>';
        return $out . $bar['foot'] . '</body></html>';
    }

    /**
     * The admin bar, printed by hand: this document skips `wp_head()` and
     * `wp_footer()` so the theme stays out.
     *
     * @return array{head:string, body:string, foot:string}
     */
    private static function admin_bar(): array {
        global $wp_admin_bar;
        $none = array(
            'head' => '',
            'body' => '',
            'foot' => '',
        );
        if ( ! is_admin_bar_showing() || ! is_object( $wp_admin_bar ) ) {
            return $none;
        }
        ob_start();
        wp_print_styles( array( 'admin-bar', 'dashicons' ) );
        $head = (string) ob_get_clean() . '<style>html{margin-top:32px!important}@media screen and (max-width:782px){html{margin-top:46px!important}}</style>';
        ob_start();
        wp_admin_bar_render();
        $body = (string) ob_get_clean();
        ob_start();
        wp_print_scripts( array( 'admin-bar' ) );
        return array(
            'head' => $head,
            'body' => $body,
            'foot' => (string) ob_get_clean(),
        );
    }

    /**
     * Header, account menu and tabs.
     *
     * El menú de la cuenta es un `details` nativo: sin guion, y se cierra solo
     * al navegar.
     *
     * @param string $current Active tab.
     * @param string $base    Page URL.
     * @param string $brand   Deployment HTML before the app name.
     * @return string
     */
    private static function chrome( string $current, string $base, string $brand = '' ): string {
        $user = wp_get_current_user();
        $name = (string) $user->display_name;
        $out  = '<header class="dot-top"><div class="container dot-top-in">' . $brand;
        $out .= '<a class="dot-brand" href="' . esc_url( $base ) . '"><i class="bi bi-box-seam" aria-hidden="true"></i> ' . esc_html( self::APP_NAME ) . ' <span class="dot-brand-tag">' . esc_html( Settings::get( 'label' ) ) . '</span></a>';
        $out .= '<details class="dot-yo"><summary><span class="dot-avatar" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $name, 0, 1 ) ) ) . '</span>';
        $out .= '<span class="dot-yo-txt"><strong>' . esc_html( $name ) . '</strong><small>' . esc_html( self::role_label( $user ) ) . '</small></span></summary><div class="dot-yo-menu">';
        if ( current_user_can( 'manage_options' ) ) {
            $out .= '<a href="' . esc_url( admin_url() ) . '"><i class="bi bi-speedometer2" aria-hidden="true"></i> Escritorio</a>';
        }
        if ( Guard::can_sync( (int) $user->ID ) ) {
            $out .= '<a href="' . esc_url( admin_url( 'tools.php?page=' . \Dot\Admin\AdminPage::SLUG ) ) . '"><i class="bi bi-gear" aria-hidden="true"></i> Herramientas → Dotaciones</a>';
        }
        // Con WPFront, la administración prueba el aplicativo con el perfil de otro desde «Usuarios».
        if ( current_user_can( 'switch_users' ) ) {
            $out .= '<a href="' . esc_url( admin_url( 'users.php' ) ) . '"><i class="bi bi-people" aria-hidden="true"></i> Ver como otro usuario</a>';
        }
        $out .= '<a href="' . esc_url( wp_logout_url( $base ) ) . '"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Salir</a></div></details>';
        $out .= '</div></header>';

        $out .= '<nav class="dot-nav" aria-label="Secciones"><div class="container"><ul class="nav">';
        foreach ( self::tabs( (int) $user->ID ) as $key => $label ) {
            $active = $key === $current;
            $out   .= '<li class="nav-item"><a class="nav-link' . ( $active ? ' active' : '' ) . '"' . ( $active ? ' aria-current="page"' : '' ) . ' href="' . esc_url( self::url( $base, $key ) ) . '">' . esc_html( $label ) . '</a></li>';
        }
        return $out . '</ul></div></nav>';
    }

    /**
     * Label of the user's profile in this application.
     *
     * @param \WP_User $user User.
     * @return string
     */
    public static function role_label( \WP_User $user ): string {
        if ( in_array( 'administrator', (array) $user->roles, true ) || is_super_admin( $user->ID ) ) {
            return 'Administración';
        }
        $names = wp_roles()->role_names;
        foreach ( array( 'dot_programme_manager', 'dot_cep_adviser', 'dot_mentor', 'dot_school_head' ) as $role ) {
            if ( in_array( $role, (array) $user->roles, true ) ) {
                $label = (string) preg_replace( '/^Dotaciones:\s*/u', '', translate_user_role( $names[ $role ] ?? $role ) );
                return mb_strtoupper( mb_substr( $label, 0, 1 ) ) . mb_substr( $label, 1 );
            }
        }
        $by_cap = array(
            Capabilities::VIEW_ALL => 'Responsable del programa',
            Capabilities::VIEW_CEP => 'Mentoría o asesoría',
            Capabilities::VIEW_OWN => 'Equipo directivo',
        );
        foreach ( $by_cap as $cap => $label ) {
            if ( user_can( $user, $cap ) ) {
                return $label;
            }
        }
        return 'Sin perfil en el aplicativo';
    }
}
