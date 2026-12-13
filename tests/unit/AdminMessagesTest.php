<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\support\Responder;
use PHPUnit\Framework\Assert;
use ReflectionClass;

/**
 * @coversNothing
 */
final class AdminMessagesTest extends Unit
{
    private const array LANGUAGES = ['de', 'en', 'it', 'fr'];

    public function testAllLanguagesHaveTheSameKeys(): void
    {
        $english = $this->messages('en');
        foreach (self::LANGUAGES as $language) {
            $messages = $this->messages($language);
            Assert::assertSame(array_keys($english), array_keys($messages), $language);
        }
    }

    public function testAllMessagesAreTranslatedStrings(): void
    {
        foreach (self::LANGUAGES as $language) {
            foreach ($this->messages($language) as $key => $value) {
                Assert::assertIsString($value, $language . '.' . $key);
                Assert::assertNotSame('', trim($value), $language . '.' . $key);
            }
        }
    }

    public function testAllMappedLabelsAndMessagesAreTranslated(): void
    {
        $plugin = new ReflectionClass(Responder::class);
        $keys = array_merge(
            array_values($plugin->getReflectionConstant('LABEL_KEYS')->getValue()),
            array_values($plugin->getReflectionConstant('MESSAGE_KEYS')->getValue()),
        );
        foreach (self::LANGUAGES as $language) {
            $messages = $this->messages($language);
            foreach (array_unique($keys) as $key) {
                Assert::assertArrayHasKey($key, $messages, $language);
            }
        }
    }

    public function testItalianAndFrenchUseTheirOwnWording(): void
    {
        Assert::assertSame('Annulla', $this->messages('it')['cancel']);
        Assert::assertSame('Lingua modificata.', $this->messages('it')['languageChanged']);
        Assert::assertSame('Barra laterale', $this->messages('it')['sidebar']);
        Assert::assertSame('Annuler', $this->messages('fr')['cancel']);
        Assert::assertSame('Langue modifiée.', $this->messages('fr')['languageChanged']);
        Assert::assertSame('Barre latérale', $this->messages('fr')['sidebar']);
    }

    /** @return array<string, string> */
    private function messages(string $language): array
    {
        /** @var array<string, string> $messages */
        $messages = require __DIR__ . '/../../plugins/admin/messages/' . $language . '.php';
        return $messages;
    }
}
