<?php

if (! defined('ABSPATH')) {
    exit;
}

class QTF_Spreads_Cron {
    /** @var QTF_Spreads_Settings */
    private $settings;
    /** @var QTF_Spreads_API */
    private $api;
    /** @var QTF_Spreads_Cache */
    private $cache;

    public function __construct(QTF_Spreads_Settings $settings, QTF_Spreads_API $api, QTF_Spreads_Cache $cache) {
        $this->settings = $settings;
        $this->api      = $api;
        $this->cache    = $cache;
    }

    public function register_cron_schedule($schedules) {
        $schedules['qtf_spreads_every_minute'] = [
            'interval' => 60,
            'display'  => __('Every Minute (QT Spreads)', 'qtf-spreads'),
        ];
        return $schedules;
    }

    public function ensure_schedule() {
        if (! wp_next_scheduled(QTF_SPREADS_CRON_HOOK)) {
            wp_schedule_event(time() + 10, 'qtf_spreads_every_minute', QTF_SPREADS_CRON_HOOK);
        }
    }

    public function refresh_prices() {
        if (! $this->cache->acquire_lock()) {
            return;
        }

        try {
            if (! $this->settings->has_credentials()) {
                error_log('QTF Spreads: Missing credentials, cron refresh skipped.');
                return;
            }

            $fetched = $this->api->fetch_all_prices();
            if (is_wp_error($fetched)) {
                error_log('QTF Spreads: ' . $fetched->get_error_message());
                $this->fallback_on_total_failure();
                return;
            }

            $merged = $this->merge_with_previous($fetched);

            $all_failed = true;
            foreach ($merged['symbols'] as $row) {
                if (isset($row['status']) && $row['status'] === 'ok') {
                    $all_failed = false;
                    break;
                }
            }

            if ($all_failed) {
                error_log('QTF Spreads: All symbol refreshes failed; serving stale fallback.');
                $merged['market_closed'] = true;
                $this->cache->update_stale_on_failure($merged);
                return;
            }

            $this->cache->write_success($merged);
        } finally {
            $this->cache->release_lock();
        }
    }

    private function fallback_on_total_failure() {
        $stale = $this->cache->get_stale();
        if (is_array($stale)) {
            $stale['source'] = 'stale';
            $this->cache->update_stale_on_failure($stale);
        }
    }

    private function merge_with_previous(array $fetched) {
        $previous = $this->cache->get_best_available();
        if (! is_array($previous) || empty($previous['symbols']) || ! is_array($previous['symbols'])) {
            return $fetched;
        }

        $merged = $fetched;
        foreach ($previous['symbols'] as $code => $old_row) {
            if (! isset($merged['symbols'][$code])) {
                $merged['symbols'][$code] = $old_row;
                continue;
            }
            $new_row = $merged['symbols'][$code];
            if (($new_row['status'] ?? '') === 'failed') {
                // Keep last known prices but mark failed for UI hint.
                $merged['symbols'][$code] = array_merge($old_row, ['status' => 'failed']);
            }
        }

        return $merged;
    }
}
