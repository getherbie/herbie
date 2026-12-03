<?php

declare(strict_types=1);

namespace herbie\tests\integration\Plugins\TwigCore\Functions;

use Codeception\Test\Unit;
use herbie\TwigRenderer;
use UnitTester;

final class SnippetFunctionTest extends Unit
{
    protected UnitTester $tester;

    public function testSnippetFunction(): void
    {
        $expected = "Hi there\n";
        $actual = $this->twig()->renderString('{{ snippet("@site/partials/test.twig") }}');
        $this->assertEquals($expected, $actual);
    }

    public function testDeprecatedSnippetNamespaceStillResolves(): void
    {
        $actual = $this->twig()->renderString(
            '{{ snippet("@snippet/link_page.twig", {class: "", href: "/route", attribs: {}, label: "label"}) }}',
        );
        $this->assertStringContainsString('href="/route"', $actual);
    }

    public function testTemplateNamespaceRendersTheDefaultTemplates(): void
    {
        $actual = $this->twig()->renderString(
            '{{ include_only("@template/link_page.twig", {class: "", href: "/route", attribs: {}, label: "label"}) }}',
        );
        $this->assertStringContainsString('href="/route"', $actual);
    }

    private function twig(): TwigRenderer
    {
        return $this->tester->initTwigRenderer(
            dirname(__DIR__, 5),
            dirname(__DIR__, 3) . '/Fixtures/site',
        );
    }

    // TODO write more tests
}
