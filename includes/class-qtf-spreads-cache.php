<?php

if (! defined('ABSPATH')) {
    exit;
}

class QTF_Spreads_Cache {
    const FRESH_KEY       = 'qtf_spreads_prices_fresh';
    const STALE_KEY       = 'qtf_spreads_prices_stale';
    const LAST_UPDATED    = 'qtf_spreads_last_updated';
    const MARKET_STATUS   = 'qtf_spreads_market_status';
    const REFRESH_LOCK    = 'qtf_spreads_refresh_lock';
    const STALE_TTL       = 300;
    const LOCK_TTL        = 55;

    /** @var QTF_Spreads_Settings */
    private $settings;

    public function __construct(QTF_Spreads_Settings $settings) {
        $this->settings = $settings;
    }

    public function get_fresh() {
        $data = get_transient(self::FRESH_KEY);
        return is_array($data) ? $data : null;
    }

    public function get_stale() {
        $data = get_transient(self::STALE_KEY);
        return is_array($data) ? $data : null;
    }

    public function get_best_available() {
        $fresh = $this->get_fresh();
        if ($fresh) {
            $fresh['source'] = 'fresh';
            return $fresh;
        }
        $stale = $this->get_stale();
        if ($stale) {
            $stale['source'] = 'stale';
            return $stale;
        }
        return null;
    }

    public function write_success(array $payload) {
        $payload['source'] = 'fresh';
        set_transient(self::FRESH_KEY, $payload, $this->settings->get_cache_ttl());
        set_transient(self::STALE_KEY, $payload, self::STALE_TTL);
        set_transient(self::LAST_UPDATED, (int) ($payload['updated_at'] ?? time()), self::STALE_TTL);
        set_transient(self::MARKET_STATUS, ! empty($payload['market_closed']) ? 'closed' : 'open', self::STALE_TTL);
    }

    public function update_stale_on_failure(array $merged_payload) {
        $merged_payload['source'] = 'stale';
        set_transient(self::STALE_KEY, $merged_payload, self::STALE_TTL);
        if (! empty($merged_payload['updated_at'])) {
            set_transient(self::LAST_UPDATED, (int) $merged_payload['updated_at'], self::STALE_TTL);
        }
        set_transient(self::MARKET_STATUS, ! empty($merged_payload['market_closed']) ? 'closed' : 'open', self::STALE_TTL);
    }

    public function get_last_updated() {
        return (int) get_transient(self::LAST_UPDATED);
    }

    public function acquire_lock() {
        if (get_transient(self::REFRESH_LOCK)) {
            return false;
        }
        set_transient(self::REFRESH_LOCK, 1, self::LOCK_TTL);
        return true;
    }

    public function release_lock() {
        delete_transient(self::REFRESH_LOCK);
    }
}
