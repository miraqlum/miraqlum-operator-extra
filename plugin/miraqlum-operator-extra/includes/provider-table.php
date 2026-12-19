<?php
namespace MiraQlum\OperatorExtra;

defined( 'ABSPATH' ) || exit;

/** Project one unambiguous identifier from a native, version-checked settings table. */
final class Provider_Table {
    public static function available( array $profile ): bool {
        foreach ( array( 'read', 'write', 'observe' ) as $role ) {
            if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( $profile[$role] ) ) { return false; }
        }
        $read = wp_get_ability( $profile['read'] )->get_input_schema()['properties'];
        $write = wp_get_ability( $profile['write'] )->get_input_schema()['properties'];
        $status = wp_get_ability( $profile['observe'] )->get_output_schema()['properties'];
        return in_array( $profile['field'], $read['keys']['items']['enum'] ?? array(), true )
            && 'array' === ( $write['values']['properties'][$profile['field']]['type'] ?? null )
            && 'string' === ( $write['expected_hash']['type'] ?? null )
            && 'boolean' === ( $status[$profile['enabled']]['type'] ?? null ) && 'array' === ( $status[$profile['rows']]['type'] ?? null );
    }

    private static function error( string $code ): \WP_Error {
        return new \WP_Error( $code, __( 'The provider could not confirm the requested integration state. Inspect the provider before retrying.', 'miraqlum-operator-extra' ), array( 'status' => 409 ) );
    }

    private static function snapshot( array $p ) {
        if ( ! self::available( $p ) ) { return self::error( 'mqextra_table_unavailable' ); }
        $settings = wp_get_ability( $p['read'] )->execute( array( 'keys' => array( $p['field'] ) ) );
        $effective = wp_get_ability( $p['observe'] )->execute( array() );
        if ( ! is_array( $settings ) || ! is_array( $effective ) ) { return self::error( 'mqextra_table_unreadable' ); }
        $values = (array) ( $settings['values'] ?? array() );
        $rows = $values[$p['field']] ?? null;
        $observed = $effective[$p['rows']] ?? null;
        if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 || ! is_array( $observed )
            || count( $observed ) !== count( $rows ) || ! is_string( $settings['values_hash'] ?? null ) || '' === $settings['values_hash']
            || false !== ( $settings['locked']['locked_rows'] ?? null ) || array() !== ( $settings['locked']['locked_columns'] ?? null )
            || false !== ( $effective[$p['protected']]['active'] ?? null ) || true !== ( $effective[$p['enabled']] ?? null ) ) {
            return self::error( 'mqextra_table_locked_ambiguous_or_output_disabled' );
        }
        $id = '';
        if ( $rows ) {
            $id = $rows[0][$p['id']] ?? null;
            if ( ! is_string( $id ) || ! preg_match( '~\A' . $p['id_pattern'] . '\z~', $id ) || $id !== ( $observed[0][$p['id']] ?? null ) ) {
                return self::error( 'mqextra_table_projection_mismatch' );
            }
        }
        return array( 'id' => $id, 'rows' => $rows, 'hash' => $settings['values_hash'], 'placement' => $effective['placement'] ?? null );
    }

    public static function run( array $p, array $input, bool $write ) {
        $before = self::snapshot( $p );
        if ( is_wp_error( $before ) ) { return $before; }
        $state = array( 'identifier' => $before['id'], 'placement' => '' === $before['id'] ? 'none' : 'provider' );
        $result = array( 'integration' => $p['target'], 'value' => $state );
        if ( ! $write ) { return $result; }
        foreach ( array( 'expected_value', 'desired_value' ) as $field ) {
            $v = $input[$field] ?? null;
            if ( ! is_array( $v ) || ! is_string( $v['identifier'] ?? null ) || count( $v ) !== 2
                || ( '' === $v['identifier'] ? 'none' !== ( $v['placement'] ?? null )
                    : ( 'provider' !== ( $v['placement'] ?? null ) || ! preg_match( '~\A' . $p['id_pattern'] . '\z~', $v['identifier'] ) ) ) ) {
                return self::error( 'mqextra_table_invalid_input' );
            }
        }
        $new = $input['desired_value']['identifier'];
        if ( $before['id'] === $new ) { return $result; }
        if ( $before['id'] !== $input['expected_value']['identifier'] ) { return self::error( 'mqextra_table_stale' ); }
        $next = $before['rows'];
        if ( '' === $new ) {
            // Removing an ID must not discard a configured environment, domain or custom path.
            foreach ( $next[0] as $key => $value ) {
                if ( $key !== $p['id'] && '' !== $value && '0' !== $value ) { return self::error( 'mqextra_table_row_has_settings' ); }
            }
            $next = array();
        } else {
            $next[0][$p['id']] = $new;
        }
        $grant = Authority::before_effect();
        if ( is_wp_error( $grant ) ) { return $grant; }
        $ack = wp_get_ability( $p['write'] )->execute( array( 'values' => array( $p['field'] => $next ), 'expected_hash' => $before['hash'] ) );
        if ( ! is_array( $ack ) || true !== ( $ack['saved'] ?? null ) || ! isset( $ack['errors'] ) || (array) $ack['errors'] ) { return self::error( 'mqextra_table_provider_refused' ); }
        $after = self::snapshot( $p );
        if ( is_wp_error( $after ) || $new !== $after['id'] || $before['placement'] !== $after['placement'] ) { return self::error( 'mqextra_table_unverified' ); }
        foreach ( $after['rows'][0] ?? array() as $key => $value ) {
            if ( $key !== $p['id'] && $value !== ( $before['rows'][0][$key] ?? '' ) ) { return self::error( 'mqextra_table_collateral_change' ); }
        }
        if ( $before['rows'] && $after['rows'] && array_diff_key( $before['rows'][0], $after['rows'][0] ) ) { return self::error( 'mqextra_table_collateral_change' ); }
        return array( 'integration' => $p['target'], 'value' => $input['desired_value'] );
    }
}
