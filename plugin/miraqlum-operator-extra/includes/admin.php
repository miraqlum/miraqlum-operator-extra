<?php
namespace MiraQlum\OperatorExtra;

defined( 'ABSPATH' ) || exit;

final class Admin {
    private const SLUG = 'miraqlum-operator-extra';
    public const ICON = 'assets/miraqlum-operator-extra-icon.png';

    public static function register_hooks(): void {
        add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
        add_action( 'admin_enqueue_scripts', array( self::class, 'plugin_list_icon' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), array( self::class, 'action_links' ) );
        add_action( 'admin_post_mqextra_grant', array( self::class, 'save' ) );
        add_action( 'admin_post_mqextra_revoke', array( self::class, 'remove' ) );
    }

    public static function on_activation( bool $network_wide ): void {
        global $pagenow;
        if ( $network_wide || is_multisite() || ! is_admin() || 'plugins.php' !== $pagenow || wp_doing_ajax() || wp_doing_cron()
            || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! current_user_can( 'manage_options' ) ) { return; }
        $file = plugin_basename( PLUGIN_FILE );
        if ( ( $_GET['action'] ?? '' ) !== 'activate' || $file !== wp_unslash( $_GET['plugin'] ?? '' )
            || ! is_string( $_GET['_wpnonce'] ?? null ) || ! wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ), 'activate-plugin_' . $file ) ) { return; }
        // Core sends its success redirect only after activation has completed. Leave error redirects alone.
        add_filter( 'wp_redirect', static function ( $location ) {
            $parts = explode( '?', $location, 2 );
            if ( $parts[0] !== self_admin_url( 'plugins.php' ) ) { return $location; }
            wp_parse_str( $parts[1] ?? '', $query );
            return 'true' === ( $query['activate'] ?? '' ) ? self::url() : $location;
        } );
    }

    public static function plugin_list_icon( string $hook ): void {
        if ( 'plugins.php' === $hook ) {
            $selector = '.plugins tr[data-plugin=' . wp_json_encode( plugin_basename( PLUGIN_FILE ) ) . '] .plugin-title > strong::before';
        } elseif ( 'plugin-install.php' === $hook && self::SLUG === ( $_GET['plugin'] ?? '' ) && 'plugin-information' === ( $_GET['tab'] ?? '' ) ) {
            $selector = '#plugin-information-title h2::before';
        } else { return; }
        $url = wp_json_encode( plugins_url( self::ICON, PLUGIN_FILE ) );
        wp_add_inline_style( 'common', $selector . '{content:"";display:inline-block;width:28px;height:28px;vertical-align:middle;margin-inline-end:7px;background:center/contain no-repeat url(' . $url . ')}' );
    }

    private static function parent_slug(): string {
        return defined( 'MiraQlum\\Operator\\ADMIN_SLUG' ) ? \MiraQlum\Operator\ADMIN_SLUG : 'options-general.php';
    }

    private static function url(): string {
        $page = 'options-general.php' === self::parent_slug() ? 'options-general.php' : 'admin.php';
        return add_query_arg( 'page', self::SLUG, admin_url( $page ) );
    }

    public static function menu(): void {
        $hook = add_submenu_page( self::parent_slug(), __( 'MiraQlum Operator Extra', 'miraqlum-operator-extra' ),
            __( 'Extra', 'miraqlum-operator-extra' ), 'manage_options', self::SLUG, array( self::class, 'screen' ) );
        if ( $hook ) {
            add_action( 'admin_print_styles-' . $hook, static function () {
                wp_enqueue_style( 'miraqlum-operator-extra-admin', plugins_url( 'assets/admin.css', PLUGIN_FILE ), array(), VERSION );
            } );
        }
    }

    public static function action_links( array $links ): array {
        if ( current_user_can( 'manage_options' ) ) {
            array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'miraqlum-operator-extra' ) . '</a>' );
        }
        return $links;
    }

    private static function state_text( string $state ): array {
        switch ( $state ) {
            case 'ready':
                return array( __( 'Ready to use', 'miraqlum-operator-extra' ), __( 'Your permissions are active. Ask for a task in your existing AI conversation.', 'miraqlum-operator-extra' ) );
            case 'saved':
                return array( __( 'Permissions saved', 'miraqlum-operator-extra' ), __( 'Continue in your existing AI conversation. Review the first task there when prompted.', 'miraqlum-operator-extra' ) );
            case 'pending':
                return array( __( 'Waiting for confirmation', 'miraqlum-operator-extra' ), __( 'Your choices are saved on this site. Save again to check whether they are ready to use.', 'miraqlum-operator-extra' ) );
            case 'error':
                return array( __( 'Confirmation unavailable', 'miraqlum-operator-extra' ), __( 'Your choices are saved on this site. Check the Operator connection, then save again.', 'miraqlum-operator-extra' ) );
            case 'inactive':
                return array( __( 'Permissions need attention', 'miraqlum-operator-extra' ), __( 'Review your choices and save again to use them with the current Operator connection.', 'miraqlum-operator-extra' ) );
            default:
                return array( __( 'No permissions selected', 'miraqlum-operator-extra' ), __( 'Select the tasks you want to allow on this site.', 'miraqlum-operator-extra' ) );
        }
    }

    public static function screen(): void {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $status = Authority::refresh_status();
        $selected = $status['scopes'] ?? array();
        $code_allowed = in_array( 'frontend_code', $selected, true );
        $review_code = ! $code_allowed && in_array( 'integrations', $selected, true );
        $has_base = defined( 'MiraQlum\\Operator\\ADMIN_SLUG' );
        $connected = (bool) Authority::base();
        $supported = ! is_multisite();
        $enabled = $connected && $supported;
        $state = $status ? ( $status['sync_state'] ?? 'inactive' ) : 'empty';
        if ( ! $supported ) {
            $title = __( 'Single-site WordPress required', 'miraqlum-operator-extra' );
            $detail = __( 'Extra currently supports individual WordPress sites. It cannot manage a multisite network.', 'miraqlum-operator-extra' );
        } elseif ( ! $connected ) {
            $title = __( 'Connect Operator first', 'miraqlum-operator-extra' );
            $detail = $has_base ? __( 'Open the Operator connection on this site, then return here to choose tasks.', 'miraqlum-operator-extra' )
                : __( 'Install and activate MiraQlum Operator, then connect this site.', 'miraqlum-operator-extra' );
        } else {
            list( $title, $detail ) = self::state_text( $state );
            if ( 'ready' === $state && $code_allowed && ! in_array( 'maintenance', $selected, true )
                && ! Code_Placement::providers() && ! Integrations::operations() ) {
                $detail = __( 'Your permission is active. Describe the task in your AI conversation so it can check suitable options for this site.', 'miraqlum-operator-extra' );
            }
        }

        $feedback = isset( $_GET['mqextra_notice'] ) && is_string( $_GET['mqextra_notice'] ) ? sanitize_key( wp_unslash( $_GET['mqextra_notice'] ) ) : '';
        ?>
        <div class="wrap mqextra-admin">
            <header class="mqextra-heading">
                <div class="mqextra-brand">
                    <img alt="" width="44" height="44" src="<?php echo esc_url( plugins_url( self::ICON, PLUGIN_FILE ) ); ?>">
                    <h1><?php echo esc_html__( 'MiraQlum Operator Extra', 'miraqlum-operator-extra' ); ?></h1>
                </div>
                <span class="mqextra-version"><?php
                    /* translators: %s: installed Extra plugin version. */
                    echo esc_html( sprintf( __( 'Plugin version v%s', 'miraqlum-operator-extra' ), VERSION ) );
                ?></span>
            </header>
            <?php if ( 'failed' === $feedback ) : ?>
                <div class="notice notice-error"><p><?php echo esc_html__( 'WordPress could not save this change. Review the current permissions below and try again.', 'miraqlum-operator-extra' ); ?></p></div>
            <?php elseif ( 'removed' === $feedback && ! $status ) : ?>
                <div class="notice notice-success"><p><?php echo esc_html__( 'All Extra permissions have been removed from this site.', 'miraqlum-operator-extra' ); ?></p></div>
            <?php endif; ?>
            <section class="mqextra-panel" aria-labelledby="mqextra-state">
                <div class="mqextra-status mqextra-status-<?php echo esc_attr( $enabled ? $state : 'inactive' ); ?>">
                    <h2 id="mqextra-state"><?php echo esc_html( $title ); ?></h2>
                    <p><?php echo esc_html( $detail ); ?></p>
                    <?php if ( $supported && ! $connected ) : ?>
                        <?php if ( $has_base ) : ?>
                            <a href="<?php echo esc_url( add_query_arg( array( 'page' => self::parent_slug(), 'tab' => 'connection' ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html__( 'Open Operator connection', 'miraqlum-operator-extra' ); ?></a>
                        <?php else : ?>
                            <a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php echo esc_html__( 'Open Plugins', 'miraqlum-operator-extra' ); ?></a>
                            <a href="https://wordpress.org/plugins/miraqlum-operator/"><?php echo esc_html__( 'Get MiraQlum Operator on WordPress.org', 'miraqlum-operator-extra' ); ?></a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="mqextra_grant">
                    <?php wp_nonce_field( 'mqextra_grant' ); ?>
                    <fieldset <?php disabled( ! $enabled ); ?>>
                        <legend><?php echo esc_html__( 'What can your AI do for you?', 'miraqlum-operator-extra' ); ?></legend>
                        <div class="mqextra-choice">
                            <input id="mqextra-maintenance" type="checkbox" name="scopes[]" value="maintenance" aria-describedby="mqextra-maintenance-description" <?php checked( in_array( 'maintenance', $selected, true ) ); ?>>
                            <div>
                                <label for="mqextra-maintenance"><?php echo esc_html__( 'Manage plugins and themes', 'miraqlum-operator-extra' ); ?></label>
                                <p id="mqextra-maintenance-description"><?php echo esc_html__( 'Install plugins and themes from WordPress.org, apply available updates, or remove items you no longer use.', 'miraqlum-operator-extra' ); ?></p>
                            </div>
                        </div>
                        <div class="mqextra-choice">
                            <input id="mqextra-integrations" type="checkbox" name="scopes[]" value="frontend_code" aria-describedby="mqextra-integrations-description mqextra-code-trust<?php echo $review_code ? ' mqextra-integrations-review' : ''; ?>" <?php checked( $code_allowed ); ?>>
                            <div>
                                <label for="mqextra-integrations"><?php echo esc_html__( 'Add code and external services', 'miraqlum-operator-extra' ); ?></label>
                                <p id="mqextra-integrations-description"><?php echo esc_html__( 'For example, add a tracking tag, pixel, chatbot or site verification code. Your AI checks what this site can use for the task you request.', 'miraqlum-operator-extra' ); ?></p>
                                <p id="mqextra-code-trust"><?php echo esc_html__( 'Only approve code you trust. It runs in your visitors’ browsers.', 'miraqlum-operator-extra' ); ?></p>
                                <?php if ( $review_code ) : ?>
                                    <p id="mqextra-integrations-review"><?php echo esc_html__( 'This permission now covers more tasks. Select it again if you want to allow them.', 'miraqlum-operator-extra' ); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ( $enabled ) : ?>
                            <div class="mqextra-footer">
                                <?php submit_button( __( 'Save permissions', 'miraqlum-operator-extra' ), 'primary', 'submit', false ); ?>
                                <p><?php echo esc_html__( 'To remove a permission, clear its checkbox and save.', 'miraqlum-operator-extra' ); ?></p>
                            </div>
                        <?php endif; ?>
                    </fieldset>
                </form>
            </section>
            <?php if ( ! $enabled && $status ) : ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                    <input type="hidden" name="action" value="mqextra_revoke">
                    <?php wp_nonce_field( 'mqextra_revoke' ); ?>
                    <?php submit_button( __( 'Remove all Extra permissions', 'miraqlum-operator-extra' ), 'secondary' ); ?>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function require_admin(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Local administrator permission is required.', 'miraqlum-operator-extra' ), '', array( 'response' => 403 ) );
        }
    }

    private static function redirect( string $notice = '' ): void {
        $url = self::url();
        wp_safe_redirect( $notice ? add_query_arg( 'mqextra_notice', $notice, $url ) : $url );
        exit;
    }

    public static function save(): void {
        self::require_admin();
        check_admin_referer( 'mqextra_grant' );
        $selected = isset( $_POST['scopes'] ) ? wp_unslash( $_POST['scopes'] ) : array();
        if ( ! is_array( $selected ) || $selected !== array_filter( $selected, 'is_string' ) || array_diff( $selected, array( 'maintenance', 'frontend_code' ) ) ) {
            self::redirect( 'failed' );
        }
        if ( ! $selected ) {
            self::redirect( is_wp_error( Authority::revoke() ) ? 'failed' : 'removed' );
        }
        // The visible code task also covers the original, narrower service integrations.
        if ( in_array( 'frontend_code', $selected, true ) ) { $selected[] = 'integrations'; }
        $result = Authority::save_permissions( $selected );
        $sync_state = Authority::status()['sync_state'] ?? '';
        self::redirect( is_wp_error( $result ) && ! in_array( $sync_state, array( 'pending', 'error' ), true ) ? 'failed' : '' );
    }

    public static function remove(): void {
        self::require_admin();
        check_admin_referer( 'mqextra_revoke' );
        self::redirect( is_wp_error( Authority::revoke() ) ? 'failed' : 'removed' );
    }
}

// Activation may load Extra for the first time after the plugins_loaded action has already run.
register_activation_hook( PLUGIN_FILE, array( Admin::class, 'on_activation' ) );
