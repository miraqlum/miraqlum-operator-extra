<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'mqextra_grant' );
global $wpdb;
$mqextra_markers = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'mqextra_op_' ) . '%' ) );
foreach ( $mqextra_markers as $mqextra_marker ) { delete_option( $mqextra_marker ); }
