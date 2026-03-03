<?php

if (!defined('ABSPATH')) {
    exit;
}

class QTF_Spreads_Renderer
{
    /** @var QTF_Spreads_Settings */
    private $settings;
    /** @var QTF_Spreads_Cache */
    private $cache;

    public function __construct(QTF_Spreads_Settings $settings, QTF_Spreads_Cache $cache)
    {
        $this->settings = $settings;
        $this->cache = $cache;
    }

    public function conditionally_enqueue_assets()
    {
        if (!$this->should_enqueue_assets()) {
            return;
        }

        wp_register_style('qtf-spreads-widget', QTF_SPREADS_URL . 'assets/css/widget.css', [], QTF_SPREADS_VERSION);
        wp_enqueue_style('qtf-spreads-widget');

        if ($this->settings->is_ajax_enabled()) {
            wp_register_script('qtf-spreads-widget', QTF_SPREADS_URL . 'assets/js/widget.js', [], QTF_SPREADS_VERSION, true);
            wp_localize_script('qtf-spreads-widget', 'QTFSpreads', [
                'restUrl' => esc_url_raw(rest_url('qtf-spreads/v1/prices')),
                'nonce' => wp_create_nonce('wp_rest'),
                'pollMs' => 60000,
            ]);
            wp_enqueue_script('qtf-spreads-widget');
        }
    }

    public function render_shortcode($atts = [])
    {
        if (!$this->settings->has_credentials()) {
            if (current_user_can('manage_options')) {
                return '<div class="qtf-spreads-admin-notice">' . esc_html__('QT Spreads: Missing credentials. Please configure in settings.', 'qtf-spreads') . '</div>';
            }
            return '';
        }

        $data = $this->cache->get_best_available();
        if (!is_array($data) || empty($data['symbols'])) {
            return $this->render_placeholder();
        }

        $source = !empty($data['source']) ? (string)$data['source'] : 'fresh';
        $updated_at = !empty($data['updated_at']) ? (int)$data['updated_at'] : $this->cache->get_last_updated();
        $is_stale = ($source === 'stale');
        $market_closed = !empty($data['market_closed']);

        ob_start();
?>
<div class="qtf-spreads-widget" data-qtf-spreads-widget="1">
    <div class="qtf-spreads-header">
        <div>
            <h3>
                <?php echo esc_html__('Live Spreads', 'qtf-spreads'); ?>
            </h3>
            <p>
                <?php echo esc_html__('QT Funded', 'qtf-spreads'); ?>
            </p>
        </div>
        <div class="qtf-spreads-badges">
            <?php if ($market_closed): ?>
            <span class="qtf-badge qtf-badge-muted">
                <?php echo esc_html__('Market Closed', 'qtf-spreads'); ?>
            </span>
            <?php
        endif; ?>
            <?php if ($is_stale): ?>
            <span class="qtf-badge qtf-badge-warn">
                <?php echo esc_html__('Stale', 'qtf-spreads'); ?>
            </span>
            <?php
        else: ?>
            <span class="qtf-badge qtf-badge-ok">
                <?php echo esc_html__('Live', 'qtf-spreads'); ?>
            </span>
            <?php
        endif; ?>
        </div>
    </div>

    <div class="qtf-spreads-table-wrap">
        <table class="qtf-spreads-table" aria-label="<?php echo esc_attr__('Live spreads', 'qtf-spreads'); ?>">
            <thead>
                <tr>
                    <th>
                        <?php echo esc_html__('Symbol', 'qtf-spreads'); ?>
                    </th>
                    <th>
                        <?php echo esc_html__('Bid', 'qtf-spreads'); ?>
                    </th>
                    <th>
                        <?php echo esc_html__('Ask', 'qtf-spreads'); ?>
                    </th>
                    <th>
                        <?php echo esc_html__('Spread (pips)', 'qtf-spreads'); ?>
                    </th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($this->settings->get_display_order() as $symbol_code):
            $row = isset($data['symbols'][$symbol_code]) ? $data['symbols'][$symbol_code] : null;
            echo $this->render_row($row, $symbol_code);
        endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="qtf-spreads-footer" data-qtf-updated-at="<?php echo esc_attr((string)$updated_at); ?>">
        <?php echo esc_html($this->format_last_updated($updated_at, $is_stale)); ?>
    </div>
</div>
<?php
        return (string)ob_get_clean();
    }

    private function render_row($row, $symbol_code)
    {
        $display_name = $this->settings->get_friendly_name($symbol_code);

        if (!is_array($row)) {
            $row = [
                'code' => $symbol_code,
                'status' => 'failed',
            ];
        }
        $failed = (($row['status'] ?? '') === 'failed');
        $bid = $failed ? '—' : $this->format_price((string)$symbol_code, $row['bid'] ?? null);
        $ask = $failed ? '—' : $this->format_price((string)$symbol_code, $row['ask'] ?? null);
        $spread = $failed ? '—' : $this->format_spread($row['spread_pips'] ?? null);
        $title = $failed ? __('Failed to refresh this symbol; showing unavailable/previous data.', 'qtf-spreads') : '';

        ob_start();
?>
<tr class="<?php echo esc_attr($failed ? 'is-failed' : ''); ?>" <?php echo $failed ? 'title="' . esc_attr($title) . '"'
            : ''; ?>>
    <td class="qtf-symbol">
        <div class="qtf-symbol-code">
            <?php echo esc_html((string)$symbol_code); ?>
        </div>
        <div class="qtf-symbol-name">
            <?php echo esc_html($display_name); ?>
        </div>
    </td>
    <td>
        <?php echo esc_html($bid); ?>
    </td>
    <td>
        <?php echo esc_html($ask); ?>
    </td>
    <td class="qtf-spread-value">
        <?php echo esc_html($spread); ?>
    </td>
</tr>
<?php
        return (string)ob_get_clean();
    }

    private function render_placeholder()
    {
        ob_start();
?>
<div class="qtf-spreads-widget qtf-spreads-empty" data-qtf-spreads-widget="1">
    <div class="qtf-spreads-header">
        <div>
            <h3>
                <?php echo esc_html__('Live Spreads', 'qtf-spreads'); ?>
            </h3>
            <p>
                <?php echo esc_html__('QT Funded', 'qtf-spreads'); ?>
            </p>
        </div>
    </div>
    <div class="qtf-empty-card">
        <div class="qtf-skeleton"></div>
        <div class="qtf-skeleton"></div>
        <div class="qtf-skeleton"></div>
        <p>
            <?php echo esc_html__('Spreads temporarily unavailable.', 'qtf-spreads'); ?>
        </p>
    </div>
</div>
<?php
        return (string)ob_get_clean();
    }

    private function format_last_updated($timestamp, $is_stale)
    {
        if (!$timestamp) {
            return __('Awaiting first refresh…', 'qtf-spreads');
        }
        $diff = max(0, time() - (int)$timestamp);
        $mins = (int)floor($diff / 60);

        if ($is_stale) {
            return sprintf(__('Last updated %d min ago', 'qtf-spreads'), $mins);
        }

        if ($mins <= 0) {
            return __('Updated just now.', 'qtf-spreads');
        }

        return sprintf(__('Updated %d min ago.', 'qtf-spreads'), $mins);
    }

    private function format_price($symbol, $value)
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $num = (float)$value;
        if ($symbol === 'USDJPY') {
            return number_format($num, 3, '.', '');
        }
        if ($symbol === 'US30') {
            return number_format($num, 1, '.', '');
        }
        if ($symbol === 'XAUUSD') {
            return number_format($num, 2, '.', '');
        }
        return number_format($num, 5, '.', '');
    }

    private function format_spread($value)
    {
        if ($value === null || $value === '') {
            return '—';
        }
        return number_format((float)$value, 2, '.', '');
    }

    private function should_enqueue_assets()
    {
        if (is_admin()) {
            return false;
        }

        // Always allow filtering to force-enqueue (e.g. if shortcode is in a widget).
        if (apply_filters('qtf_spreads_enqueue_assets', false)) {
            return true;
        }

        global $post;
        if (is_singular() && $post instanceof WP_Post && has_shortcode((string)$post->post_content, 'qtf_live_spreads')) {
            return true;
        }

        // If we are in a loop or widget area, we might just want to check if the shortcode was registered.
        // But WordPress doesn't have a perfect "was shortcode used on this page" until it's rendered.
        // For now, we rely on the filter or post content check.
        return false;
    }
}