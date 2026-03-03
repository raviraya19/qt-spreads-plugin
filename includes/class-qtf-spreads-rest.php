<?php

if (! defined('ABSPATH')) {
    exit;
}

class QTF_Spreads_REST {
    /** @var QTF_Spreads_Cache */
    private $cache;

    public function __construct(QTF_Spreads_Cache $cache) {
        $this->cache = $cache;
    }

    public function register_routes() {
        register_rest_route(
            'qtf-spreads/v1',
            '/prices',
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_prices'],
                'permission_callback' => '__return_true',
            ]
        );
    }

    public function get_prices(WP_REST_Request $request) {
        $data = $this->cache->get_best_available();
        if (! is_array($data)) {
            return new WP_REST_Response([
                'available' => false,
                'message'   => __('Spreads temporarily unavailable.', 'qtf-spreads'),
            ], 200);
        }

        $updated_at = ! empty($data['updated_at']) ? (int) $data['updated_at'] : 0;
        return new WP_REST_Response([
            'available'       => true,
            'source'          => ! empty($data['source']) ? (string) $data['source'] : 'fresh',
            'updated_at'      => $updated_at,
            'market_closed'   => ! empty($data['market_closed']),
            'symbols'         => $data['symbols'],
        ], 200);
    }
}
