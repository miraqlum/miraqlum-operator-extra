<?php
namespace MiraQlum\OperatorExtra;

defined( 'ABSPATH' ) || exit;

final class Updater {
    public const ROOT = 'https://github.com/miraqlum/miraqlum-operator-extra';
    private const FEED = 'https://raw.githubusercontent.com/miraqlum/miraqlum-operator-extra/main/stable.json';
    private const SLUG = 'miraqlum-operator-extra';
    private const FEED_CACHE = 'mqextra_github_release_v2';

    public static function register_hooks(): void {
        add_filter( 'update_plugins_github.com', array( self::class, 'offer' ), 10, 3 );
        add_filter( 'plugins_api', array( self::class, 'details' ), 20, 3 );
        add_filter( 'upgrader_pre_download', array( self::class, 'download' ), 20, 4 );
        add_filter( 'upgrader_source_selection', array( self::class, 'check_source' ), 20, 4 );
    }

    private static function release() {
        static $asked = false;
        // "Check again" on the Updates screen asks GitHub once more instead of repeating the stored answer.
        $again = ! $asked && ! empty( $_GET['force-check'] ) && is_admin() && current_user_can( 'update_plugins' );
        $asked = true;
        $cache = $again ? false : get_site_transient( self::FEED_CACHE );
        if ( false !== $cache ) { return self::valid_release( $cache ) ? $cache : null; }
        $http = wp_safe_remote_get( self::FEED, array(
            'timeout' => 6, 'redirection' => 0, 'limit_response_size' => 8192,
            'user-agent' => 'MiraQlum Operator Extra updater', 'headers' => array( 'Accept' => 'application/json' ),
        ) );
        $data = null;
        if ( ! is_wp_error( $http ) && 200 === wp_remote_retrieve_response_code( $http ) ) {
            $data = json_decode( wp_remote_retrieve_body( $http ), true );
        }
        if ( ! self::valid_release( $data ) ) {
            set_site_transient( self::FEED_CACHE, 'unavailable', 15 * MINUTE_IN_SECONDS );
            return null;
        }
        $release = array_intersect_key( $data, array_flip( array( 'slug', 'version', 'package', 'sha256', 'bytes' ) ) ) + self::release_details( $data );
        set_site_transient( self::FEED_CACHE, $release, 6 * HOUR_IN_SECONDS );
        return $release;
    }

    private static function valid_release( $data ): bool {
        return is_array( $data ) && ( $data['slug'] ?? null ) === self::SLUG
            && is_string( $data['version'] ?? null ) && preg_match( '/\A[0-9]{1,6}\.[0-9]{1,6}\.[0-9]{1,6}\z/', $data['version'] )
            && is_string( $data['sha256'] ?? null ) && preg_match( '/\A[a-f0-9]{64}\z/', $data['sha256'] )
            && is_int( $data['bytes'] ?? null ) && $data['bytes'] > 0 && $data['bytes'] <= 16 * MB_IN_BYTES
            && ( $data['package'] ?? null ) === self::ROOT . '/releases/download/v' . $data['version'] . '/' . self::SLUG . '-' . $data['version'] . '.zip';
    }

    /** Optional display data. Anything unexpected is left out; it never blocks an update. */
    private static function release_details( array $data ): array {
        $details = array();
        foreach ( array( 'requires', 'requires_php', 'tested' ) as $key ) {
            if ( is_string( $data[ $key ] ?? null ) && preg_match( '/\A[0-9]{1,3}(\.[0-9]{1,3}){1,2}\z/', $data[ $key ] ) ) { $details[ $key ] = $data[ $key ]; }
        }
        foreach ( array( 'en', 'hu' ) as $language ) {
            $items = $data['changelog'][ $language ] ?? null;
            if ( ! is_array( $items ) ) { continue; }
            $items = array_map( static fn( $item ) => mb_substr( sanitize_text_field( $item ), 0, 500 ), array_filter( array_slice( $items, 0, 12 ), 'is_string' ) );
            $details['changelog'][ $language ] = array_values( array_filter( $items, 'strlen' ) );
        }
        return $details;
    }

    /** What WordPress shows beside a version: icon, requirements and compatibility. */
    private static function display( array $release ): array {
        $own = get_file_data( PLUGIN_FILE, array( 'requires' => 'Requires at least', 'requires_php' => 'Requires PHP' ) );
        $icon = plugins_url( Admin::ICON, PLUGIN_FILE );
        $shown = array( 'icons' => array( '1x' => $icon, 'default' => $icon ),
            'requires' => $release['requires'] ?? $own['requires'], 'requires_php' => $release['requires_php'] ?? $own['requires_php'] );
        if ( isset( $release['tested'] ) ) {
            // As on WordPress.org, a tested release line covers its maintenance releases.
            $current = get_bloginfo( 'version' );
            $shown['tested'] = preg_match( '/\A' . preg_quote( $release['tested'], '/' ) . '\.[0-9]+\z/', $current ) ? $current : $release['tested'];
        }
        return $shown;
    }

    private static function link( string $url, string $label ): string {
        return '<a href="' . esc_url( $url ) . '" target="_blank">' . esc_html( $label ) . '</a>';
    }

    /** Answers the WordPress plugin details window, because this plugin is not listed on WordPress.org. */
    public static function details( $result, $action, $args ) {
        if ( 'plugin_information' !== $action || ( $args->slug ?? null ) !== self::SLUG ) { return $result; }
        $release = self::release();
        $version = $release['version'] ?? VERSION;
        /* translators: %s: Extra version number. */
        $download = $release ? self::link( $release['package'], sprintf( __( 'Download version %s (ZIP)', 'miraqlum-operator-extra' ), $version ) )
            : self::link( self::ROOT . '/releases/latest/download/' . self::SLUG . '.zip', __( 'Download the latest version (ZIP)', 'miraqlum-operator-extra' ) );
        $p = static fn( string $text ): string => '<p>' . esc_html( $text ) . '</p>';
        $description = $p( __( 'Free add-on for MiraQlum Operator: supported WordPress plugin and theme maintenance, website code and service integrations, with your permission.', 'miraqlum-operator-extra' ) )
            . '<h4>' . esc_html__( 'Manage plugins and themes', 'miraqlum-operator-extra' ) . '</h4>'
            . $p( __( 'Install plugins and themes from WordPress.org, apply available updates, or remove items you no longer use.', 'miraqlum-operator-extra' ) )
            . '<h4>' . esc_html__( 'Add code and external services', 'miraqlum-operator-extra' ) . '</h4>'
            . $p( __( 'For example, add a tracking tag, pixel, chatbot or site verification code. Your AI checks what this site can use for the task you request.', 'miraqlum-operator-extra' ) )
            . $p( __( 'You decide which tasks to allow under MiraQlum → Extra, and you can remove a permission at any time.', 'miraqlum-operator-extra' ) )
            . '<p>' . $download . '</p>';
        $installation = '<ol><li>' . esc_html__( 'Install and activate MiraQlum Operator, then connect this site.', 'miraqlum-operator-extra' )
            . ' ' . self::link( 'https://wordpress.org/plugins/miraqlum-operator/', __( 'Get MiraQlum Operator on WordPress.org', 'miraqlum-operator-extra' ) ) . '</li><li>' . $download . '</li><li>'
            . esc_html__( 'Open Plugins → Add Plugin → Upload Plugin, choose the ZIP file, then install and activate it.', 'miraqlum-operator-extra' ) . '</li><li>'
            . esc_html__( 'Open MiraQlum → Extra, select the tasks you want to allow, and save.', 'miraqlum-operator-extra' ) . '</li></ol>'
            . $p( __( 'WordPress offers later versions on the Plugins screen. Your permissions stay active after an update.', 'miraqlum-operator-extra' ) );
        $language = str_starts_with( determine_locale(), 'hu' ) ? 'hu' : 'en';
        $changes = $release['changelog'][ $language ] ?? $release['changelog']['en'] ?? array();
        if ( $changes ) {
            $changelog = '<h4>' . esc_html( $version ) . '</h4><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $changes ) ) . '</li></ul>';
        } elseif ( $release ) {
            /* translators: %s: Extra version number. */
            $changelog = $p( sprintf( __( 'You can read what changed in version %s on GitHub.', 'miraqlum-operator-extra' ), $version ) );
        } else {
            $changelog = $p( __( 'WordPress could not reach GitHub just now, so the latest changes cannot be shown here. Extra keeps working. Try again a little later, or open the list on GitHub.', 'miraqlum-operator-extra' ) );
        }
        $changelog .= '<p>' . self::link( self::ROOT . '/releases', __( 'All versions and changes on GitHub', 'miraqlum-operator-extra' ) ) . '</p>';
        $info = array( 'name' => __( 'MiraQlum Operator Extra', 'miraqlum-operator-extra' ), 'slug' => self::SLUG, 'version' => $version,
            'author' => '<a href="https://operator.miraqlum.com/">MiraQlum</a>', 'homepage' => self::ROOT,
            'sections' => array( 'description' => $description, 'installation' => $installation, 'changelog' => $changelog ) ) + self::display( $release ?? array() );
        if ( $release ) { $info['download_link'] = $release['package']; }
        return (object) $info;
    }

    private static function failure(): \WP_Error {
        return new \WP_Error( 'mqextra_package_unverified', __( 'The Extra update package could not be verified.', 'miraqlum-operator-extra' ) );
    }

    public static function offer( $previous, array $plugin, string $file ) {
        if ( plugin_basename( PLUGIN_FILE ) !== $file || ( $plugin['UpdateURI'] ?? null ) !== self::ROOT ) { return $previous; }
        $release = self::release();
        // Without an answer from GitHub, offer nothing new but keep the row's details link.
        return array( 'id' => self::ROOT, 'slug' => self::SLUG, 'version' => $release['version'] ?? VERSION, 'package' => $release['package'] ?? '', 'url' => self::ROOT )
            + self::display( $release ?? array() );
    }

    public static function download( $reply, $package, $upgrader, $extra ) {
        if ( ( $extra['plugin'] ?? null ) !== plugin_basename( PLUGIN_FILE ) || is_wp_error( $reply ) ) { return $reply; }
        $release = self::release();
        $error = self::failure();
        if ( ! $release || $release['package'] !== $package || ! version_compare( $release['version'], VERSION, '>' ) ) { return $error; }
        $owned = false === $reply;
        $path = $owned ? wp_tempnam( self::SLUG . '.zip' ) : $reply;
        if ( ! is_string( $path ) || ! is_file( $path ) ) { return $error; }
        if ( $owned ) {
            $args = array( 'timeout' => 60, 'redirection' => 0, 'stream' => true, 'filename' => $path,
                'limit_response_size' => $release['bytes'] + 1, 'user-agent' => 'MiraQlum Operator Extra updater' );
            $http = wp_safe_remote_get( $package, $args );
            if ( in_array( wp_remote_retrieve_response_code( $http ), array( 301, 302, 303, 307, 308 ), true ) ) {
                $location = wp_remote_retrieve_header( $http, 'location' );
                // Follow only the release asset CDN, once, without sending cookies or credentials.
                if ( is_string( $location ) && str_starts_with( $location, 'https://release-assets.githubusercontent.com/' )
                    && ! preg_match( '/[\x00-\x20\x7f#\\\\]/', $location ) ) {
                    $http = wp_safe_remote_get( $location, $args );
                }
            }
            if ( is_wp_error( $http ) || 200 !== wp_remote_retrieve_response_code( $http ) ) {
                wp_delete_file( $path );
                return $error;
            }
        }
        clearstatcache( true, $path );
        if ( filesize( $path ) !== $release['bytes'] || ! hash_equals( $release['sha256'], (string) hash_file( 'sha256', $path ) ) ) {
            if ( $owned ) { wp_delete_file( $path ); }
            return $error;
        }
        return $path;
    }

    /** WordPress runs this after extraction and before replacing the installed plugin. */
    public static function check_source( $source, $remote_source, $upgrader, $extra ) {
        if ( ( $extra['plugin'] ?? null ) !== plugin_basename( PLUGIN_FILE ) || is_wp_error( $source ) ) { return $source; }
        global $wp_filesystem;
        $release = self::release();
        if ( ! $release || ! is_string( $source ) || wp_basename( untrailingslashit( $source ) ) !== self::SLUG ) { return self::failure(); }
        $header = $wp_filesystem->get_contents( trailingslashit( $source ) . self::SLUG . '.php' );
        if ( ! is_string( $header ) ) { return self::failure(); }
        $header = str_replace( "\r", "\n", substr( $header, 0, 8192 ) );
        foreach ( array( 'Version' => $release['version'], 'Update URI' => self::ROOT ) as $label => $expected ) {
            if ( ! preg_match( '/^[ \t\/*#@]*' . $label . ':(.*)$/mi', $header, $match )
                || trim( _cleanup_header_comment( $match[1] ) ) !== $expected ) { return self::failure(); }
        }
        return $source;
    }
}
