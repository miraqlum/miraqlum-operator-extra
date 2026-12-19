<?php
namespace MiraQlum\OperatorExtra;

defined( 'ABSPATH' ) || exit;

/** Native frontend storage; this class never renders website output. */
final class Code_Placement {
    private const SLOTS = array( 'header', 'body', 'footer' );
    private const LIMIT = 32768;

    private static function schema( array $properties ): array {
        return array( 'type' => 'object', 'properties' => $properties, 'required' => array_keys( $properties ), 'additionalProperties' => false );
    }

    private static function error( string $code ): \WP_Error {
        return new \WP_Error( 'mqextra_code_' . $code, __( 'The requested code placement could not be verified. Read its current state before continuing.', 'miraqlum-operator-extra' ), array( 'status' => 409 ) );
    }

    /** Match a reusable native contract, never a manufacturer or plugin version. */
    public static function providers(): array {
        if ( ! function_exists( 'wp_get_abilities' ) ) { return array(); }
        $readers = $writers = array();
        foreach ( wp_get_abilities() as $ability ) {
            $name = $ability->get_name();
            if ( str_starts_with( $name, 'miraqlum' ) ) { continue; }
            $meta = $ability->get_meta();
            if ( empty( $meta['show_in_rest'] ) ) { continue; }
            $input = $ability->get_input_schema();
            $output = $ability->get_output_schema();
            $slots = true;
            foreach ( self::SLOTS as $slot ) {
                $slots = $slots && 'string' === ( $output['properties'][$slot]['type'] ?? null );
            }
            if ( ! $slots ) { continue; }
            $annotations = $meta['annotations'] ?? array();
            $namespace = explode( '/', $name )[0];
            if ( true === ( $annotations['readonly'] ?? null ) && false === ( $annotations['destructive'] ?? null )
                && empty( $input['properties'] ) && empty( $input['required'] )
                && 'boolean' === ( $output['properties']['body_supported']['type'] ?? null )
                && 'boolean' === ( $output['properties']['testing_mode']['type'] ?? null ) ) {
                $readers[$namespace][] = $ability;
            }
            $write_slots = true;
            foreach ( self::SLOTS as $slot ) { $write_slots = $write_slots && 'string' === ( $input['properties'][$slot]['type'] ?? null ); }
            if ( false === ( $annotations['readonly'] ?? null ) && true === ( $annotations['destructive'] ?? null ) && $write_slots
                && ! array_diff( array( 'append', 'replace' ), $input['properties']['mode']['enum'] ?? array() )
                && ! array_diff( $input['required'] ?? array(), array( 'mode' ) )
                && ! array_diff( array_keys( $input['properties'] ?? array() ), array( 'mode', 'header', 'body', 'footer' ) ) ) {
                $writers[$namespace][] = $ability;
            }
        }
        $providers = array();
        foreach ( $readers as $namespace => $matches ) {
            if ( 1 !== count( $matches ) || 1 !== count( $writers[$namespace] ?? array() ) ) { continue; }
            $reader = $matches[0]; $writer = $writers[$namespace][0];
            $identity = array( $reader->get_name(), $writer->get_name(), $reader->get_input_schema(), $reader->get_output_schema(), $writer->get_input_schema(), $writer->get_output_schema() );
            $id = substr( hash( 'sha256', wp_json_encode( $identity ) ), 0, 16 );
            $providers[$id] = compact( 'reader', 'writer', 'namespace' );
        }
        return $providers;
    }

    private static function state_schema(): array {
        return self::schema( array( 'position' => array( 'type' => 'string', 'enum' => array( 'none', 'header', 'body', 'footer' ) ),
            'code' => array( 'type' => 'string', 'maxLength' => self::LIMIT ), 'enabled' => array( 'type' => 'boolean' ) ) );
    }

    public static function operations(): array {
        $providers = self::providers();
        if ( ! $providers ) { return array(); }
        $ids = array_keys( $providers );
        $target = array( 'type' => 'string', 'pattern' => '^(?:' . implode( '|', $ids ) . '):[a-z0-9][a-z0-9-]{0,63}$', 'maxLength' => 81,
            'description' => 'Current native storage identifiers: ' . implode( ', ', array_map( static fn( $id ) => $id . ' (' . $providers[$id]['namespace'] . ')', $ids ) ) . '. Append :your-unique-placement-name.' );
        $value = self::state_schema(); $output = self::schema( array( 'placement' => $target, 'value' => $value ) );
        $ops = array();
        foreach ( array( false, true ) as $write ) {
            $name = $write ? 'miraqlum-extra/update-code-placement' : 'miraqlum-extra/read-code-placement';
            $properties = array( 'placement' => $target );
            $meta = array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => ! $write, 'destructive' => $write, 'idempotent' => true ) );
            if ( $write ) {
                $properties['expected_value'] = $value; $properties['desired_value'] = $value;
                $properties['adopt_source'] = array( 'type' => 'string', 'maxLength' => self::LIMIT, 'description' => 'Empty for normal changes. For an existing unmanaged fragment, the exact unique source to replace, explicitly included in this approval.' );
                $meta['miraqlum_execution'] = array( 'version' => '7', 'operation_family' => 'wordpress_frontend_code_placement',
                    'verifier_ability' => 'miraqlum-extra/read-code-placement', 'target_input_field' => 'placement', 'verifier_target_input_field' => 'placement',
                    'desired_input_field' => 'desired_value', 'expected_input_field' => 'expected_value', 'output_value_field' => 'value', 'output_target_field' => 'placement', 'target_key_prefix' => 'wordpress_code:' );
            }
            $execute = $write ? array( self::class, 'update' ) : array( self::class, 'read' );
            $permission = static fn() => current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
            $definition = array( 'label' => $write ? __( 'Change an approved code placement', 'miraqlum-operator-extra' ) : __( 'Read a code placement', 'miraqlum-operator-extra' ),
                'description' => __( 'Uses the installed native frontend-code storage. Changes require exact approved code, placement and current state. The storage provider continues to render the result without MiraQlum.', 'miraqlum-operator-extra' ),
                'category' => 'miraqlum-extra-code', 'input_schema' => self::schema( $properties ), 'output_schema' => $output, 'meta' => $meta,
                'permission_callback' => $permission, 'execute_callback' => $execute );
            $ops[$name] = compact( 'write', 'execute', 'permission', 'definition' ) + array( 'scope' => 'frontend_code' );
        }
        $props = array( 'provider' => array( 'type' => 'string', 'enum' => $ids ) );
        $definition = array( 'label' => __( 'Inspect native code placements', 'miraqlum-operator-extra' ),
            'description' => __( 'Reads the current public frontend source from one installed native storage provider. Use it to identify an existing exact fragment, preserve unrelated code and check duplicate placements.', 'miraqlum-operator-extra' ),
            'category' => 'miraqlum-extra-code', 'input_schema' => self::schema( $props ),
            'output_schema' => self::schema( array( 'provider' => $props['provider'], 'header' => array( 'type' => 'string' ), 'body' => array( 'type' => 'string' ), 'footer' => array( 'type' => 'string' ), 'body_supported' => array( 'type' => 'boolean' ), 'fingerprint' => array( 'type' => 'string' ) ) ),
            'meta' => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ) );
        $execute = array( self::class, 'inventory' ); $permission = static fn() => current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
        $definition += array( 'execute_callback' => $execute, 'permission_callback' => $permission );
        $ops['miraqlum-extra/inspect-code-placements'] = compact( 'execute', 'permission', 'definition' ) + array( 'write' => false, 'scope' => 'frontend_code' );
        return $ops;
    }

    private static function snapshot( array $provider ) {
        $data = $provider['reader']->execute();
        if ( is_wp_error( $data ) ) { return $data; }
        if ( ! is_array( $data ) || false !== ( $data['testing_mode'] ?? null ) || ! is_bool( $data['body_supported'] ?? null ) ) { return self::error( 'unavailable' ); }
        foreach ( self::SLOTS as $slot ) {
            if ( ! is_string( $data[$slot] ?? null ) || strlen( $data[$slot] ) > 262144 ) { return self::error( 'unavailable' ); }
        }
        return $data;
    }

    public static function inventory( array $input ) {
        $provider = self::providers()[$input['provider']] ?? null;
        if ( ! $provider ) { return self::error( 'provider_changed' ); }
        $data = self::snapshot( $provider );
        if ( is_wp_error( $data ) ) { return $data; }
        return array( 'provider' => $input['provider'], 'header' => $data['header'], 'body' => $data['body'], 'footer' => $data['footer'],
            'body_supported' => $data['body_supported'], 'fingerprint' => hash( 'sha256', wp_json_encode( $data ) ) );
    }

    private static function block( string $key, array $state ): string {
        return '<!-- mq-code ' . $key . ' ' . base64_encode( wp_json_encode( $state ) ) . ' -->'
            . ( $state['enabled'] ? $state['code'] : '' ) . '<!-- /mq-code ' . $key . ' -->';
    }

    private static function locate( array $data, string $key ) {
        $found = null;
        foreach ( self::SLOTS as $slot ) {
            $pattern = '~<!-- mq-code ' . preg_quote( $key, '~' ) . ' ([A-Za-z0-9+/=]+) -->(.*?)<!-- /mq-code ' . preg_quote( $key, '~' ) . ' -->~s';
            preg_match_all( $pattern, $data[$slot], $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
            if ( substr_count( $data[$slot], '<!-- mq-code ' . $key . ' ' ) !== count( $matches ) ) { return self::error( 'unmanaged' ); }
            foreach ( $matches as $match ) {
                $state = json_decode( (string) base64_decode( $match[1][0], true ), true );
                if ( $found || ! self::valid_state( $state ) || $state['position'] !== $slot || self::block( $key, $state ) !== $match[0][0] ) { return self::error( 'unmanaged' ); }
                $found = array( 'value' => $state, 'position' => $slot, 'offset' => $match[0][1], 'source' => $match[0][0] );
            }
        }
        return $found ?? array( 'value' => array( 'position' => 'none', 'code' => '', 'enabled' => false ), 'source' => '' );
    }

    private static function valid_state( $state ): bool {
        return is_array( $state ) && 3 === count( $state ) && is_bool( $state['enabled'] ?? null ) && is_string( $state['code'] ?? null )
            && strlen( $state['code'] ) <= self::LIMIT && ! preg_match( '~<\\?(?:php|=)|<!-- /?mq-code~i', $state['code'] )
            && in_array( $state['position'] ?? null, array( 'none', 'header', 'body', 'footer' ), true )
            && ( 'none' !== $state['position'] || ( '' === $state['code'] && false === $state['enabled'] ) );
    }

    public static function read( array $input ) {
        list( $id, $key ) = explode( ':', $input['placement'], 2 );
        $provider = self::providers()[$id] ?? null;
        if ( ! $provider ) { return self::error( 'provider_changed' ); }
        $data = self::snapshot( $provider );
        if ( is_wp_error( $data ) ) { return $data; }
        $found = self::locate( $data, $key );
        return is_wp_error( $found ) ? $found : array( 'placement' => $input['placement'], 'value' => $found['value'] );
    }

    public static function update( array $input ) {
        list( $id, $key ) = explode( ':', $input['placement'], 2 );
        $provider = self::providers()[$id] ?? null;
        if ( ! $provider || ! self::valid_state( $input['expected_value'] ) || ! self::valid_state( $input['desired_value'] ) ) { return self::error( 'invalid_state' ); }
        $data = self::snapshot( $provider );
        if ( is_wp_error( $data ) ) { return $data; }
        $found = self::locate( $data, $key );
        if ( is_wp_error( $found ) ) { return $found; }
        $desired = $input['desired_value'];
        if ( $found['value'] == $desired && ( $found['source'] || '' === $input['adopt_source'] ) ) { return array( 'placement' => $input['placement'], 'value' => $desired ); }
        if ( $found['value'] != $input['expected_value'] || ( 'body' === $desired['position'] && ! $data['body_supported'] ) ) { return self::error( 'precondition' ); }
        $after = array_intersect_key( $data, array_flip( self::SLOTS ) );
        if ( $found['source'] ) {
            if ( '' !== $input['adopt_source'] ) { return self::error( 'invalid_adoption' ); }
            $after[$found['position']] = substr_replace( $after[$found['position']], '', $found['offset'], strlen( $found['source'] ) );
        } elseif ( '' !== $input['adopt_source'] ) {
            $occurrences = 0;
            foreach ( self::SLOTS as $slot ) { $occurrences += substr_count( $after[$slot], $input['adopt_source'] ); }
            if ( 1 !== $occurrences ) { return self::error( 'ambiguous_adoption' ); }
            foreach ( self::SLOTS as $slot ) { $after[$slot] = str_replace( $input['adopt_source'], '', $after[$slot] ); }
        }
        if ( 'none' !== $desired['position'] ) {
            if ( '' === $desired['code'] ) { return self::error( 'empty_code' ); }
            foreach ( self::SLOTS as $slot ) {
                if ( str_contains( $after[$slot], $desired['code'] ) ) { return self::error( 'duplicate' ); }
            }
            foreach ( self::providers() as $other_id => $other_provider ) {
                if ( $other_id === $id ) { continue; }
                $other = self::snapshot( $other_provider );
                if ( is_wp_error( $other ) ) { return self::error( 'duplicate_check_unavailable' ); }
                foreach ( self::SLOTS as $slot ) {
                    if ( str_contains( $other[$slot], $desired['code'] ) ) { return self::error( 'duplicate' ); }
                }
            }
            $after[$desired['position']] .= self::block( $key, $desired );
        }
        $current = Authority::before_effect();
        if ( is_wp_error( $current ) ) { return $current; }
        $deny_user = static function () { throw new \RuntimeException( 'mqextra_protected_user_effect' ); };
        $protect_option = static function ( $value, $name, $old = null ) {
            if ( preg_match( '~^(?:siteurl|home|admin_email|new_admin_email|users_can_register|default_role|active_plugins|active_sitewide_plugins|blogname|blogdescription|permalink_structure|rewrite_rules|.*user_roles)$|(?:password|credential|oauth|secret|authentication|security_key)~i', (string) $name ) ) {
                throw new \RuntimeException( 'mqextra_protected_configuration_effect' );
            }
            return $value;
        };
        $protect_meta = static function ( $check, $user_id, $key ) use ( $deny_user ) {
            if ( preg_match( '~(?:capabilities|user_level|application_passwords)$~', (string) $key ) ) { $deny_user(); }
            return $check;
        };
        $protect_option_action = static function ( $name ) use ( $protect_option ) { $protect_option( null, $name ); };
        add_filter( 'pre_update_option', $protect_option, PHP_INT_MAX, 3 );
        add_action( 'add_option', $protect_option_action, PHP_INT_MIN );
        add_action( 'delete_option', $protect_option_action, PHP_INT_MIN );
        add_filter( 'wp_pre_insert_user_data', $deny_user, PHP_INT_MAX );
        add_action( 'delete_user', $deny_user, PHP_INT_MIN );
        foreach ( array( 'add', 'update', 'delete' ) as $action ) { add_filter( $action . '_user_metadata', $protect_meta, PHP_INT_MAX, 3 ); }
        try {
            $ack = $provider['writer']->execute( array( 'mode' => 'replace' ) + array_diff_assoc( $after, $data ) );
        } finally {
            remove_filter( 'pre_update_option', $protect_option, PHP_INT_MAX );
            remove_action( 'add_option', $protect_option_action, PHP_INT_MIN );
            remove_action( 'delete_option', $protect_option_action, PHP_INT_MIN );
            remove_filter( 'wp_pre_insert_user_data', $deny_user, PHP_INT_MAX );
            remove_action( 'delete_user', $deny_user, PHP_INT_MIN );
            foreach ( array( 'add', 'update', 'delete' ) as $action ) { remove_filter( $action . '_user_metadata', $protect_meta, PHP_INT_MAX ); }
        }
        if ( is_wp_error( $ack ) ) { return $ack; }
        $observed = self::snapshot( $provider );
        if ( is_wp_error( $observed ) ) { return $observed; }
        foreach ( self::SLOTS as $slot ) {
            if ( $observed[$slot] !== $after[$slot] ) { return self::error( 'unverified' ); }
        }
        return array( 'placement' => $input['placement'], 'value' => $desired );
    }
}
