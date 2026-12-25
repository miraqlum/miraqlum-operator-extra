<?php
namespace MiraQlum\OperatorExtra;

defined( 'ABSPATH' ) || exit;

final class Maintenance {
    public function operations(): array {
        $operations = array();
        $register = static function (string $name, array $definition) use (&$operations): void {
            $operations[$name] = array(
                'scope' => 'maintenance',
                'write' => empty($definition['meta']['annotations']['readonly']),
                'execute' => $definition['execute_callback'],
                'permission' => $definition['permission_callback'],
                'definition' => $definition,
            );
        };
        $plugin_key = array(
            'type' => 'string',
            'minLength' => 1,
            'maxLength' => 200,
            'pattern' => '^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)?\\.php$',
        );
        $plugin_state = array(
            'type' => 'object',
            'properties' => array(
                'version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive' ) ),
            ),
            'required' => array( 'version', 'status' ),
            'additionalProperties' => false,
        );
        $plugin_state_output = array(
            'type' => 'object',
            'properties' => array( 'plugin' => $plugin_key, 'value' => $plugin_state ),
            'required' => array( 'plugin', 'value' ),
            'additionalProperties' => false,
        );
        $register( 'miraqlum-extra/read-plugin-state', array(
            'label' => __( 'Read exact plugin state', 'miraqlum-operator-extra' ),
            'description' => __( 'Returns the installed version and activation status for one exact plugin basename.', 'miraqlum-operator-extra' ),
            'category' => 'miraqlum-extra-maintenance',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array( 'plugin' => $plugin_key ),
                'required' => array( 'plugin' ),
                'additionalProperties' => false,
            ),
            'output_schema' => $plugin_state_output,
            'execute_callback' => array( $this, 'read_plugin_state' ),
            'permission_callback' => fn() => current_user_can( 'activate_plugins' ) || current_user_can( 'update_plugins' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
            ),
        ) );
        $register( 'miraqlum-extra/update-plugin-state', array(
            'label' => __( 'Update exact plugin state', 'miraqlum-operator-extra' ),
            'description' => __( 'Updates one installed plugin to the exact currently offered newer WordPress version, restores one exact older official WordPress.org release, and/or changes activation status with an exact precondition.', 'miraqlum-operator-extra' ),
            'category' => 'miraqlum-extra-maintenance',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array( 'plugin' => $plugin_key, 'expected_value' => $plugin_state, 'desired_value' => $plugin_state ),
                'required' => array( 'plugin', 'expected_value', 'desired_value' ),
                'additionalProperties' => false,
            ),
            'output_schema' => $plugin_state_output,
            'execute_callback' => array( $this, 'update_plugin_state' ),
            'permission_callback' => array( $this, 'can_update_plugin_state' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
                'miraqlum_execution' => array(
                    'version' => '3',
                    'operation_family' => 'wordpress_plugin_maintenance',
                    'verifier_ability' => 'miraqlum-extra/read-plugin-state',
                    'target_input_field' => 'plugin',
                    'verifier_target_input_field' => 'plugin',
                    'desired_input_field' => 'desired_value',
                    'expected_input_field' => 'expected_value',
                    'output_value_field' => 'value',
                    'output_target_field' => 'plugin',
                    'target_key_prefix' => 'wordpress_plugin:',
                ),
            ),
        ) );

        $plugin_slug = array(
            'type' => 'string',
            'minLength' => 1,
            'maxLength' => 100,
            'pattern' => '^[a-z0-9]+(?:-[a-z0-9]+)*$',
        );
        $lifecycle_state = array(
            'type' => 'object',
            'properties' => array(
                'source' => array( 'type' => 'string', 'enum' => array( 'wordpress.org' ) ),
                'official_version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                'installed' => array( 'type' => 'boolean' ),
                'version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive', 'absent' ) ),
            ),
            'required' => array( 'source', 'official_version', 'installed', 'version', 'status' ),
            'additionalProperties' => false,
        );
        $lifecycle_output = array(
            'type' => 'object',
            'properties' => array(
                'slug' => $plugin_slug,
                'plugin' => array( 'type' => array( 'string', 'null' ), 'maxLength' => 200 ),
                'value' => $lifecycle_state,
            ),
            'required' => array( 'slug', 'plugin', 'value' ),
            'additionalProperties' => false,
        );
        $register( 'miraqlum-extra/read-wordpress-org-plugin-lifecycle', array(
            'label' => __( 'Read WordPress.org plugin lifecycle state', 'miraqlum-operator-extra' ),
            'description' => __( 'Reads the installed version, activation state and current WordPress.org release for one exact plugin.', 'miraqlum-operator-extra' ),
            'category' => 'miraqlum-extra-maintenance',
            'input_schema' => array( 'type' => 'object', 'properties' => array( 'slug' => $plugin_slug ), 'required' => array( 'slug' ), 'additionalProperties' => false ),
            'output_schema' => $lifecycle_output,
            'execute_callback' => array( $this, 'read_wordpress_org_plugin_lifecycle' ),
            'permission_callback' => fn() => current_user_can( 'activate_plugins' ) || current_user_can( 'delete_plugins' ),
            'meta' => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
        ) );
        $register( 'miraqlum-extra/update-wordpress-org-plugin-lifecycle', array(
            'label' => __( 'Update WordPress.org plugin lifecycle', 'miraqlum-operator-extra' ),
            'description' => __( 'Installs or updates a plugin to the current WordPress.org release, keeping its activation state on update. Can also remove an inactive plugin.', 'miraqlum-operator-extra' ),
            'category' => 'miraqlum-extra-maintenance',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array( 'slug' => $plugin_slug, 'expected_value' => $lifecycle_state, 'desired_value' => $lifecycle_state ),
                'required' => array( 'slug', 'expected_value', 'desired_value' ),
                'additionalProperties' => false,
            ),
            'output_schema' => $lifecycle_output,
            'execute_callback' => array( $this, 'update_wordpress_org_plugin_lifecycle' ),
            'permission_callback' => array( $this, 'can_update_wordpress_org_plugin_lifecycle' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
                'miraqlum_execution' => array(
                    'version' => '4',
                    'operation_family' => 'wordpress_plugin_maintenance',
                    'verifier_ability' => 'miraqlum-extra/read-wordpress-org-plugin-lifecycle',
                    'target_input_field' => 'slug',
                    'verifier_target_input_field' => 'slug',
                    'desired_input_field' => 'desired_value',
                    'expected_input_field' => 'expected_value',
                    'output_value_field' => 'value',
                    'output_target_field' => 'slug',
                    'target_key_prefix' => 'wordpress_org_plugin:',
                ),
            ),
        ) );

        $theme_slug = array(
            'type' => 'string',
            'minLength' => 1,
            'maxLength' => 100,
            'pattern' => '^[a-z0-9]+(?:-[a-z0-9]+)*$',
        );
        $theme_lifecycle_state = array(
            'type' => 'object',
            'properties' => array(
                'source' => array( 'type' => 'string', 'enum' => array( 'wordpress.org' ) ),
                'official_version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                'installed' => array( 'type' => 'boolean' ),
                'version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive', 'absent' ) ),
            ),
            'required' => array( 'source', 'official_version', 'installed', 'version', 'status' ),
            'additionalProperties' => false,
        );
        $theme_lifecycle_output = array(
            'type' => 'object',
            'properties' => array( 'slug' => $theme_slug, 'value' => $theme_lifecycle_state ),
            'required' => array( 'slug', 'value' ),
            'additionalProperties' => false,
        );
        $register( 'miraqlum-extra/read-wordpress-org-theme-lifecycle', array(
            'label' => __( 'Read WordPress.org theme lifecycle state', 'miraqlum-operator-extra' ),
            'description' => __( 'Resolves one exact official WordPress.org theme slug and returns its authoritative installed version and activation state.', 'miraqlum-operator-extra' ),
            'category' => 'miraqlum-extra-maintenance',
            'input_schema' => array( 'type' => 'object', 'properties' => array( 'slug' => $theme_slug ), 'required' => array( 'slug' ), 'additionalProperties' => false ),
            'output_schema' => $theme_lifecycle_output,
            'execute_callback' => array( $this, 'read_wordpress_org_theme_lifecycle' ),
            'permission_callback' => fn() => current_user_can( 'update_themes' ) || current_user_can( 'switch_themes' ),
            'meta' => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
        ) );
        $register( 'miraqlum-extra/update-wordpress-org-theme-lifecycle', array(
            'label' => __( 'Update WordPress.org theme lifecycle', 'miraqlum-operator-extra' ),
            'description' => __( 'Installs, updates, activates or removes one exact WordPress.org theme. The active theme and its parent cannot be removed.', 'miraqlum-operator-extra' ),
            'category' => 'miraqlum-extra-maintenance',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array( 'slug' => $theme_slug, 'expected_value' => $theme_lifecycle_state, 'desired_value' => $theme_lifecycle_state ),
                'required' => array( 'slug', 'expected_value', 'desired_value' ),
                'additionalProperties' => false,
            ),
            'output_schema' => $theme_lifecycle_output,
            'execute_callback' => array( $this, 'update_wordpress_org_theme_lifecycle' ),
            'permission_callback' => array( $this, 'can_update_wordpress_org_theme_lifecycle' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
                'miraqlum_execution' => array(
                    'version' => '5',
                    'operation_family' => 'wordpress_theme_lifecycle',
                    'verifier_ability' => 'miraqlum-extra/read-wordpress-org-theme-lifecycle',
                    'target_input_field' => 'slug',
                    'verifier_target_input_field' => 'slug',
                    'desired_input_field' => 'desired_value',
                    'expected_input_field' => 'expected_value',
                    'output_value_field' => 'value',
                    'output_target_field' => 'slug',
                    'target_key_prefix' => 'wordpress_org_theme:',
                ),
            ),
        ) );
        return $operations;
    }

    public function read_plugin_state( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['plugin'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_input_invalid', __( 'An exact plugin basename is required.', 'miraqlum-operator-extra' ), 400 );
        }
        return $this->plugin_state( (string) $input['plugin'] );
    }

    public function can_update_plugin_state( mixed $input ): bool|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['plugin'], $input['expected_value'], $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_input_invalid', __( 'Exact plugin, expected state, and desired state are required.', 'miraqlum-operator-extra' ), 400 );
        }
        $expected = $input['expected_value'];
        $desired = $input['desired_value'];
        if ( ! is_array( $expected ) || ! is_array( $desired ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_input_invalid', __( 'Plugin states must be objects.', 'miraqlum-operator-extra' ), 400 );
        }
        if ( (string) ( $expected['version'] ?? '' ) !== (string) ( $desired['version'] ?? '' ) && ! current_user_can( 'update_plugins' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_update_forbidden', __( 'This account cannot update plugins.', 'miraqlum-operator-extra' ), 403 );
        }
        if ( (string) ( $expected['status'] ?? '' ) !== (string) ( $desired['status'] ?? '' ) && ! current_user_can( 'activate_plugins' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_status_forbidden', __( 'This account cannot change plugin activation.', 'miraqlum-operator-extra' ), 403 );
        }
        return current_user_can( 'update_plugins' ) || current_user_can( 'activate_plugins' );
    }

    public function update_plugin_state( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['plugin'], $input['expected_value'], $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_input_invalid', __( 'Exact plugin, expected state, and desired state are required.', 'miraqlum-operator-extra' ), 400 );
        }
        if ( is_multisite() ) {
            return $this->maintenance_error( 'miraqlum_plugin_multisite_unsupported', __( 'Plugin maintenance is not enabled for multisite installations.', 'miraqlum-operator-extra' ), 409 );
        }
        $plugin = (string) $input['plugin'];
        if ( Authority::protected_plugin( $plugin ) ) {
            return $this->maintenance_error( 'miraqlum_connector_self_update_blocked', __( 'The active MiraQlum Connector cannot maintain itself through its own request.', 'miraqlum-operator-extra' ), 409 );
        }
        $current = $this->plugin_state( $plugin );
        if ( is_wp_error( $current ) ) { return $current; }
        $expected = $input['expected_value'];
        $desired = $input['desired_value'];
        $expected_matches = is_array( $expected )
            && hash_equals( $current['value']['version'], (string) ( $expected['version'] ?? '' ) )
            && hash_equals( $current['value']['status'], (string) ( $expected['status'] ?? '' ) );
        if ( ! $expected_matches || ! is_array( $desired ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_precondition_mismatch', __( 'The plugin state changed after planning.', 'miraqlum-operator-extra' ), 409 );
        }
        $desired_version = (string) ( $desired['version'] ?? '' );
        $desired_status = (string) ( $desired['status'] ?? '' );
        if ( '' === $desired_version || ! in_array( $desired_status, array( 'active', 'inactive' ), true ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_desired_state_invalid', __( 'The desired plugin version or status is invalid.', 'miraqlum-operator-extra' ), 400 );
        }
        if ( $current['value']['version'] !== $desired_version ) {
            $updated = version_compare( $desired_version, $current['value']['version'], '<' )
                ? $this->replace_with_official_version( $plugin, $desired_version )
                : $this->update_plugin_to_offered_version( $plugin, $current['value']['version'], $desired_version );
            if ( is_wp_error( $updated ) ) { return $updated; }
        }
        $after_update = $this->plugin_state( $plugin );
        if ( is_wp_error( $after_update ) ) { return $after_update; }
        if ( $after_update['value']['status'] !== $desired_status ) {
            $changed = $this->change_plugin_status( $plugin, $desired_status, $current['value']['version'] !== $desired_version && 'active' === $current['value']['status'] && 'active' === $desired_status );
            if ( is_wp_error( $changed ) ) { return $changed; }
        }
        return $this->plugin_state( $plugin );
    }

    public function read_wordpress_org_plugin_lifecycle( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_slug_required', __( 'An exact WordPress.org plugin slug is required.', 'miraqlum-operator-extra' ), 400 );
        }
        return $this->wordpress_org_plugin_lifecycle_state( (string) $input['slug'] );
    }

    public function can_update_wordpress_org_plugin_lifecycle( mixed $input ): bool|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'], $input['expected_value'], $input['desired_value'] ) || ! is_array( $input['expected_value'] ) || ! is_array( $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_lifecycle_input_invalid', __( 'Exact slug, expected state, and desired state are required.', 'miraqlum-operator-extra' ), 400 );
        }
        $expected_installed = true === ( $input['expected_value']['installed'] ?? null );
        $desired_installed = true === ( $input['desired_value']['installed'] ?? null );
        if ( ! $expected_installed && $desired_installed ) {
            if ( ! current_user_can( 'install_plugins' ) ) {
                return $this->maintenance_error( 'miraqlum_plugin_install_forbidden', __( 'This account cannot install plugins.', 'miraqlum-operator-extra' ), 403 );
            }
            if ( 'active' === ( $input['desired_value']['status'] ?? null ) && ! current_user_can( 'activate_plugins' ) ) {
                return $this->maintenance_error( 'miraqlum_plugin_activation_forbidden', __( 'This account cannot activate plugins.', 'miraqlum-operator-extra' ), 403 );
            }
            return true;
        }
        if ( $expected_installed && ! $desired_installed ) {
            return current_user_can( 'delete_plugins' ) ?: $this->maintenance_error( 'miraqlum_plugin_delete_forbidden', __( 'This account cannot delete plugins.', 'miraqlum-operator-extra' ), 403 );
        }
        if ( $expected_installed && $desired_installed && $this->is_current_release_update( $input['expected_value'], $input['desired_value'] ) ) {
            return current_user_can( 'update_plugins' ) ?: $this->maintenance_error( 'miraqlum_plugin_update_forbidden', __( 'This account cannot update plugins.', 'miraqlum-operator-extra' ), 403 );
        }
        return $this->invalid_plugin_transition();
    }

    private function is_current_release_update( array $expected, array $desired ): bool {
        return $this->valid_lifecycle_state( $expected ) && $this->valid_lifecycle_state( $desired )
            && $expected['installed'] && $desired['installed'] && $expected['status'] === $desired['status']
            && $desired['version'] === $expected['official_version'] && $desired['official_version'] === $expected['official_version']
            && version_compare( $desired['version'], $expected['version'], '>' );
    }

    private function invalid_plugin_transition(): \WP_Error {
        return $this->maintenance_error( 'miraqlum_plugin_lifecycle_transition_invalid', __( 'An installed plugin can be updated here only to the current WordPress.org release while keeping its activation state.', 'miraqlum-operator-extra' ), 409 );
    }

    public function update_wordpress_org_plugin_lifecycle( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'], $input['expected_value'], $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_lifecycle_input_invalid', __( 'Exact slug, expected state, and desired state are required.', 'miraqlum-operator-extra' ), 400 );
        }
        if ( is_multisite() ) {
            return $this->maintenance_error( 'miraqlum_plugin_multisite_unsupported', __( 'Plugin lifecycle changes are not enabled for multisite installations.', 'miraqlum-operator-extra' ), 409 );
        }
        $slug = (string) $input['slug'];
        $expected = $input['expected_value'];
        $desired = $input['desired_value'];
        $current = $this->wordpress_org_plugin_lifecycle_state( $slug );
        if ( is_wp_error( $current ) ) { return $current; }
        if ( ! $this->lifecycle_states_match( $current['value'], $expected ) || ! is_array( $desired ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_precondition_mismatch', __( 'The plugin lifecycle state changed after planning.', 'miraqlum-operator-extra' ), 409 );
        }
        if ( ! $this->valid_lifecycle_state( $desired ) || ! hash_equals( $current['value']['official_version'], (string) $desired['official_version'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_desired_state_invalid', __( 'The desired plugin lifecycle state is invalid or stale.', 'miraqlum-operator-extra' ), 400 );
        }
        $was_installed = true === $current['value']['installed'];
        $will_be_installed = true === $desired['installed'];
        if ( ! $was_installed && $will_be_installed ) {
            if ( ! hash_equals( $current['value']['official_version'], (string) $desired['version'] ) || ! in_array( $desired['status'], array( 'active', 'inactive' ), true ) ) {
                return $this->maintenance_error( 'miraqlum_plugin_install_target_invalid', __( 'Install must target the exact current WordPress.org version and an explicit activation state.', 'miraqlum-operator-extra' ), 409 );
            }
            $installed = $this->install_official_wordpress_org_plugin( $slug, $desired['version'], $desired['status'] );
            if ( is_wp_error( $installed ) ) { return $installed; }
        } elseif ( $was_installed && ! $will_be_installed ) {
            if ( 'inactive' !== $current['value']['status'] || 'absent' !== $desired['version'] || 'absent' !== $desired['status'] ) {
                return $this->maintenance_error( 'miraqlum_plugin_delete_precondition_invalid', __( 'Only an exact inactive plugin can be deleted. Deactivate it in a separately verified lifecycle step first.', 'miraqlum-operator-extra' ), 409 );
            }
            $plugin = (string) $current['plugin'];
            if ( Authority::protected_plugin( $plugin ) ) {
                return $this->maintenance_error( 'miraqlum_connector_self_maintenance_blocked', __( 'The active MiraQlum Connector cannot delete itself.', 'miraqlum-operator-extra' ), 409 );
            }
            $deleted = $this->delete_inactive_plugin( $plugin );
            if ( is_wp_error( $deleted ) ) { return $deleted; }
        } elseif ( $this->is_current_release_update( $current['value'], $desired ) ) {
            $plugin = (string) $current['plugin'];
            if ( Authority::protected_plugin( $plugin ) ) {
                return $this->maintenance_error( 'miraqlum_connector_self_update_blocked', __( 'The active MiraQlum Connector cannot maintain itself through its own request.', 'miraqlum-operator-extra' ), 409 );
            }
            $updated = $this->replace_with_official_version( $plugin, $desired['version'], true );
            if ( is_wp_error( $updated ) ) { return $updated; }
        } else {
            return $this->invalid_plugin_transition();
        }
        // Core clears its update snapshot during software changes. Refresh on this write, before the independent reads.
        if ( $was_installed ) { wp_update_plugins(); }
        return $this->wordpress_org_plugin_lifecycle_state( $slug );
    }


    public function read_wordpress_org_theme_lifecycle( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'] ) ) {
            return $this->maintenance_error( 'miraqlum_theme_slug_required', __( 'An exact WordPress.org theme slug is required.', 'miraqlum-operator-extra' ), 400 );
        }
        return $this->wordpress_org_theme_lifecycle_state( (string) $input['slug'] );
    }

    public function can_update_wordpress_org_theme_lifecycle( mixed $input ): bool|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'], $input['expected_value'], $input['desired_value'] )
            || ! is_array( $input['expected_value'] ) || ! is_array( $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_theme_lifecycle_input_invalid', __( 'Exact slug, expected state, and desired state are required.', 'miraqlum-operator-extra' ), 400 );
        }
        $expected = $input['expected_value'];
        $desired = $input['desired_value'];
        if ( empty( $desired['installed'] ) ) { return current_user_can( 'delete_themes' ); }
        if ( empty( $expected['installed'] ) ) {
            return current_user_can( 'install_themes' ) && ( 'active' !== $desired['status'] || current_user_can( 'switch_themes' ) );
        }
        if ( ( $expected['version'] ?? '' ) !== ( $desired['version'] ?? '' ) && ! current_user_can( 'update_themes' ) ) { return $this->maintenance_error( 'miraqlum_theme_update_forbidden', __( 'Native theme update permission is required.', 'miraqlum-operator-extra' ), 403 ); }
        if ( 'active' !== ( $expected['status'] ?? null ) && 'active' === ( $desired['status'] ?? null ) && ! current_user_can( 'switch_themes' ) ) {
            return $this->maintenance_error( 'miraqlum_theme_activation_forbidden', __( 'This account cannot activate themes.', 'miraqlum-operator-extra' ), 403 );
        }
        return current_user_can( 'install_themes' ) || current_user_can( 'switch_themes' );
    }

    public function update_wordpress_org_theme_lifecycle( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'], $input['expected_value'], $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_theme_lifecycle_input_invalid', __( 'Exact slug, expected state, and desired state are required.', 'miraqlum-operator-extra' ), 400 );
        }
        if ( is_multisite() ) {
            return $this->maintenance_error( 'miraqlum_theme_multisite_unsupported', __( 'Theme lifecycle changes are not enabled for multisite installations.', 'miraqlum-operator-extra' ), 409 );
        }
        $slug = (string) $input['slug'];
        $expected = $input['expected_value'];
        $desired = $input['desired_value'];
        $current = $this->wordpress_org_theme_lifecycle_state( $slug );
        if ( is_wp_error( $current ) ) { return $current; }
        if ( ! $this->lifecycle_states_match( $current['value'], $expected ) || ! $this->valid_lifecycle_state( $desired ) ) {
            return $this->maintenance_error( 'miraqlum_theme_precondition_mismatch', __( 'The theme lifecycle state changed after planning.', 'miraqlum-operator-extra' ), 409 );
        }
        if ( ! $desired['installed'] ) {
            if ( ! $current['value']['installed'] || $slug === get_stylesheet() || $slug === get_template()
                || ! current_user_can( 'delete_themes' ) || $desired['official_version'] !== $current['value']['official_version'] ) {
                return Authority::error( 'theme_removal_not_allowed' );
            }
            require_once ABSPATH . 'wp-admin/includes/theme.php';
            $allowed = Authority::before_effect();
            if ( is_wp_error( $allowed ) ) { return $allowed; }
            $deleted = delete_theme( $slug );
            if ( is_wp_error( $deleted ) || true !== $deleted ) { return Authority::error( 'theme_removal_requires_readback', 409 ); }
            wp_clean_themes_cache();
            return $this->wordpress_org_theme_lifecycle_state( $slug );
        }
        if ( ! hash_equals( $current['value']['official_version'], (string) $desired['official_version'] )
            || ! is_string( $desired['version'] ) || ! in_array( $desired['status'], array( 'active', 'inactive' ), true ) ) {
            return $this->maintenance_error( 'miraqlum_theme_desired_state_invalid', __( 'The desired theme lifecycle state is invalid or stale.', 'miraqlum-operator-extra' ), 400 );
        }
        if ( 'active' === $current['value']['status'] && 'inactive' === $desired['status'] ) { return Authority::error( 'theme_replacement_required', 409 ); }
        if ( ! $current['value']['installed'] ) {
            $installed = $this->install_official_wordpress_org_theme( $slug, $desired['version'] );
            if ( is_wp_error( $installed ) ) { return $installed; }
        } elseif ( ! hash_equals( $current['value']['version'], $desired['version'] ) ) {
            $updated = $this->upgrade_installed_wordpress_org_theme( $slug, $current['value']['version'], $desired['version'] );
            if ( is_wp_error( $updated ) ) { return $updated; }
        }
        $after_install = $this->wordpress_org_theme_lifecycle_state( $slug );
        if ( is_wp_error( $after_install ) ) { return $after_install; }
        if ( 'active' === $desired['status'] && 'active' !== $after_install['value']['status'] ) {
            if ( ! current_user_can( 'switch_themes' ) ) {
                return $this->maintenance_error( 'miraqlum_theme_activation_forbidden', __( 'This account cannot activate themes.', 'miraqlum-operator-extra' ), 403 );
            }
            $allowed = Authority::before_effect();
            if ( is_wp_error( $allowed ) ) { return $allowed; }
            switch_theme( $slug );
        } elseif ( 'inactive' === $desired['status'] && 'active' === $after_install['value']['status'] ) {
            return $this->maintenance_error( 'miraqlum_theme_deactivation_requires_replacement', __( 'An active WordPress theme can only be replaced by activating another exact theme.', 'miraqlum-operator-extra' ), 409 );
        }
        return $this->wordpress_org_theme_lifecycle_state( $slug );
    }

    private function wordpress_org_theme_lifecycle_state( string $slug ): array|\WP_Error {
        $official = $this->official_wordpress_org_theme_information( $slug );
        if ( is_wp_error( $official ) ) { return $official; }
        $theme = wp_get_theme( $slug );
        if ( ! $theme->exists() ) {
            return array( 'slug' => $slug, 'value' => array( 'source' => 'wordpress.org', 'official_version' => $official['version'], 'installed' => false, 'version' => 'absent', 'status' => 'absent' ) );
        }
        return array( 'slug' => $slug, 'value' => array(
            'source' => 'wordpress.org',
            'official_version' => $official['version'],
            'installed' => true,
            'version' => (string) $theme->get( 'Version' ),
            'status' => hash_equals( (string) get_stylesheet(), $slug ) ? 'active' : 'inactive',
        ) );
    }

    private function official_wordpress_org_theme_information( string $slug ): array|\WP_Error {
        if ( sanitize_key( $slug ) !== $slug || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) ) {
            return $this->maintenance_error( 'miraqlum_theme_slug_invalid', __( 'The WordPress.org theme slug is invalid.', 'miraqlum-operator-extra' ), 400 );
        }
        // REST does not load the admin library that defines themes_api().
        // No installer-page renderer is needed for this read-only native API call.
        require_once ABSPATH . 'wp-admin/includes/theme.php';
        $api = themes_api( 'theme_information', array( 'slug' => $slug, 'fields' => array( 'description' => false, 'sections' => false, 'rating' => false, 'ratings' => false, 'reviews_url' => false ) ) );
        if ( is_wp_error( $api ) ) { return $api; }
        if ( ! is_object( $api ) || ! isset( $api->slug, $api->version, $api->download_link ) || ! hash_equals( $slug, (string) $api->slug ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_theme_identity_unverified', __( 'WordPress.org did not return an exact theme identity.', 'miraqlum-operator-extra' ), 409 );
        }
        $version = (string) $api->version;
        $package = (string) $api->download_link;
        $parsed = wp_parse_url( $package );
        $expected_suffix = '/theme/' . $slug . '.' . $version . '.zip';
        if ( ! is_array( $parsed ) || 'https' !== strtolower( (string) ( $parsed['scheme'] ?? '' ) )
            || 'downloads.wordpress.org' !== strtolower( (string) ( $parsed['host'] ?? '' ) )
            || $expected_suffix !== (string) ( $parsed['path'] ?? '' ) || ! empty( $parsed['user'] ) || ! empty( $parsed['pass'] ) || ! empty( $parsed['port'] ) || ! empty( $parsed['query'] ) || ! empty( $parsed['fragment'] ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_theme_package_unverified', __( 'The WordPress.org theme package URL is not canonical.', 'miraqlum-operator-extra' ), 409 );
        }
        return array( 'slug' => $slug, 'version' => $version, 'package' => $package );
    }



    private function upgrade_installed_wordpress_org_theme( string $slug, string $expected, string $desired ): bool|\WP_Error {
        if ( ! current_user_can( 'update_themes' ) || ! wp_get_theme( $slug )->exists() || ! hash_equals( $expected, (string) wp_get_theme( $slug )->get( 'Version' ) ) ) { return $this->maintenance_error( 'miraqlum_theme_update_precondition_changed', __( 'The installed theme or native update permission changed.', 'miraqlum-operator-extra' ), 409 ); }
        $official = $this->official_wordpress_org_theme_information( $slug );
        if ( is_wp_error( $official ) ) { return $official; }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        // Native upgrader classes are an admin library, not a WordPress bootstrap.
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        wp_update_themes();
        $updates = get_site_transient( 'update_themes' );
        $offer = is_object( $updates ) ? ( $updates->response[ $slug ] ?? null ) : null;
        if ( ! is_array( $offer ) || ( $offer['theme'] ?? '' ) !== $slug || ( $offer['new_version'] ?? '' ) !== $desired || $official['version'] !== $desired || ( $offer['package'] ?? '' ) !== $official['package'] || ! version_compare( $desired, $expected, '>' ) ) { return $this->maintenance_error( 'miraqlum_theme_update_offer_unverified', __( 'No exact trusted native update offer matches this installed theme and version.', 'miraqlum-operator-extra' ), 409 ); }
        $allowed = Authority::before_effect();
        if ( is_wp_error( $allowed ) ) { return $allowed; }
        $result = ( new \Theme_Upgrader( new \Automatic_Upgrader_Skin() ) )->upgrade( $slug, array( 'clear_update_cache' => true ) );
        if ( is_wp_error( $result ) ) { return $result; }
        wp_clean_themes_cache();
        return true === $result && wp_get_theme( $slug )->exists() && hash_equals( $desired, (string) wp_get_theme( $slug )->get( 'Version' ) ) ? true : $this->maintenance_error( 'miraqlum_theme_update_requires_readback', __( 'The native theme update result requires independent readback.', 'miraqlum-operator-extra' ), 409 );
    }

    private function install_official_wordpress_org_theme( string $slug, string $desired_version ): bool|\WP_Error {
        if ( ! current_user_can( 'install_themes' ) ) {
            return $this->maintenance_error( 'miraqlum_theme_install_forbidden', __( 'This account cannot install themes.', 'miraqlum-operator-extra' ), 403 );
        }
        $official = $this->official_wordpress_org_theme_information( $slug );
        if ( is_wp_error( $official ) ) { return $official; }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/update.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        if ( $official['version'] !== $desired_version || wp_get_theme( $slug )->exists() ) { return Authority::error( 'theme_install_precondition_changed', 409 ); }
        $allowed = Authority::before_effect();
        if ( is_wp_error( $allowed ) ) { return $allowed; }
        $result = ( new \Theme_Upgrader( new \Automatic_Upgrader_Skin() ) )->install( $official['package'], array( 'clear_update_cache' => true ) );
        if ( is_wp_error( $result ) ) { return $result; }
        if ( true !== $result || ! wp_get_theme( $slug )->exists() ) {
            return $this->maintenance_error( 'miraqlum_theme_install_failed', __( 'WordPress did not confirm the theme installation.', 'miraqlum-operator-extra' ), 500 );
        }
        return true;
    }

    private function install_official_wordpress_org_plugin( string $slug, string $desired_version, string $status ): bool|\WP_Error {
        if ( Authority::protected_plugin( $slug . '/' . $slug . '.php' ) || ! current_user_can( 'install_plugins' ) ) { return Authority::error( 'plugin_install_forbidden' ); }
        $official = $this->official_wordpress_org_plugin_information( $slug );
        if ( is_wp_error( $official ) ) { return $official; }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/update.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        $upgrader = new \Plugin_Upgrader( new \Automatic_Upgrader_Skin() );
        if ( $official['version'] !== $desired_version || file_exists( WP_PLUGIN_DIR . '/' . $slug )
            || null !== $this->installed_plugin_for_wordpress_org_slug( $slug ) ) { return Authority::error( 'plugin_install_precondition_changed', 409 ); }
        $allowed = Authority::before_effect();
        if ( is_wp_error( $allowed ) ) { return $allowed; }
        $result = $upgrader->install( $official['package'], array( 'clear_update_cache' => true ) );
        if ( is_wp_error( $result ) ) { return $result; }
        if ( true !== $result ) { return $this->maintenance_error( 'miraqlum_plugin_install_failed', __( 'WordPress did not confirm the plugin installation.', 'miraqlum-operator-extra' ), 500 ); }
        wp_update_plugins();
        $plugin = $this->installed_plugin_for_wordpress_org_slug( $slug );
        if ( is_wp_error( $plugin ) ) { return $plugin; }
        if ( null === $plugin ) { return $this->maintenance_error( 'miraqlum_plugin_install_readback_failed', __( 'The installed plugin could not be resolved after installation.', 'miraqlum-operator-extra' ), 500 ); }
        if ( 'active' === $status ) {
            $activated = $this->change_plugin_status( $plugin, 'active' );
            if ( is_wp_error( $activated ) ) { return $activated; }
        }
        return true;
    }

    private function valid_lifecycle_state( mixed $state ): bool {
        if ( ! is_array( $state ) ) { return false; }
        $keys = array_keys( $state );
        sort( $keys );
        if ( $keys !== array( 'installed', 'official_version', 'source', 'status', 'version' ) ) { return false; }
        if ( 'wordpress.org' !== $state['source'] || ! is_string( $state['official_version'] ) || '' === $state['official_version'] || ! is_bool( $state['installed'] ) ) { return false; }
        return $state['installed']
            ? is_string( $state['version'] ) && '' !== $state['version'] && in_array( $state['status'], array( 'active', 'inactive' ), true )
            : 'absent' === $state['version'] && 'absent' === $state['status'];
    }

    private function lifecycle_states_match( mixed $left, mixed $right ): bool {
        if ( ! $this->valid_lifecycle_state( $left ) || ! $this->valid_lifecycle_state( $right ) ) {
            return false;
        }

        return $left['installed'] === $right['installed']
            && hash_equals( $left['source'], $right['source'] )
            && hash_equals( $left['official_version'], $right['official_version'] )
            && hash_equals( $left['version'], $right['version'] )
            && hash_equals( $left['status'], $right['status'] );
    }

    private function wordpress_org_plugin_lifecycle_state( string $slug ): array|\WP_Error {
        $official = $this->official_wordpress_org_plugin_information( $slug );
        if ( is_wp_error( $official ) ) { return $official; }
        $plugin = $this->installed_plugin_for_wordpress_org_slug( $slug );
        if ( is_wp_error( $plugin ) ) { return $plugin; }
        if ( null === $plugin ) {
            return array( 'slug' => $slug, 'plugin' => null, 'value' => array( 'source' => 'wordpress.org', 'official_version' => $official['version'], 'installed' => false, 'version' => 'absent', 'status' => 'absent' ) );
        }
        $state = $this->plugin_state( $plugin );
        if ( is_wp_error( $state ) ) { return $state; }
        return array( 'slug' => $slug, 'plugin' => $plugin, 'value' => array( 'source' => 'wordpress.org', 'official_version' => $official['version'], 'installed' => true, 'version' => $state['value']['version'], 'status' => $state['value']['status'] ) );
    }

    private function official_wordpress_org_plugin_information( string $slug ): array|\WP_Error {
        if ( sanitize_key( $slug ) !== $slug || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_slug_invalid', __( 'The WordPress.org plugin slug is invalid.', 'miraqlum-operator-extra' ), 400 );
        }
        $this->load_plugin_api();
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        $api = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'short_description' => false, 'description' => false, 'sections' => false, 'versions' => false ) ) );
        if ( is_wp_error( $api ) ) { return $api; }
        if ( ! is_object( $api ) || ! isset( $api->slug, $api->version, $api->download_link ) || ! hash_equals( $slug, (string) $api->slug ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_unverified', __( 'WordPress.org did not return an exact plugin identity.', 'miraqlum-operator-extra' ), 409 );
        }
        $version = (string) $api->version;
        $package = (string) $api->download_link;
        if ( ! $this->is_canonical_wordpress_org_package( $package, $slug, $version ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_package_unverified', __( 'The WordPress.org package URL is not canonical.', 'miraqlum-operator-extra' ), 409 );
        }
        return array( 'slug' => $slug, 'version' => $version, 'package' => $package );
    }

    private function installed_plugin_for_wordpress_org_slug( string $slug ): string|\WP_Error|null {
        $this->load_plugin_api();
        $updates = get_site_transient( 'update_plugins' );
        if ( ! isset( $updates->response ) && ! isset( $updates->no_update ) ) {
            // WordPress clears this list whenever a plugin is replaced. Rebuild it before drawing a conclusion.
            wp_update_plugins();
            $updates = get_site_transient( 'update_plugins' );
        }
        $candidates = array();
        $unverified = false;
        foreach ( get_plugins() as $plugin => $data ) {
            $directory = dirname( $plugin );
            if ( '.' !== $directory && $slug !== $directory ) { continue; }
            $entry = is_object( $updates ) && isset( $updates->response[ $plugin ] ) ? $updates->response[ $plugin ] : ( is_object( $updates ) && isset( $updates->no_update[ $plugin ] ) ? $updates->no_update[ $plugin ] : null );
            $entry_slug = is_object( $entry ) && isset( $entry->slug ) ? (string) $entry->slug : '';
            if ( $slug === $entry_slug ) { $candidates[] = $plugin; }
            elseif ( $slug === $directory ) { $unverified = true; }
            // A single file in the plugins folder matters only when its own name points to this plugin.
            elseif ( '' === $entry_slug && in_array( $slug, array( basename( $plugin, '.php' ), sanitize_title( $data['Name'] ), $data['TextDomain'] ), true ) ) { $unverified = true; }
        }
        $candidates = array_values( array_unique( $candidates ) );
        if ( count( $candidates ) > 1 ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_ambiguous', __( 'More than one installed plugin matches the WordPress.org slug.', 'miraqlum-operator-extra' ), 409 );
        }
        if ( $unverified ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_unverified', __( 'The installed plugin cannot be bound unambiguously to a WordPress.org slug.', 'miraqlum-operator-extra' ), 409 );
        }
        return $candidates[0] ?? null;
    }



    private function delete_inactive_plugin( string $plugin ): bool|\WP_Error {
        if ( ! current_user_can( 'delete_plugins' ) ) { return $this->maintenance_error( 'miraqlum_plugin_delete_forbidden', __( 'This account cannot delete plugins.', 'miraqlum-operator-extra' ), 403 ); }
        $this->load_plugin_api();
        if ( is_plugin_active( $plugin ) || is_plugin_active_for_network( $plugin ) || \WP_Plugin_Dependencies::has_active_dependents( $plugin ) ) { return $this->maintenance_error( 'miraqlum_plugin_delete_active', __( 'An active plugin cannot be deleted.', 'miraqlum-operator-extra' ), 409 ); }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $allowed = Authority::before_effect();
        if ( is_wp_error( $allowed ) ) { return $allowed; }
        $result = delete_plugins( array( $plugin ) );
        if ( is_wp_error( $result ) ) { return $result; }
        if ( true === $result ) { wp_clean_plugins_cache(); }
        return true === $result ? true : $this->maintenance_error( 'miraqlum_plugin_delete_failed', __( 'WordPress did not confirm plugin deletion.', 'miraqlum-operator-extra' ), 500 );
    }

    private function update_plugin_to_offered_version( string $plugin, string $current_version, string $desired_version ): bool|\WP_Error {
        if ( ! current_user_can( 'update_plugins' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_update_forbidden', __( 'This account cannot update plugins.', 'miraqlum-operator-extra' ), 403 );
        }
        if ( ! version_compare( $desired_version, $current_version, '>' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_downgrade_unsupported', __( 'Only the exact currently offered newer plugin version can be installed.', 'miraqlum-operator-extra' ), 409 );
        }
        $this->load_plugin_api();
        // Abilities execute in a REST request, where wp-admin/includes/file.php
        // is not loaded implicitly. The upgrader skin needs the Filesystem API
        // functions from that file before it can acquire native filesystem access.
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        if ( ! function_exists( 'request_filesystem_credentials' ) || ! function_exists( 'WP_Filesystem' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_filesystem_api_unavailable', __( 'The WordPress Filesystem API is unavailable for this plugin update.', 'miraqlum-operator-extra' ), 500 );
        }
        wp_update_plugins();
        $updates = get_site_transient( 'update_plugins' );
        $offer = is_object( $updates ) && isset( $updates->response[ $plugin ] ) ? $updates->response[ $plugin ] : null;
        if ( ! is_object( $offer ) || ! isset( $offer->new_version ) || ! hash_equals( (string) $offer->new_version, $desired_version )
            || ( isset( $offer->plugin ) && $offer->plugin !== $plugin ) || empty( $offer->package )
            || 'https' !== wp_parse_url( $offer->package, PHP_URL_SCHEME ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_update_offer_changed', __( 'The authoritative WordPress update offer does not match the approved target version.', 'miraqlum-operator-extra' ), 409 );
        }
        $skin = new \Automatic_Upgrader_Skin();
        $allowed = Authority::before_effect();
        if ( is_wp_error( $allowed ) ) { return $allowed; }
        $result = ( new \Plugin_Upgrader( $skin ) )->upgrade( $plugin, array( 'clear_update_cache' => true ) );
        if ( is_wp_error( $result ) ) { return $result; }
        if ( true !== $result ) {
            return $this->maintenance_error( 'miraqlum_plugin_update_failed', __( 'WordPress did not confirm the plugin update.', 'miraqlum-operator-extra' ), 500 );
        }
        return true;
    }

    private function replace_with_official_version( string $plugin, string $desired_version, bool $current_only = false ): bool|\WP_Error {
        if ( ! current_user_can( 'update_plugins' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_update_forbidden', __( 'This account cannot update plugins.', 'miraqlum-operator-extra' ), 403 );
        }
        $history = $this->official_wordpress_org_plugin_history( $plugin );
        if ( is_wp_error( $history ) ) { return $history; }
        if ( ! isset( $history['versions'][ $desired_version ] ) || ( $current_only && $desired_version !== $history['official_version'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_version_unavailable', __( 'WordPress.org could not confirm the approved plugin release.', 'miraqlum-operator-extra' ), 409 );
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        if ( ! function_exists( 'request_filesystem_credentials' ) || ! function_exists( 'WP_Filesystem' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_filesystem_api_unavailable', __( 'WordPress could not open the plugin files for this version change.', 'miraqlum-operator-extra' ), 500 );
        }
        $skin = new \Automatic_Upgrader_Skin( array( 'plugin' => $plugin ) );
        $allowed = Authority::before_effect();
        if ( is_wp_error( $allowed ) ) { return $allowed; }
        $result = ( new \Plugin_Upgrader( $skin ) )->install(
            $history['versions'][ $desired_version ],
            array( 'clear_update_cache' => true, 'overwrite_package' => true )
        );
        if ( is_wp_error( $result ) ) { return $result; }
        if ( true !== $result ) {
            return $this->maintenance_error( 'miraqlum_plugin_restore_failed', __( 'WordPress did not confirm the plugin version change.', 'miraqlum-operator-extra' ), 500 );
        }
        $after = $this->plugin_state( $plugin );
        if ( is_wp_error( $after ) ) { return $after; }
        return hash_equals( $desired_version, $after['value']['version'] )
            ? true
            : $this->maintenance_error( 'miraqlum_plugin_restore_version_mismatch', __( 'The installed plugin version does not match the approved WordPress.org release.', 'miraqlum-operator-extra' ), 500 );
    }

    private function official_wordpress_org_plugin_history( string $plugin ): array|\WP_Error {
        $this->load_plugin_api();
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        $plugins = get_plugins();
        if ( ! isset( $plugins[ $plugin ] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_not_installed', __( 'The exact plugin is not installed.', 'miraqlum-operator-extra' ), 404 );
        }
        wp_update_plugins();
        $updates = get_site_transient( 'update_plugins' );
        $offer = is_object( $updates ) && isset( $updates->response[ $plugin ] ) ? $updates->response[ $plugin ] : null;
        if ( ! is_object( $offer ) && is_object( $updates ) && isset( $updates->no_update[ $plugin ] ) ) {
            $offer = $updates->no_update[ $plugin ];
        }
        $slug = is_object( $offer ) && isset( $offer->slug ) ? (string) $offer->slug : '';
        $directory = dirname( $plugin );
        if ( '' === $slug || sanitize_key( $slug ) !== $slug || ( '.' !== $directory && ( false !== strpos( $directory, '/' ) || ! hash_equals( $directory, $slug ) ) ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_unverified', __( 'The installed plugin cannot be bound unambiguously to a WordPress.org slug.', 'miraqlum-operator-extra' ), 409 );
        }
        $update_uri = isset( $plugins[ $plugin ]['UpdateURI'] ) ? trim( (string) $plugins[ $plugin ]['UpdateURI'] ) : '';
        if ( '' !== $update_uri ) {
            $uri = wp_parse_url( $update_uri );
            $expected_path = '/plugins/' . $slug . '/';
            if ( ! is_array( $uri ) || 'https' !== ( $uri['scheme'] ?? '' ) || 'wordpress.org' !== strtolower( (string) ( $uri['host'] ?? '' ) ) || $expected_path !== trailingslashit( (string) ( $uri['path'] ?? '' ) ) ) {
                return $this->maintenance_error( 'miraqlum_wordpress_org_identity_unverified', __( 'The installed plugin declares a non-WordPress.org update identity.', 'miraqlum-operator-extra' ), 409 );
            }
        }
        $api = plugins_api( 'plugin_information', array(
            'slug' => $slug,
            'fields' => array(
                'short_description' => false,
                'description' => false,
                'sections' => false,
                'versions' => true,
            ),
        ) );
        if ( is_wp_error( $api ) ) { return $api; }
        if ( ! is_object( $api ) || ! isset( $api->slug, $api->versions ) || ! hash_equals( $slug, (string) $api->slug ) || ! is_array( $api->versions ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_unverified', __( 'WordPress.org did not return an exact release history for the installed plugin.', 'miraqlum-operator-extra' ), 409 );
        }
        $versions = array();
        foreach ( $api->versions as $version => $package_url ) {
            $version = (string) $version;
            $package_url = (string) $package_url;
            if ( ! preg_match( '/^[0-9][0-9A-Za-z._+-]{0,79}$/', $version ) || ! $this->is_canonical_wordpress_org_package( $package_url, $slug, $version ) ) { continue; }
            $versions[ $version ] = $package_url;
        }
        if ( ! isset( $versions[ (string) $plugins[ $plugin ]['Version'] ] ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_current_version_unverified', __( 'The installed version is not present in the verified WordPress.org release history.', 'miraqlum-operator-extra' ), 409 );
        }
        return array( 'slug' => $slug, 'versions' => $versions, 'official_version' => (string) ( $api->version ?? '' ) );
    }

    private function is_canonical_wordpress_org_package( string $url, string $slug, string $version ): bool {
        $parts = wp_parse_url( $url );
        return is_array( $parts )
            && 'https' === ( $parts['scheme'] ?? '' )
            && 'downloads.wordpress.org' === strtolower( (string) ( $parts['host'] ?? '' ) )
            && ! array_intersect( array( 'port', 'user', 'pass', 'query', 'fragment' ), array_keys( $parts ) )
            && '/plugin/' . $slug . '.' . $version . '.zip' === ( $parts['path'] ?? '' );
    }

    private function change_plugin_status( string $plugin, string $desired_status, bool $update_reactivation = false ): bool|\WP_Error {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_status_forbidden', __( 'This account cannot change plugin activation.', 'miraqlum-operator-extra' ), 403 );
        }
        $this->load_plugin_api();
        if ( 'active' === $desired_status ) {
            // Re-read the new header: Core's dependency graph may still describe the old loaded version.
            wp_clean_plugins_cache( false );
            $headers = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false );
            $dependencies = preg_split( '/\s*,\s*/', (string) ( $headers['RequiresPlugins'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
            foreach ( $dependencies as $dependency ) {
                $path = class_exists( '\WP_Plugin_Dependencies' ) ? \WP_Plugin_Dependencies::get_dependency_filepath( $dependency ) : false;
                // A new dependency header may not be in Core's already initialized graph.
                if ( ! is_string( $path ) ) {
                    foreach ( array_keys( get_plugins() ) as $installed_file ) {
                        $slug = str_contains( $installed_file, '/' ) ? dirname( $installed_file ) : basename( $installed_file, '.php' );
                        if ( $slug === $dependency ) { $path = $installed_file; break; }
                    }
                }
                if ( ! is_string( $path ) || ! is_plugin_active( $path ) ) { return $this->maintenance_error( 'plugin_missing_dependencies', __( 'A dependency declared by the installed plugin must be installed and active before activation.', 'miraqlum-operator-extra' ), 409 ); }
            }
            // WordPress updates preserve activation silently; first activation hooks are not update hooks.
            $allowed = Authority::before_effect();
            if ( is_wp_error( $allowed ) ) { return $allowed; }
            $result = activate_plugin( $plugin, '', false, $update_reactivation );
            return is_wp_error( $result ) ? $result : true;
        }
        if ( class_exists( '\\WP_Plugin_Dependencies' ) && \WP_Plugin_Dependencies::has_active_dependents( $plugin ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_has_active_dependents', __( 'The plugin has active dependents and cannot be deactivated safely.', 'miraqlum-operator-extra' ), 409 );
        }
        $allowed = Authority::before_effect();
        if ( is_wp_error( $allowed ) ) { return $allowed; }
        deactivate_plugins( $plugin, false, false );
        return is_plugin_active( $plugin )
            ? $this->maintenance_error( 'miraqlum_plugin_deactivation_failed', __( 'WordPress did not confirm plugin deactivation.', 'miraqlum-operator-extra' ), 500 )
            : true;
    }

    private function plugin_state( string $plugin ): array|\WP_Error {
        $this->load_plugin_api();
        if ( ! preg_match( '#^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)?\\.php$#', $plugin ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_basename_invalid', __( 'The plugin basename is invalid.', 'miraqlum-operator-extra' ), 400 );
        }
        $plugins = get_plugins();
        if ( ! isset( $plugins[ $plugin ] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_not_installed', __( 'The exact plugin is not installed.', 'miraqlum-operator-extra' ), 404 );
        }
        $status = $this->plugin_status( $plugin );
        if ( 'network-active' === $status ) {
            return $this->maintenance_error( 'miraqlum_plugin_network_scope_unsupported', __( 'Network-active plugin maintenance requires an explicit network-scoped contract.', 'miraqlum-operator-extra' ), 409 );
        }
        return array( 'plugin' => $plugin, 'value' => array( 'version' => (string) $plugins[ $plugin ]['Version'], 'status' => $status ) );
    }

    private function plugin_status( string $plugin ): string {
        if ( is_multisite() && is_plugin_active_for_network( $plugin ) ) { return 'network-active'; }
        return is_plugin_active( $plugin ) ? 'active' : 'inactive';
    }

    private function load_plugin_api(): void {
        if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
            // These native functions are not loaded by ordinary REST bootstrap.
            // Callers immediately use them for exact installed-target inspection.
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
    }

    private function maintenance_error( string $code, string $message, int $status ): \WP_Error {
        return new \WP_Error( $code, $message, array( 'status' => $status ) );
    }
}
