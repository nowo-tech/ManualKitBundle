<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Integration\Worker;

use Nowo\ManualKitBundle\Catalog\ManualCatalog;
use Nowo\ManualKitBundle\Tests\Support\TestKernel;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Symfony\Contracts\Service\ResetInterface;

use function bin2hex;
use function file_put_contents;
use function random_bytes;
use function sleep;
use function sprintf;
use function sys_get_temp_dir;

use const FILE_APPEND;

/**
 * 1.19 (MK-SCAN-MEMO), REQ-RUNTIME-002: the catalog keeps its read of the manifest in ONE kernel that is never reset
 * (FrankenPHP worker, kernel reset false). Requests in that kernel must still see a manifest or a chapter edited
 * between them; `services_resetter` (when the host does reset) drops the kept read.
 */
final class WorkerCatalogMemoTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/manual-worker-memo-' . bin2hex(random_bytes(4));
        new Filesystem()->mirror(__DIR__ . '/../../Fixtures/redirects/manual', $this->root . '/manual');
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->root);
    }

    public function testTwoRequestsInOneKeptKernelSeeTheEditsMadeBetweenThem(): void
    {
        // Older than the catalog's racy window, so the first request's read is kept (and only an edit drops it).
        sleep(2);
        $kernel = new TestKernel(['directory' => $this->root . '/manual', 'redirects' => []]);
        $kernel->boot();

        try {
            $httpKernel = $kernel->getContainer()->get('http_kernel');
            self::assertInstanceOf(HttpKernelInterface::class, $httpKernel);

            self::assertSame(404, $this->get($httpKernel, '/en/manual/news')->getStatusCode());
            $first = (string) $this->get($httpKernel, '/en/manual/faq')->getContent();
            self::assertStringContainsString('FAQ', $first);

            // Between the two requests: a new chapter in the manifest and a renamed one. No reset.
            file_put_contents($this->root . '/manual/news.md', "# What is new\n\nText.\n");
            file_put_contents($this->root . '/manual/manifest.yaml', "  - { slug: news, group: using }\n", FILE_APPEND);
            file_put_contents($this->root . '/manual/faq.md', "# Frequent questions\n\n## Questions\n\nText.\n");

            $second = $this->get($httpKernel, '/en/manual/news');
            self::assertSame(200, $second->getStatusCode(), 'the edited manifest is read again');
            self::assertStringContainsString('What is new', (string) $second->getContent());
            self::assertStringContainsString('Frequent questions', (string) $second->getContent(), 'the navigation has the new title');
        } finally {
            $kernel->shutdown();
        }
    }

    /** ZNR-I5: the kept read holds no reader — a member and an administrator alternate on the same kept catalog. */
    public function testTwoReadersAlternateOnOneKeptRead(): void
    {
        sleep(2);
        $kernel = new TestKernel(['directory' => $this->root . '/manual', 'redirects' => []]);
        $kernel->boot();

        try {
            $httpKernel = $kernel->getContainer()->get('http_kernel');
            self::assertInstanceOf(HttpKernelInterface::class, $httpKernel);

            for ($i = 0; $i < 6; ++$i) {
                $admin = $this->get($httpKernel, '/en/manual/ops');
                self::assertSame(200, $admin->getStatusCode(), sprintf('iteration %d: administrator', $i));
                $member = $this->get($httpKernel, '/en/manual/ops', 'alice');
                self::assertSame(404, $member->getStatusCode(), sprintf('iteration %d: the administrator read before never reaches the member', $i));
                self::assertStringNotContainsString('/en/manual/ops', (string) $this->get($httpKernel, '/en/manual/faq', 'alice')->getContent(), sprintf('iteration %d', $i));
            }
        } finally {
            $kernel->shutdown();
        }
    }

    public function testTheServicesResetterDropsTheKeptRead(): void
    {
        $kernel = new TestKernel(['directory' => $this->root . '/manual', 'redirects' => []]);
        $kernel->boot();

        try {
            $container = $kernel->getContainer()->get('test.service_container');
            self::assertInstanceOf(ContainerInterface::class, $container);
            $catalog = $container->get(ManualCatalog::class);
            self::assertInstanceOf(ManualCatalog::class, $catalog);
            self::assertNotNull($catalog->find('faq'));
            $tree = new ReflectionProperty(ManualCatalog::class, 'tree');
            self::assertNotNull($tree->getValue($catalog));

            $resetter = $container->get('services_resetter');
            self::assertInstanceOf(ResetInterface::class, $resetter);
            $resetter->reset();

            self::assertNull($tree->getValue($catalog), 'kernel.reset reaches the catalog');
        } finally {
            $kernel->shutdown();
        }
    }

    private function get(HttpKernelInterface $httpKernel, string $path, string $user = 'admin'): Response
    {
        $request  = Request::create($path, 'GET', [], [], [], ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'x']);
        $response = $httpKernel->handle($request);
        self::assertInstanceOf(TerminableInterface::class, $httpKernel);
        $httpKernel->terminate($request, $response);

        return $response;
    }
}
