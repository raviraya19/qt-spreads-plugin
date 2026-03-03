<?php
/**
 * Plugin Name: QT Funded Live Spreads
 * Description: Live spreads widget for QT Funded using MetaAPI with WP-Cron background refresh and cache-only rendering.
 * Version: 1.0.0
 * Author: OpenAI
 * Text Domain: qtf-spreads
 * Requires at least: 6.0
 * Requires PHP: 7.4
 */

if (! defined('ABSPATH')) {
    exit;
}

define('QTF_SPREADS_VERSION', '1.0.0');
define('QTF_SPREADS_FILE', __FILE__);
define('QTF_SPREADS_DIR', plugin_dir_path(__FILE__));
define('QTF_SPREADS_URL', plugin_dir_url(__FILE__));
define('QTF_SPREADS_OPTION_GROUP', 'qtf_spreads_settings_group');
define('QTF_SPREADS_OPTION_NAME', 'qtf_spreads_settings');
define('QTF_SPREADS_CRON_HOOK', 'qtf_spreads_refresh_prices_event');
define('QTF_SPREADS_TEXT_DOMAIN', 'qtf-spreads');

require_once QTF_SPREADS_DIR . 'includes/class-qtf-spreads-plugin.php';
require_once QTF_SPREADS_DIR . 'includes/class-qtf-spreads-settings.php';
require_once QTF_SPREADS_DIR . 'includes/class-qtf-spreads-cache.php';
require_once QTF_SPREADS_DIR . 'includes/class-qtf-spreads-api.php';
require_once QTF_SPREADS_DIR . 'includes/class-qtf-spreads-cron.php';
require_once QTF_SPREADS_DIR . 'includes/class-qtf-spreads-renderer.php';
require_once QTF_SPREADS_DIR . 'includes/class-qtf-spreads-rest.php';

function qtf_spreads_bootstrap() {
    $plugin = new QTF_Spreads_Plugin();
    $plugin->init();
    return $plugin;
}

$GLOBALS['qtf_spreads_plugin'] = qtf_spreads_bootstrap();

register_activation_hook(__FILE__, ['QTF_Spreads_Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['QTF_Spreads_Plugin', 'deactivate']);
