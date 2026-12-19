<?php
namespace MiraQlum\OperatorExtra;

defined( 'ABSPATH' ) || exit;

final class Updater {
    public const ROOT = 'https://github.com/miraqlum/miraqlum-operator-extra';
    private const FEED = 'https://raw.githubusercontent.com/miraqlum/miraqlum-operator-extra/main/stable.json';
    private const SLUG = 'miraqlum-operator-extra';
    private const FEED_CACHE = 'mqextra_github_release_v1';

    public static function register_hooks(): void {
        add_filter( 'update_plugins_github.com', array( self::class, 'offer' ), 10, 3 );
        add_filter( 'upgrader_pre_download', array( self::class, 'download' ), 20, 4 );
        add_filter( 'upgrader_source_selection', array( self::class, 'check_source' ), 20, 4 );
    }

    private static function release() {
        $cache = get_site_transient( self::FEED_CACHE );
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
        $release = array_intersect_key( $data, array_flip( array( 'slug', 'version', 'package', 'sha256', 'bytes' ) ) );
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

    private static function failure(): \WP_Error {
        return new \WP_Error( 'mqextra_package_unverified', __( 'The Extra update package could not be verified.', 'miraqlum-operator-extra' ) );
    }

    public static function offer( $previous, array $plugin, string $file ) {
        if ( plugin_basename( PLUGIN_FILE ) !== $file || ( $plugin['UpdateURI'] ?? null ) !== self::ROOT ) { return $previous; }
        $release = self::release();
        if ( ! $release ) { return false; }
        return array( 'id' => self::ROOT, 'slug' => self::SLUG, 'version' => $release['version'], 'package' => $release['package'], 'url' => self::ROOT );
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
