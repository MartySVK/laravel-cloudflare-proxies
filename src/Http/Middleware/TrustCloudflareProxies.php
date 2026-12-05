<?php

namespace MartySVK\CloudflareProxies\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use MartySVK\CloudflareProxies\CloudflareProxies;

class TrustCloudflareProxies extends TrustProxies
{
    /**
     * The trusted proxy headers, only the ones that Cloudflare sets itself.
     *
     * Cloudflare sets X-Forwarded-For and X-Forwarded-Proto. Other X-Forwarded-*
     * headers come from the visitor, so they can not be trusted.
     *
     * @var int
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;

    /**
     * Create a new middleware instance.
     *
     * @param  \MartySVK\CloudflareProxies\CloudflareProxies  $cloudflareProxies
     */
    public function __construct(
        protected CloudflareProxies $cloudflareProxies
    ) {}

    /**
     * Get the trusted proxies, only the Cloudflare IP ranges.
     *
     * @return array
     */
    protected function proxies()
    {
        return $this->cloudflareProxies->all();
    }
}
