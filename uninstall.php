<?php

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('rijritme_settings');
delete_option('rijritme_prices');
delete_transient('rijritme_refresh_lock');
delete_transient('rijritme_latest_release');
wp_clear_scheduled_hook('rijritme_refresh');
