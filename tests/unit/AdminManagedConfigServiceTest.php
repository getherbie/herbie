<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\support\ManagedConfigService;
use PHPUnit\Framework\Assert;

/**
 * @coversDefaultClass \herbie\plugins\admin\support\ManagedConfigService
 */
final class AdminManagedConfigServiceTest extends Unit
{
    /**
     * @covers ::__construct
     * @covers ::entries
     */
    public function testEntriesMergeDefaultsAndSiteOverridesWithSourceFlags(): void
    {
        $service = $this->service();

        $entries = $service->entries('fields');

        Assert::assertSame(['title', 'shared', 'image'], array_keys($entries));

        Assert::assertSame(['label' => 'Title', 'type' => 'text'], $entries['title']['definition']);
        Assert::assertTrue($entries['title']['default']);
        Assert::assertFalse($entries['title']['site']);
        Assert::assertFalse($entries['title']['override']);
        Assert::assertSame('plugin', $entries['title']['source']);
        Assert::assertSame('default', $entries['title']['status']);

        Assert::assertSame(['label' => 'Site shared', 'type' => 'text'], $entries['shared']['definition']);
        Assert::assertTrue($entries['shared']['default']);
        Assert::assertTrue($entries['shared']['site']);
        Assert::assertTrue($entries['shared']['override']);
        Assert::assertSame('pluginSite', $entries['shared']['source']);
        Assert::assertSame('overridden', $entries['shared']['status']);

        Assert::assertSame(['label' => 'Image', 'type' => 'mediaimage'], $entries['image']['definition']);
        Assert::assertFalse($entries['image']['default']);
        Assert::assertTrue($entries['image']['site']);
        Assert::assertFalse($entries['image']['override']);
        Assert::assertSame('site', $entries['image']['source']);
        Assert::assertSame('site', $entries['image']['status']);
    }

    /**
     * @covers ::entries
     */
    public function testEntriesCanBeFilteredBySource(): void
    {
        $service = $this->service();

        Assert::assertSame(['title', 'shared', 'image'], array_keys($service->entries('fields', 'all')));
        Assert::assertSame(['shared', 'image'], array_keys($service->entries('fields', 'site')));
        Assert::assertSame(['shared'], array_keys($service->entries('fields', 'overrides')));
        Assert::assertSame(['title'], array_keys($service->entries('fields', 'defaults')));
    }

    /**
     * @covers ::entries
     */
    public function testUnknownFilterFallsBackToAll(): void
    {
        $service = $this->service();

        Assert::assertSame(
            array_keys($service->entries('fields')),
            array_keys($service->entries('fields', 'bogus')),
        );
    }

    /**
     * @covers ::entries
     */
    public function testMissingSectionAndNonArrayValuesAreIgnored(): void
    {
        $service = new ManagedConfigService(
            [
                'fields' => 'not-a-section',
                'layouts' => [
                    'default.twig' => ['segments' => ['']],
                    'ignored' => 'not-a-definition',
                ],
            ],
            [
                'layouts' => [
                    'ignored-site' => null,
                ],
            ],
        );

        Assert::assertSame([], $service->entries('fields'));
        Assert::assertSame([], $service->entries('missing'));
        Assert::assertSame(['default.twig'], array_keys($service->entries('layouts')));
    }

    /**
     * @covers ::entry
     */
    public function testEntryReturnsASingleManagedDefinitionOrNull(): void
    {
        $service = $this->service();

        Assert::assertSame('site', $service->entry('fields', 'image')['source'] ?? null);
        Assert::assertSame('pluginSite', $service->entry('fields', 'shared')['source'] ?? null);
        Assert::assertNull($service->entry('fields', 'missing'));
        Assert::assertNull($service->entry('missing', 'missing'));
    }

    /**
     * @covers ::entries
     */
    public function testEmptyConfigurationProducesNoEntries(): void
    {
        $service = new ManagedConfigService([], []);

        Assert::assertSame([], $service->entries('fields'));
        Assert::assertSame([], $service->entries('fields', 'site'));
        Assert::assertSame([], $service->entries('fields', 'overrides'));
        Assert::assertSame([], $service->entries('fields', 'defaults'));
    }

    private function service(): ManagedConfigService
    {
        return new ManagedConfigService(
            [
                'fields' => [
                    'title' => ['label' => 'Title', 'type' => 'text'],
                    'shared' => ['label' => 'Plugin shared', 'type' => 'text'],
                ],
            ],
            [
                'fields' => [
                    'shared' => ['label' => 'Site shared', 'type' => 'text'],
                    'image' => ['label' => 'Image', 'type' => 'mediaimage'],
                ],
            ],
        );
    }
}
