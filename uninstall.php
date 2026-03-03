<?php

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('qtf_spreads_settings');
delete_transient('qtf_spreads_prices_fresh');
delete_transient('qtf_spreads_prices_stale');
delete_transient('qtf_spreads_last_updated');
delete_transient('qtf_spreads_market_status');
delete_transient('qtf_spreads_refresh_lock');
