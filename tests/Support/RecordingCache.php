<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Support;

use Override;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * 1.20: an array cache that records the keys asked for and how many values it computed (link context tests).
 */
final class RecordingCache implements CacheInterface
{
    /** @var list<string> */
    public array $keys = [];

    public int $computed = 0;

    private readonly ArrayAdapter $inner;

    public function __construct()
    {
        $this->inner = new ArrayAdapter();
    }

    /**
     * @param array<mixed>|null $metadata
     */
    #[Override]
    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        $this->keys[] = $key;

        return $this->inner->get($key, function (ItemInterface $item, bool &$save) use ($callback): mixed {
            ++$this->computed;

            return $callback($item, $save);
        }, $beta, $metadata);
    }

    #[Override]
    public function delete(string $key): bool
    {
        return $this->inner->delete($key);
    }
}
