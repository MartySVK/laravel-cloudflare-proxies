<?php

namespace MartySVK\CloudflareProxies\Events;

class CloudflareProxiesUpdated
{
    /**
     * Create a new event instance.
     *
     * @param  array  $old  The previous IP ranges.
     * @param  array  $new  The current IP ranges.
     */
    public function __construct(
        public array $old,
        public array $new
    ) {}

    /**
     * Get the IP ranges that have been added.
     *
     * @return array
     */
    public function added()
    {
        return array_values(array_diff($this->new, $this->old));
    }

    /**
     * Get the IP ranges that have been removed.
     *
     * @return array
     */
    public function removed()
    {
        return array_values(array_diff($this->old, $this->new));
    }
}
