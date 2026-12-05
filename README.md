# Laravel Cloudflare Proxies

Trust only Cloudflare as a proxy in Laravel, so `request()->ip()` returns the real visitor IP and can not be spoofed with the `X-Forwarded-For` header.

With `trustProxies(at: '*')` anybody can send `X-Forwarded-For: 8.8.8.8` and Laravel will believe it, especially when nginx already replaced `REMOTE_ADDR` with the visitor IP (`real_ip` module). This package trusts the forwarded headers only when the request really comes from a Cloudflare IP range.

- The package ships with the current list of Cloudflare IP ranges, so it works right after installation.
- A command downloads the current list from the [Cloudflare API](https://api.cloudflare.com/client/v4/ips) and stores it locally. Nothing is downloaded during a web request.
- When the download fails or the response is not valid, the current list is kept.
- When the list changes, an event is dispatched, e.g. to notify you to update the firewall.

## Installation

```bash
composer require martysvk/laravel-cloudflare-proxies
```

Replace the Laravel `TrustProxies` middleware in `bootstrap/app.php` (and remove `$middleware->trustProxies(at: '*')` if present):

```php
use Illuminate\Http\Middleware\TrustProxies;
use MartySVK\CloudflareProxies\Http\Middleware\TrustCloudflareProxies;

->withMiddleware(function (Middleware $middleware) {
    $middleware->replace(TrustProxies::class, TrustCloudflareProxies::class);
})
```

Schedule the update in `routes/console.php`:

```php
Schedule::command('cloudflare-proxies:update')->weekly();
```

The updated list is stored in `storage/framework/cloudflare_proxies.json`. It is created on the server and should not be committed, so add it to `storage/framework/.gitignore`:

```
cloudflare_proxies.json
```

## Notification about changes

When the list of IP ranges changes, the `MartySVK\CloudflareProxies\Events\CloudflareProxiesUpdated` event is dispatched. It contains the `old` and `new` lists and the `added()` and `removed()` helpers.

```php
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use MartySVK\CloudflareProxies\Events\CloudflareProxiesUpdated;

Event::listen(function (CloudflareProxiesUpdated $event) {
    Mail::raw(
        "Added:\n".implode("\n", $event->added())."\n\nRemoved:\n".implode("\n", $event->removed()),
        fn ($message) => $message->to('admin@example.com')->subject('Cloudflare IP ranges have changed')
    );
});
```

## Configuration

```bash
php artisan vendor:publish --tag=cloudflare-proxies
```

| Key | Default | Description |
|---|---|---|
| `url` | `https://api.cloudflare.com/client/v4/ips` | The Cloudflare API endpoint |
| `storage` | `storage/framework/cloudflare_proxies.json` | Where the updated list is stored |

## Testing

```bash
composer install
composer test
```

## License

MIT
