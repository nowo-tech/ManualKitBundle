<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Integration\Worker;

use Nowo\ManualKitBundle\Tests\Support\TestKernel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;

use function gc_collect_cycles;
use function memory_get_usage;
use function sprintf;

/**
 * 1.20, REQ-RUNTIME-002 (MK-CACHE-LINK-CONTEXT): ONE kernel, never reset (FrankenPHP worker, kernel reset false). The
 * same chapter is read in turn at its original address, under `/customers` and under two organizations: each request
 * gets the links of its own context only — no context is remembered from one request to the next. Memory stays flat.
 */
final class WorkerLinkContextTest extends TestCase
{
    private const int ITERATIONS = 800;
    private const int WARM_UP    = 80;
    private const int MARGIN     = 4 * 1024 * 1024;

    private const array PREFIXES = [
        '',
        '/customers',
        '/organizations/0190c2a4-1b2c-7d3e-8f40-a1b2c3d4e5f6',
        '/organizations/0190c2a4-1b2c-7d3e-8f40-ffffffffffff',
    ];

    public function testContextsTakingTurnsInOneKernelShareNoLinks(): void
    {
        $kernel = new TestKernel([], false, null, null, null, null, null, true);
        $kernel->boot();

        try {
            $httpKernel = $kernel->getContainer()->get('http_kernel');
            self::assertInstanceOf(HttpKernelInterface::class, $httpKernel);

            $baseline = 0;
            for ($i = 0; $i < self::ITERATIONS; ++$i) {
                if ($i === self::WARM_UP) {
                    gc_collect_cycles();
                    $baseline = memory_get_usage();
                }
                $prefix   = self::PREFIXES[$i % 4];
                $label    = sprintf('iteration %d (%s)', $i, $prefix === '' ? 'no context' : $prefix);
                $response = $this->get($httpKernel, $prefix . '/en/manual/01-using');
                $html     = (string) $response->getContent();
                self::assertSame(200, $response->getStatusCode(), $label);
                self::assertStringContainsString('href="' . $prefix . '/en/manual/02-admin#users"', $html, $label);
                self::assertStringContainsString('src="' . $prefix . '/en/manual/images/shot.png"', $html, $label);
                foreach (self::PREFIXES as $other) {
                    if ($other !== '' && $other !== $prefix) {
                        self::assertStringNotContainsString($other . '/', $html, $label . ': links of ' . $other . ' leaked');
                    }
                }
                self::assertSame(200, $this->get($httpKernel, $prefix . '/en/manual/images/shot.png')->getStatusCode(), $label);
            }

            gc_collect_cycles();
            $growth = memory_get_usage() - $baseline;
            self::assertLessThan(self::MARGIN, $growth, sprintf('memory grew by %d bytes over %d iterations', $growth, self::ITERATIONS - self::WARM_UP));
        } finally {
            $kernel->shutdown();
        }
    }

    private function get(HttpKernelInterface $httpKernel, string $path): Response
    {
        $request  = Request::create($path, 'GET', [], [], [], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'x']);
        $response = $httpKernel->handle($request);
        if ($httpKernel instanceof TerminableInterface) {
            $httpKernel->terminate($request, $response);
        }

        return $response;
    }
}
