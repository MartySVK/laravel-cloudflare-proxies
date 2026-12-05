<?php

namespace MartySVK\CloudflareProxies\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use MartySVK\CloudflareProxies\CloudflareProxies;
use MartySVK\CloudflareProxies\Events\CloudflareProxiesUpdated;
use MartySVK\CloudflareProxies\Http\Middleware\TrustCloudflareProxies;
use PHPUnit\Framework\Attributes\DataProvider;

class CloudflareProxiesTest extends TestCase
{
    protected function fakeApi(array $ipv4, array $ipv6 = ['2400:cb00::/32'], int $status = 200, bool $success = true): void
    {
        Http::fake([
            '*' => Http::response([
                'result' => ['ipv4_cidrs' => $ipv4, 'ipv6_cidrs' => $ipv6, 'etag' => 'test'],
                'success' => $success,
                'errors' => [],
                'messages' => [],
            ], $status),
        ]);
    }

    protected function defaultList(): array
    {
        return json_decode(file_get_contents(CloudflareProxies::DEFAULT_PATH), true);
    }

    public function test_bundled_list_is_used_before_first_update(): void
    {
        $proxies = app(CloudflareProxies::class)->all();

        $this->assertSame($this->defaultList(), $proxies);
        $this->assertContains('173.245.48.0/20', $proxies);
        $this->assertContains('2400:cb00::/32', $proxies);
    }

    public function test_update_saves_new_list_and_dispatches_event(): void
    {
        Event::fake();
        $this->fakeApi(['173.245.48.0/20', '198.51.100.0/24'], ['2400:cb00::/32']);

        $this->artisan('cloudflare-proxies:update')->assertSuccessful();

        $this->assertSame(['173.245.48.0/20', '198.51.100.0/24', '2400:cb00::/32'], json_decode(file_get_contents($this->storagePath), true));
        $this->assertSame(['173.245.48.0/20', '198.51.100.0/24', '2400:cb00::/32'], app(CloudflareProxies::class)->all());

        Event::assertDispatched(CloudflareProxiesUpdated::class, function (CloudflareProxiesUpdated $event) {
            return $event->added() === ['198.51.100.0/24']
                && in_array('103.21.244.0/22', $event->removed());
        });
    }

    public function test_unchanged_list_is_not_saved_and_dispatches_no_event(): void
    {
        Event::fake();
        $default = $this->defaultList();
        $ipv4 = array_values(array_filter($default, fn ($range) => ! str_contains($range, ':')));
        $ipv6 = array_values(array_filter($default, fn ($range) => str_contains($range, ':')));
        $this->fakeApi(array_reverse($ipv4), $ipv6);

        $this->artisan('cloudflare-proxies:update')
            ->expectsOutput('The Cloudflare IP ranges have not changed.')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($this->storagePath);
        Event::assertNotDispatched(CloudflareProxiesUpdated::class);
    }

    public function test_invalid_responses_keep_current_list(): void
    {
        Event::fake();
        file_put_contents($this->storagePath, json_encode(['173.245.48.0/20']));

        $responses = [
            fn () => $this->fakeApi(['198.51.100.0/24'], status: 500),
            fn () => $this->fakeApi(['198.51.100.0/24'], success: false),
            fn () => $this->fakeApi([]),
            fn () => $this->fakeApi(['not-an-ip']),
            fn () => $this->fakeApi(['198.51.100.0/2']),
            fn () => Http::fake(['*' => Http::response('<html>error</html>', 200)]),
        ];

        foreach ($responses as $fake) {
            Http::preventStrayRequests();
            $fake();

            $this->artisan('cloudflare-proxies:update')->assertFailed();

            $this->assertSame(['173.245.48.0/20'], json_decode(file_get_contents($this->storagePath), true));
        }

        Event::assertNotDispatched(CloudflareProxiesUpdated::class);
    }

    public function test_broken_storage_file_falls_back_to_bundled_list(): void
    {
        file_put_contents($this->storagePath, '[]');

        $this->assertSame($this->defaultList(), (new CloudflareProxies('', $this->storagePath))->all());

        file_put_contents($this->storagePath, '{broken');

        $this->assertSame($this->defaultList(), (new CloudflareProxies('', $this->storagePath))->all());
    }

    #[DataProvider('ipProvider')]
    public function test_middleware_trusts_forwarded_ip_only_from_cloudflare(array $server, string $expected): void
    {
        $request = Request::create('https://example.com/', 'GET', server: $server);

        app(TrustCloudflareProxies::class)->handle($request, fn () => null);

        $this->assertSame($expected, $request->ip());
    }

    public function test_middleware_ignores_headers_that_cloudflare_does_not_set(): void
    {
        $request = Request::create('http://example.com/', 'GET', server: [
            'REMOTE_ADDR' => '172.70.1.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.50',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'evil.example',
            'HTTP_X_FORWARDED_PREFIX' => '/evil',
        ]);

        app(TrustCloudflareProxies::class)->handle($request, fn () => null);

        $this->assertSame('https://example.com', $request->getSchemeAndHttpHost());
        $this->assertSame('', $request->getBaseUrl());
    }

    public static function ipProvider(): array
    {
        return [
            'request through Cloudflare' => [
                ['REMOTE_ADDR' => '172.70.1.1', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8, 203.0.113.50'],
                '203.0.113.50',
            ],
            'nginx real_ip already set the client IP' => [
                ['REMOTE_ADDR' => '203.0.113.50', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8, 203.0.113.50'],
                '203.0.113.50',
            ],
            'direct request with a spoofed header' => [
                ['REMOTE_ADDR' => '203.0.113.50', 'HTTP_X_FORWARDED_FOR' => '8.8.8.8'],
                '203.0.113.50',
            ],
            'request through Cloudflare over IPv6' => [
                ['REMOTE_ADDR' => '2400:cb00::1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7'],
                '198.51.100.7',
            ],
        ];
    }
}
