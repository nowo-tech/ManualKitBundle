<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Support;

use DateInterval;
use DateTimeInterface;
use Override;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * 1.20: the item {@see RecordingCache} hands to the callback; it records the lifetime asked for.
 */
final class RecordingCacheItem implements ItemInterface
{
    public ?int $ttl = null;

    public function __construct(private readonly string $key)
    {
    }

    #[Override]
    public function getKey(): string
    {
        return $this->key;
    }

    #[Override]
    public function get(): mixed
    {
        return null;
    }

    #[Override]
    public function isHit(): bool
    {
        return false;
    }

    #[Override]
    public function set(mixed $value): static
    {
        return $this;
    }

    #[Override]
    public function expiresAt(?DateTimeInterface $expiration): static
    {
        return $this;
    }

    #[Override]
    public function expiresAfter(DateInterval|int|null $time): static
    {
        $this->ttl = $time instanceof DateInterval ? null : $time;

        return $this;
    }

    #[Override]
    public function tag(string|iterable $tags): static
    {
        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getMetadata(): array
    {
        return [];
    }
}
