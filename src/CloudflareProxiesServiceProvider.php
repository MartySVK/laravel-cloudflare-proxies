<?php

namespace MartySVK\CloudflareProxies;

use Illuminate\Support\ServiceProvider;
use MartySVK\CloudflareProxies\Console\UpdateCloudflareProxiesCommand;

class CloudflareProxiesServiceProvider extends ServiceProvider
{
    /**
     * The config source path.
     *
     * @var string
     */
    protected $config = __DIR__.'/../config/cloudflare-proxies.php';

    /**
     * Bootstrap the application services.
     *
     * @return void
     */
    public function boot()
    {
        if ($this->app->runningInConsole()) {
            $this->commands(UpdateCloudflareProxiesCommand::class);
        }

        $this->publishes([
            $this->config => config_path('cloudflare-proxies.php'),
        ], 'cloudflare-proxies');
    }

    /**
     * Register bindings in the container.
     *
     * @return void
     */
    public function register()
    {
        $this->mergeConfigFrom($this->config, 'cloudflare-proxies');

        $this->app->singleton(CloudflareProxies::class, function ($app) {
            return new CloudflareProxies(
                $app['config']['cloudflare-proxies.url'],
                $app['config']['cloudflare-proxies.storage']
            );
        });
    }
}
