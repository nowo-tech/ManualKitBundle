<?php

declare(strict_types=1);

namespace Nowo\ManualKitBundle\Tests\Unit\Routing;

use InvalidArgumentException;
use Nowo\ManualKitBundle\Routing\InvalidLinkContextValueException;
use Nowo\ManualKitBundle\Routing\ManualLinkContext;
use Nowo\ManualKitBundle\Routing\RequestAttributeLinkContextResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\Request;

use function str_repeat;

/**
 * 1.20 (MK-CACHE-LINK-CONTEXT): the link context value object and the default request-attribute resolver.
 */
final class ManualLinkContextTest extends TestCase
{
    private const string ORG_A = '0190c2a4-1b2c-7d3e-8f40-a1b2c3d4e5f6';

    public function testASafePrefixIsKeptAndKeyed(): void
    {
        foreach (['/customers', '/organizations/' . self::ORG_A, '/a', '/dev_tools/v1.2~x', '/' . str_repeat('a', 64)] as $prefix) {
            $context = new ManualLinkContext($prefix);
            self::assertSame($prefix, $context->prefix);
            self::assertSame('links=' . $prefix, $context->key());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badPrefixes(): iterable
    {
        yield 'empty' => [''];
        yield 'root only' => ['/'];
        yield 'relative' => ['customers'];
        yield 'trailing slash' => ['/customers/'];
        yield 'double slash' => ['//evil.example'];
        yield 'dot segment' => ['/./customers'];
        yield 'dot-dot segment' => ['/customers/../admin'];
        yield 'space' => ['/a b'];
        yield 'percent-encoded' => ['/a%2Fb'];
        yield 'query' => ['/a?x=1'];
        yield 'fragment' => ['/a#x'];
        yield 'scheme' => ['https://evil.example/a'];
        yield 'backslash' => ['/a\\b'];
        yield 'quote' => ['/a"onmouseover=x'];
        yield 'newline' => ["/a\n"];
        yield 'segment too long' => ['/' . str_repeat('a', 65)];
        yield 'too many segments' => [str_repeat('/a', 9)];
        yield 'too long' => [str_repeat('/' . str_repeat('a', 40), 5) . '/abcdefghij'];
    }

    #[DataProvider('badPrefixes')]
    public function testAnUnsafePrefixIsRefused(string $prefix): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ManualLinkContext($prefix);
    }

    public function testApplyMovesAGeneratedPathUnderThePrefixOnce(): void
    {
        $context = new ManualLinkContext('/customers');

        self::assertSame('/customers/manual/x', $context->apply('/manual/x'));
        self::assertSame('/customers/manual?device=phone', $context->apply('/manual?device=phone'));
        self::assertSame('/app.php/customers/manual/x', $context->apply('/app.php/manual/x', '/app.php'));
        // Already under the prefix (a host router that follows the section itself): unchanged, never doubled.
        self::assertSame('/customers/manual/x', $context->apply('/customers/manual/x'));
        self::assertSame('/customers', $context->apply('/customers'));
        self::assertSame('/customers?x=1', $context->apply('/customers?x=1'));
        self::assertSame('/customers#top', $context->apply('/customers#top'));
        self::assertSame('/app.php/customers/manual', $context->apply('/app.php/customers/manual', '/app.php'));
        // A longer segment is not the prefix.
        self::assertSame('/customers/customers-old/x', $context->apply('/customers-old/x'));
        // Not a path of this application: left alone.
        self::assertSame('https://cdn.example/manual/x', $context->apply('https://cdn.example/manual/x'));
        self::assertSame('/other/manual', $context->apply('/other/manual', '/app.php'));
    }

    public function testTheResolverReadsTheRequestAttribute(): void
    {
        $resolver = new RequestAttributeLinkContextResolver();

        self::assertNull($resolver->linkContext(new Request()));
        self::assertNull($resolver->linkContext(new Request([], [], [RequestAttributeLinkContextResolver::ATTRIBUTE => ''])));
        self::assertSame('/customers', $resolver->linkContext(new Request([], [], ['_manual_link_context' => '/customers']))?->prefix);
    }

    public function testTheResolverFillsPlaceholdersFromTheRequestItself(): void
    {
        $resolver = new RequestAttributeLinkContextResolver();

        $a = new Request([], [], ['_manual_link_context' => '/organizations/{organization}', 'organization' => self::ORG_A]);
        self::assertSame('/organizations/' . self::ORG_A, $resolver->linkContext($a)?->prefix);
        $b = new Request([], [], ['_manual_link_context' => '/tenants/{id}/help', 'id' => 42]);
        self::assertSame('/tenants/42/help', $resolver->linkContext($b)?->prefix);
    }

    public function testAFilledValueThatMakesNoSafePrefixIsTheRequestsFault(): void
    {
        $resolver = new RequestAttributeLinkContextResolver();

        try {
            $resolver->linkContext(new Request([], [], ['_manual_link_context' => '/organizations/{organization}', 'organization' => '@x']));
            self::fail('refused');
        } catch (InvalidLinkContextValueException $e) {
            self::assertInstanceOf(InvalidArgumentException::class, $e->getPrevious());
        }

        try {
            $resolver->linkContext(new Request([], [], ['_manual_link_context' => '/a b']));
            self::fail('refused');
        } catch (InvalidArgumentException $e) {
            self::assertNotInstanceOf(InvalidLinkContextValueException::class, $e, 'a static value is the host\'s error');
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badAttributes(): iterable
    {
        yield 'not a string' => [['_manual_link_context' => ['/customers']]];
        yield 'placeholder missing' => [['_manual_link_context' => '/organizations/{organization}']];
        yield 'placeholder empty' => [['_manual_link_context' => '/organizations/{organization}', 'organization' => '']];
        yield 'placeholder not a string' => [['_manual_link_context' => '/organizations/{organization}', 'organization' => new stdClass()]];
        yield 'placeholder escapes' => [['_manual_link_context' => '/organizations/{organization}', 'organization' => '../admin']];
        yield 'unsafe value' => [['_manual_link_context' => 'https://evil.example']];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[DataProvider('badAttributes')]
    public function testTheResolverRefusesABadContext(array $attributes): void
    {
        $this->expectException(InvalidArgumentException::class);
        new RequestAttributeLinkContextResolver()->linkContext(new Request([], [], $attributes));
    }
}
