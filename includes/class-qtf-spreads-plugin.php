<?php

if (! defined('ABSPATH')) {
    exit;
}

class QTF_Spreads_Plugin {
    /** @var QTF_Spreads_Settings */
    private $settings;
    /** @var QTF_Spreads_Cache */
    private $cache;
    /** @var QTF_Spreads_API */
    private $api;
    /** @var QTF_Spreads_Cron */
    private $cron;
    /** @var QTF_Spreads_Renderer */
    private $renderer;
    /** @var QTF_Spreads_REST */
    private $rest;

    public function init() {
        $this->settings = new QTF_Spreads_Settings();
        $this->cache    = new QTF_Spreads_Cache($this->settings);
        $this->api      = new QTF_Spreads_API($this->settings);
        $this->cron     = new QTF_Spreads_Cron($this->settings, $this->api, $this->cache);
        $this->renderer = new QTF_Spreads_Renderer($this->settings, $this->cache);
        $this->rest     = new QTF_Spreads_REST($this->cache);

        add_action('plugins_loaded', [$this, 'load_textdomain']);
        add_action('admin_init', [$this->settings, 'register_settings']);
        add_action('admin_menu', [$this->settings, 'register_menu']);
        add_action('admin_notices', [$this->settings, 'maybe_render_admin_notice']);

        add_filter('cron_schedules', [$this->cron, 'register_cron_schedule']);
        add_action(QTF_SPREADS_CRON_HOOK, [$this->cron, 'refresh_prices']);
        add_action('init', [$this->cron, 'ensure_schedule']);

        add_shortcode('qtf_live_spreads', [$this->renderer, 'render_shortcode']);
        add_action('wp_enqueue_scripts', [$this->renderer, 'conditionally_enqueue_assets']);

        add_action('rest_api_init', [$this->rest, 'register_routes']);
    }

    public function load_textdomain() {
        load_plugin_textdomain(QTF_SPREADS_TEXT_DOMAIN, false, dirname(plugin_basename(QTF_SPREADS_FILE)) . '/languages');
    }

    public static function activate() {
        // Register custom interval before scheduling.
        $tmp_settings = new QTF_Spreads_Settings();
        $tmp_cache    = new QTF_Spreads_Cache($tmp_settings);
        $tmp_api      = new QTF_Spreads_API($tmp_settings);
        $tmp_cron     = new QTF_Spreads_Cron($tmp_settings, $tmp_api, $tmp_cache);
        add_filter('cron_schedules', [$tmp_cron, 'register_cron_schedule']);

        $tmp_cron->ensure_schedule();
        if (! wp_next_scheduled(QTF_SPREADS_CRON_HOOK)) {
            wp_schedule_event(time() + 5, 'qtf_spreads_every_minute', QTF_SPREADS_CRON_HOOK);
        }

        // Prime cache once asynchronously-ish (still okay on activation, not page render).
        if (function_exists('spawn_cron')) {
            spawn_cron();
        }
    }

    public static function deactivate() {
        $timestamp = wp_next_scheduled(QTF_SPREADS_CRON_HOOK);
        while ($timestamp) {
            wp_unschedule_event($timestamp, QTF_SPREADS_CRON_HOOK);
            $timestamp = wp_next_scheduled(QTF_SPREADS_CRON_HOOK);
        }
        delete_transient('qtf_spreads_refresh_lock');
    }
}
