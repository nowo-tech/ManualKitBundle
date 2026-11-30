<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Integration\Worker;

use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Nowo\ManualKitBundle\Tests\Support\EchoTranslationResponses;
use Nowo\ManualKitBundle\Tests\Support\InMemoryInstanceSettings;
use Nowo\ManualKitBundle\Tests\Support\TestKernel;
use Nowo\ManualKitBundle\Translation\MachineTranslatorInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;

use function sprintf;

/**
 * 1.16 (REQ-RUNTIME-002 + REQ-RUNTIME-004): ONE kernel, `kernel.reset` never called (FrankenPHP worker, kernel reset
 * false). The key and the timeout stored in Instance Settings change between "requests"; every request uses the value
 * stored at that moment, never one memoized by an earlier request.
 */
final class WorkerRuntimeSettingsTest extends TestCase
{
    private const ITERATIONS = 200;

    public function testEveryRequestOfAKeptAliveKernelReadsTheCurrentSettings(): void
    {
        $kernel = new TestKernel(['settings' => ['instance_settings' => true], 'machine_translation' => ['provider' => 'deepl', 'api_key' => 'env-key']]);
        $kernel->boot();

        try {
            $container  = $kernel->getContainer();
            $store      = $container->get(InstanceSettingsInterface::class);
            $translator = $container->get('nowo_manual_kit.machine_translator');
            self::assertInstanceOf(InMemoryInstanceSettings::class, $store);
            self::assertInstanceOf(MachineTranslatorInterface::class, $translator);

            for ($i = 0; $i < self::ITERATIONS; ++$i) {
                // Even iterations: a rotated key and timeout; odd ones: the stored values removed (env fallback).
                if ($i % 2 === 0) {
                    $store->secrets['manual_kit.api_key'] = 'key-' . $i;
                    $store->values['manual_kit.timeout']  = 1 + $i % 50;
                } else {
                    $store->secrets = [];
                    $store->values  = [];
                }
                $translator->translate(['Hello'], 'en', 'es');

                $request = self::responses($container)->requests[$i];
                self::assertSame('Authorization: DeepL-Auth-Key ' . ($i % 2 === 0 ? 'key-' . $i : 'env-key'), $request['authorization'], sprintf('iteration %d', $i));
                self::assertSame($i % 2 === 0 ? (float) (1 + $i % 50) : 30.0, $request['timeout'], sprintf('iteration %d', $i));
            }
        } finally {
            $kernel->shutdown();
        }
    }

    private static function responses(object $container): EchoTranslationResponses
    {
        self::assertInstanceOf(ContainerInterface::class, $container);
        $responses = $container->get('test.translation_responses');
        self::assertInstanceOf(EchoTranslationResponses::class, $responses);

        return $responses;
    }
}
