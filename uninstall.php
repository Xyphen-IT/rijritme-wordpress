<?php

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('rijritme_settings');
delete_option('rijritme_prices');
delete_option('rijritme_site_key_state');
delete_transient('rijritme_refresh_lock');
delete_transient('rijritme_latest_release');
delete_transient('rijritme_trial_offer');
delete_transient('rijritme_trial_next');
wp_clear_scheduled_hook('rijritme_refresh');
