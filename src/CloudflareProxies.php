<?php

namespace MartySVK\CloudflareProxies;

use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class CloudflareProxies
{
    /**
     * The path to the list bundled with the package.
     *
     * @var string
     */
    public const DEFAULT_PATH = __DIR__.'/../cloudflare_proxies.json';

    /**
     * The loaded list of Cloudflare IP ranges.
     *
     * @var array|null
     */
    protected $proxies;

    /**
     * Create a new instance.
     *
     * @param  string  $url
     * @param  string  $storagePath
     */
    public function __construct(
        protected string $url,
        protected string $storagePath
    ) {}

    /**
     * Get the Cloudflare IP ranges from the local storage, or the bundled list.
     *
     * @return array
     */
    public function all()
    {
        return $this->proxies ??= $this->read($this->storagePath) ?? $this->read(self::DEFAULT_PATH) ?? [];
    }

    /**
     * Fetch the current Cloudflare IP ranges from the Cloudflare API.
     *
     * @return array
     *
     * @throws \UnexpectedValueException
     */
    public function fetch()
    {
        $response = Http::timeout(15)->retry(3, 1000, throw: false)->get($this->url);

        $ipv4 = $response->json('result.ipv4_cidrs');
        $ipv6 = $response->json('result.ipv6_cidrs');

        if (! $response->successful() || $response->json('success') !== true || empty($ipv4) || ! is_array($ipv6)) {
            throw new UnexpectedValueException("Invalid response from {$this->url} (HTTP {$response->status()}).");
        }

        $proxies = array_merge($ipv4, $ipv6);

        foreach ($proxies as $proxy) {
            if (! $this->isValidRange($proxy)) {
                throw new UnexpectedValueException("Invalid IP range in the response: {$proxy}");
            }
        }

        return $proxies;
    }

    /**
     * Save the IP ranges to the local storage.
     *
     * @param  array  $proxies
     * @return bool
     */
    public function save(array $proxies)
    {
        $saved = file_put_contents(
            $this->storagePath,
            json_encode(array_values($proxies), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL
        );

        if ($saved !== false) {
            $this->proxies = array_values($proxies);
        }

        return $saved !== false;
    }

    /**
     * Get the storage path.
     *
     * @return string
     */
    public function getStoragePath()
    {
        return $this->storagePath;
    }

    /**
     * Read a valid list of IP ranges from a JSON file.
     *
     * @param  string  $path
     * @return array|null
     */
    protected function read(string $path)
    {
        if (! is_file($path)) {
            return null;
        }

        $proxies = json_decode(file_get_contents($path), true);

        if (empty($proxies) || ! is_array($proxies) || ! array_is_list($proxies)) {
            return null;
        }

        foreach ($proxies as $proxy) {
            if (! $this->isValidRange($proxy)) {
                return null;
            }
        }

        return $proxies;
    }

    /**
     * Determine if the value is a valid IPv4 or IPv6 range (e.g. 173.245.48.0/20).
     *
     * @param  mixed  $range
     * @return bool
     */
    protected function isValidRange($range)
    {
        if (! is_string($range) || substr_count($range, '/') !== 1) {
            return false;
        }

        [$ip, $mask] = explode('/', $range);

        if (! ctype_digit($mask)) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return (int) $mask >= 8 && (int) $mask <= 32;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return (int) $mask >= 16 && (int) $mask <= 128;
        }

        return false;
    }
}
