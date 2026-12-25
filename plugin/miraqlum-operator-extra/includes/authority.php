<?php
namespace MiraQlum\OperatorExtra;

defined( 'ABSPATH' ) || exit;

final class Authority {
    private const GRANT = 'mqextra_grant';
    private const PREFIX = 'mqextra_op_';
    private static ?array $frame = null;

    public static function error( string $code, int $status = 403 ): \WP_Error {
        $messages = array(
            'local_admin_required' => __( 'Only a local WordPress administrator can change Extra permissions.', 'miraqlum-operator-extra' ),
            'base_connection_required' => __( 'Extra needs the existing Operator connection on this WordPress site. Review its current connection status.', 'miraqlum-operator-extra' ),
            'scope_invalid' => __( 'Choose at least one task for your AI.', 'miraqlum-operator-extra' ),
            'sync_unconfirmed' => __( 'Your choices are saved on this site. Save again to check whether they are ready to use.', 'miraqlum-operator-extra' ),
            'invalid_claim' => __( 'This Extra connection request is expired, already used or does not match this site. Start a fresh request in the Extra settings.', 'miraqlum-operator-extra' ),
            'authentication_failed' => __( 'The Extra request could not be authenticated. Inspect the Extra connection before retrying; this does not establish a problem with the base connection.', 'miraqlum-operator-extra' ),
            'binding_mismatch' => __( 'This Extra request does not match the current site, version or local permission. Read the current Extra status and prepare a fresh plan.', 'miraqlum-operator-extra' ),
            'connection_inactive' => __( 'The local Operator connection used by Extra is no longer active. Review its local status.', 'miraqlum-operator-extra' ),
            'grant_not_current' => __( 'The local Extra permission changed. No further Extra step may start with the previous permission.', 'miraqlum-operator-extra' ),
            'effect_not_delegated' => __( 'This operation is outside the available, locally granted Extra permissions. Inspect the current capabilities; reinstalling Extra does not grant permission.', 'miraqlum-operator-extra' ),
            'native_permission_required' => __( 'The WordPress user who granted Extra access does not have the native permission required for this operation.', 'miraqlum-operator-extra' ),
            'verify_first' => __( 'This operation was already dispatched. Read its native result before attempting another write.', 'miraqlum-operator-extra' ),
            'native_outcome_requires_readback' => __( 'The native operation did not return a conclusive result. Read the current WordPress state before deciding how to continue.', 'miraqlum-operator-extra' ),
        );
        return new \WP_Error( 'mqextra_' . $code, $messages[$code] ?? __( 'Extra could not admit this request. Inspect the current capability, input and local permissions.', 'miraqlum-operator-extra' ), array( 'status' => $status ) );
    }

    public static function register_hooks(): void {
        add_action( 'rest_api_init', static function () {
            register_rest_route( 'miraqlum-extra/v1', '/authority/claim', array(
                'methods' => 'POST', 'permission_callback' => '__return_true',
                'callback' => array( self::class, 'claim' ),
            ) );
            register_rest_route( 'miraqlum-extra/v1', '/authority/request', array(
                'methods' => 'POST', 'permission_callback' => array( self::class, 'authenticate' ),
                'callback' => array( self::class, 'dispatch' ),
            ) );
        } );
    }

    /** Other Connector profiles and renamed active installations are protected as well. */
    public static function protected_plugin( string $file ): bool {
        $base = 'MiraQlum\\Operator\\PLUGIN_FILE';
        return plugin_basename( PLUGIN_FILE ) === $file
            || ( defined( $base ) && plugin_basename( constant( $base ) ) === $file )
            || preg_match( '#^miraqlum-(?:operator(?:-extra)?|wp-connector|wordpress-operator)(?:/|$)#D', $file );
    }

    public static function base(): array {
        if ( ! defined( 'MiraQlum\\Operator\\OPTION_CONNECTION' ) || ! defined( 'MiraQlum\\Operator\\CHANNEL' )
            || ! defined( 'MiraQlum\\Operator\\PLUGIN_FILE' ) || ! defined( 'MiraQlum\\Operator\\GATEWAY_URL' ) ) { return array(); }
        $active = Local_State::value( 'active_plugins' );
        if ( ! in_array( plugin_basename( PLUGIN_FILE ), $active, true )
            || ! in_array( plugin_basename( \MiraQlum\Operator\PLUGIN_FILE ), $active, true ) ) { return array(); }
        $connection = Local_State::value( \MiraQlum\Operator\OPTION_CONNECTION );
        // Consume only the binding and active-state fields, never authenticate with the base credential.
        $state = Local_State::value( \MiraQlum\Operator\OPTION_CONNECTION . '_authority_v1' );
        if ( empty( $state['active'] ) || empty( $connection['site_id'] ) || 'connected' !== ( $connection['status'] ?? '' )
            || ( $connection['authority_generation'] ?? '' ) !== ( $state['generation'] ?? null )
            || get_current_blog_id() !== (int) ( $state['blog_id'] ?? 0 )
            || home_url( '/' ) !== ( $state['site_url'] ?? '' ) || \MiraQlum\Operator\CHANNEL !== ( $state['channel'] ?? '' ) ) { return array(); }
        return array( 'site_id' => $connection['site_id'], 'channel' => \MiraQlum\Operator\CHANNEL, 'site_url' => home_url( '/' ),
            'blog_id' => get_current_blog_id(), 'base_key' => $state['site_key'], 'base_generation' => $state['generation'],
            'gateway' => \MiraQlum\Operator\GATEWAY_URL );
    }

    public static function operations(): array {
        return ( new Maintenance() )->operations() + Integrations::operations() + Code_Placement::operations();
    }

    public static function scopes(): array {
        // A provider determines which tasks can run, independently of the administrator's choices.
        return array( 'maintenance', 'integrations', 'frontend_code' );
    }

    private static function consent_binding( array $scopes ): array|\WP_Error {
        if ( ! current_user_can( 'manage_options' ) || is_multisite() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return self::error( 'local_admin_required' ); }
        $binding = self::base();
        if ( ! $binding ) { return self::error( 'base_connection_required' ); }
        if ( ! $scopes || array_diff( $scopes, self::scopes() ) ) { return self::error( 'scope_invalid' ); }
        return $binding;
    }

    public static function consent( array $scopes ): array|\WP_Error {
        $binding = self::consent_binding( $scopes );
        if ( is_wp_error( $binding ) ) { return $binding; }
        $before = Local_State::read( self::GRANT );
        if ( is_wp_error( $before ) ) { return $before; }
        return self::issue_claim( $scopes, $binding, $before );
    }

    private static function issue_claim( array $scopes, array $binding, array $before, bool $reuse = false ): array|\WP_Error {
        $claim = bin2hex( random_bytes( 32 ) );
        $state = $reuse ? $before['value'] : $binding + array( 'generation' => wp_generate_uuid4(), 'site_key' => $before['value']['site_key'] ?? wp_generate_uuid4(),
            'actor_id' => get_current_user_id(), 'version' => VERSION, 'scopes' => array_values( array_unique( $scopes ) ),
            'active' => false );
        $state['claim_hash'] = hash( 'sha256', $claim );
        $state['expires'] = time() + 600;
        $state['sync_state'] = 'pending';
        $state['sync_attempt'] = wp_generate_uuid4();
        $state['sync_checked_at'] = time();
        if ( ! Local_State::write( self::GRANT, $before, $state ) ) { return Local_State::failure(); }
        return array( 'claim' => $claim, 'site_id' => $state['site_id'], 'gateway' => $binding['gateway'],
            'generation' => $state['generation'], 'sync_attempt' => $state['sync_attempt'] );
    }

    private static function sync_request( array $binding, array $payload, int $timeout = 25 ): array {
        $response = wp_remote_post( rtrim( $binding['gateway'], '/' ) . '/extra/local-connect', array(
            'headers' => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
            'body' => wp_json_encode( $payload ), 'timeout' => $timeout, 'redirection' => 0, 'limit_response_size' => 4096,
        ) );
        if ( is_wp_error( $response ) ) { return array( 0, array() ); }
        $data = json_decode( wp_remote_retrieve_body( $response ), true );
        return array( (int) wp_remote_retrieve_response_code( $response ), is_array( $data ) ? $data : array() );
    }

    private static function probe( array $s, int $timeout ): array {
        $time = (string) time();
        $proof = hash_hmac( 'sha256', implode( "\n", array( 'mqextra-local-status-v1', $s['site_id'], $s['generation'], $time ) ), $s['secret'] );
        return self::sync_request( $s, array( 'site_id' => $s['site_id'], 'generation' => $s['generation'], 'time' => $time, 'proof' => $proof ), $timeout );
    }

    private static function confirmed_state( array $response, array $s ): string {
        list( $http, $data ) = $response;
        $verified = ! empty( $s['active'] ) && 200 === $http && true === ( $data['ok'] ?? false ) && $s['generation'] === ( $data['generation'] ?? '' );
        $states = array( 'pending' => 'saved', 'active' => 'ready' );
        return $verified && is_string( $data['state'] ?? null ) ? ( $states[ $data['state'] ] ?? 'error' ) : 'error';
    }

    private static function sync_result( array $response, array $attempt ): bool|\WP_Error {
        $snapshot = Local_State::read( self::GRANT );
        if ( is_wp_error( $snapshot ) ) { return $snapshot; }
        $s = $snapshot['value'];
        if ( $attempt['sync_attempt'] !== ( $s['sync_attempt'] ?? '' ) || ! self::matches_base( $s ) ) { return Local_State::failure(); }
        $s['sync_state'] = self::confirmed_state( $response, $s );
        $s['sync_checked_at'] = time();
        unset( $s['sync_attempt'] );
        if ( ! Local_State::write( self::GRANT, $snapshot, $s ) ) { return Local_State::failure(); }
        return 'error' === $s['sync_state'] ? self::error( 'sync_unconfirmed', 503 ) : true;
    }

    /** Called only by the local settings form after its WordPress nonce check. */
    public static function save_permissions( array $scopes ): bool|\WP_Error {
        $binding = self::consent_binding( $scopes );
        if ( is_wp_error( $binding ) ) { return $binding; }
        $before = Local_State::read( self::GRANT );
        if ( is_wp_error( $before ) ) { return $before; }
        $s = $before['value'];
        $same = $s && self::matches_base( $s ) && (int) $s['actor_id'] === get_current_user_id()
            && ! array_diff( $scopes, $s['scopes'] ) && ! array_diff( $s['scopes'], $scopes );
        if ( $same && ! empty( $s['active'] ) ) {
            $s['sync_attempt'] = wp_generate_uuid4();
            $s['sync_state'] = 'pending';
            $s['sync_checked_at'] = time();
            if ( ! Local_State::write( self::GRANT, $before, $s ) ) { return Local_State::failure(); }
            $response = self::probe( $s, 15 );
            if ( 403 !== $response[0] || 'extra_status_unverified' !== ( $response[1]['error'] ?? null ) ) {
                return self::sync_result( $response, $s );
            }
            // The same administrator can re-offer this generation if the prior claim never reached storage.
            $before = array( 'value' => $s, 'raw' => maybe_serialize( $s ) );
        }
        $issued = self::issue_claim( $scopes, $binding, $before, $same );
        if ( is_wp_error( $issued ) ) { return $issued; }
        $response = self::sync_request( $binding, array( 'site_id' => $issued['site_id'], 'claim' => $issued['claim'] ) );
        return self::sync_result( $response, $issued );
    }

    public static function revoke(): bool|\WP_Error {
        $before = Local_State::read( self::GRANT );
        if ( is_wp_error( $before ) ) { return $before; }
        if ( Local_State::remove( self::GRANT, $before ) ) { return true; }
        // A claim may have consumed the pending token while the administrator was revoking it.
        $now = Local_State::read( self::GRANT );
        if ( ! is_wp_error( $now ) && isset( $before['value']['generation'] )
            && ( $now['value']['generation'] ?? '' ) === $before['value']['generation']
            && Local_State::remove( self::GRANT, $now ) ) { return true; }
        return Local_State::failure();
    }

    public static function status(): array {
        $s = Local_State::value( self::GRANT );
        if ( ! $s ) { return array(); }
        $s['sync_state'] = $s['sync_state'] ?? 'pending';
        if ( ! self::matches_base( $s ) ) { $s['active'] = false; $s['sync_state'] = 'inactive'; }
        $status = array_intersect_key( $s, array_flip( array( 'active', 'site_id', 'site_key', 'generation', 'channel', 'version', 'scopes', 'sync_state' ) ) );
        if ( in_array( 'frontend_code', $s['scopes'] ?? array(), true ) ) {
            $count = count( Code_Placement::providers() );
            $status['code_placement'] = array( 'state' => $count ? 'native_provider_available' : 'native_provider_required', 'provider_count' => $count );
        }
        $status['installed_version'] = VERSION;
        return $status;
    }

    /** The settings screen checks the saved permission without starting a new claim. */
    public static function refresh_status(): array {
        if ( ! current_user_can( 'manage_options' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return self::status(); }
        $snapshot = Local_State::read( self::GRANT );
        $s = is_wp_error( $snapshot ) ? array() : $snapshot['value'];
        if ( ! empty( $s['active'] ) && ! empty( $s['secret'] ) && self::matches_base( $s )
            && (int) ( $s['sync_checked_at'] ?? 0 ) <= time() - 30 ) {
            $s['sync_checked_at'] = time();
            if ( Local_State::write( self::GRANT, $snapshot, $s ) ) {
                $expected = array( 'raw' => maybe_serialize( $s ) );
                $s['sync_state'] = self::confirmed_state( self::probe( $s, 5 ), $s );
                Local_State::write( self::GRANT, $expected, $s );
            }
        }
        return self::status();
    }

    /** A saved permission survives later 1.x updates; a newer or unknown version does not count. */
    private static function supported_version( mixed $version ): bool {
        return in_array( $version, array( VERSION, '0.1.2', '0.1.1' ), true )
            || ( is_string( $version ) && preg_match( '/^1(?:\.\d+){2}$/D', $version )
                && version_compare( $version, '1.1.2', '>=' ) && version_compare( $version, VERSION, '<' ) );
    }

    private static function matches_base( array $state ): bool {
        $base = self::base();
        if ( ! $base || ! self::supported_version( $state['version'] ?? '' ) ) { return false; }
        foreach ( $base as $key => $value ) { if ( $value !== ( $state[$key] ?? null ) ) { return false; } }
        $actor = get_userdata( (int) ( $state['actor_id'] ?? 0 ) );
        return $actor && user_can( $actor, 'manage_options' );
    }

    public static function claim( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $input = $request->get_json_params();
        if ( ! is_array( $input ) || ! is_string( $input['claim'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $input['claim'] ) ) { return self::error( 'invalid_claim' ); }
        $before = Local_State::read( self::GRANT );
        if ( is_wp_error( $before ) ) { return $before; }
        $s = $before['value'];
        if ( empty( $s['claim_hash'] ) || time() >= $s['expires']
            || ! hash_equals( $s['claim_hash'], hash( 'sha256', $input['claim'] ) )
            || $s['site_id'] !== ( $input['site_id'] ?? null ) || $s['channel'] !== ( $input['channel'] ?? null )
            || ! self::matches_base( $s ) ) { return self::error( 'invalid_claim' ); }
        unset( $s['expires'], $s['claim_hash'] );
        $s['secret'] = $s['secret'] ?? bin2hex( random_bytes( 32 ) );
        $s['active'] = true;
        if ( ! Local_State::write( self::GRANT, $before, $s ) ) { return Local_State::failure(); }
        $credential = array_intersect_key( $s, array_flip( array( 'site_id', 'channel', 'site_key', 'generation', 'secret', 'version' ) ) );
        $credential += array( 'kind' => 'connector_extra_authority_v1', 'endpoint' => rest_url( 'miraqlum-extra/v1/authority/request' ) );
        return new \WP_REST_Response( array( 'authority' => $credential, 'scopes' => $s['scopes'] ), 200, array( 'Cache-Control' => 'no-store' ) );
    }

    private static function authenticated( \WP_REST_Request $req ): array|\WP_Error {
        $s = Local_State::value( self::GRANT );
        $time = (string) $req->get_header( 'x-miraqlum-time' );
        $wire = $req->get_body();
        if ( empty( $s['active'] ) || empty( $s['secret'] ) || strlen( $wire ) > 1048576 || ! ctype_digit( $time ) || abs( time() - (int) $time ) > 300
            || ! hash_equals( hash_hmac( 'sha256', $time . "\n" . $wire, $s['secret'] ), (string) $req->get_header( 'x-miraqlum-signature' ) ) ) { return self::error( 'authentication_failed', 401 ); }
        $e = json_decode( $wire, true );
        if ( ! is_array( $e ) || array_diff( array_keys( $e ), array( 'generation', 'site_key', 'site_id', 'version', 'channel', 'method', 'route', 'query', 'body', 'operation_id' ) ) ) { return self::error( 'invalid_envelope', 400 ); }
        foreach ( array( 'generation', 'site_key', 'site_id', 'version', 'channel' ) as $key ) {
            if ( $s[$key] !== ( $e[$key] ?? null ) ) { return self::error( 'binding_mismatch' ); }
        }
        if ( ! self::matches_base( $s ) ) { return self::error( 'connection_inactive' ); }
        return array( $s, $e );
    }

    public static function authenticate( \WP_REST_Request $req ): bool|\WP_Error {
        $auth = self::authenticated( $req );
        return is_wp_error( $auth ) ? $auth : true;
    }

    /** Recheck whenever a native transition may apply another distinct write. */
    public static function before_effect(): bool|\WP_Error {
        $s = Local_State::value( self::GRANT );
        if ( ! self::$frame || empty( $s['active'] ) || ( $s['generation'] ?? '' ) !== self::$frame['generation']
            || get_current_user_id() !== (int) $s['actor_id'] || ! self::matches_base( $s )
            || ! in_array( self::$frame['scope'], $s['scopes'], true ) ) { return self::error( 'grant_not_current' ); }
        return true;
    }

    public static function dispatch( \WP_REST_Request $req ): mixed {
        $auth = self::authenticated( $req );
        if ( is_wp_error( $auth ) ) { return $auth; }
        list( $s, $e ) = $auth;
        if ( ! is_string( $e['route'] ?? null ) || ! is_string( $e['method'] ?? null ) ) { return self::error( 'invalid_envelope', 400 ); }
        if ( 'GET' === $e['method'] && '/miraqlum-extra/v1/status' === $e['route'] ) { return self::status(); }
        $prior = get_current_user_id();
        try {
            wp_set_current_user( (int) $s['actor_id'] );
            if ( 'POST' === $e['method'] && '/miraqlum-extra/v1/maintenance/close-legacy-refusal' === $e['route'] ) {
                return self::close_legacy_refusal( $s, $e );
            }
            $reason = null;
            $result = self::run( $s, $e, $reason );
            if ( $result instanceof \WP_HTTP_Response && $result->get_status() >= 400 ) {
                $body = $result->get_data();
                if ( is_array( $body['data'] ?? null ) ) {
                    unset( $body['data']['mqextra_phase'], $body['data']['mqextra_reason'] );
                    $result->set_data( $body );
                }
            }
            if ( ! is_wp_error( $result ) ) { return $result; }
            $data = $result->get_error_data();
            if ( null === $reason && ( ! is_array( $data ) || ! array_intersect( array( 'mqextra_phase', 'mqextra_reason' ), array_keys( $data ) ) ) ) { return $result; }
            // Only our pre-dispatch checks may attest to a refusal before a write.
            $data = is_array( $data ) ? $data : array();
            unset( $data['mqextra_phase'], $data['mqextra_reason'] );
            if ( null !== $reason && in_array( $e['method'], array( 'POST', 'DELETE' ), true )
                && is_string( $e['operation_id'] ?? null ) && preg_match( '/^[0-9a-f]{64}$/D', $e['operation_id'] ) ) {
                $marker = self::PREFIX . hash( 'sha256', $s['generation'] . $e['operation_id'] );
                // Close this operation atomically, so a delayed duplicate cannot execute it later.
                if ( Local_State::write( $marker, array( 'raw' => null ), array( 'at' => time(), 'outcome' => 'refused_before_dispatch' ) ) ) {
                    $data['mqextra_phase'] = 'before_native_dispatch';
                    $data['mqextra_reason'] = $reason;
                }
            }
            return new \WP_Error( $result->get_error_code(), $result->get_error_message(), $data );
        } catch ( \Throwable $exception ) {
            return self::error( 'native_outcome_requires_readback', 409 );
        } finally {
            self::$frame = null;
            wp_set_current_user( $prior );
        }
    }

    /** Seal the original 1.1.2 operation ID so no delayed copy can reach the native writer. */
    private static function close_legacy_refusal( array $grant, array $envelope ): array|\WP_Error {
        if ( '1.1.2' !== $grant['version'] || is_multisite() || ! in_array( 'maintenance', $grant['scopes'], true ) ) {
            return self::error( 'effect_not_delegated' );
        }
        $body = $envelope['body'] ?? null;
        $fields = array( 'job_id', 'target_id', 'receipt_id', 'prior_operation_id', 'ability', 'input' );
        if ( ! empty( $envelope['query'] ) || ! is_array( $body ) || count( $body ) !== count( $fields )
            || array_diff( $fields, array_keys( $body ) ) || 'miraqlum-extra/update-wordpress-org-plugin-lifecycle' !== $body['ability'] ) {
            return self::error( 'invalid_input', 400 );
        }
        foreach ( array( 'job_id' => '/^mq_job_[A-Za-z0-9_-]{1,128}$/D', 'target_id' => '/^mq_target_[A-Za-z0-9_-]{1,128}$/D',
            'receipt_id' => '/^mq_receipt_[0-9a-f]{32}$/D', 'prior_operation_id' => '/^[0-9a-f]{64}$/D' ) as $field => $pattern ) {
            if ( ! is_string( $body[$field] ) || ! preg_match( $pattern, $body[$field] ) ) { return self::error( 'invalid_input', 400 ); }
        }
        $input = $body['input'];
        if ( ! is_array( $input ) || count( $input ) !== 3 || ! is_string( $input['slug'] ?? null )
            || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $input['slug'] )
            || true !== ( $input['expected_value']['installed'] ?? null ) || true !== ( $input['desired_value']['installed'] ?? null ) ) {
            return self::error( 'invalid_input', 400 );
        }
        $permission = ( new Maintenance() )->can_update_wordpress_org_plugin_lifecycle( $input );
        if ( true !== $permission ) { return is_wp_error( $permission ) ? $permission : self::error( 'native_permission_required' ); }
        $mutation = wp_json_encode( array( 'ability', $body['job_id'], $body['target_id'], $body['ability'], 'delete' ), JSON_UNESCAPED_SLASHES );
        $operation = hash( 'sha256', wp_json_encode( array( $grant['generation'], $mutation ), JSON_UNESCAPED_SLASHES ) );
        if ( ! hash_equals( $operation, $body['prior_operation_id'] ) ) { return self::error( 'binding_mismatch', 409 ); }

        self::$frame = array( 'generation' => $grant['generation'], 'scope' => 'maintenance' );
        $current = self::before_effect();
        if ( is_wp_error( $current ) ) { return $current; }
        $receipt = array( 'state' => 'legacy_refusal_sealed', 'prior_operation_id' => $operation, 'receipt_id' => $body['receipt_id'] )
            + array_intersect_key( $grant, array_flip( array( 'site_id', 'site_key', 'generation', 'channel' ) ) );
        ksort( $input['expected_value'] );
        ksort( $input['desired_value'] );
        ksort( $input );
        $seal = $receipt + array( 'input_sha256' => hash( 'sha256', wp_json_encode( $input, JSON_UNESCAPED_SLASHES ) ) );
        $marker = self::PREFIX . hash( 'sha256', $grant['generation'] . $operation );
        if ( ! Local_State::write( $marker, array( 'raw' => null ), $seal ) ) {
            $stored = Local_State::read( $marker );
            if ( is_wp_error( $stored ) || $stored['value'] !== $seal ) { return self::error( 'verify_first', 409 ); }
        }
        return $receipt;
    }

    private static function run( array $s, array $e, ?string &$reason ): mixed {
        $catalog = self::operations();
        $ops = array_filter( $catalog, static fn( $op ) => in_array( $op['scope'], $s['scopes'], true ) );
        $prefix = '/wp-abilities/v1/abilities';
        if ( 'GET' === $e['method'] && $prefix === $e['route'] ) {
            $result = array();
            foreach ( $ops as $name => $op ) {
                $result[] = array( 'name' => $name ) + array_intersect_key( $op['definition'], array_flip( array( 'label','description','category','input_schema','output_schema','meta' ) ) );
            }
            return new \WP_REST_Response( $result, 200, array( 'X-WP-Total' => (string) count( $result ), 'X-WP-TotalPages' => '1' ) );
        }
        if ( 'GET' === $e['method'] && str_starts_with( $e['route'], $prefix . '/' ) ) {
            $name = substr( $e['route'], strlen( $prefix ) + 1 );
            if ( isset( $ops[$name] ) ) {
                return array( 'name' => $name ) + array_intersect_key( $ops[$name]['definition'], array_flip( array( 'label','description','category','input_schema','output_schema','meta' ) ) );
            }
        }
        if ( ! preg_match( '#^/wp-abilities/v1/abilities/(miraqlum-extra/[a-z0-9-]+)/run$#D', $e['route'], $match ) ) { return self::error( 'effect_not_delegated' ); }
        if ( ! isset( $ops[$match[1]] ) ) {
            if ( isset( $catalog[$match[1]] ) ) { $reason = 'grant_denied'; }
            return self::error( 'effect_not_delegated' );
        }
        $op = $ops[$match[1]];
        $methods = $op['write'] ? array( 'POST', 'DELETE' ) : array( 'GET' );
        if ( ! in_array( $e['method'], $methods, true ) ) { return self::error( 'method_not_delegated' ); }
        $query = $e['query'] ?? array();
        $body = $e['body'] ?? array();
        if ( ! is_array( $query ) || ! is_array( $body ) || ( $query && $body ) ) { return self::error( 'invalid_input', 400 ); }
        if ( $query && ! isset( $query['input'] ) ) {
            foreach ( $query as $k => $v ) {
                if ( ! is_string( $k ) || ! preg_match( '/^input(?:\[[a-zA-Z0-9_-]+\])+$/D', $k ) || ! is_string( $v ) ) { return self::error( 'invalid_query', 400 ); }
            }
            parse_str( http_build_query( $query ), $query );
        }
        $params = $body ?: $query;
        if ( array_diff( array_keys( $params ), array( 'input' ) ) ) { return self::error( 'invalid_input', 400 ); }
        $input = $params['input'] ?? array();
        $schema = $op['definition']['input_schema'];
        $check = rest_validate_value_from_schema( $input, $schema, 'input' );
        if ( is_wp_error( $check ) ) { return $check; }
        $input = rest_sanitize_value_from_schema( $input, $schema, 'input' );
        if ( is_wp_error( $input ) ) { return $input; }
        $permission = ( $op['permission'] )( $input );
        if ( true !== $permission ) {
            $error = is_wp_error( $permission ) ? $permission : self::error( 'native_permission_required' );
            if ( 'maintenance' === $op['scope'] ) {
                if ( 'miraqlum_plugin_lifecycle_transition_invalid' === $error->get_error_code() ) { $reason = 'invalid_transition'; }
                elseif ( 403 === ( $error->get_error_data()['status'] ?? null ) ) { $reason = 'native_permission'; }
            }
            return $error;
        }
        self::$frame = array( 'generation' => $s['generation'], 'scope' => $op['scope'] );
        $current = self::before_effect();
        if ( is_wp_error( $current ) ) { $reason = 'grant_denied'; return $current; }
        if ( $op['write'] ) {
            if ( ! is_string( $e['operation_id'] ?? null ) || ! preg_match( '/^[0-9a-f]{64}$/D', $e['operation_id'] ) ) { return self::error( 'operation_required', 400 ); }
            $marker = self::PREFIX . hash( 'sha256', $s['generation'] . $e['operation_id'] );
            // First dispatch owns the operation. A timeout must be reconciled by native readback.
            if ( ! Local_State::write( $marker, array( 'raw' => null ), array( 'at' => time() ) ) ) { return self::error( 'verify_first', 409 ); }
        }
        if ( 'maintenance' !== $op['scope'] || ! $op['write'] ) { return ( $op['execute'] )( $input ); }
        $family = str_contains( $match[1], 'theme-lifecycle' ) ? 'theme' : 'plugin';
        $slug = $input['slug'] ?? dirname( $input['plugin'] );
        $root = 'theme' === $family ? get_theme_root( $slug ) : WP_PLUGIN_DIR;
        $relative = $input['plugin'] ?? $slug;
        $path = trailingslashit( $root ) . $relative;
        if ( validate_file( $relative ) || is_link( $path ) || is_link( trailingslashit( $root ) . $slug )
            || ( file_exists( $path ) && ! str_starts_with( wp_normalize_path( (string) realpath( $path ) ), trailingslashit( wp_normalize_path( (string) realpath( $root ) ) ) ) ) ) {
            return self::error( 'target_outside_software_directory' );
        }
        $version = $input['desired_value']['version'];
        $guard = static function ( $source, $remote_source, $upgrader ) use ( $family, $slug, $version, $input ) {
            if ( is_wp_error( $source ) ) { return $source; }
            $current = self::before_effect();
            if ( is_wp_error( $current ) ) { return $current; }
            if ( ! is_string( $source ) || basename( untrailingslashit( $source ) ) !== $slug ) { return self::error( 'unexpected_package_directory', 409 ); }
            if ( 'plugin' === $family && $upgrader instanceof \Plugin_Upgrader ) {
                if ( isset( $input['plugin'] ) ) {
                    $entry = trailingslashit( $source ) . basename( $input['plugin'] );
                } elseif ( ! empty( $input['expected_value']['installed'] ) ) {
                    $plugin = $upgrader->skin->options['plugin'] ?? '';
                    if ( ! is_string( $plugin ) || dirname( $plugin ) !== $slug || is_link( WP_PLUGIN_DIR . '/' . $plugin ) ) {
                        return self::error( 'unexpected_package_directory', 409 );
                    }
                    $entry = trailingslashit( $source ) . basename( $plugin );
                } else {
                    // This is a new installation. Bind the actual package entry point before Core copies it.
                    $entries = array_filter( glob( trailingslashit( $source ) . '*.php' ) ?: array(), static function ( $path ) {
                        $headers = get_file_data( $path, array( 'name' => 'Plugin Name' ) );
                        return '' !== $headers['name'];
                    } );
                    if ( 1 !== count( $entries ) ) { return self::error( 'ambiguous_plugin_package', 409 ); }
                    $entry = reset( $entries );
                }
            } elseif ( 'theme' === $family && $upgrader instanceof \Theme_Upgrader ) {
                $entry = trailingslashit( $source ) . 'style.css';
            } else { return self::error( 'package_type_mismatch', 409 ); }
            $headers = is_file( $entry ) ? get_file_data( $entry, array( 'version' => 'Version' ) ) : array();
            return ( $headers['version'] ?? '' ) === $version ? $source : self::error( 'unexpected_package_version', 409 );
        };
        add_filter( 'upgrader_source_selection', $guard, PHP_INT_MAX, 3 );
        try {
            return ( $op['execute'] )( $input );
        } finally {
            remove_filter( 'upgrader_source_selection', $guard, PHP_INT_MAX );
        }
    }
}
