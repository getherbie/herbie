<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Config;
use herbie\plugins\admin\AdminPlugin;
use PHPUnit\Framework\Assert;
use ReflectionClass;
use ReflectionMethod;

final class AdminPluginPageFieldsTest extends Unit
{
    public function testSearchPluginDeclaresNoSearchPageField(): void
    {
        /** @var array<string, mixed> $config */
        $config = require __DIR__ . '/../../plugins/search/config.php';

        Assert::assertArrayHasKey('no_search', $config['pageFields'] ?? []);
        Assert::assertSame('checkbox', $config['pageFields']['no_search']['type'] ?? null);
    }

    public function testCollectsPageFieldsFromEnabledPlugins(): void
    {
        $config = new Config([
            'enabledPlugins' => 'twig,search,admin',
            'plugins' => [
                'search' => [
                    'pageFields' => [
                        'no_search' => ['label' => 'Exclude from search', 'type' => 'checkbox'],
                    ],
                ],
            ],
        ]);

        $fields = $this->pluginPageFields($config);

        Assert::assertArrayHasKey('no_search', $fields);
        Assert::assertSame('Exclude from search', $fields['no_search']['label']);
    }

    public function testIgnoresPageFieldsOfDisabledPlugins(): void
    {
        $config = new Config([
            'enabledPlugins' => 'twig,admin',
            'plugins' => [
                'search' => [
                    'pageFields' => [
                        'no_search' => ['label' => 'Exclude from search', 'type' => 'checkbox'],
                    ],
                ],
            ],
        ]);

        Assert::assertSame([], $this->pluginPageFields($config));
    }

    public function testLaterPluginOverridesDuplicateFieldKeys(): void
    {
        $config = new Config([
            'enabledPlugins' => 'first,second',
            'plugins' => [
                'first' => [
                    'pageFields' => ['shared' => ['label' => 'First']],
                ],
                'second' => [
                    'pageFields' => ['shared' => ['label' => 'Second']],
                ],
            ],
        ]);

        $fields = $this->pluginPageFields($config);

        Assert::assertSame('Second', $fields['shared']['label']);
    }

    public function testPluginFieldsAreAppendedAfterConfiguredFields(): void
    {
        $merged = $this->mergePageFields(
            [
                'title' => ['label' => 'Title'],
                'hidden' => ['label' => 'Hide in menus'],
            ],
            [
                'no_search' => ['label' => 'Exclude from search'],
            ],
        );

        Assert::assertSame(['title', 'hidden', 'no_search'], array_keys($merged));
    }

    public function testConfiguredFieldsOverridePluginFieldValues(): void
    {
        $merged = $this->mergePageFields(
            [
                'no_search' => ['label' => 'Eigene Bezeichnung', 'type' => 'checkbox'],
            ],
            [
                'no_search' => [
                    'label' => 'Exclude from search',
                    'type' => 'checkbox',
                    'group' => 'General',
                ],
            ],
        );

        Assert::assertSame('Eigene Bezeichnung', $merged['no_search']['label']);
        Assert::assertSame('General', $merged['no_search']['group']);
        Assert::assertSame('checkbox', $merged['no_search']['type']);
    }

    /** @return array<string, array<string, mixed>> */
    private function pluginPageFields(Config $config): array
    {
        $plugin = (new ReflectionClass(AdminPlugin::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod($plugin, 'pluginPageFields');

        /** @var array<string, array<string, mixed>> $fields */
        $fields = $method->invoke($plugin, $config);

        return $fields;
    }

    /**
     * @param array<string, array<string, mixed>> $fields
     * @param array<string, array<string, mixed>> $pluginFields
     * @return array<string, array<string, mixed>>
     */
    private function mergePageFields(array $fields, array $pluginFields): array
    {
        $plugin = (new ReflectionClass(AdminPlugin::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod($plugin, 'mergePageFields');

        /** @var array<string, array<string, mixed>> $merged */
        $merged = $method->invoke($plugin, $fields, $pluginFields);

        return $merged;
    }
}
