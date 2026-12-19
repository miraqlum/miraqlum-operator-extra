<?php
namespace MiraQlum\OperatorExtra;

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/provider-table.php';

final class Integrations {
    private const SECTIONS = array( 'header', 'body', 'footer' );

    private static function profile(): array {
        static $profile;
        if ( null === $profile ) {
            $profile = json_decode( file_get_contents( __DIR__ . '/placement-provider.json' ), true, 12, JSON_THROW_ON_ERROR );
        }
        return $profile;
    }

    private static function providers(): array {
        $profile = self::profile();
        if ( ! function_exists( 'wp_has_ability' ) || ! wp_has_ability( $profile['read'] ) || ! wp_has_ability( $profile['update'] ) ) {
            return array();
        }
        $reader = wp_get_ability( $profile['read'] );
        $writer = wp_get_ability( $profile['update'] );
        $read = $reader->get_output_schema()['properties'] ?? array();
        $input = $writer->get_input_schema()['properties'] ?? array();
        $out = $writer->get_output_schema()['properties'] ?? array();
        foreach ( self::SECTIONS as $section ) {
            if ( 'string' !== ( $read[$section]['type'] ?? null ) || 'string' !== ( $input[$section]['type'] ?? null ) || 'string' !== ( $out[$section]['type'] ?? null ) ) {
                return array();
            }
        }
        if ( 'boolean' !== ( $read['testing_mode']['type'] ?? null ) || 'boolean' !== ( $read['body_supported']['type'] ?? null )
            || array_diff( array( 'append', 'replace' ), $input['mode']['enum'] ?? array() ) ) {
            return array();
        }
        return array( $reader, $writer );
    }

    public static function operations(): array {
        $p = self::profile();
        $targets = self::providers() ? array_keys( $p['tags'] ) : array();
        $placements = array( 'none', 'header', 'body', 'footer' );
        if ( Provider_Table::available( $p['table'] ) ) { $targets[] = $p['table']['target']; $placements[] = 'provider'; }
        if ( ! $targets ) { return array(); }
        $target = array( 'type' => 'string', 'enum' => $targets );
        $state = self::object_schema( array(
            'placement' => array( 'type' => 'string', 'enum' => $placements ),
            'identifier' => array( 'type' => 'string', 'maxLength' => 160, 'pattern' => '^[A-Za-z0-9_-]*$' ),
        ) );
        $output = self::object_schema( array( 'integration' => $target, 'value' => $state ) );
        $ops = array();
        foreach ( array( false, true ) as $write ) {
            $name = $write ? 'miraqlum-extra/update-integration' : 'miraqlum-extra/read-integration';
            $props = array( 'integration' => $target );
            $meta = array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => ! $write, 'destructive' => $write, 'idempotent' => true ) );
            if ( $write ) {
                $props['expected_value'] = $state;
                $props['desired_value'] = $state;
                $meta['miraqlum_execution'] = array(
                    'version' => '6', 'operation_family' => 'wordpress_marketing_integration',
                    'verifier_ability' => 'miraqlum-extra/read-integration', 'target_input_field' => 'integration',
                    'verifier_target_input_field' => 'integration', 'desired_input_field' => 'desired_value',
                    'expected_input_field' => 'expected_value', 'output_value_field' => 'value',
                    'output_target_field' => 'integration', 'target_key_prefix' => 'wordpress_integration:',
                );
            }
            $execute = $write ? array( self::class, 'update' ) : array( self::class, 'read' );
            $permission = static function () { return current_user_can( 'unfiltered_html' ) && current_user_can( 'manage_options' ); };
            $definition = array(
                'label' => $write ? __( 'Update a marketing integration', 'miraqlum-operator-extra' ) : __( 'Read a marketing integration', 'miraqlum-operator-extra' ),
                'description' => $write
                    ? __( 'Change one supported marketing integration using its public identifier and expected current state. Review consent requirements before enabling a widget or container.', 'miraqlum-operator-extra' )
                    : __( 'Read the placement and public identifier of one supported integration.', 'miraqlum-operator-extra' ),
                'category' => 'miraqlum-extra-integrations', 'input_schema' => self::object_schema( $props ),
                'output_schema' => $output, 'permission_callback' => $permission, 'execute_callback' => $execute, 'meta' => $meta,
            );
            $ops[$name] = compact( 'write', 'execute', 'permission', 'definition' ) + array( 'scope' => 'integrations' );
        }
        return $ops;
    }

    private static function object_schema( array $properties ): array {
        return array( 'type' => 'object', 'properties' => $properties, 'required' => array_keys( $properties ), 'additionalProperties' => false );
    }

    private static function problem( string $code ): \WP_Error {
        return new \WP_Error( $code, __( 'The provider could not confirm the requested integration state. Inspect the provider before retrying.', 'miraqlum-operator-extra' ), array( 'status' => 409 ) );
    }

    private static function snapshot( $reader ) {
        // WP_Ability::execute enforces the installed provider's own permission callback.
        $data = $reader->execute();
        if ( is_wp_error( $data ) ) { return $data; }
        if ( ! is_array( $data ) || false !== ( $data['testing_mode'] ?? null ) || ! is_bool( $data['body_supported'] ?? null ) ) {
            return self::problem( 'mqextra_placement_unavailable' );
        }
        foreach ( self::SECTIONS as $section ) {
            if ( ! is_string( $data[$section] ?? null ) ) { return self::problem( 'mqextra_placement_unreadable' ); }
        }
        return $data;
    }

    private static function inspect( array $data, array $recipe ) {
        $state = array( 'placement' => 'none', 'identifier' => '' );
        $pattern = '~' . str_replace( preg_quote( '{id}', '~' ), '(' . $recipe['id_pattern'] . ')', preg_quote( $recipe['template'], '~' ) ) . '~';
        foreach ( self::SECTIONS as $section ) {
            $count = substr_count( strtolower( $data[$section] ), strtolower( $recipe['signature'] ) );
            if ( ! $count ) { continue; }
            if ( 1 !== $count || 'none' !== $state['placement'] || ! in_array( $section, $recipe['placements'], true )
                || ! preg_match( $pattern, $data[$section], $match ) ) {
                return self::problem( 'mqextra_unmanaged_or_duplicate_integration' );
            }
            $state = array( 'placement' => $section, 'identifier' => $match[1] );
        }
        return $state;
    }

    // Older sites may already run the integration from a separate provider-owned
    // snippet. Inspect native records locally. No snippet contents leave the site.
    private static function check_active_snippets( array $recipe ) {
        $profile = self::profile();
        if ( ! wp_has_ability( $profile['list_snippets'] ) ) { return self::problem( 'mqextra_placement_unreadable' ); }
        $items = wp_get_ability( $profile['list_snippets'] )->execute( array( 'status' => 'active' ) );
        if ( ! is_array( $items ) ) { return self::problem( 'mqextra_placement_unreadable' ); }
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) || empty( $item['id'] ) || ! wp_has_ability( $profile['read_snippet'] ) ) {
                return self::problem( 'mqextra_placement_unreadable' );
            }
            $record = wp_get_ability( $profile['read_snippet'] )->execute( array( 'id' => $item['id'] ) );
            if ( ! is_array( $record ) || ! is_string( $record['code'] ?? null ) ) { return self::problem( 'mqextra_placement_unreadable' ); }
            if ( false !== stripos( $record['code'], $recipe['signature'] ) ) {
                return self::problem( 'mqextra_unmanaged_or_duplicate_integration' );
            }
        }
        return true;
    }

    private static function state_allowed( array $recipe, $state ): bool {
        if ( ! is_array( $state ) || 2 !== count( $state ) || ! isset( $state['placement'], $state['identifier'] ) || ! is_string( $state['identifier'] ) ) { return false; }
        if ( 'none' === $state['placement'] ) { return '' === $state['identifier']; }
        return in_array( $state['placement'], $recipe['placements'], true ) && 1 === preg_match( '~\A' . $recipe['id_pattern'] . '\z~', $state['identifier'] );
    }

    public static function read( array $input ) {
        $table = self::profile()['table'];
        if ( $table['target'] === ( $input['integration'] ?? null ) ) { return Provider_Table::run( $table, $input, false ); }
        $providers = self::providers();
        $recipe = self::profile()['tags'][$input['integration'] ?? ''] ?? null;
        if ( ! $providers || ! $recipe ) { return self::problem( 'mqextra_placement_unavailable' ); }
        $data = self::snapshot( $providers[0] );
        if ( is_wp_error( $data ) ) { return $data; }
        $value = self::inspect( $data, $recipe );
        if ( is_wp_error( $value ) ) { return $value; }
        $unique = self::check_active_snippets( $recipe );
        return is_wp_error( $unique ) ? $unique : array( 'integration' => $input['integration'], 'value' => $value );
    }

    public static function update( array $input ) {
        $table = self::profile()['table'];
        if ( $table['target'] === ( $input['integration'] ?? null ) ) { return Provider_Table::run( $table, $input, true ); }
        $providers = self::providers();
        $recipe = self::profile()['tags'][$input['integration'] ?? ''] ?? null;
        $expected = $input['expected_value'] ?? null;
        $desired = $input['desired_value'] ?? null;
        if ( ! $providers || ! $recipe || ! self::state_allowed( $recipe, $expected ) || ! self::state_allowed( $recipe, $desired ) ) {
            return self::problem( 'mqextra_invalid_placement' );
        }
        list( $reader, $writer ) = $providers;
        $data = self::snapshot( $reader );
        if ( is_wp_error( $data ) ) { return $data; }
        $current = self::inspect( $data, $recipe );
        if ( is_wp_error( $current ) ) { return $current; }
        if ( 'none' !== $desired['placement'] ) {
            $unique = self::check_active_snippets( $recipe );
            if ( is_wp_error( $unique ) ) { return $unique; }
        }
        $result = array( 'integration' => $input['integration'], 'value' => $desired );
        if ( $current['placement'] === $desired['placement'] && $current['identifier'] === $desired['identifier'] ) { return $result; }
        if ( $current['placement'] !== $expected['placement'] || $current['identifier'] !== $expected['identifier']
            || ( 'body' === $desired['placement'] && ! $data['body_supported'] ) ) {
            return self::problem( 'mqextra_placement_precondition' );
        }
        $after = array_intersect_key( $data, array_flip( self::SECTIONS ) );
        $from = $current['placement'];
        $to = $desired['placement'];
        $old = str_replace( '{id}', $current['identifier'], $recipe['template'] );
        $new = str_replace( '{id}', $desired['identifier'], $recipe['template'] );
        if ( 'none' !== $from ) {
            $after[$from] = str_replace( $old, $from === $to ? $new : '', $after[$from] );
        }
        if ( 'none' !== $to && $from !== $to ) {
            $after[$to] .= ( '' !== $after[$to] ? "\n" : '' ) . $new;
        }
        // Native append preserves a simultaneous addition. A whitespace-only section
        // needs the exact replacement because this provider trims before appending.
        $request = array( 'mode' => 'replace' ) + array_diff_assoc( $after, $data );
        if ( 'none' === $from && ( '' === $data[$to] || '' !== trim( $data[$to] ) ) ) {
            $request = array( 'mode' => 'append', $to => $new );
        }
        $grant = Authority::before_effect();
        if ( is_wp_error( $grant ) ) { return $grant; }
        $ack = $writer->execute( $request );
        if ( is_wp_error( $ack ) ) { return $ack; }
        $observed = self::snapshot( $reader );
        if ( is_wp_error( $observed ) ) { return $observed; }
        foreach ( self::SECTIONS as $section ) {
            if ( $observed[$section] !== $after[$section] ) { return self::problem( 'mqextra_placement_unverified' ); }
        }
        return $result;
    }
}
