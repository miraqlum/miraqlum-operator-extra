<?php
namespace MiraQlum\OperatorExtra;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Fresh, byte-exact transitions for this Connector's local lifecycle options. */
final class Local_State {
    public static function read( string $name ): array|\WP_Error {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ), ARRAY_A );
        if ( $wpdb->last_error ) { return self::failure(); }
        $raw = is_array( $row ) ? (string) $row['option_value'] : null;
        $value = null === $raw ? array() : maybe_unserialize( $raw );
        return array( 'raw' => $raw, 'value' => is_array( $value ) ? $value : array() );
    }

    public static function value( string $name ): array {
        $snapshot = self::read( $name );
        return is_wp_error( $snapshot ) ? array() : $snapshot['value'];
    }

    /** A stale writer never overwrites a newer value, even under a stale object cache. */
    public static function write( string $name, array $expected, array $value ): bool {
        global $wpdb;
        $raw = maybe_serialize( $value );
        if ( null === $expected['raw'] ) {
            $changed = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $raw ) );
        } else {
            // HEX compares serialized bytes, independent of the database collation.
            $changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s, autoload = 'no' WHERE option_name = %s AND HEX(option_value) = HEX(%s)", $raw, $name, $expected['raw'] ) );
        }
        self::invalidate( $name );
        return 1 === $changed;
    }

    public static function remove( string $name, array $expected ): bool {
        global $wpdb;
        if ( null === $expected['raw'] ) { return true; }
        $changed = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND HEX(option_value) = HEX(%s)", $name, $expected['raw'] ) );
        self::invalidate( $name );
        return 1 === $changed;
    }

    private static function invalidate( string $name ): void {
        wp_cache_delete( $name, 'options' );
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'notoptions', 'options' );
    }

    public static function failure(): \WP_Error {
        return new \WP_Error( 'mqextra_local_state_changed', __( 'The local connection state changed or could not be saved. Read the current Connection status and retry the intended action.', 'miraqlum-operator-extra' ), array( 'status' => 409 ) );
    }
}
