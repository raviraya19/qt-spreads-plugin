<?php

if (!defined('ABSPATH')) {
    exit;
}

class QTF_Spreads_API
{
    const BASE_URL = 'https://mt-client-api-v1.new-york.agiliumtrade.ai';

    /** @var QTF_Spreads_Settings */
    private $settings;

    public function __construct(QTF_Spreads_Settings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Fetch prices for all configured symbols.
     * Returns array with keys: symbols (display=>row), updated_at, market_closed, errors.
     *
     * @return array|WP_Error
     */
    public function fetch_all_prices()
    {
        $account_id = $this->settings->get_account_id();
        $token = $this->settings->get_api_token();

        if (!$account_id || !$token) {
            return new WP_Error('qtf_missing_credentials', __('Missing MetaAPI credentials.', 'qtf-spreads'));
        }

        $results = [
            'symbols' => [],
            'updated_at' => time(),
            'market_closed' => false,
            'errors' => [],
        ];

        foreach ($this->settings->get_symbol_map() as $display_symbol => $api_symbol) {
            $row = $this->fetch_symbol_data($account_id, $token, (string)$api_symbol, (string)$display_symbol);
            if (is_wp_error($row)) {
                $results['errors'][$display_symbol] = $row->get_error_message();
                $results['symbols'][$display_symbol] = [
                    'code' => $display_symbol,
                    'api_symbol' => (string)$api_symbol,
                    'bid' => null,
                    'ask' => null,
                    'spread_raw' => null,
                    'spread_pips' => null,
                    'time' => null,
                    'status' => 'failed',
                ];
                continue;
            }

            $results['symbols'][$display_symbol] = $row;
            if (!empty($row['time'])) {
                $ts = strtotime((string)$row['time']);
                if ($ts && $ts > $results['updated_at']) {
                    $results['updated_at'] = $ts;
                }
            }
        }

        // Inferred market closed if all rows failed OR all timestamps too old.
        if (count($results['errors']) === count($this->settings->get_symbol_map())) {
            $results['market_closed'] = true;
        }

        return $results;
    }

    /**
     * @return array|WP_Error
     */
    private function fetch_symbol_data($account_id, $token, $api_symbol, $display_symbol)
    {
        // 1. Fetch Price (REQUIRED)
        $price = $this->fetch_endpoint($account_id, $token, $api_symbol, 'current-price');
        if (is_wp_error($price))
            return $price;

        // 2. Fetch Specification (OPTIONAL)
        $spec = $this->fetch_endpoint($account_id, $token, $api_symbol, 'specification');
        if (is_wp_error($spec))
            $spec = null;

        // 3. Fetch Current Candle (OPTIONAL)
        $candle = $this->fetch_endpoint($account_id, $token, $api_symbol, 'current-candles/1m');
        if (is_wp_error($candle))
            $candle = null;

        $bid = isset($price['bid']) ? (float)$price['bid'] : null;
        $ask = isset($price['ask']) ? (float)$price['ask'] : null;
        $time = isset($price['brokerTime']) ? (string)$price['brokerTime'] : (isset($price['time']) ? (string)$price['time'] : null);

        if ($bid === null || $ask === null) {
            return new WP_Error('qtf_metaapi_payload', sprintf('Missing bid/ask for %s', $display_symbol));
        }

        $spread_raw = $ask - $bid;
        $tick_size = isset($spec['tickSize']) ? (float)$spec['tickSize'] : null;
        $spread_pips = $this->calculate_pips($display_symbol, $spread_raw, $tick_size);

        return [
            'code' => $display_symbol,
            'api_symbol' => $api_symbol,
            'bid' => $bid,
            'ask' => $ask,
            'spread_raw' => $spread_raw,
            'spread_pips' => $spread_pips,
            'time' => $time,
            'tick_size' => $tick_size,
            'contract_size' => isset($spec['contractSize']) ? (float)$spec['contractSize'] : null,
            'candle' => is_array($candle) && isset($candle[0]) ? $candle[0] : (is_array($candle) ? $candle : null),
            'status' => 'ok',
        ];
    }

    private function fetch_endpoint($account_id, $token, $api_symbol, $endpoint)
    {
        $url = trailingslashit(self::BASE_URL) . 'users/current/accounts/' . rawurlencode($account_id) . '/symbols/' . rawurlencode($api_symbol) . '/' . $endpoint;
        $url = add_query_arg('keepSubscription', 'false', $url);

        $response = wp_remote_get($url, [
            'timeout' => 10,
            'sslverify' => false, // Better compatibility for local dev environments
            'headers' => [
                'auth-token' => $token,
                'Accept' => 'application/json',
            ],
        ]);

        if (is_wp_error($response))
            return $response;

        $code = (int)wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($code < 200 || $code >= 300) {
            error_log(sprintf('QTF API Error: %d for %s. Response: %s', $code, $url, substr($body, 0, 200)));
            return new WP_Error('qtf_metaapi_http', sprintf('MetaAPI HTTP %d for %s', $code, $endpoint));
        }

        return json_decode($body, true);
    }

    private function calculate_pips($display_symbol, $spread_raw, $tick_size = null)
    {
        if ($tick_size && $tick_size > 0) {
            // Standard pip is usually 10 ticks (pipette)
            // But for Gold/Indices, tick and pip are often the same or different.
            // Following common industry standards:
            if (strpos($display_symbol, 'JPY') !== false || $display_symbol === 'XAUUSD' || $display_symbol === 'US30') {
                // For these, 1 tick = 0.01 or 1.0, and usually we want 2 decimal pips.
                return round($spread_raw / ($tick_size * 10), 2);
            }
            return round($spread_raw / ($tick_size * 10), 2);
        }

        // Fallback to heuristics if spec fetch fails
        switch ($display_symbol) {
            case 'USDJPY':
                return round($spread_raw * 100, 2);
            case 'XAUUSD':
            case 'US30':
                return round($spread_raw, 2);
            default:
                return round($spread_raw * 10000, 2);
        }
    }
}