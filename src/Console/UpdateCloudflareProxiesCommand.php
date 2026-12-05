<?php

namespace MartySVK\CloudflareProxies\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Events\Dispatcher;
use MartySVK\CloudflareProxies\CloudflareProxies;
use MartySVK\CloudflareProxies\Events\CloudflareProxiesUpdated;
use UnexpectedValueException;

class UpdateCloudflareProxiesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cloudflare-proxies:update';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update the list of Cloudflare IP ranges from the Cloudflare API';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(CloudflareProxies $cloudflareProxies, Dispatcher $events)
    {
        try {
            $proxies = $cloudflareProxies->fetch();
        } catch (UnexpectedValueException $e) {
            // The current list is kept, an invalid response must never replace it
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $old = $cloudflareProxies->all();

        if (collect($proxies)->sort()->values()->all() === collect($old)->sort()->values()->all()) {
            $this->info('The Cloudflare IP ranges have not changed.');

            return self::SUCCESS;
        }

        if (! $cloudflareProxies->save($proxies)) {
            $this->error("Could not write to storage ({$cloudflareProxies->getStoragePath()}).");

            return self::FAILURE;
        }

        $events->dispatch(new CloudflareProxiesUpdated($old, $proxies));

        $this->info('The Cloudflare IP ranges have been updated.');

        return self::SUCCESS;
    }
}
