<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Support;

use LogicException;
use Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent;
use Nowo\InstanceSettingsBundle\File\StoredSettingFile;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;

use function is_float;
use function is_int;
use function is_string;

/**
 * 1.16: in-memory Instance Settings store for the runtime settings tests (no database). Values change while the
 * kernel stays booted, like a save from the admin in another request or worker. Counts the reads.
 */
final class InMemoryInstanceSettings implements InstanceSettingsInterface
{
    /** @var array<string, bool|float|int|string|null> */
    public array $values = [];

    /** @var array<string, string> */
    public array $secrets = [];

    public int $reads = 0;

    public function get(string $key): bool|float|int|string|null
    {
        ++$this->reads;

        return $this->values[$key] ?? null;
    }

    public function getString(string $key): ?string
    {
        $value = $this->get($key);

        return is_string($value) ? $value : null;
    }

    public function getInt(string $key): ?int
    {
        $value = $this->get($key);

        return is_int($value) ? $value : null;
    }

    public function getFloat(string $key): ?float
    {
        $value = $this->get($key);

        return is_float($value) || is_int($value) ? (float) $value : null;
    }

    public function getBool(string $key): bool
    {
        return $this->get($key) === true;
    }

    public function getSecret(string $key): ?string
    {
        ++$this->reads;

        return $this->secrets[$key] ?? null;
    }

    public function hasSecret(string $key): bool
    {
        return isset($this->secrets[$key]);
    }

    public function getFile(string $key): ?StoredSettingFile
    {
        return null;
    }

    public function isOverridden(string $key): bool
    {
        return isset($this->values[$key]) || isset($this->secrets[$key]);
    }

    public function getSection(string $section): array
    {
        return [];
    }

    public function save(string $section, array $values, string $origin = SettingsChangedEvent::ORIGIN_API): array
    {
        throw new LogicException('Not used by the tests.');
    }
}
