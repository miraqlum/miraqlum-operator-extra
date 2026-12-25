<?php
/**
 * Plugin Name: MiraQlum Operator Extra
 * Description: Free add-on for MiraQlum Operator: supported WordPress plugin and theme maintenance, website code and service integrations, with your permission.
 * Plugin URI: https://github.com/miraqlum/miraqlum-operator-extra
 * Author URI: https://operator.miraqlum.com/
 * Version: 1.1.4
 * Requires PHP: 8.1
 * Requires at least: 6.9
 * Author: MiraQlum
 * License: GPL-2.0-or-later
 * Update URI: https://github.com/miraqlum/miraqlum-operator-extra
 * Text Domain: miraqlum-operator-extra
 * Domain Path: /languages
 */
namespace MiraQlum\OperatorExtra;

defined( 'ABSPATH' ) || exit;
const VERSION = '1.1.4';
const PLUGIN_FILE = __FILE__;

require_once __DIR__ . '/includes/local-state.php';
require_once __DIR__ . '/includes/maintenance.php';
require_once __DIR__ . '/includes/authority.php';
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/updater.php';
require_once __DIR__ . '/includes/integrations.php';
require_once __DIR__ . '/includes/code-placement.php';

add_action( 'init', static function () {
    load_plugin_textdomain( 'miraqlum-operator-extra', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
} );
add_action( 'plugins_loaded', static function () {
    Authority::register_hooks();
    Admin::register_hooks();
    Updater::register_hooks();
} );
register_deactivation_hook( __FILE__, static function () {
    $result = Authority::revoke();
    if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_message() ) ); }
} );
