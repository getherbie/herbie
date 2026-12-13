<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\support\Languages;
use PHPUnit\Framework\Assert;

/**
 * @coversDefaultClass \herbie\plugins\admin\support\Languages
 */
final class AdminLanguagesTest extends Unit
{
    /**
     * @covers ::all
     */
    public function testAllReturnsNativeLabelsKeyedByCode(): void
    {
        Assert::assertSame([
            'de' => 'Deutsch',
            'en' => 'English',
            'it' => 'Italiano',
            'fr' => 'Français',
        ], Languages::all());
    }

    /**
     * @covers ::isSupported
     */
    public function testIsSupported(): void
    {
        foreach (array_keys(Languages::all()) as $code) {
            Assert::assertTrue(Languages::isSupported($code));
        }
        Assert::assertFalse(Languages::isSupported('es'));
        Assert::assertFalse(Languages::isSupported('DE'));
        Assert::assertFalse(Languages::isSupported(''));
    }

    /**
     * @covers ::label
     */
    public function testLabelFallsBackToCode(): void
    {
        Assert::assertSame('Italiano', Languages::label('it'));
        Assert::assertSame('es', Languages::label('es'));
    }
}
