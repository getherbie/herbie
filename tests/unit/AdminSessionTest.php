<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\Session;
use PHPUnit\Framework\Assert;
use ReflectionProperty;
use RuntimeException;

/**
 * @coversDefaultClass \herbie\plugins\admin\Session
 */
final class AdminSessionTest extends Unit
{
    /**
     * @covers ::__construct
     */
    public function testConstructorAcceptsPasswordHash(): void
    {
        $session = new Session([
            'admin' => '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy',
        ]);
        Assert::assertInstanceOf(Session::class, $session);
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorRejectsPlainTextPassword(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('password_hash()');
        new Session(['admin' => 'secret']);
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorNormalizesLegacyAndStructuredCredentials(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        $session = new Session([
            'admin' => $hash,
            'editor' => ['password' => $hash, 'language' => 'fr'],
        ]);
        $property = new ReflectionProperty(Session::class, 'credentials');

        Assert::assertSame([
            'admin' => ['password' => $hash, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => ''],
            'editor' => ['password' => $hash, 'language' => 'fr', 'firstName' => '', 'lastName' => '', 'avatar' => ''],
        ], $property->getValue($session));
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorRejectsInvalidStructuredCredential(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('password_hash()');
        new Session(['admin' => ['password' => 'secret', 'language' => 'de']]);
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorAcceptsAllUiLanguages(): void
    {
        $property = new ReflectionProperty(Session::class, 'defaultLanguage');
        foreach (['de', 'en', 'it', 'fr'] as $language) {
            $session = new Session([
                'admin' => '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy',
            ], 1800, $language);
            Assert::assertSame($language, $property->getValue($session));
        }
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorFallsBackForUnsupportedLanguage(): void
    {
        $session = new Session([
            'admin' => '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy',
        ], 1800, 'es');
        $property = new ReflectionProperty(Session::class, 'defaultLanguage');
        Assert::assertSame('de', $property->getValue($session));
    }
}
