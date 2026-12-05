<?php

namespace MartySVK\CloudflareProxies\Tests;

use Illuminate\Support\Sleep;
use MartySVK\CloudflareProxies\CloudflareProxiesServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected string $storagePath;

    protected function setUp(): void
    {
        $this->storagePath = sys_get_temp_dir().'/cloudflare_proxies_test.json';

        @unlink($this->storagePath);

        parent::setUp();

        Sleep::fake();
    }

    protected function tearDown(): void
    {
        @unlink($this->storagePath);

        parent::tearDown();
    }

    protected function getPackageProviders($app)
    {
        return [CloudflareProxiesServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('cloudflare-proxies.storage', $this->storagePath);
    }
}
