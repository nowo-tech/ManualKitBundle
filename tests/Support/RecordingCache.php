<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Support;

use Override;
use Symfony\Contracts\Cache\CacheInterface;

use function array_key_exists;

/**
 * 1.20: an in-memory cache that records the keys asked for, how many values it computed and the lifetime each
 * computed entry asked for (link context tests).
 */
final class RecordingCache implements CacheInterface
{
    /** @var list<string> */
    public array $keys = [];

    public int $computed = 0;

    /** @var array<string, int|null> key => seconds given to expiresAfter() */
    public array $ttls = [];

    /** @var array<string, mixed> */
    private array $values = [];

    /**
     * @param array<mixed>|null $metadata
     */
    #[Override]
    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        $this->keys[] = $key;
        if (!array_key_exists($key, $this->values)) {
            ++$this->computed;
            $item               = new RecordingCacheItem($key);
            $save               = true;
            $this->values[$key] = $callback($item, $save);
            $this->ttls[$key]   = $item->ttl;
        }

        return $this->values[$key];
    }

    #[Override]
    public function delete(string $key): bool
    {
        unset($this->values[$key]);

        return true;
    }
}
