<?php

if (!defined('ABSPATH')) {
    exit;
}

class QTF_Spreads_Settings
{
    public function register_settings()
    {
        register_setting(
            QTF_SPREADS_OPTION_GROUP,
            QTF_SPREADS_OPTION_NAME,
        [
            'sanitize_callback' => [$this, 'sanitize_settings'],
            'default' => $this->get_defaults(),
        ]
        );

        add_settings_section(
            'qtf_spreads_main_section',
            __('QT Spreads Configuration', 'qtf-spreads'),
            function () {
            echo '<p>' . esc_html__('Configure MetaAPI credentials and caching behavior. Use wp-config constants in production when possible.', 'qtf-spreads') . '</p>';
        },
            'qtf-spreads'
        );

        add_settings_field('account_id', __('MetaAPI Account ID', 'qtf-spreads'), [$this, 'render_account_id_field'], 'qtf-spreads', 'qtf_spreads_main_section');
        add_settings_field('api_token', __('MetaAPI Token', 'qtf-spreads'), [$this, 'render_api_token_field'], 'qtf-spreads', 'qtf_spreads_main_section');
        add_settings_field('cache_ttl', __('Cache TTL (seconds)', 'qtf-spreads'), [$this, 'render_cache_ttl_field'], 'qtf-spreads', 'qtf_spreads_main_section');
        add_settings_field('enable_ajax', __('Enable AJAX Refresh', 'qtf-spreads'), [$this, 'render_enable_ajax_field'], 'qtf-spreads', 'qtf_spreads_main_section');
    }

    public function register_menu()
    {
        add_options_page(
            __('QT Spreads', 'qtf-spreads'),
            __('QT Spreads', 'qtf-spreads'),
            'manage_options',
            'qtf-spreads',
        [$this, 'render_settings_page']
        );
    }

    public function render_settings_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $settings = $this->get_all();
        $has_token = !empty($settings['api_token_enc']) || (defined('QTF_SPREADS_API_TOKEN') && QTF_SPREADS_API_TOKEN);
        $has_acc = !empty($settings['account_id']) || (defined('QTF_SPREADS_ACCOUNT_ID') && QTF_SPREADS_ACCOUNT_ID);
?>
<div class="wrap">
    <h1>
        <?php echo esc_html__('QT Spreads Settings', 'qtf-spreads'); ?>
    </h1>

    <div class="card" style="max-width: 100%; margin-top: 20px;">
        <h2>
            <?php echo esc_html__('Connection Status', 'qtf-spreads'); ?>
        </h2>
        <p>
            <strong>
                <?php echo esc_html__('Account ID:', 'qtf-spreads'); ?>
            </strong>
            <?php echo $has_acc ? '<span style="color: green;">✔ ' . esc_html__('Configured', 'qtf-spreads') . '</span>' : '<span style="color: red;">✘ ' . esc_html__('Missing', 'qtf-spreads') . '</span>'; ?>
        </p>
        <p>
            <strong>
                <?php echo esc_html__('API Token:', 'qtf-spreads'); ?>
            </strong>
            <?php echo $has_token ? '<span style="color: green;">✔ ' . esc_html__('Configured', 'qtf-spreads') . '</span>' : '<span style="color: red;">✘ ' . esc_html__('Missing', 'qtf-spreads') . '</span>'; ?>
        </p>
        <?php if ($has_acc && $has_token): ?>
        <p style="color: #666; font-style: italic;">
            <?php echo esc_html__('Plugin is ready to fetch data via WP-Cron.', 'qtf-spreads'); ?>
        </p>
        <?php
        endif; ?>
    </div>

    <form method="post" action="options.php">
        <?php
        settings_fields(QTF_SPREADS_OPTION_GROUP);
        do_settings_sections('qtf-spreads');
        submit_button();
?>
    </form>
    <hr />
    <p><strong>
            <?php echo esc_html__('Shortcode:', 'qtf-spreads'); ?>
        </strong> <code>[qtf_live_spreads]</code></p>
</div>
<?php
    }

    public function sanitize_settings($input)
    {
        $defaults = $this->get_defaults();
        $current = $this->get_all();
        $output = $defaults;

        $output['account_id'] = isset($input['account_id']) ? sanitize_text_field($input['account_id']) : '';
        $output['cache_ttl'] = isset($input['cache_ttl']) ? max(10, absint($input['cache_ttl'])) : $defaults['cache_ttl'];
        $output['enable_ajax'] = !empty($input['enable_ajax']) ? 1 : 0;
        $output['symbol_map'] = $this->get_default_symbol_map(); // Force correct API symbols.

        if (defined('QTF_SPREADS_API_TOKEN') && QTF_SPREADS_API_TOKEN) {
            $output['api_token_enc'] = ''; // constant wins; avoid storing duplicate.
        }
        else {
            $new_token = isset($input['api_token']) ? trim((string)$input['api_token']) : '';
            if ($new_token === '' && !empty($current['api_token_enc'])) {
                $output['api_token_enc'] = $current['api_token_enc'];
            }
            elseif ($new_token !== '') {
                $output['api_token_enc'] = $this->encrypt($new_token);
            }
            else {
                $output['api_token_enc'] = '';
            }
        }

        return $output;
    }

    public function render_account_id_field()
    {
        $settings = $this->get_all();
        printf(
            '<input type="text" name="%1$s[account_id]" value="%2$s" class="regular-text" autocomplete="off" />',
            esc_attr(QTF_SPREADS_OPTION_NAME),
            esc_attr($settings['account_id'])
        );
    }

    public function render_api_token_field()
    {
        $using_constant = defined('QTF_SPREADS_API_TOKEN') && QTF_SPREADS_API_TOKEN;
        $settings = $this->get_all();
        $has_saved = !empty($settings['api_token_enc']);

        $placeholder = $using_constant ? __('Using wp-config constant (not stored here)', 'qtf-spreads') : __('Enter MetaAPI token', 'qtf-spreads');

        printf(
            '<input type="password" name="%1$s[api_token]" value="" class="regular-text" autocomplete="new-password" placeholder="%2$s" %3$s />',
            esc_attr(QTF_SPREADS_OPTION_NAME),
            esc_attr($placeholder),
            $using_constant ? 'disabled="disabled"' : ''
        );

        if ($using_constant) {
            echo '<p class="description">' . esc_html__('Token is loaded from QTF_SPREADS_API_TOKEN.', 'qtf-spreads') . '</p>';
        }
        else {
            if ($has_saved) {
                echo '<p class="description" style="color: green; font-weight: bold;">✔ ' . esc_html__('Token is already saved.', 'qtf-spreads') . ' ' . esc_html__('Enter a new one to overwrite.', 'qtf-spreads') . '</p>';
            }
            echo '<p class="description">' . esc_html__('Saved encrypted in wp_options using OpenSSL and WordPress salts.', 'qtf-spreads') . '</p>';
        }
    }

    public function render_cache_ttl_field()
    {
        $settings = $this->get_all();
        printf(
            '<input type="number" min="10" step="1" name="%1$s[cache_ttl]" value="%2$d" class="small-text" /> <span class="description">%3$s</span>',
            esc_attr(QTF_SPREADS_OPTION_NAME),
            (int)$settings['cache_ttl'],
            esc_html__('Default 60s. Page render reads cache only.', 'qtf-spreads')
        );
    }

    public function render_enable_ajax_field()
    {
        $settings = $this->get_all();
        printf(
            '<label><input type="checkbox" name="%1$s[enable_ajax]" value="1" %2$s /> %3$s</label>',
            esc_attr(QTF_SPREADS_OPTION_NAME),
            checked(!empty($settings['enable_ajax']), true, false),
            esc_html__('Poll cache-only REST endpoint every 60s on frontend.', 'qtf-spreads')
        );
    }

    public function maybe_render_admin_notice()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen) {
            return;
        }
        if (strpos((string)$screen->id, 'settings_page_qtf-spreads') === false && strpos((string)$screen->id, 'dashboard') === false) {
            return;
        }

        if (!$this->has_credentials()) {
            $url = admin_url('options-general.php?page=qtf-spreads');
            printf(
                '<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
                esc_html__('QT Spreads: MetaAPI credentials are missing.', 'qtf-spreads'),
                esc_url($url),
                esc_html__('Configure now', 'qtf-spreads')
            );
        }
    }

    public function has_credentials()
    {
        return (bool)($this->get_account_id() && $this->get_api_token());
    }

    public function get_defaults()
    {
        return [
            'account_id' => '',
            'api_token_enc' => '',
            'cache_ttl' => 60,
            'enable_ajax' => 0,
            'symbol_map' => $this->get_default_symbol_map(),
        ];
    }

    public function get_all()
    {
        $settings = get_option(QTF_SPREADS_OPTION_NAME, []);
        $settings = wp_parse_args(is_array($settings) ? $settings : [], $this->get_defaults());
        if (empty($settings['symbol_map']) || !is_array($settings['symbol_map'])) {
            $settings['symbol_map'] = $this->get_default_symbol_map();
        }
        return $settings;
    }

    public function get_account_id()
    {
        if (defined('QTF_SPREADS_ACCOUNT_ID') && QTF_SPREADS_ACCOUNT_ID) {
            return (string)QTF_SPREADS_ACCOUNT_ID;
        }
        $all = $this->get_all();
        return (string)$all['account_id'];
    }

    public function get_api_token()
    {
        if (defined('QTF_SPREADS_API_TOKEN') && QTF_SPREADS_API_TOKEN) {
            return (string)QTF_SPREADS_API_TOKEN;
        }
        $all = $this->get_all();
        return $this->decrypt((string)$all['api_token_enc']);
    }

    public function get_cache_ttl()
    {
        $all = $this->get_all();
        return max(10, (int)$all['cache_ttl']);
    }

    public function is_ajax_enabled()
    {
        $all = $this->get_all();
        return !empty($all['enable_ajax']);
    }

    public function get_symbol_map()
    {
        return $this->get_default_symbol_map(); // Always use hardcoded codes for API.
    }

    public function get_display_order()
    {
        return array_keys($this->get_default_symbol_map());
    }

    public function get_friendly_name($symbol)
    {
        $names = [
            'EURUSD.Qraw' => 'Euro/Dollar',
            'GBPUSD.Qraw' => 'Pound/Dollar',
            'USDJPY.Qraw' => 'Dollar/Yen',
            'XAUUSD.Qraw' => 'Gold',
            'US30.Qraw' => 'Dow Jones',
        ];
        return isset($names[$symbol]) ? $names[$symbol] : $symbol;
    }

    private function get_default_symbol_map()
    {
        return [
            'EURUSD.Qraw' => 'EURUSD.Qraw',
            'GBPUSD.Qraw' => 'GBPUSD.Qraw',
            'USDJPY.Qraw' => 'USDJPY.Qraw',
            'XAUUSD.Qraw' => 'XAUUSD.Qraw',
            'US30.Qraw' => 'US30.Qraw',
        ];
    }

    private function encryption_key()
    {
        $seed = (defined('AUTH_KEY') ? AUTH_KEY : '') . '|' . (defined('SECURE_AUTH_KEY') ? SECURE_AUTH_KEY : '');
        return hash('sha256', $seed . 'qtf_spreads_token', true);
    }

    private function encrypt($plaintext)
    {
        if ($plaintext === '') {
            return '';
        }
        if (!function_exists('openssl_encrypt')) {
            return base64_encode($plaintext); // Fallback; README should mention OpenSSL preferred.
        }
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt($plaintext, 'AES-256-CBC', $this->encryption_key(), OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            return '';
        }
        return base64_encode($iv . $ciphertext);
    }

    private function decrypt($encoded)
    {
        if ($encoded === '') {
            return '';
        }
        $raw = base64_decode($encoded, true);
        if ($raw === false) {
            return '';
        }
        if (!function_exists('openssl_decrypt')) {
            return (string)base64_decode($encoded, true);
        }
        if (strlen($raw) < 17) {
            return '';
        }
        $iv = substr($raw, 0, 16);
        $ciphertext = substr($raw, 16);
        $plain = openssl_decrypt($ciphertext, 'AES-256-CBC', $this->encryption_key(), OPENSSL_RAW_DATA, $iv);
        return is_string($plain) ? $plain : '';
    }
}