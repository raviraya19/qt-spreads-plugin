# QT Funded Live Spreads (WordPress Plugin)

Production-oriented WordPress plugin that renders a live spreads widget using **MetaAPI** with:
- **WP-Cron background refresh** (60s)
- **Cache-only page rendering** (no API call in shortcode render)
- **Fresh + stale fallback transients**
- **Encrypted token storage** in `wp_options` (OpenSSL) with `wp-config.php` constant override
- Optional **cache-only REST polling** for frontend updates

## Shortcode

```text
[qtf_live_spreads]
```

## Displayed Symbols
- EURUSD
- GBPUSD
- USDJPY
- XAUUSD
- US30

## Installation
1. Upload ZIP via **Plugins → Add New → Upload Plugin**.
2. Activate **QT Funded Live Spreads**.
3. Go to **Settings → QT Spreads**.
4. Enter **MetaAPI Account ID** and **MetaAPI Token**.
5. Add shortcode to a page/post.
6. Visit the page and trigger traffic / WP-Cron to populate cache.

## Production Credentials via wp-config.php (recommended)

```php
define('QTF_SPREADS_ACCOUNT_ID', 'your-metaapi-account-id');
define('QTF_SPREADS_API_TOKEN', 'your-metaapi-token');
```

If constants are defined, they override DB settings and token input is disabled.

## Architecture Decisions
- **No API calls in frontend render**: shortcode only reads transients.
- **Single cron event**: one batched refresh event updates all symbols.
- **Stale-while-revalidate**:
  - `qtf_spreads_prices_fresh` (TTL default 60s)
  - `qtf_spreads_prices_stale` (TTL 300s)
- **Graceful degradation**:
  - Total API failure => serve stale cache if available
  - Per-symbol failure => retain previous symbol value and mark row failed
  - No cache => placeholder UI
  - Missing credentials => admin notice only, frontend renders nothing
- **Token security**: token stored encrypted using OpenSSL AES-256-CBC and WordPress salts as key material.

## MetaAPI Endpoint Notes
This plugin uses:
- Base URL: `https://mt-client-api-v1.london.agiliumtrade.ai`
- Header: `auth-token: <token>`
- Endpoint pattern: `/users/current/accounts/{accountId}/symbols/{symbol}/current-price`

## Symbol Mapping
Default mapping is 1:1 (e.g. `EURUSD -> EURUSD`).
If your account uses broker-specific suffixes (e.g. `EURUSD.Qraw`), update mapping in `QTF_Spreads_Settings::get_default_symbol_map()`.

## WP-Cron Note
WP-Cron depends on site traffic. For strict 60s refresh in production, configure a real system cron to hit `wp-cron.php`.

## Optional AJAX Refresh
Enable in settings to poll `/wp-json/qtf-spreads/v1/prices` every 60s. This endpoint reads cache only and never calls MetaAPI.

## Developer Notes
- Text domain: `qtf-spreads`
- Prefix: `qtf_spreads_`
- Transients are object-cache compatible (Redis/Memcached)

## Testing Checklist
- [ ] Fresh cache populates via cron
- [ ] Frontend render works without outbound API call
- [ ] Missing token shows admin notice and hides frontend output
- [ ] Simulated API failure serves stale cache
- [ ] Single symbol failure does not break widget
- [ ] Assets load only on shortcode pages (or filter override)

