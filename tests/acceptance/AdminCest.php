<?php

declare(strict_types=1);

namespace herbie\tests\acceptance;

use AcceptanceTester;
use Codeception\Lib\Interfaces\Web;
use Codeception\Util\HttpCode;
use herbie\Alias;
use herbie\FlatFilePagePersistence;
use herbie\JsonConfigFile;
use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\trash\TrashService;
use herbie\SiteConfigDataLoader;
use PHPUnit\Framework\Assert;
use Symfony\Component\Yaml\Yaml;

final class AdminCest
{
    private const string PAGE = 'admin-acceptance.md';
    private const string TEXT_PAGE = 'admin-acceptance.txt';
    private const string DATA = 'admin-acceptance.yml';
    private const string SCHEMA_DATA = 'admin-schema.yml';
    private const string ORPHAN_DATA = 'orphan.yml';
    private const string FOLDER = 'admin-folder';
    private const string FORMATS = 'formats';
    private const array IMAGE_FORMATS = [
        'bild-foto.jpg',
        'bild-grafik.avif',
        'bild-grafik.png',
        'bild-grafik.webp',
        'bild-animation.gif',
        'bild-vektor.svg',
    ];
    private const array THUMBNAIL_FORMATS = [
        'bild-foto.jpg',
        'bild-grafik.avif',
        'bild-grafik.png',
        'bild-grafik.webp',
        'bild-animation.gif',
    ];
    private const string UPLOAD = 'admin-upload.txt';
    private const string PAGE_FOLDER = 'admin-pages';
    private const string PARENT_PAGE = 'index.md';
    private const string CHILD_PAGE = 'child.md';
    private const string MOVED_PAGE = 'admin-moved.md';
    private const string SPECIAL_PAGE = 'admin-special.md';
    private const string DUPLICATE_A = 'admin-duplicate-a.md';
    private const string DUPLICATE_B = 'admin-duplicate-b.md';
    private const string DRAFT_PAGE = 'admin-draft.md';
    private const string SCHEDULED_PAGE = 'admin-scheduled.md';
    private const string EXPIRED_PAGE = 'admin-expired.md';
    private const string INVALID_PAGE = 'admin-invalid.md';

    private string $pagePath;
    private string $dataPath;
    private string $schemaDataPath;
    private string $orphanDataPath;
    private string $configPath;
    private string $sitePath;
    private string $configBackup;
    /** @var array<string, string> Relative path => content snapshot of config/data/. */
    private array $configDataBackup = [];
    private string $mediaDir;
    private string $uploadPath;
    private string $twigCachePath;
    private string $pageFolder;
    private string $parentPath;
    private string $childPath;
    private string $movedPath;

    public function _before(): void
    {
        $site = codecept_data_dir() . '/site';
        $this->sitePath = $site;
        $this->configPath = $site . '/config/main.php';
        $this->configBackup = (string)file_get_contents($this->configPath);
        $this->captureConfigData();
        $this->pagePath = $site . '/pages/' . self::PAGE;
        $this->dataPath = $site . '/data/' . self::DATA;
        $this->schemaDataPath = $site . '/data/' . self::SCHEMA_DATA;
        $this->orphanDataPath = $site . '/data/' . self::ORPHAN_DATA;
        $this->mediaDir = $site . '/media';
        $this->uploadPath = codecept_data_dir() . '/' . self::UPLOAD;
        $this->twigCachePath = $site . '/runtime/cache/twig/admin-test.php';
        $this->pageFolder = $site . '/pages/' . self::PAGE_FOLDER;
        $this->parentPath = $this->pageFolder . '/' . self::PARENT_PAGE;
        $this->childPath = $this->pageFolder . '/' . self::CHILD_PAGE;
        $this->movedPath = $site . '/pages/' . self::MOVED_PAGE;
        $this->cleanup();
        $this->restoreConfigData();
        $this->resetThrottles();
        file_put_contents($this->uploadPath, "Upload content\n");
    }

    public function _after(): void
    {
        $this->restoreConfig();
        $this->cleanup();
        $this->resetThrottles();
    }

    public function testLoginIsRequired(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $I->amOnPage('/index.php/admin/pages');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Anmelden', 'button');

        $I->sendAjaxPostRequest('/index.php/admin/pages/new', [
            'title' => 'Unauthorized',
            'filename' => self::PAGE,
        ]);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        Assert::assertFileDoesNotExist($this->pagePath);
    }

    public function testPasswordResetByEmail(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);

        $schema = $this->dataSchemaService();
        $user = $schema->users()['admin'];
        $user['email'] = 'admin@example.com';
        $schema->updateUser('admin', $user);

        $mailFile = codecept_data_dir() . '/site/runtime/reset-mail.eml';
        @unlink($mailFile);

        $I->amOnPage('/index.php/admin');
        $I->submitForm('form.admin-logout', []);

        // An invalid token shows the error and no form.
        $I->amOnPage('/index.php/admin/password/reset?token=' . str_repeat('a', 64));
        $I->see('ungültig oder abgelaufen', '.alert-danger');
        $I->dontSeeElement('input[name="newPassword"]');

        // Requesting a reset shows the generic confirmation and writes
        // the mail (with the token link) to the configured file.
        $I->amOnPage('/index.php/admin/password/forgot');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', ['identifier' => 'admin']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('wurde ein Link zum Zurücksetzen', '.alert-success');
        Assert::assertFileExists($mailFile);
        // Remove MIME soft line breaks first: decoding quoted-printable
        // would misread the token's "=f8…" sequences as encoded bytes.
        $mail = (string)preg_replace('/=\r?\n/', '', (string)file_get_contents($mailFile));
        Assert::assertSame(1, preg_match('/token(?:=3D|=)([a-f0-9]{64})/', $mail, $matches));
        $token = $matches[1];

        // Setting a new password from the link works exactly once.
        $I->amOnPage('/index.php/admin/password/reset?token=' . $token);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', [
            'token' => $token,
            'newPassword' => 'new-secret',
            'confirmPassword' => 'new-secret',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Passwort wurde geändert', '.alert-success');

        $I->amOnPage('/index.php/admin/password/reset?token=' . $token);
        $I->see('ungültig oder abgelaufen', '.alert-danger');

        // The old password no longer works, the new one does.
        $I->amOnPage('/index.php/admin/login');
        $I->submitForm('form.admin-form', ['username' => 'admin', 'password' => 'secret']);
        $I->see('Anmeldung fehlgeschlagen', '.alert-danger');

        $I->amOnPage('/index.php/admin/login');
        $I->submitForm('form.admin-form', ['username' => 'admin', 'password' => 'new-secret']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('.admin-quick-access');

        @unlink($mailFile);
    }

    public function testPasswordResetLinkUsesConfiguredOrigin(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);

        $schema = $this->dataSchemaService();
        $user = $schema->users()['admin'];
        $user['email'] = 'admin@example.com';
        $schema->updateUser('admin', $user);

        $mailFile = codecept_data_dir() . '/site/runtime/reset-mail.eml';
        @unlink($mailFile);

        // Pin the canonical origin in the site config; the mailed link
        // must use it instead of the test server's request host.
        $config = $this->siteConfig();
        $config['urls']['origin'] = 'https://canonical.example';
        file_put_contents($this->configPath, '<?php return ' . var_export($config, true) . ';');

        $I->amOnPage('/index.php/admin');
        $I->submitForm('form.admin-logout', []);
        $I->amOnPage('/index.php/admin/password/forgot');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', ['identifier' => 'admin']);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFileExists($mailFile);
        $mail = (string)preg_replace('/=\r?\n/', '', (string)file_get_contents($mailFile));
        Assert::assertStringContainsString('https://canonical.example/index.php/admin/password/reset', $mail);
        Assert::assertStringNotContainsString('127.0.0.1/index.php/admin/password/reset', $mail);

        @unlink($mailFile);
    }

    public function testMediaSearchContextIsPreservedAfterFolderActions(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/media?q=tulpen');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('a.admin-media-thumb[data-admin-lightbox*="/media/tulpen.jpg"]');

        $I->submitForm('form.admin-folder', ['name' => 'searchctx']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="q"]', 'tulpen');
        Assert::assertDirectoryExists($this->mediaDir . '/searchctx');

        // Cleanup without search filter (the folder itself is filtered out).
        $I->amOnPage('/index.php/admin/media');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($this->deleteForm('searchctx'), [
            '_csrf' => $token,
            'dir' => '',
            'name' => 'searchctx',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertDirectoryDoesNotExist($this->mediaDir . '/searchctx');
    }

    public function testDataSearchContextIsPreservedAfterDelete(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $path = codecept_data_dir() . '/site/data/searchctx.yml';
        file_put_contents($path, "- title: Searchctx\n");
        try {
            $I->amOnPage('/index.php/admin/data?q=searchctx');
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->see('searchctx.yml');

            $token = $I->grabValueFrom('input[name="_csrf"]');
            $I->submitForm($this->deleteForm('searchctx.yml'), [
                '_csrf' => $token,
                'name' => 'searchctx.yml',
            ]);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeInField('input[name="q"]', 'searchctx');
            Assert::assertFileDoesNotExist($path);
        } finally {
            @unlink($path);
        }
    }

    public function testPageSearchContextSurvivesEditRoundTrip(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $page = codecept_data_dir() . '/site/pages/formatter/markdown-1.md';
        $original = (string)file_get_contents($page);
        try {
            $I->amOnPage('/index.php/admin/pages?q=Markdown');
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeInField('input[name="q"]', 'Markdown');

            // The row edit link carries the list context along.
            $editHref = (string)$I->grabAttributeFrom('a[href*="pages/edit?id="]', 'href');
            Assert::assertStringContainsString('q=Markdown', $editHref);
            Assert::assertStringContainsString('view=flat', $editHref);

            // So does the "new page" button in the header.
            $newHref = (string)$I->grabAttributeFrom('a[href*="pages/new"]', 'href');
            Assert::assertStringContainsString('q=Markdown', $newHref);

            $I->amOnPage($editHref);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeElement('input[name="returnQuery"][value="Markdown"]');

            // Breadcrumb, cancel and move links keep the context too.
            $breadcrumbHref = (string)$I->grabAttributeFrom('nav.admin-title-breadcrumb a[href*="q="]', 'href');
            Assert::assertStringContainsString('q=Markdown', $breadcrumbHref);
            $cancelHref = (string)$I->grabAttributeFrom('//a[contains(@href,"admin/pages") and contains(.,"Abbrechen")]', 'href');
            Assert::assertStringContainsString('q=Markdown', $cancelHref);
            $moveHref = (string)$I->grabAttributeFrom('a[href*="pages/move"]', 'href');
            Assert::assertStringContainsString('q=Markdown', $moveHref);

            $token = $I->grabValueFrom('input[name="_csrf"]');
            $I->submitForm('form.admin-form', [
                '_csrf' => $token,
                'save_close' => '1',
                'data[title]' => 'Markdown 1',
            ]);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeInField('input[name="q"]', 'Markdown');
            $I->see('Markdown 1');
        } finally {
            file_put_contents($page, $original);
        }
    }

    public function testMediaDeleteWarnsAboutReferences(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        file_put_contents($this->mediaDir . '/searchref.jpg', 'x');
        file_put_contents($this->pagePath, "---\ntitle: Ref\n---\n![x](/media/searchref.jpg)\n");
        try {
            $I->amOnPage('/index.php/admin/media');
            $I->seeResponseCodeIs(HttpCode::OK);
            $onclick = (string)$I->grabAttributeFrom($this->deleteForm('searchref.jpg') . '//button[@type="submit"]', 'onclick');
            Assert::assertStringContainsString('noch 1× referenziert', $onclick);

            $token = $I->grabValueFrom('input[name="_csrf"]');
            $I->submitForm($this->deleteForm('searchref.jpg'), [
                '_csrf' => $token,
                'dir' => '',
                'name' => 'searchref.jpg',
            ]);
            $I->seeResponseCodeIs(HttpCode::OK);
            Assert::assertFileDoesNotExist($this->mediaDir . '/searchref.jpg');
        } finally {
            @unlink($this->mediaDir . '/searchref.jpg');
        }
    }

    public function testDuplicateEmailIsRejectedInUserForm(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);

        $I->amOnPage('/index.php/admin/users/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', [
            'user' => 'dup-one',
            'password' => 'secret',
            'confirmPassword' => 'secret',
            'language' => 'de',
            'role' => 'editor',
            'email' => 'shared@example.com',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // The same address (different case) for a second account is
        // rejected at the email field.
        $I->amOnPage('/index.php/admin/users/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', [
            'user' => 'dup-two',
            'password' => 'secret',
            'confirmPassword' => 'secret',
            'language' => 'de',
            'role' => 'editor',
            'email' => 'Shared@Example.com',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('bereits verwendet', '.admin-field-error');

        $I->amOnPage('/index.php/admin/users/edit?user=dup-one');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="email"]', 'shared@example.com');
    }

    public function testRepeatedFailedLoginsShowLockoutMessage(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $username = 'ghost-lockout-' . bin2hex(random_bytes(4));

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $I->amOnPage('/index.php/admin/login');
            $I->submitForm('form.admin-form', [
                'username' => $username,
                'password' => 'wrong',
            ]);
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->see('Anmeldung fehlgeschlagen. Bitte Benutzername und Passwort prüfen.', '.alert-danger');
        }

        $I->amOnPage('/index.php/admin/login');
        $I->submitForm('form.admin-form', [
            'username' => $username,
            'password' => 'wrong',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Zu viele fehlgeschlagene Versuche. Bitte versuche es in einigen Minuten erneut.', '.alert-danger');

        // The failed POST was redirected to a plain GET, so reloading the
        // login page neither resubmits the form nor repeats the alert.
        $I->amOnPage('/index.php/admin/login');
        $I->dontSee('Zu viele fehlgeschlagene Versuche. Bitte versuche es in einigen Minuten erneut.', '.alert-danger');
    }

    public function testUnauthenticatedCsrfFailureStaysOnLoginForm(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $I->amOnPage('/index.php/admin/login');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', [
            'username' => 'admin',
            'password' => 'secret',
            '_csrf' => 'invalid-token',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Ungültiges CSRF-Token.', '.alert-danger');
        $I->seeElement('input[name="password"]');

        // The generic error page offers the login (not the dashboard)
        // while unauthenticated.
        $I->sendAjaxPostRequest('/index.php/admin/logout', []);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->see('Zurück zur Anmeldung');
        $I->dontSee('Zum Dashboard');
    }

    public function testCsrfTokenIsRequired(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->sendAjaxPostRequest('/index.php/admin/pages/new', [
            'title' => 'No token',
            'filename' => self::PAGE,
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->seeInSource('Fehler 403');
        $I->seeInSource('Ungültiges CSRF-Token.');
        Assert::assertFileDoesNotExist($this->pagePath);
    }

    public function testProfileUpdate(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/password');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Profil', 'h1.page-title');
        $I->seeElement('form.admin-form input[name="_csrf"]');
        $I->seeElement('form.admin-form input[readonly]');
        $I->dontSeeElement('form.admin-form select[name="role"]');

        $before = (string)file_get_contents($this->configPath);

        $I->submitForm('form.admin-form', [
            'currentPassword' => 'wrong',
            'newPassword' => 'newsecret',
            'confirmPassword' => 'newsecret',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Das aktuelle Passwort ist nicht korrekt.', '.admin-field-error');
        Assert::assertSame($before, file_get_contents($this->configPath));

        $I->submitForm('form.admin-form', [
            'currentPassword' => 'secret',
            'newPassword' => 'newsecret',
            'confirmPassword' => 'different',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Die neuen Passwörter stimmen nicht überein.', '.admin-field-error');
        Assert::assertSame($before, file_get_contents($this->configPath));

        $I->submitForm('form.admin-form', [
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'avatar' => 'avatars/ada.png',
            'language' => 'de',
            'currentPassword' => 'secret',
            'newPassword' => 'newsecret',
            'confirmPassword' => 'newsecret',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Profil wurde gespeichert.', '.alert-success');

        $config = $this->siteConfig();
        $user = $config['plugins']['admin']['users']['admin'];
        Assert::assertSame('Ada', $user['firstName']);
        Assert::assertSame('Lovelace', $user['lastName']);
        Assert::assertSame('avatars/ada.png', $user['avatar']);
        Assert::assertSame('de', $user['language']);
        Assert::assertSame('admin', $user['role']);
        $hash = $user['password'];
        Assert::assertTrue(password_verify('newsecret', $hash));
        Assert::assertFalse(password_verify('secret', $hash));

        $I->submitForm('form.admin-logout', []);
        $I->amOnPage('/index.php/admin/login');
        $I->seeElement('.admin-login-card svg.admin-logo');
        $I->submitForm('form.admin-form', [
            'username' => 'admin',
            'password' => 'newsecret',
        ]);
        $I->see('Anmeldung erfolgreich.', '.alert-success');
    }

    public function testProfileUpdateWithoutPasswordChangeKeepsHash(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/password');
        $before = ($this->siteConfig())['plugins']['admin']['users']['admin'];
        $hashBefore = is_array($before) ? $before['password'] : $before;

        $I->submitForm('form.admin-form', [
            'firstName' => 'Grace',
            'lastName' => 'Hopper',
            'avatar' => '',
            'language' => 'de',
            'currentPassword' => 'secret',
            'newPassword' => '',
            'confirmPassword' => '',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Profil wurde gespeichert.', '.alert-success');

        $user = ($this->siteConfig())['plugins']['admin']['users']['admin'];
        Assert::assertSame('Grace', $user['firstName']);
        Assert::assertSame('Hopper', $user['lastName']);
        Assert::assertSame($hashBefore, $user['password']);
    }

    public function testProfileUpdateIgnoresPostedUserNameAndRole(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/password');
        $token = $I->grabValueFrom('input[name="_csrf"]');

        $I->sendAjaxPostRequest('/index.php/admin/password', [
            '_csrf' => $token,
            'user' => 'intruder',
            'role' => 'editor',
            'firstName' => 'Mallory',
            'lastName' => 'Test',
            'avatar' => '',
            'language' => 'de',
            'currentPassword' => 'secret',
            'newPassword' => '',
            'confirmPassword' => '',
        ]);

        $users = ($this->siteConfig())['plugins']['admin']['users'];
        Assert::assertArrayHasKey('admin', $users);
        Assert::assertArrayNotHasKey('intruder', $users);
        Assert::assertSame('admin', $users['admin']['role']);
        Assert::assertSame('Mallory', $users['admin']['firstName']);
    }

    public function testDashboardShowsQuickAccessRecentAndSystemInfo(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Übersicht', 'h1.page-title');

        $I->seeElement('.admin-quick-access');
        $I->seeElement('.admin-quick-access a[href*="/admin/pages/new"]');
        $I->seeElement('.admin-quick-access a[href*="/admin/media"]');
        $I->seeElement('.admin-quick-access a[href*="/admin/password"]');
        $I->seeElement('form.admin-cache-quick input[name="_csrf"]');
        $I->seeElement('.admin-quick-access svg.admin-icon');
        $I->seeElement('.admin-attention');
        $I->see('Geplante Veröffentlichungen', '.admin-attention');
        $I->seeElement('.admin-stats a[href*="/admin/pages"]');

        $I->seeElement('.admin-recent .list-group-item svg.admin-icon');
        $recent = (string)$I->grabTextFrom('.admin-recent .list-group-item');
        Assert::assertMatchesRegularExpression('/\d{2}\.\d{2}\.\d{2} \d{2}:\d{2}/', $recent);

        $I->see('Systeminformationen', '.admin-system-card .card-title');
        $I->see('Herbie-Version', '.admin-system-info');
        $I->see('PHP-Version', '.admin-system-info');
        $I->see('Cache-Grössen', '.admin-system-info');
        $I->see('Aktive Plugins', '.admin-system-info');
        $I->see('Werkzeuge öffnen', '.admin-system-card .card-footer');
        $I->seeElement('.admin-system-card a[href*="/admin/tools"] svg.admin-icon');

        $I->submitForm('form.admin-cache-quick', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Cache und Assets wurden geleert.', '.alert-success');
    }

    public function testPageFormShowsFieldErrorsInsteadOfDangerToast(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabValueFrom('input[name="_csrf"]');

        $I->sendAjaxPostRequest('/index.php/admin/pages/new', [
            '_csrf' => $token,
            'filename' => '',
            'parent' => '',
            'data[title]' => '',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeInSource('class="invalid-feedback d-block admin-field-error');
        $I->seeInSource('Bitte alle Pflichtfelder ausfüllen.');
        $I->dontSeeInSource('alert alert-danger');
    }

    public function testPageCreateEditDelete(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seiten', 'h1');

        $I->amOnPage('/index.php/admin/pages/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('link[href*="milkdown.min.css"]');
        $I->seeElement('script[src*="milkdown.min.js"]');
        $I->seeElement('textarea[name="segments[default][content]"]');
        $I->seeElement('[data-milkdown-editor]');

        // A not-yet-saved page previews under a virtual route; previewing
        // must not create the page file.
        $I->fillField('input[name="data[title]"]', 'New page preview');
        $I->fillField('input[name="filename"]', self::PAGE);
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'form_preview' => '1',
            'data[title]' => 'New page preview',
            'data[layout]' => 'default',
            'filename' => self::PAGE,
            'parent' => '',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->fillField('textarea[name="segments[default][content]"]', "# New preview heading\n\nUnsaved **new** text\n");
        $I->seeElement('button[formaction*="pages/preview"]');
        $I->click('button[formaction*="pages/preview"]');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('New preview heading');
        $I->seeInSource('<strong>new</strong>');
        $I->dontSeeInSource('**new**');
        Assert::assertFileDoesNotExist($this->pagePath);
        $I->amOnPage('/index.php/admin/pages/new');

        $title = "A: \"B\" # C\nSecond line";
        $I->submitForm('form.admin-form', [
            'data[title]' => $title,
            'data[date]' => '2026-11-30',
            'data[status]' => 'draft',
            'data[publish_at]' => '2026-12-05T09:30',
            'data[unpublish_at]' => '2026-12-31T18:00',
            'data[layout]' => 'default',
            'data[type]' => 'page',
            'data[image]' => 'tulpen.jpg',
            'filename' => self::PAGE,
            'parent' => '',
            'segments[default][content]' => "Hello\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde erstellt.', '.alert-success');
        $I->amOnPage('/index.php/admin/pages');
        $I->see('Neue Seite', 'a');
        Assert::assertFileExists($this->pagePath);
        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->pagePath));
        $stored = Yaml::parse($yaml);
        Assert::assertSame($title, $stored['title'] ?? null);
        Assert::assertSame('2026-11-30', $stored['date'] ?? null);
        Assert::assertSame('draft', $stored['status'] ?? null);
        Assert::assertSame('2026-12-05T09:30', $stored['publish_at'] ?? null);
        Assert::assertSame('2026-12-31T18:00', $stored['unpublish_at'] ?? null);
        Assert::assertSame('default', $stored['layout'] ?? null);
        Assert::assertSame('page', $stored['type'] ?? null);
        Assert::assertSame('tulpen.jpg', $stored['image'] ?? null);
        Assert::assertSame(false, $stored['hidden'] ?? null);
        // The writer stamps both timestamps automatically.
        $createdAt = (string)($stored['created'] ?? '');
        Assert::assertNotSame('', $createdAt);
        Assert::assertNotSame('', (string)($stored['modified'] ?? ''));

        // An unconfigured front matter value must survive an edit.
        $stored['custom'] = 42;
        file_put_contents($this->pagePath, "---\n" . Yaml::dump($stored) . "---\nHello\n--- sidebar ---\nSide\n");

        // Duplicating opens a prefilled new-page form with a "-copy"
        // file name and the source segments; saving it creates an
        // independent draft copy.
        $copyPath = dirname($this->pagePath) . '/admin-acceptance-copy.md';
        $I->amOnPage('/index.php/admin/pages/new?duplicate=' . urlencode('@page/' . self::PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="data[title]"]', $title);
        $I->seeInField('input[name="filename"]', 'admin-acceptance-copy.md');
        $I->seeInField('textarea[name="segments[default][content]"]', 'Hello');
        Assert::assertSame('Side', trim((string)$I->grabValueFrom('textarea[name="segments[sidebar][content]"]')));
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Copied title',
            'data[layout]' => 'default',
            'filename' => 'admin-acceptance-copy.md',
            'parent' => '',
            'segments[default][content]' => "Copied\n",
            'segments[sidebar][content]' => "Copied side\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde erstellt.', '.alert-success');
        Assert::assertFileExists($copyPath);
        [$copyYaml, $copySegments] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($copyPath));
        Assert::assertSame('Copied title', Yaml::parse($copyYaml)['title'] ?? null);
        Assert::assertSame('draft', Yaml::parse($copyYaml)['status'] ?? null);
        Assert::assertSame('Copied', $copySegments['default'] ?? null);
        Assert::assertSame("\nCopied side\n", $copySegments['sidebar'] ?? null);
        unlink($copyPath);

        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('[data-milkdown-editor]');
        $I->seeElement('[data-milkdown-editor][data-milkdown-flavor="commonmark"]');
        $I->seeElement('[data-admin-source-toggle]');
        $I->seeElement('[data-editor-image-insert]');
        $I->seeElement('[data-editor-link-insert]');
        $I->seeElement('[data-editor-media-option][data-path="tulpen.jpg"]');
        $I->seeElement('[data-editor-page-option]');
        $I->seeInField('input[name="data[title]"]', $title);
        $I->seeElement('form.admin-form .admin-field[data-type="date"] input[type="date"][name="data[date]"]');
        $I->seeElement('form.admin-form .admin-field[data-type="pagetype"] select[name="data[type]"]');
        $I->see('Seite', 'select[name="data[type]"] option[value="page"]');
        $I->seeInField('input[name="data[date]"]', '2026-11-30');
        $I->seeElement('.admin-field[data-type="togglegroup"] input[type="radio"][name="data[status]"][value="draft"][checked]');
        $I->seeElement('input[name="data[publish_at]"][type="datetime-local"]');
        $I->seeElement('input[name="data[unpublish_at]"][type="datetime-local"]');
        $I->seeInField('input[name="data[publish_at]"]', '2026-12-05T09:30');
        $I->seeInField('input[name="data[unpublish_at]"]', '2026-12-31T18:00');
        // created/modified are datetime fields showing the effective values.
        $I->seeElement('input[name="data[created]"][type="datetime-local"]');
        $I->seeElement('input[name="data[modified]"][type="datetime-local"]');
        $I->seeInField('input[name="data[created]"]', substr($createdAt, 0, 16));
        $I->seeElement('img.admin-preview');
        $I->seeInField('input[name="unconfigured[custom]"]', '42');
        $I->see('nicht im Layout');
        $I->see('Wird vom Layout nicht gerendert.');
        $I->see('Side', 'textarea[name="segments[sidebar][content]"]');
        $I->dontSeeElement('//input[@name="data[tags][]" and not(ancestor::template)]');
        $I->seeElement('form.admin-form .admin-field[data-type="multitext"] button[data-admin-add]');
        $I->dontSeeElement('form.admin-form .admin-field[data-type="label"]');
        $I->dontSeeElement('input[name="data[path]"]');
        $I->seeElement('.admin-fieldset .card-body > .admin-field:last-child:not(.mb-3)');
        $I->dontSeeElement('.admin-fieldset .card-body > .admin-field:last-child.mb-3');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'form_preview' => '1',
            'data[title]' => 'Preview title',
            'data[layout]' => 'default',
            'segments[default][content]' => "# Preview heading\n\nFred **bold** text\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="data[title]"]', 'Preview title');
        $I->seeInField('textarea[name="segments[default][content]"]', "# Preview heading\n\nFred **bold** text\n");
        $I->seeElement('.admin-content-editor button[data-admin-content-fullscreen][aria-pressed="false"]');
        [$previewYaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->pagePath));
        Assert::assertSame($title, Yaml::parse($previewYaml)['title'] ?? null);
        $I->seeElement('button[formaction*="pages/preview"]');
        $I->click('button[formaction*="pages/preview"]');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Preview heading');
        $I->seeInSource('<strong>bold</strong>');
        $I->dontSeeInSource('**bold**');
        [$savedYaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->pagePath));
        Assert::assertSame($title, Yaml::parse($savedYaml)['title'] ?? null);
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
            'filename' => self::PAGE,
            'parent' => '',
            'data[title]' => 'Updated title',
            'data[date]' => '2026-12-01',
            'data[status]' => 'published',
            'data[publish_at]' => '2026-12-02T08:15',
            'data[unpublish_at]' => '2027-01-01T23:59',
            'data[layout]' => 'default',
            'data[type]' => 'page',
            'data[created]' => substr($createdAt, 0, 16),
            'data[modified]' => '2001-02-03T04:05',
            'segments[default][content]' => "Updated content\n",
            'unconfigured[custom]' => '42',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde gespeichert.', '.alert-success');
        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->see('Updated title');
        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->pagePath));
        $stored = Yaml::parse($yaml);
        Assert::assertSame(42, $stored['custom'] ?? null);
        Assert::assertSame('2026-12-01', $stored['date'] ?? null);
        Assert::assertSame('published', $stored['status'] ?? null);
        Assert::assertSame('2026-12-02T08:15', $stored['publish_at'] ?? null);
        Assert::assertSame('2027-01-01T23:59', $stored['unpublish_at'] ?? null);
        // Unchanged created is preserved verbatim (incl. seconds); a changed
        // modified overrides the automatic stamp.
        Assert::assertSame($createdAt, $stored['created'] ?? null);
        Assert::assertSame('2001-02-03T04:05', substr((string)($stored['modified'] ?? ''), 0, 16));

        // Saving the unchanged form again is a no-op: no new timestamp
        // (modified keeps the override) and the file stays untouched.
        $contentBefore = (string)file_get_contents($this->pagePath);
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
            'filename' => self::PAGE,
            'parent' => '',
            'data[title]' => 'Updated title',
            'data[date]' => '2026-12-01',
            'data[status]' => 'published',
            'data[publish_at]' => '2026-12-02T08:15',
            'data[unpublish_at]' => '2027-01-01T23:59',
            'data[layout]' => 'default',
            'data[type]' => 'page',
            'data[created]' => substr($createdAt, 0, 16),
            'data[modified]' => '2001-02-03T04:05',
            'segments[default][content]' => "Updated content\n",
            'unconfigured[custom]' => '42',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame($contentBefore, (string)file_get_contents($this->pagePath));

        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->submitForm($this->deleteForm('@page/' . self::PAGE, 'id'), [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde in den Papierkorb verschoben.', '.alert-success');
        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->dontSee('Updated title');
        Assert::assertFileDoesNotExist($this->pagePath);
    }

    public function testPageFormInvalidDatetimeShowsFieldError(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Invalid datetime',
            'data[layout]' => 'default',
            'data[type]' => 'page',
            'data[created]' => 'not-a-date',
            'filename' => self::PAGE,
            'parent' => '',
            'segments[default][content]' => "Hello\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ungültiger Wert für Feld "created".');
        Assert::assertFileDoesNotExist($this->pagePath);
    }

    public function testTxtPageDoesNotUseMilkdownEditor(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $path = codecept_data_dir() . '/site/pages/' . self::TEXT_PAGE;
        file_put_contents($path, "---\ntitle: Plain text\nlayout: default\n---\n# Not a heading\n**not bold**\n");

        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::TEXT_PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeElement('script[src*="milkdown.min.js"]');
        $I->dontSeeElement('link[href*="milkdown.min.css"]');
        $I->dontSeeElement('[data-admin-source-toggle]');
        $I->dontSeeElement('[data-editor-image-insert]');
        $I->dontSeeElement('[data-editor-link-insert]');
        $I->seeElement('textarea[name="segments[default][content]"]');

        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'id' => '@page/' . self::TEXT_PAGE,
            'filename' => self::TEXT_PAGE,
            'parent' => '',
            'data[title]' => 'Plain text',
            'data[layout]' => 'default',
            'data[type]' => 'page',
            'segments[default][content]' => "# Still plain\n**literal**\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde gespeichert.', '.alert-success');

        [, $segments] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($path));
        Assert::assertSame("# Still plain\n**literal**\n", $segments['default'] ?? null);
    }

    public function testPageBackupRestoreAndTrashRestore(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        file_put_contents($this->pagePath, "---\ntitle: Original title\nlayout: default\n---\nOriginal content\n");

        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('form.admin-form[data-admin-autosave]');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
            'filename' => self::PAGE,
            'parent' => '',
            'data[title]' => 'Changed title',
            'data[layout]' => 'default',
            'data[type]' => 'page',
            'segments[default][content]' => "Changed content\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde gespeichert.', '.alert-success');
        Assert::assertStringContainsString('Changed title', (string)file_get_contents($this->pagePath));

        // The overwrite created a backup that can be restored from the form.
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Versionen');
        $I->seeElement('.admin-table .admin-backup-restore.admin-actions');
        $backupForm = '//form[contains(concat(" ", normalize-space(@class), " "), " admin-backup-restore ")]';
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($backupForm, ['_csrf' => $token]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Sicherung wurde wiederhergestellt.', '.alert-success');
        Assert::assertStringContainsString('Original title', (string)file_get_contents($this->pagePath));

        // Deleting moves the page to the trash, from where it can be restored.
        $I->amOnPage('/index.php/admin/pages?view=flat');
        $token = $I->grabValueFrom($this->deleteForm('@page/' . self::PAGE, 'id') . '//input[@name="_csrf"]');
        $I->submitForm($this->deleteForm('@page/' . self::PAGE, 'id'), [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde in den Papierkorb verschoben.', '.alert-success');
        Assert::assertFileDoesNotExist($this->pagePath);

        $I->amOnPage('/index.php/admin/trash');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see(self::PAGE);
        $I->seeElement('.admin-trash-restore');
        $trashForm = '//form[contains(concat(" ", normalize-space(@class), " "), " admin-trash-restore ")]';
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($trashForm, ['_csrf' => $token]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Eintrag wurde wiederhergestellt.', '.alert-success');
        Assert::assertFileExists($this->pagePath);
        Assert::assertStringContainsString('Original title', (string)file_get_contents($this->pagePath));
    }

    public function testPageMoveAndBreadcrumb(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Parent title',
            'filename' => self::PARENT_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Parent\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFileExists($this->parentPath);

        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Child title',
            'filename' => self::CHILD_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Child\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFileExists($this->childPath);

        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('.admin-page-title[title*="Parent title"]');

        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE_FOLDER . '/' . self::CHILD_PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('form.admin-form input[name="filename"][readonly].admin-readonly[aria-readonly="true"]');
        $I->dontSeeElement('form.admin-move');
        $I->seeElement('a[href*="/admin/pages/move"]');

        $I->amOnPage('/index.php/admin/pages/move?id=' . urlencode('@page/' . self::PAGE_FOLDER . '/' . self::CHILD_PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite verschieben oder umbenennen', 'h1.page-title');
        $I->seeNumberOfElements('a[data-admin-back]', 1);
        $I->seeInField('form.admin-move input[name="filename"]', self::CHILD_PAGE);
        $I->seeInField('form.admin-move input[name="parent"]', self::PAGE_FOLDER);
        $token = $I->grabValueFrom('form.admin-move input[name="_csrf"]');
        $I->submitForm('form.admin-move', [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE_FOLDER . '/' . self::CHILD_PAGE,
            'parent' => '',
            'filename' => self::MOVED_PAGE,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde verschoben oder umbenannt.', '.alert-success');
        Assert::assertFileDoesNotExist($this->childPath);
        Assert::assertFileExists($this->movedPath);
        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->movedPath));
        Assert::assertSame('Child title', Yaml::parse($yaml)['title'] ?? null);
    }

    public function testPageTreeNavigationAndFlatToggle(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Parent title',
            'filename' => self::PARENT_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Parent\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Child title',
            'filename' => self::CHILD_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Child\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amOnPage('/index.php/admin/pages?view=tree');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Baum', '.admin-page-views');
        $I->see('Alle Seiten', '.admin-page-views');
        $I->seeElement('.admin-page-views .btn-group .btn.active');
        $I->see('Eine Ebene hoch');
        $I->seeElement('a.admin-page-folder-link');
        // The implicit homepage root stays reachable as a normal row.
        $I->see('Index', '.admin-pages-table');
        $I->see('Startseite', '.admin-pages-table .admin-page-badge');
        $I->dontSee('Index', 'a.admin-page-folder-link');
        $I->see('Parent title', 'a.admin-page-folder-link');
        $I->see('1', '.admin-page-child-count');
        $I->dontSee('Child title', '.admin-pages-table');

        $parentId = '@page/' . self::PAGE_FOLDER . '/' . self::PARENT_PAGE;
        $I->click('//a[contains(@class, "admin-page-folder-link")][contains(normalize-space(.), "Parent title")]');
        $I->seeInCurrentUrl('parent=' . urlencode($parentId));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Child title', '.admin-pages-table');
        $I->dontSee('Parent title', '.admin-pages-table');
        $I->see('Parent title', '.admin-title-breadcrumb [aria-current="page"]');
        $I->see('Seiten', '.admin-title-breadcrumb a');
        $I->dontSee('Index', '.admin-title-breadcrumb');

        // One level up returns to the implicit root, not to the selected page.
        $I->click('Eine Ebene hoch', '.card > .card-header');
        $I->dontSeeInCurrentUrl('parent=');
        $I->see('Parent title', 'a.admin-page-folder-link');

        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Parent title', '.admin-pages-table');
        $I->see('Child title', '.admin-pages-table');
        $I->see('Parent title', '.admin-page-folder-static');
        $I->dontSeeElement('a.admin-page-folder-link');
    }

    public function testPageListShowsBadgesAndSpecialSections(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $pages = dirname($this->pagePath);
        file_put_contents($pages . '/' . self::SPECIAL_PAGE, "---\n" . Yaml::dump([
            'title' => 'Special title',
            'route' => 'custom-route',
            'parent_id' => '@page/missing/index.md',
            'hidden' => true,
            'redirect' => '/target',
        ]) . "---\nSpecial\n");
        file_put_contents($pages . '/' . self::DUPLICATE_A, "---\n" . Yaml::dump([
            'title' => 'Duplicate one',
            'route' => 'duplicate',
        ]) . "---\nOne\n");
        file_put_contents($pages . '/' . self::DUPLICATE_B, "---\n" . Yaml::dump([
            'title' => 'Duplicate two',
            'route' => 'duplicate',
        ]) . "---\nTwo\n");
        file_put_contents($pages . '/' . self::DRAFT_PAGE, "---\n" . Yaml::dump([
            'title' => 'Draft title',
            'status' => 'draft',
        ]) . "---\nDraft\n");
        file_put_contents($pages . '/' . self::SCHEDULED_PAGE, "---\n" . Yaml::dump([
            'title' => 'Scheduled title',
            'publish_at' => '2999-01-01T00:00:00+01:00',
        ]) . "---\nScheduled\n");
        file_put_contents($pages . '/' . self::EXPIRED_PAGE, "---\n" . Yaml::dump([
            'title' => 'Expired title',
            'publish_at' => '2020-01-01T00:00:00+01:00',
            'unpublish_at' => '2020-01-02T00:00:00+01:00',
        ]) . "---\nExpired\n");
        file_put_contents($pages . '/' . self::INVALID_PAGE, "---\n" . Yaml::dump([
            'title' => 'Invalid title',
            'publish_at' => 'not-a-date',
        ]) . "---\nInvalid\n");

        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Versteckt', '.admin-pages-table');
        $I->see('Weiterleitung', '.admin-pages-table');
        $I->see('Abweichende Route', '.admin-pages-table');
        $I->see('Verwaist', '.admin-pages-table');
        $I->see('Doppelte Route', '.admin-pages-table');
        // Publication state is shown as a traffic-light dot in its own
        // column, not as a text badge.
        $I->seeElement('.admin-pages-table .admin-page-status-published');
        $I->seeElement('.admin-pages-table .admin-page-status-draft');
        $I->seeElement('.admin-pages-table .admin-page-status-scheduled');
        $I->seeElement('.admin-pages-table .admin-page-status-expired');
        $I->seeElement('.admin-pages-table .admin-page-status-invalid');
        $I->see('Status', '.admin-pages-table th');
        $I->see('Eigenschaften', '.admin-pages-table th');
        $I->see('Verwaiste Seiten', 'h2.card-title');
        $I->see('Doppelte Routen', 'h2.card-title');
        $I->see('Duplicate one', '.admin-page-duplicate');
    }

    public function testListSearchFiltersPagesMediaAndData(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $pages = dirname($this->pagePath);
        file_put_contents($pages . '/' . self::SPECIAL_PAGE, "---\n" . Yaml::dump([
            'title' => 'Special title',
            'route' => 'custom-route',
        ]) . "---\nSpecial\n");
        file_put_contents($pages . '/' . self::DUPLICATE_A, "---\n" . Yaml::dump([
            'title' => 'Duplicate one',
            'route' => 'duplicate',
        ]) . "---\nOne\n");
        $searchFolder = $pages . '/admin-search';
        mkdir($searchFolder);
        file_put_contents($searchFolder . '/index.md', "---\n" . Yaml::dump([
            'title' => 'Search parent',
        ]) . "---\nParent\n");
        file_put_contents($searchFolder . '/child.md', "---\n" . Yaml::dump([
            'title' => 'Search child',
        ]) . "---\nChild\n");

        // Pages: filter by title and by route, case-insensitively.
        $I->amOnPage('/index.php/admin/pages');
        $I->submitForm('form.admin-search', ['q' => 'special']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInCurrentUrl('q=special');
        $I->see('Special title', '.admin-pages-table');
        $I->dontSee('Duplicate one', '.admin-pages-table');
        $I->seeInField('#admin-page-search', 'special');

        $I->amOnPage('/index.php/admin/pages?q=custom-route');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Special title', '.admin-pages-table');
        $I->dontSee('Duplicate one', '.admin-pages-table');

        // Resetting a search started in the tree returns to that tree folder.
        $searchParentId = '@page/admin-search/index.md';
        $I->amOnPage('/index.php/admin/pages?view=tree&parent=' . urlencode($searchParentId));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Search child', '.admin-pages-table');
        $I->dontSee('Special title', '.admin-pages-table');
        $I->submitForm('form.admin-search', ['q' => 'special']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Special title', '.admin-pages-table');
        $I->click('//form[contains(@class, "admin-search")]//a[contains(@href, "view=tree")]');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInCurrentUrl('view=tree');
        $I->dontSeeInCurrentUrl('q=special');
        $I->see('Search child', '.admin-pages-table');
        $I->dontSee('Special title', '.admin-pages-table');

        $I->amOnPage('/index.php/admin/pages?q=does-not-exist-xyz');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Keine Seiten vorhanden.');
        $I->seeElement('form.admin-search #admin-page-search[value="does-not-exist-xyz"]');

        // Data files: filter by file name.
        file_put_contents($this->dataPath, "[]\n");
        file_put_contents($this->schemaDataPath, "[]\n");
        $I->amOnPage('/index.php/admin/data?q=schema');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('#admin-data-search', 'schema');
        $I->see(self::SCHEMA_DATA, '.admin-data-table code');
        $I->dontSee(self::DATA, '.admin-data-table code');

        $I->amOnPage('/index.php/admin/data?q=no-such-data-file');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Keine Dateien vorhanden.');
        $I->seeElement('form.admin-search #admin-data-search[value="no-such-data-file"]');

        // Media: filter folders and files in the current directory.
        mkdir($this->mediaDir . '/' . self::FOLDER);
        $I->amOnPage('/index.php/admin/media?q=tulpen');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('a[data-admin-lightbox*="/media/tulpen.jpg"]');
        $I->dontSee(self::FOLDER . '/', '.admin-files-table');

        $I->amOnPage('/index.php/admin/media?q=' . self::FOLDER);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('#admin-media-search', self::FOLDER);
        $I->see(self::FOLDER . '/', '.admin-files-table');
        $I->dontSeeElement('a[data-admin-lightbox*="/media/tulpen.jpg"]');

        $I->amOnPage('/index.php/admin/media?q=no-such-media-xyz');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('form.admin-search #admin-media-search[value="no-such-media-xyz"]');
        $I->dontSeeElement('a[data-admin-lightbox*="/media/tulpen.jpg"]');

        unlink($searchFolder . '/child.md');
        unlink($searchFolder . '/index.md');
        rmdir($searchFolder);
    }

    public function testPageMoveWithDescendants(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Parent title',
            'filename' => self::PARENT_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Parent\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Child title',
            'filename' => self::CHILD_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Child\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $id = '@page/' . self::PAGE_FOLDER . '/' . self::PARENT_PAGE;
        $I->amOnPage('/index.php/admin/pages/move?id=' . urlencode($id));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Diese Seite hat Unterseiten');
        $I->see('gesamte Bereich wird mit verschoben');
        $I->see('(1 Seiten)');
        $I->see('Parent title');
        $token = $I->grabValueFrom('form.admin-move input[name="_csrf"]');
        $I->sendAjaxPostRequest('/index.php/admin/pages/move', [
            '_csrf' => $token,
            'id' => $id,
            'parent' => '',
            'filename' => self::PARENT_PAGE,
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeInSource('Diese Seite hat Unterseiten und kann nicht verschoben werden.');

        // With the branch flag the whole folder moves instead.
        $I->amOnPage('/index.php/admin/pages/move?id=' . urlencode($id));
        $I->seeInField('input[name="filename"]', self::PAGE_FOLDER);
        $token = $I->grabValueFrom('form.admin-move input[name="_csrf"]');
        $I->submitForm('form.admin-move', [
            '_csrf' => $token,
            'id' => $id,
            'moveBranch' => '1',
            'parent' => '',
            'filename' => 'admin-moved-branch',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde verschoben oder umbenannt.', '.alert-success');
        $movedFolder = dirname(dirname($this->parentPath)) . '/admin-moved-branch';
        Assert::assertFileExists($movedFolder . '/' . self::PARENT_PAGE);
        Assert::assertFileExists($movedFolder . '/' . self::CHILD_PAGE);
        Assert::assertFileDoesNotExist($this->parentPath);
        Assert::assertFileDoesNotExist($this->childPath);
        unlink($movedFolder . '/' . self::PARENT_PAGE);
        unlink($movedFolder . '/' . self::CHILD_PAGE);
        rmdir($movedFolder);

        // Moving from the flat list returns to the flat list.
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Return leaf',
            'data[status]' => 'published',
            'filename' => 'return-leaf.md',
            'parent' => '',
            'segments[default][content]' => "Leaf\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $leafPath = dirname($this->pagePath) . '/return-leaf.md';
        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->click('a[href*="pages/move?id=' . urlencode('@page/return-leaf.md') . '"]');
        $I->seeInField('input[name="filename"]', 'return-leaf.md');
        $token = $I->grabValueFrom('form.admin-move input[name="_csrf"]');
        $I->submitForm('form.admin-move', [
            '_csrf' => $token,
            'id' => '@page/return-leaf.md',
            'parent' => '',
            'filename' => 'moved-leaf.md',
            'createRedirects' => '1',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInCurrentUrl('view=flat');
        $movedLeafPath = dirname($this->pagePath) . '/moved-leaf.md';
        Assert::assertFileExists($movedLeafPath);
        Assert::assertFileDoesNotExist($leafPath);
        $config = $this->siteConfig();
        Assert::assertSame(['moved-leaf', 301], $config['redirects']['return-leaf'] ?? null);
        $I->amOnPage('/index.php/return-leaf');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Return leaf');
        unlink($movedLeafPath);
    }

    public function testPageDeleteWithDescendantsRestoresBranchFromTrash(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Parent title',
            'filename' => self::PARENT_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Parent\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Child title',
            'filename' => self::CHILD_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Child\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $id = '@page/' . self::PAGE_FOLDER . '/' . self::PARENT_PAGE;
        $I->amOnPage('/index.php/admin/pages?view=flat');
        $token = $I->grabValueFrom($this->deleteForm($id, 'id') . '//input[@name="_csrf"]');

        // Without the explicit branch flag the delete stays rejected.
        $I->sendAjaxPostRequest('/index.php/admin/pages/delete', [
            '_csrf' => $token,
            'id' => $id,
        ]);
        $I->seeResponseCodeIs(HttpCode::CONFLICT);
        $I->seeInSource('Diese Seite hat Unterseiten und kann nicht gelöscht werden.');
        Assert::assertFileExists($this->parentPath);
        Assert::assertFileExists($this->childPath);

        // The row form carries the flag for pages with children.
        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->seeElement($this->deleteForm($id, 'id') . '//input[@name="withDescendants"]');
        $I->seeInSource('(1 Seiten)');
        $token = $I->grabValueFrom($this->deleteForm($id, 'id') . '//input[@name="_csrf"]');
        $I->submitForm($this->deleteForm($id, 'id'), [
            '_csrf' => $token,
            'id' => $id,
            'withDescendants' => '1',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde in den Papierkorb verschoben.', '.alert-success');
        Assert::assertFileDoesNotExist($this->parentPath);
        Assert::assertFileDoesNotExist($this->childPath);
        Assert::assertDirectoryDoesNotExist($this->pageFolder);

        // The whole branch comes back from the trash.
        $I->amOnPage('/index.php/admin/trash');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see(self::PAGE_FOLDER);
        $trashForm = '//form[contains(concat(" ", normalize-space(@class), " "), " admin-trash-restore ")]';
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($trashForm, ['_csrf' => $token]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Eintrag wurde wiederhergestellt.', '.alert-success');
        Assert::assertFileExists($this->parentPath);
        Assert::assertFileExists($this->childPath);

        // Deleting the child from its parent level returns to that level.
        $parentId = '@page/' . self::PAGE_FOLDER . '/' . self::PARENT_PAGE;
        $childId = '@page/' . self::PAGE_FOLDER . '/' . self::CHILD_PAGE;
        $I->amOnPage('/index.php/admin/pages?view=tree&parent=' . urlencode($parentId));
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabValueFrom($this->deleteForm($childId, 'id') . '//input[@name="_csrf"]');
        $I->submitForm($this->deleteForm($childId, 'id'), [
            '_csrf' => $token,
            'id' => $childId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInCurrentUrl('parent=' . urlencode($parentId));
        Assert::assertFileDoesNotExist($this->childPath);
        Assert::assertFileExists($this->parentPath);
    }

    public function testPageClipboardMove(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Parent title',
            'filename' => self::PARENT_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Parent\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Child title',
            'filename' => self::CHILD_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Child\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $parentId = '@page/' . self::PAGE_FOLDER . '/' . self::PARENT_PAGE;
        $childId = '@page/' . self::PAGE_FOLDER . '/' . self::CHILD_PAGE;
        $clipboardForm = static fn(string $id, string $mode = 'cut'): string => '//form[contains(concat(" ", normalize-space(@class), " "), " admin-clipboard-action ")'
            . ' and ./input[@name="mode" and @value="' . $mode . '"]'
            . ' and ./input[@name="id" and @value="' . $id . '"]]';

        // The flat list has no current level to paste into: it offers the
        // explicit duplicate and move forms instead of clipboard actions.
        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->seeElement('a[href*="pages/move?id=' . urlencode($childId) . '"]');
        $I->seeElement('a[href*="pages/new?duplicate=' . urlencode($childId) . '"]');
        $I->dontSeeElement($clipboardForm($childId, 'cut'));
        $I->dontSeeElement($clipboardForm($childId, 'copy'));

        // Cut the child on its parent level, then paste it on the root level.
        $I->amOnPage('/index.php/admin/pages?view=tree&parent=' . urlencode($parentId));
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabValueFrom($clipboardForm($childId) . '//input[@name="_csrf"]');
        $I->submitForm($clipboardForm($childId), [
            '_csrf' => $token,
            'id' => $childId,
            'mode' => 'cut',
            'view' => 'tree',
            'parent' => $parentId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInCurrentUrl('parent=' . urlencode($parentId));
        $I->seeElement('form.admin-paste');
        $I->see($childId);
        $I->seeInField('input[name="targetName"]', self::CHILD_PAGE);

        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->dontSeeElement('form.admin-paste');

        $I->amOnPage('/index.php/admin/pages?view=tree');
        $token = $I->grabValueFrom('form.admin-paste input[name="_csrf"]');
        $I->submitForm('form.admin-paste', [
            '_csrf' => $token,
            'view' => 'tree',
            'targetName' => self::CHILD_PAGE,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde verschoben oder umbenannt.', '.alert-success');
        $I->dontSeeElement('form.admin-paste');
        $rootChildPath = dirname(dirname($this->parentPath)) . '/' . self::CHILD_PAGE;
        Assert::assertFileExists($rootChildPath);
        Assert::assertFileDoesNotExist($this->childPath);
        Assert::assertFileExists($this->parentPath);
        unlink($rootChildPath);

        // A branch pastes under its folder name and can be renamed on paste.
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Child title',
            'filename' => self::CHILD_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Child\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // Copying the branch keeps the clipboard; a taken target name is
        // refused, a renamed paste succeeds and the bar stays available.
        $I->amOnPage('/index.php/admin/pages?view=tree');
        $token = $I->grabValueFrom($clipboardForm($parentId, 'copy') . '//input[@name="_csrf"]');
        $I->submitForm($clipboardForm($parentId, 'copy'), [
            '_csrf' => $token,
            'id' => $parentId,
            'mode' => 'copy',
            'view' => 'tree',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="targetName"]', self::PAGE_FOLDER);
        $token = $I->grabValueFrom('form.admin-paste input[name="_csrf"]');
        $I->submitForm('form.admin-paste', [
            '_csrf' => $token,
            'view' => 'tree',
            'targetName' => self::PAGE_FOLDER,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Dieser Bereich kann nicht kopiert werden.', '.alert-danger');
        Assert::assertFileExists($this->parentPath);

        $I->amOnPage('/index.php/admin/pages?view=tree');
        $I->seeElement('form.admin-paste');
        $token = $I->grabValueFrom('form.admin-paste input[name="_csrf"]');
        $I->submitForm('form.admin-paste', [
            '_csrf' => $token,
            'view' => 'tree',
            'targetName' => 'admin-copy-branch',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde kopiert.', '.alert-success');
        $I->seeElement('form.admin-paste');
        $copyFolder = dirname(dirname($this->parentPath)) . '/admin-copy-branch';
        Assert::assertFileExists($copyFolder . '/' . self::PARENT_PAGE);
        Assert::assertFileExists($copyFolder . '/' . self::CHILD_PAGE);
        Assert::assertFileExists($this->parentPath);
        $I->click('form.admin-paste button[name="mode"][value="clear"]');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeElement('form.admin-paste');
        unlink($copyFolder . '/' . self::PARENT_PAGE);
        unlink($copyFolder . '/' . self::CHILD_PAGE);
        rmdir($copyFolder);

        $I->amOnPage('/index.php/admin/pages?view=tree');
        $token = $I->grabValueFrom($clipboardForm($parentId) . '//input[@name="_csrf"]');
        $I->submitForm($clipboardForm($parentId), [
            '_csrf' => $token,
            'id' => $parentId,
            'mode' => 'cut',
            'view' => 'tree',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="targetName"]', self::PAGE_FOLDER);
        $token = $I->grabValueFrom('form.admin-paste input[name="_csrf"]');
        $I->submitForm('form.admin-paste', [
            '_csrf' => $token,
            'view' => 'tree',
            'targetName' => 'admin-moved-branch',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $movedFolder = dirname(dirname($this->parentPath)) . '/admin-moved-branch';
        Assert::assertFileExists($movedFolder . '/' . self::PARENT_PAGE);
        Assert::assertFileExists($movedFolder . '/' . self::CHILD_PAGE);
        Assert::assertFileDoesNotExist($this->parentPath);
        unlink($movedFolder . '/' . self::PARENT_PAGE);
        unlink($movedFolder . '/' . self::CHILD_PAGE);
        rmdir($movedFolder);
    }

    public function testPageReorderInTreeView(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Parent title',
            'filename' => self::PARENT_PAGE,
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Parent\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        foreach ([['Alpha', '1-alpha.md'], ['Beta', '2-beta.md']] as [$title, $filename]) {
            $I->amOnPage('/index.php/admin/pages/new');
            $I->submitForm('form.admin-form', [
                'data[title]' => $title,
                'filename' => $filename,
                'parent' => self::PAGE_FOLDER,
                'segments[default][content]' => $title . "\n",
            ]);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
        // A leaf without a numeric prefix and without an explicit hidden
        // flag is hidden by default; create it directly as a file.
        file_put_contents($this->pageFolder . '/notes.md', "---\ntitle: Notes title\nlayout: default\n---\nNotes\n");
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Section title',
            'filename' => self::PARENT_PAGE,
            'parent' => self::PAGE_FOLDER . '/3-section',
            'segments[default][content]' => "Section\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        // A newly created prefixed page gets its derived sort written
        // explicitly on save.
        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Extra title',
            'filename' => '5-extra.md',
            'parent' => self::PAGE_FOLDER,
            'segments[default][content]' => "Extra\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        [$extraYaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->pageFolder . '/5-extra.md'));
        Assert::assertSame(5, Yaml::parse($extraYaml)['sort'] ?? null);

        $parentId = '@page/' . self::PAGE_FOLDER . '/' . self::PARENT_PAGE;
        $alphaId = '@page/' . self::PAGE_FOLDER . '/1-alpha.md';
        $reorderForm = static fn(string $id, string $direction): string => '//form[contains(concat(" ", normalize-space(@class), " "), " admin-reorder ")'
            . ' and ./input[@name="direction" and @value="' . $direction . '"]'
            . ' and ./input[@name="id" and @value="' . $id . '"]]';

        $I->amOnPage('/index.php/admin/pages?view=tree&parent=' . urlencode($parentId));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('.admin-pages-table button[data-bs-toggle="dropdown"]');
        $order = (string)$I->grabTextFrom('.admin-pages-table');
        Assert::assertLessThan(strpos($order, 'Beta'), strpos($order, 'Alpha'));

        // Moving Alpha down renumbers the siblings sequentially; file
        // names and routes stay the same.
        $token = $I->grabValueFrom($reorderForm($alphaId, 'down') . '//input[@name="_csrf"]');
        $I->submitForm($reorderForm($alphaId, 'down'), [
            '_csrf' => $token,
            'id' => $alphaId,
            'direction' => 'down',
            'view' => 'tree',
            'parent' => $parentId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Reihenfolge wurde geändert.', '.alert-success');
        $I->seeInCurrentUrl('parent=' . urlencode($parentId));
        $sortOf = static function (string $path): mixed {
            [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($path));
            return Yaml::parse($yaml)['sort'] ?? null;
        };
        Assert::assertFileExists($this->pageFolder . '/1-alpha.md');
        Assert::assertFileExists($this->pageFolder . '/2-beta.md');
        Assert::assertSame(2, $sortOf($this->pageFolder . '/1-alpha.md'));
        Assert::assertSame(1, $sortOf($this->pageFolder . '/2-beta.md'));
        Assert::assertSame(3, $sortOf($this->pageFolder . '/3-section/' . self::PARENT_PAGE));
        Assert::assertSame(5, $sortOf($this->pageFolder . '/notes.md'));
        Assert::assertStringContainsString('hidden: true', (string)file_get_contents($this->pageFolder . '/notes.md'));
        $order = (string)$I->grabTextFrom('.admin-pages-table');
        Assert::assertLessThan(strpos($order, 'Alpha'), strpos($order, 'Beta'));
        Assert::assertLessThan(strpos($order, 'Section title'), strpos($order, 'Alpha'));

        // Moving Alpha back up restores the original order (renumbered).
        $token = $I->grabValueFrom($reorderForm($alphaId, 'up') . '//input[@name="_csrf"]');
        $I->submitForm($reorderForm($alphaId, 'up'), [
            '_csrf' => $token,
            'id' => $alphaId,
            'direction' => 'up',
            'view' => 'tree',
            'parent' => $parentId,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertSame(1, $sortOf($this->pageFolder . '/1-alpha.md'));
        Assert::assertSame(2, $sortOf($this->pageFolder . '/2-beta.md'));
        Assert::assertSame(3, $sortOf($this->pageFolder . '/3-section/' . self::PARENT_PAGE));
        Assert::assertSame(5, $sortOf($this->pageFolder . '/notes.md'));
        unlink($this->pageFolder . '/1-alpha.md');
        unlink($this->pageFolder . '/2-beta.md');
        unlink($this->pageFolder . '/5-extra.md');
        unlink($this->pageFolder . '/notes.md');
        unlink($this->pageFolder . '/3-section/' . self::PARENT_PAGE);
        rmdir($this->pageFolder . '/3-section');
    }

    public function testDataCreateEditDelete(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        file_put_contents($this->dataPath, Yaml::dump([]));
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFileExists($this->dataPath);
        Assert::assertSame([], Yaml::parse((string)file_get_contents($this->dataPath)));

        $I->amOnPage('/index.php/admin/data');
        $I->see(self::DATA, 'code');

        file_put_contents($this->dataPath, "---\n- title: Test\n  enabled: false\n  tags: [one, two]\n  params: [{name: old, value: '0'}]\n  format: raw\n  radios: a\n  choices: [a]\n  extra: {n: 1}\n");
        $I->amOnPage('/index.php/admin/data/edit?name=' . self::DATA);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="records[0][title]"]', 'Test');
        $I->seeElement('form.admin-form input[name="name"][readonly].admin-readonly[aria-readonly="true"]');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'name' => self::DATA,
            'records[0][title]' => 'Changed',
            'records[0][enabled]' => '1',
            'records[0][tags][]' => 'changed',
            'records[0][params][0][name]' => 'a',
            'records[0][params][0][value]' => '1',
            'records[0][format]' => 'markdown',
            'records[0][radios]' => 'b',
            'records[0][choices][]' => 'b',
            'records[0][extra]' => '{n: 2}',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datendatei wurde gespeichert.', '.alert-success');
        $records = Yaml::parse((string)file_get_contents($this->dataPath));
        Assert::assertIsArray($records);
        $record = $records[0] ?? [];
        Assert::assertSame('Changed', $record['title'] ?? null);
        Assert::assertSame(true, $record['enabled'] ?? null);
        Assert::assertSame(['changed', 'two'], $record['tags'] ?? null);
        Assert::assertSame([['name' => 'a', 'value' => '1']], $record['params'] ?? null);
        Assert::assertSame('markdown', $record['format'] ?? null);
        Assert::assertSame('b', $record['radios'] ?? null);
        Assert::assertSame(['b'], $record['choices'] ?? null);
        Assert::assertSame(['n' => 2], $record['extra'] ?? null);

        $I->amOnPage('/index.php/admin/data');
        $I->submitForm($this->deleteForm(self::DATA), [
            '_csrf' => $token,
            'name' => self::DATA,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datendatei wurde in den Papierkorb verschoben.', '.alert-success');
        Assert::assertFileDoesNotExist($this->dataPath);

        $jsonPath = substr($this->dataPath, 0, -3) . 'json';
        $jsonName = substr((string)self::DATA, 0, -3) . 'json';
        file_put_contents($jsonPath, '[{"title": "JsonTitle"}]');
        $I->amOnPage('/index.php/admin/data');
        $I->see($jsonName, 'code');
        $I->amOnPage('/index.php/admin/data/edit?name=' . $jsonName);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="records[0][title]"]', 'JsonTitle');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'name' => $jsonName,
            'records[0][title]' => 'ChangedJson',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datendatei wurde gespeichert.', '.alert-success');
        $jsonContent = (string)file_get_contents($jsonPath);
        Assert::assertStringStartsWith('[', ltrim($jsonContent));
        Assert::assertSame('ChangedJson', json_decode($jsonContent, true)[0]['title'] ?? null);

        $I->amOnPage('/index.php/admin/data');
        $I->submitForm($this->deleteForm($jsonName), [
            '_csrf' => $token,
            'name' => $jsonName,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFileDoesNotExist($jsonPath);
    }

    public function testDataRenameMovesFileAndSchema(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $renamedName = 'admin-renamed.yml';
        $renamedPath = dirname($this->dataPath) . '/' . $renamedName;
        file_put_contents($this->dataPath, "- title: Test\n");
        $schemaService = $this->dataSchemaService();
        $schemaService->remove(self::DATA);
        $schemaService->save(self::DATA, $schemaService->schema([
            ['key' => 'title', 'label' => 'Title', 'type' => 'text'],
        ]));

        // Renaming is schema work: it happens in the data schema form and
        // moves the data file with the schema entry.
        $I->amOnPage('/index.php/admin/dataschemas');
        $I->seeElement('a[href*="/admin/dataschemas/edit?name=admin-acceptance"]');

        $I->amOnPage('/index.php/admin/dataschemas/edit?name=admin-acceptance');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="name"]', 'admin-acceptance');
        $I->dontSeeElement('input[name="name"][readonly]');
        $I->submitForm('form.admin-form', [
            'name' => 'admin-renamed',
            'schema[0][key]' => 'title',
            'schema[0][label]' => 'Title',
            'schema[0][type]' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Schemaeintrag "admin-renamed" wurde gespeichert.', '.alert-success');
        Assert::assertFileDoesNotExist($this->dataPath);
        Assert::assertFileExists($renamedPath);
        Assert::assertStringContainsString('Test', (string)file_get_contents($renamedPath));

        $config = $this->siteConfig();
        Assert::assertArrayHasKey('admin-renamed', $config['plugins']['admin']['dataSchemas']);
        Assert::assertArrayNotHasKey('admin-acceptance', $config['plugins']['admin']['dataSchemas']);

        // The schema followed the file, so the record form is still available.
        $I->amOnPage('/index.php/admin/data/edit?name=' . $renamedName);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="records[0][title]"]', 'Test');

        // Renaming onto an existing file is rejected.
        file_put_contents($this->orphanDataPath, "[]\n");
        $I->amOnPage('/index.php/admin/dataschemas/edit?name=admin-renamed');
        $I->submitForm('form.admin-form', [
            'name' => 'orphan',
            'schema[0][key]' => 'title',
            'schema[0][label]' => 'Title',
            'schema[0][type]' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Eine Datendatei mit diesem Namen existiert bereits.');
        Assert::assertFileExists($renamedPath);
    }

    public function testDataschemaRenameRollsBackWhenDataFileCannotMove(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $renamedPath = dirname($this->dataPath) . '/admin-renamed.yml';
        $schemaService = $this->dataSchemaService();
        $schemaService->remove(self::DATA);
        $schemaService->save(self::DATA, $schemaService->schema([
            ['key' => 'title', 'label' => 'Title', 'type' => 'text'],
        ]));

        // A directory named like the data file: the schema entry is renamed
        // first, but moving the "data file" must fail (it is not a file) —
        // the entry has to be rolled back so config and file name stay in
        // sync. (A read-only data directory would not stop a root process,
        // which is how the Docker QA services run.)
        mkdir($this->dataPath);
        try {
            $I->amOnPage('/index.php/admin/dataschemas/edit?name=admin-acceptance');
            $I->submitForm('form.admin-form', [
                'name' => 'admin-renamed',
                'schema[0][key]' => 'title',
                'schema[0][label]' => 'Title',
                'schema[0][type]' => 'text',
            ]);
            $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);

            $config = $this->siteConfig();
            Assert::assertArrayHasKey('admin-acceptance', $config['plugins']['admin']['dataSchemas']);
            Assert::assertArrayNotHasKey('admin-renamed', $config['plugins']['admin']['dataSchemas']);
            Assert::assertDirectoryExists($this->dataPath);
            Assert::assertFileDoesNotExist($renamedPath);
        } finally {
            rmdir($this->dataPath);
        }
    }

    public function testDataCreateDefinesSchema(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/dataschemas/new');
        $I->seeElement('form.admin-form [data-admin-add]');
        $I->seeElement('[data-admin-schema-row] .card-header [data-admin-remove][title]');
        $I->dontSeeElement('[data-admin-schema-row] .card-body [data-admin-remove]');
        $I->see('Datum', '[data-admin-schema-row] select[name="schema[0][type]"] option[value="date"]');
        $schemaConfig = $this->siteConfig();
        $schemaAdapter = $schemaConfig['components']['dataRepository']['adapter'] ?? 'json';
        $schemaExtension = $schemaAdapter === 'json' ? 'json' : 'yml';
        $schemaFileName = 'admin-schema.' . $schemaExtension;
        $schemaPath = dirname($this->schemaDataPath) . '/' . $schemaFileName;
        $I->submitForm('form.admin-form', [
            'name' => 'admin-schema',
            'schema[0][key]' => 'title',
            'schema[0][label]' => 'Title',
            'schema[0][type]' => 'text',
            'schema[1][key]' => 'format',
            'schema[1][label]' => 'Format',
            'schema[1][type]' => 'dropdownlist',
            'schema[1][items]' => "markdown: Markdown\nraw: Raw",
            'schema[2][key]' => 'params',
            'schema[2][label]' => 'Parameters',
            'schema[2][type]' => 'matrix',
            'schema[2][config]' => "name: text\nvalue: text",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datenschema "admin-schema" wurde erstellt.', '.alert-success');
        // The schema exists, but no data file was created with it.
        Assert::assertFileDoesNotExist($schemaPath);

        $config = $this->siteConfig();
        $schema = $config['plugins']['admin']['dataSchemas']['admin-schema']['config'] ?? null;
        Assert::assertSame('text', $schema['title']['type'] ?? null);
        Assert::assertSame(['markdown' => 'Markdown', 'raw' => 'Raw'], $schema['format']['items'] ?? null);
        Assert::assertSame(
            ['name' => ['type' => 'text'], 'value' => ['type' => 'text']],
            $schema['params']['config'] ?? null,
        );

        // Creating the data file from the schema lands in the record editor.
        $I->amOnPage('/index.php/admin/data/create_file?schema=admin-schema');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', ['name' => 'admin-schema']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Leere Datendatei "' . $schemaFileName . '" wurde angelegt.', '.alert-success');
        Assert::assertFileExists($schemaPath);

        $I->amOnPage('/index.php/admin/data/edit?name=' . $schemaFileName);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('input[name="records[0][title]"]');
        $I->seeElement('select[name="records[0][format]"]');
        $I->seeElement('.admin-field[data-type="matrix"] button[data-admin-add]');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'name' => $schemaFileName,
            'records[0][title]' => 'Created',
            'records[0][format]' => 'markdown',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datendatei wurde gespeichert.', '.alert-success');
        $records = Yaml::parse((string)file_get_contents($schemaPath));
        Assert::assertSame('Created', $records[0]['title'] ?? null);
        Assert::assertSame('markdown', $records[0]['format'] ?? null);
    }

    public function testDataschemaNewRequiresCsrf(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->sendAjaxPostRequest('/index.php/admin/dataschemas/new', [
            'name' => self::SCHEMA_DATA,
            'schema[0][key]' => 'title',
            'schema[0][type]' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        Assert::assertFileDoesNotExist($this->schemaDataPath);
    }

    public function testDataOrphanActions(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        file_put_contents($this->dataPath, Yaml::dump([]));
        $schema = $this->dataSchemaService();
        $schema->save(self::ORPHAN_DATA, $schema->schema([
            ['key' => 'title', 'label' => 'Title', 'type' => 'text'],
        ]));
        $debugConfig = $this->siteConfig();
        Assert::assertArrayHasKey('orphan', $debugConfig['plugins']['admin']['dataSchemas']);

        $I->sendAjaxPostRequest('/index.php/admin/dataschemas/delete', ['name' => 'orphan']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->sendAjaxPostRequest('/index.php/admin/dataschemas/edit', ['name' => 'orphan.yml']);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $removeForm = '//form[contains(@action, "/dataschemas/delete") and ./input[@name="name" and @value="orphan"]]';

        $I->amOnPage('/index.php/admin/dataschemas');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('orphan', '.admin-dataschemas-table code');
        $I->see('Verwaist', '.admin-dataschemas-table');
        $I->seeElement('a[href*="/dataschemas/edit?name=orphan"]');

        $adapter = $debugConfig['components']['dataRepository']['adapter'] ?? 'json';
        $extension = $adapter === 'json' ? 'json' : 'yml';
        $orphanFileName = 'orphan.' . $extension;
        $orphanPath = dirname($this->orphanDataPath) . '/' . $orphanFileName;

        $I->amOnPage('/index.php/admin/dataschemas/edit?name=orphan');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datenschema bearbeiten', 'h1.page-title');
        $I->seeInField('input[name="name"]', 'orphan');
        $I->dontSeeElement('form.admin-form input[name="name"][readonly]');
        $I->seeInField('input[name="schema[0][label]"]', 'Title');
        $I->submitForm('form.admin-form', [
            'name' => 'orphan',
            'schema[0][key]' => 'title',
            'schema[0][label]' => 'Changed',
            'schema[0][type]' => 'text',
        ]);
        $I->see('Schemaeintrag "orphan" wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame('Changed', $config['plugins']['admin']['dataSchemas']['orphan']['config']['title']['label']);

        $I->amOnPage('/index.php/admin/data/create_file?schema=orphan');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', ['name' => 'orphan']);
        $I->see('Leere Datendatei "' . $orphanFileName . '" wurde angelegt.', '.alert-success');
        Assert::assertFileExists($orphanPath);
        $config = $this->siteConfig();
        Assert::assertArrayHasKey('orphan', $config['plugins']['admin']['dataSchemas']);

        unlink($orphanPath);
        $I->amOnPage('/index.php/admin/dataschemas');
        $I->submitForm($removeForm, []);
        $I->see('Schemaeintrag "orphan" wurde entfernt.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('orphan', $config['plugins']['admin']['dataSchemas']);
        Assert::assertArrayHasKey('admin-acceptance', $config['plugins']['admin']['dataSchemas']);
    }

    public function testDataNewRejectsInvalidInput(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/dataschemas/new');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $before = (string)file_get_contents($this->configPath);

        $I->sendAjaxPostRequest('/index.php/admin/dataschemas/new', [
            '_csrf' => $token,
            'name' => 'admin-schema',
            'schema[0][key]' => 'title',
            'schema[0][type]' => 'unknown',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeInSource('class="invalid-feedback d-block admin-field-error');
        $I->seeInSource('Ungültiger Feldtyp.');
        $I->dontSeeInSource('alert alert-danger');
        Assert::assertFileDoesNotExist($this->schemaDataPath);
        Assert::assertSame($before, (string)file_get_contents($this->configPath));

        $I->sendAjaxPostRequest('/index.php/admin/dataschemas/new', [
            '_csrf' => $token,
            'name' => 'Bad.yml',
            'schema[0][key]' => 'title',
            'schema[0][type]' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeInSource('class="invalid-feedback d-block admin-field-error');
        $I->seeInSource('Ungültiger Datendateiname.');
        $I->dontSeeInSource('alert alert-danger');
        Assert::assertFileDoesNotExist(codecept_data_dir() . '/site/data/Bad.yml');
        Assert::assertSame($before, (string)file_get_contents($this->configPath));

        $I->sendAjaxPostRequest('/index.php/admin/dataschemas/new', [
            '_csrf' => $token,
            'name' => 'admin-schema.yml',
            'schema[0][key]' => 'title',
            'schema[0][type]' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeInSource('Ungültiger Datendateiname.');
        Assert::assertSame($before, (string)file_get_contents($this->configPath));
    }

    public function testDataMatrixRowsUseDistinctIndices(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        file_put_contents($this->dataPath, Yaml::dump([]));
        $I->amOnPage('/index.php/admin/data/edit?name=' . self::DATA);
        $token = $I->grabValueFrom('input[name="_csrf"]');

        $I->sendAjaxPostRequest('/index.php/admin/data/edit?name=' . self::DATA, [
            '_csrf' => $token,
            'name' => self::DATA,
            'records[0][title]' => 'First',
            'records[0][params][0][name]' => 'alpha',
            'records[0][params][1][name]' => 'beta',
            'records[1][title]' => 'Second',
            'records[1][params][0][name]' => 'gamma',
            'records[1][params][1][name]' => 'delta',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $records = Yaml::parse((string)file_get_contents($this->dataPath));
        Assert::assertSame('First', $records[0]['title'] ?? null);
        Assert::assertSame([['name' => 'alpha'], ['name' => 'beta']], $records[0]['params'] ?? null);
        Assert::assertSame('Second', $records[1]['title'] ?? null);
        Assert::assertSame([['name' => 'gamma'], ['name' => 'delta']], $records[1]['params'] ?? null);
    }

    public function testDataRecordLevelEditing(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        file_put_contents($this->dataPath, "---\n- title: First\n- title: Second\n");

        $I->amOnPage('/index.php/admin/data/edit?name=' . self::DATA);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('input[name="records[0][title]"]');
        $I->see('Pro Eintrag bearbeiten');

        $I->amOnPage('/index.php/admin/data/edit?name=' . self::DATA . '&mode=records');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('First');
        $I->see('Second');
        $I->see('Alle Einträge bearbeiten');
        $I->dontSeeElement('input[name="records[0][title]"]');

        $I->amOnPage('/index.php/admin/data/edit?name=' . self::DATA . '&mode=all');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('input[name="records[0][title]"]');
        $I->see('Pro Eintrag bearbeiten');

        $I->amOnPage('/index.php/admin/data/record_edit?name=' . self::DATA . '&index=1');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="records[0][title]"]', 'Second');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'name' => self::DATA,
            'index' => '1',
            'records[0][title]' => 'Changed',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datendatei wurde gespeichert.', '.alert-success');
        $records = Yaml::parse((string)file_get_contents($this->dataPath));
        Assert::assertSame('First', $records[0]['title'] ?? null);
        Assert::assertSame('Changed', $records[1]['title'] ?? null);

        $I->amOnPage('/index.php/admin/data/record_new?name=' . self::DATA);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'name' => self::DATA,
            'records[0][title]' => 'Third',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $records = Yaml::parse((string)file_get_contents($this->dataPath));
        Assert::assertCount(3, $records);
        Assert::assertSame('Third', $records[2]['title'] ?? null);

        $I->amOnPage('/index.php/admin/data/edit?name=' . self::DATA . '&mode=records');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm(
            '//form[contains(concat(" ", normalize-space(@class), " "), " admin-delete ") and ./input[@name="index" and @value="0"]]',
            [
                '_csrf' => $token,
                'name' => self::DATA,
                'index' => '0',
            ],
        );
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Eintrag wurde gelöscht.', '.alert-success');
        $records = Yaml::parse((string)file_get_contents($this->dataPath));
        Assert::assertSame(['Changed', 'Third'], array_column($records, 'title'));
    }

    public function testMediaFolderUploadDelete(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/media');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('a.admin-media-thumb[data-admin-lightbox*="/media/tulpen.jpg"]');
        $I->seeElement('a[data-admin-lightbox*="/media/tulpen.jpg"]');
        $I->seeElement('#admin-media-lightbox[hidden]');
        $I->submitForm('form.admin-folder', ['name' => self::FOLDER]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Ordner wurde angelegt.', '.alert-success');
        Assert::assertDirectoryExists($this->mediaDir . '/' . self::FOLDER);
        // Folders cannot be previewed: their name link opens them, only files get a preview button.
        $I->seeElement('a[href*="?dir=' . self::FOLDER . '"]');
        $I->dontSeeElement('//tr[.//a[contains(@href, "?dir=' . self::FOLDER . '")]]//a[@aria-label="Vorschau"]');
        $I->seeElement('.admin-actions a[aria-label="Vorschau"][href*="/media/tulpen.jpg"]');

        $I->amOnPage('/index.php/admin/media?dir=' . self::FOLDER);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->attachFile('input[name="files[]"]', self::UPLOAD);
        $I->submitForm('form.admin-upload', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datei(en) wurden hochgeladen.', '.alert-success');
        $uploaded = $this->mediaDir . '/' . self::FOLDER . '/' . self::UPLOAD;
        Assert::assertFileExists($uploaded);
        $I->seeElement('a[href*="/media/' . self::FOLDER . '/' . self::UPLOAD . '"]');
        $I->seeElement('a[href*="/media/' . self::FOLDER . '/' . self::UPLOAD . '?download"]');
        $I->seeElement('button[data-admin-copy*="/media/' . self::FOLDER . '/' . self::UPLOAD . '"]');

        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($this->deleteForm(self::UPLOAD), [
            '_csrf' => $token,
            'dir' => self::FOLDER,
            'name' => self::UPLOAD,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datei oder Ordner wurde in den Papierkorb verschoben.', '.alert-success');
        Assert::assertFileDoesNotExist($uploaded);

        $I->amOnPage('/index.php/admin/media');
        $I->submitForm($this->deleteForm(self::FOLDER), [
            '_csrf' => $token,
            'name' => self::FOLDER,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertDirectoryDoesNotExist($this->mediaDir . '/' . self::FOLDER);
    }

    public function testMediaReferencesAreListed(AcceptanceTester $I): void
    {
        /** @var Web $I */
        file_put_contents($this->pagePath, "---\ntitle: References\n---\n![Tulpe](/media/tulpen.jpg)\n");
        file_put_contents($this->dataPath, "image: tulpen.jpg\n");

        $this->login($I);
        $I->amOnPage('/index.php/admin/media/references?name=tulpen.jpg');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('@page/admin-acceptance.md');
        $I->see('@site/data/admin-acceptance.yml');

        $I->amOnPage('/index.php/admin/media/references?name=not-a-file.jpg');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
    }

    public function testMediaDeleteFolderRecursively(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/media');
        $I->submitForm('form.admin-folder', ['name' => self::FOLDER]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertDirectoryExists($this->mediaDir . '/' . self::FOLDER);

        $I->amOnPage('/index.php/admin/media?dir=' . self::FOLDER);
        $I->attachFile('input[name="files[]"]', self::UPLOAD);
        $I->submitForm('form.admin-upload', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFileExists($this->mediaDir . '/' . self::FOLDER . '/' . self::UPLOAD);

        $I->amOnPage('/index.php/admin/media');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($this->deleteForm(self::FOLDER), [
            '_csrf' => $token,
            'name' => self::FOLDER,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datei oder Ordner wurde in den Papierkorb verschoben.', '.alert-success');
        Assert::assertDirectoryDoesNotExist($this->mediaDir . '/' . self::FOLDER);
    }

    public function testMediaUploadCollisionAndOverwrite(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/media');
        $I->submitForm('form.admin-folder', ['name' => self::FOLDER]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $uploaded = $this->mediaDir . '/' . self::FOLDER . '/' . self::UPLOAD;
        $I->amOnPage('/index.php/admin/media?dir=' . self::FOLDER);
        $I->attachFile('input[name="files[]"]', self::UPLOAD);
        $I->submitForm('form.admin-upload', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datei(en) wurden hochgeladen.', '.alert-success');
        Assert::assertFileExists($uploaded);

        // Same name without the overwrite option is reported as a per-file error.
        file_put_contents($this->uploadPath, "Version 2\n");
        $I->attachFile('input[name="files[]"]', self::UPLOAD);
        $I->submitForm('form.admin-upload', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('.alert-danger');
        $I->see(self::UPLOAD);
        $I->dontSeeElement('.alert-success');
        $this->assertUploadContent($uploaded, "Upload content\n");

        // With the overwrite option the existing file is replaced.
        $I->attachFile('input[name="files[]"]', self::UPLOAD);
        $I->submitForm('form.admin-upload', ['overwrite' => '1']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datei(en) wurden hochgeladen.', '.alert-success');
        $I->dontSeeElement('.alert-danger');
        $this->assertUploadContent($uploaded, "Version 2\n");

        $I->amOnPage('/index.php/admin/media');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($this->deleteForm(self::FOLDER), [
            '_csrf' => $token,
            'name' => self::FOLDER,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertDirectoryDoesNotExist($this->mediaDir . '/' . self::FOLDER);
    }

    private function assertUploadContent(string $path, string $expected): void
    {
        Assert::assertSame($expected, (string)file_get_contents($path));
    }

    public function testMediaRename(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/media');
        $I->submitForm('form.admin-folder', ['name' => self::FOLDER]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertDirectoryExists($this->mediaDir . '/' . self::FOLDER);

        $I->amOnPage('/index.php/admin/media?dir=' . self::FOLDER);
        $I->attachFile('input[name="files[]"]', self::UPLOAD);
        $I->submitForm('form.admin-upload', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $uploaded = $this->mediaDir . '/' . self::FOLDER . '/' . self::UPLOAD;
        Assert::assertFileExists($uploaded);

        $movedFile = self::FOLDER . '/admin-upload-renamed.txt';
        $I->seeElement('a[href*="/index.php/admin/media/rename?dir=' . self::FOLDER . '&name=' . self::UPLOAD . '"]');
        $I->seeElement('a[data-admin-rename-path="' . self::FOLDER . '/' . self::UPLOAD . '"]');
        $I->seeElement('#admin-media-rename-modal[hidden]');
        $I->amOnPage('/index.php/admin/media/rename?dir=' . self::FOLDER . '&name=' . self::UPLOAD);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-rename', [
            '_csrf' => $token,
            'dir' => self::FOLDER,
            'name' => self::UPLOAD,
            'newName' => 'admin-upload-renamed.txt',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datei oder Ordner wurde umbenannt.', '.alert-success');
        Assert::assertFileDoesNotExist($uploaded);
        Assert::assertFileExists($this->mediaDir . '/' . $movedFile);

        $movedFolder = self::FOLDER . '-renamed';
        $I->amOnPage('/index.php/admin/media/rename?name=' . self::FOLDER);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-rename', [
            '_csrf' => $token,
            'name' => self::FOLDER,
            'newName' => $movedFolder,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datei oder Ordner wurde umbenannt.', '.alert-success');
        Assert::assertDirectoryDoesNotExist($this->mediaDir . '/' . self::FOLDER);
        Assert::assertFileExists($this->mediaDir . '/' . $movedFolder . '/admin-upload-renamed.txt');

        $I->amOnPage('/index.php/admin/media?dir=' . $movedFolder);
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($this->deleteForm('admin-upload-renamed.txt'), [
            '_csrf' => $token,
            'dir' => $movedFolder,
            'name' => 'admin-upload-renamed.txt',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amOnPage('/index.php/admin/media');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($this->deleteForm($movedFolder), [
            '_csrf' => $token,
            'name' => $movedFolder,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertDirectoryDoesNotExist($this->mediaDir . '/' . $movedFolder);
    }

    public function testMediaClipboardPaste(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/media');
        $I->submitForm('form.admin-folder', ['name' => self::FOLDER]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amOnPage('/index.php/admin/media?dir=' . self::FOLDER);
        $I->attachFile('input[name="files[]"]', self::UPLOAD);
        $I->submitForm('form.admin-upload', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $uploaded = $this->mediaDir . '/' . self::FOLDER . '/' . self::UPLOAD;
        Assert::assertFileExists($uploaded);

        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($this->clipboardForm('cut', self::UPLOAD), [
            '_csrf' => $token,
            'dir' => self::FOLDER,
            'name' => self::UPLOAD,
            'mode' => 'cut',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Zwischenablage', '.admin-clipboard-bar');
        $I->see('Datei:', '.admin-clipboard-bar');
        $I->see('Ausschneiden', '.admin-clipboard-bar .badge');
        Assert::assertFileExists($uploaded);

        $pasted = 'admin-upload-pasted.txt';
        $I->amOnPage('/index.php/admin/media');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-paste', [
            '_csrf' => $token,
            'dir' => '',
            'targetName' => $pasted,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datei oder Ordner wurde verschoben.', '.alert-success');
        $I->dontSeeElement('form.admin-paste');
        Assert::assertFileDoesNotExist($uploaded);
        Assert::assertFileExists($this->mediaDir . '/' . $pasted);

        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($this->clipboardForm('copy', $pasted), [
            '_csrf' => $token,
            'name' => $pasted,
            'mode' => 'copy',
        ]);
        $I->amOnPage('/index.php/admin/media?dir=' . self::FOLDER);
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-paste', [
            '_csrf' => $token,
            'dir' => self::FOLDER,
            'targetName' => $pasted,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datei oder Ordner wurde kopiert.', '.alert-success');
        Assert::assertFileExists($this->mediaDir . '/' . $pasted);
        Assert::assertFileExists($this->mediaDir . '/' . self::FOLDER . '/' . $pasted);
        $I->seeElement('form.admin-paste');

        $I->click('.admin-clipboard-bar button[name="mode"]');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeElement('form.admin-paste');

        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($this->deleteForm($pasted), [
            '_csrf' => $token,
            'dir' => self::FOLDER,
            'name' => $pasted,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amOnPage('/index.php/admin/media');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($this->deleteForm($pasted), [
            '_csrf' => $token,
            'name' => $pasted,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm($this->deleteForm(self::FOLDER), [
            '_csrf' => $token,
            'name' => self::FOLDER,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertDirectoryDoesNotExist($this->mediaDir . '/' . self::FOLDER);
        Assert::assertFileDoesNotExist($this->mediaDir . '/' . $pasted);
    }

    public function testMediaImagePreviewsForAllFormats(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/media?dir=' . self::FORMATS);
        $I->seeResponseCodeIs(HttpCode::OK);

        foreach (self::IMAGE_FORMATS as $file) {
            $url = '/media/' . self::FORMATS . '/' . $file;
            $I->seeElement('a.admin-media-thumb[data-admin-lightbox*="' . $url . '"] img');
            $I->seeElement('a[data-admin-lightbox*="' . $url . '"] code');
            $I->seeElement('a[data-admin-lightbox-name="' . $file . '"]');
            $I->seeElement('a[data-admin-lightbox-download*="' . $url . '?download"]');
        }

        // Depending on the GD drivers available in the server process, a
        // thumbnail may not be creatable for every format (e.g. AVIF without
        // libavif); the media list then falls back to the original image (see
        // MediaService). Accept whichever the page actually renders, and only
        // fetch the thumbnail over HTTP when one was generated.
        $thumbnailUrls = [];
        foreach (self::THUMBNAIL_FORMATS as $file) {
            $thumbnail = '/cache/imagine/media/' . self::FORMATS . '/'
                . pathinfo($file, PATHINFO_FILENAME) . '-' . strtolower(pathinfo($file, PATHINFO_EXTENSION))
                . '-admin-media-thumb.png';
            $src = (string)$I->grabAttributeFrom(
                'a.admin-media-thumb[data-admin-lightbox-name="' . $file . '"] img',
                'src',
            );
            Assert::assertTrue(
                str_contains($src, $thumbnail)
                || str_contains($src, '/media/' . self::FORMATS . '/' . $file),
                sprintf(
                    'Thumbnail for "%s" must be the generated thumbnail or the original image, got "%s".',
                    $file,
                    $src,
                ),
            );
            if (str_contains($src, $thumbnail)) {
                $thumbnailUrls[] = $thumbnail;
            }
        }

        $I->seeElement('a.admin-media-thumb img[src*="/media/' . self::FORMATS . '/bild-vektor.svg"]');

        foreach ($thumbnailUrls as $thumbnail) {
            $I->amOnPage($thumbnail);
            $I->seeResponseCodeIs(HttpCode::OK);
        }

        foreach (self::IMAGE_FORMATS as $file) {
            $I->amOnPage('/index.php/media/' . self::FORMATS . '/' . $file);
            $I->seeResponseCodeIs(HttpCode::OK);
        }
    }

    public function testTools(AcceptanceTester $I): void
    {
        /** @var Web $I */
        file_put_contents($this->dataPath, "items:\n    - one\n");
        $this->login($I);
        $I->amOnPage('/index.php/admin/tools');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Werkzeuge', 'h1');
        $I->see('Cache & Assets', '.card-title');
        $I->dontSee('Twig-Cache leeren', '.card-title');
        $I->seeElement('form.admin-clear-cache select[name="target"] option[value="all"]');
        $I->seeElement('form.admin-clear-cache select[name="target"] option[value="system"][selected]');
        $I->seeElement('form.admin-clear-cache select[name="target"] option[value="twig"]');
        $I->seeElement('form.admin-clear-cache select[name="target"] option[value="images"]');
        $I->seeElement('form.admin-clear-cache select[name="target"] option[value="assets"]');
        $I->seeElement('form.admin-clear-cache button.btn-sm');
        $I->dontSeeElement('form.admin-reformat');

        $I->submitForm('form.admin-clear-cache', ['target' => 'system']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('System-Cache wurde geleert.', '.alert-success');

        if (!is_dir(dirname($this->twigCachePath))) {
            mkdir(dirname($this->twigCachePath), 0755, true);
        }
        file_put_contents($this->twigCachePath, '<?php // cached');
        $I->amOnPage('/index.php/admin/tools');
        $I->dontSee('System-Cache wurde geleert.', '.alert-success');
        $I->submitForm('form.admin-clear-cache', ['target' => 'twig']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Twig-Cache wurde geleert.', '.alert-success');
        Assert::assertFileDoesNotExist($this->twigCachePath);
        Assert::assertDirectoryExists(dirname($this->twigCachePath));

        $I->amOnPage('/index.php/admin/tools');
        $I->seeElement('.admin-system-info');
        $I->see('Systeminformationen', '.card-title');
        $I->see('PHP-Version', '.admin-system-info');
        $I->seeElement('button[data-admin-modal-open="#admin-system-info-modal"]');
        $I->seeElement('#admin-system-info-modal');
        $I->see('Herbie-Version', '#admin-system-info-modal');
        $I->see('PHP-Version', '#admin-system-info-modal');
        $I->see('Site-Pfad', '#admin-system-info-modal');
        $I->see('Cache-Grössen', '#admin-system-info-modal');
        $I->see('Aktive Plugins', '#admin-system-info-modal');
        $I->dontSee('Datendatei formatieren', '.card-title');

        $I->amOnPage('/index.php/admin/tools');
        $token = $I->grabValueFrom('form.admin-clear-cache input[name="_csrf"]');
        $I->sendAjaxPostRequest('/index.php/admin/tools/clear', [
            '_csrf' => $token,
            'target' => 'sessions',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeInSource('Ungültiges Cache-Ziel.');
    }

    public function testDataReformatFormatsSingleAndAllFiles(AcceptanceTester $I): void
    {
        /** @var Web $I */
        file_put_contents($this->dataPath, "items: [one, two]\n");
        $this->login($I);
        $I->amOnPage('/index.php/admin/data');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('form.admin-reformat-all button');
        // Split-button dropdown: admin.js only keeps a dropdown open when a
        // .dropdown/.dropup ancestor exists, so the wrapper must carry it.
        $I->seeElement('.btn-group.dropdown .dropdown-menu form.admin-reformat-all');
        $I->seeElement($this->reformatForm(self::DATA));
        $I->submitForm($this->reformatForm(self::DATA), ['name' => self::DATA]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datendatei wurde formatiert.', '.alert-success');
        Assert::assertSame(
            "items:\n  - one\n  - two\n",
            (string)file_get_contents($this->dataPath),
        );

        // All files at once from the page header.
        file_put_contents($this->dataPath, "items: [one, two]\n");
        $I->amOnPage('/index.php/admin/data');
        $I->submitForm('form.admin-reformat-all', ['name' => '__all__']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Alle Datendateien wurden formatiert.', '.alert-success');
        Assert::assertSame(
            "items:\n  - one\n  - two\n",
            (string)file_get_contents($this->dataPath),
        );

        // JSON data files are reformatted in their own format, too.
        $jsonPath = dirname($this->dataPath) . '/admin-acceptance.json';
        file_put_contents($jsonPath, '{"title":"Json","n":1}');
        $I->amOnPage('/index.php/admin/data');
        $I->submitForm($this->reformatForm('admin-acceptance.json'), ['name' => 'admin-acceptance.json']);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datendatei wurde formatiert.', '.alert-success');
        $json = (string)file_get_contents($jsonPath);
        Assert::assertStringStartsWith("{\n", $json);
        Assert::assertStringContainsString('"title": "Json"', $json);
    }

    public function testFormControlsUseIconsAndExternalScript(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('link[href*="tabler.min.css"]');
        $I->seeElement('link[href*="admin.css"]');
        $I->seeElement('script[src*="theme-init.js"]');
        $I->seeElement('script[src*="admin.js"]');
        $I->seeElement('aside.admin-sidebar');
        $I->seeElement('.admin-brand .admin-logo');
        $I->seeElement('.admin-icon-label .admin-icon');
        $I->seeElement('[data-admin-theme-toggle]');
        $I->seeElement('form.admin-form button[type="submit"] .admin-icon');
        $pattern = $I->grabAttributeFrom('input[name="filename"]', 'pattern');
        Assert::assertStringContainsString('\\-', $pattern);

        $I->amOnPage('/index.php/admin/pages');
        $I->seeElement('.admin-menu a.is-active');
        $I->seeElement('.admin-page-title .admin-icon');
        $I->seeElement('.admin-table .btn-sm .admin-action-label');

        file_put_contents($this->dataPath, Yaml::dump([]));
        $I->amOnPage('/index.php/admin/data');
        $I->seeElement('.admin-data-table .admin-table-label svg.admin-icon');
        $I->seeElement('.admin-table .btn-sm .admin-action-label');
        $modified = $I->grabTextFrom('.admin-data-table tbody tr:first-child td:nth-child(3)');
        Assert::assertMatchesRegularExpression('/^\d{2}\.\d{2}\.\d{2} \d{2}:\d{2}$/', $modified);

        $I->amOnPage('/index.php/admin/media');
        $I->seeElement('.admin-files-table .admin-table-label svg.admin-icon');
        $I->seeElement('.admin-table .btn-sm .admin-action-label');

        $I->amOnPage('/index.php/admin/data/edit?name=' . self::DATA);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('button[data-admin-add] .admin-icon');
        $I->seeElement('button[data-admin-add] .admin-action-label');
        $I->seeElement('button[data-admin-remove] .admin-icon');
        $I->seeElement('button[data-admin-remove] .admin-action-label');

        $I->amOnPage('/index.php/admin/tools');
        $I->seeElement('.admin-tools .btn-sm .admin-icon');
    }

    public function testFrontendBarAndLogout(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('.admin-bar');
        $I->seeInSource('<style>.admin-bar{position:fixed');
        $I->seeElement('.admin-bar .admin-icon-label .admin-icon');
        $I->see('Admin', '.admin-bar');

        $I->submitForm('form.admin-logout', []);
        $I->see('Abmeldung erfolgreich.', '.alert-success');
        $I->amOnPage('/index.php/admin/pages');
        $I->see('Anmelden', 'button');
    }

    public function testLanguageSwitcherIncludesItalianAndFrench(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $I->amOnPage('/index.php/admin/login');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('.admin-login-language.d-none');

        $this->login($I);
        $I->seeNumberOfElements('form.admin-language option', 4);
        foreach (['Deutsch (DE)', 'English (EN)', 'Italiano (IT)', 'Français (FR)'] as $option) {
            $I->see($option, 'form.admin-language select');
        }

        $I->submitForm('form.admin-language', ['language' => 'it']);
        $I->seeElement('html[lang="it"]');
        $I->see('Strumenti', '.admin-menu .nav-link-title');
        $I->see('Lingua modificata.', '.alert-success');

        $I->submitForm('form.admin-language', ['language' => 'fr']);
        $I->seeElement('html[lang="fr"]');
        $I->see('Outils', '.admin-menu .nav-link-title');
        $I->see('Langue modifiée.', '.alert-success');

        $I->submitForm('form.admin-language', ['language' => 'de']);
        $I->seeElement('html[lang="de"]');
        $I->see('Werkzeuge', '.admin-menu .nav-link-title');
    }

    public function testFieldTypesReference(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/fieldtypes');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feldtypen', 'h1.page-title');
        $I->dontSee('Seitenfelder', '.admin-title-breadcrumb');
        $I->seeElement('.admin-menu a.is-active[href*="/admin/fieldtypes"]');
        $I->see('mediaimage', '.admin-field-types-table code');
        $I->seeElement('.admin-field-types-table .admin-table-label svg.admin-icon');
        $I->see('dropdownlist', '.admin-field-types-table code');
        $I->see('matrix', '.admin-field-types-table code');
        $I->see('togglegroup', '.admin-field-types-table code');
        $I->see('Seiten- und Datenfeld', '.admin-field-types-table');
        $I->see('Seitenfeld', '.admin-field-types-table');
        $I->see('Datenfeld', '.admin-field-types-table');
        $I->see('Muster (Regex)', '.admin-field-types-table');
        $I->see('Minimum/Maximum/Schritt', '.admin-field-types-table');
        $I->see('Optionen (items)', '.admin-field-types-table');
        $I->see('Bilder aus Medien', '.admin-field-types-table');
        $I->dontSeeElement('a[href*="fields/new"]');

        $I->amOnPage('/index.php/admin/fieldtypes?filter=data');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('.admin-filters a.active[href*="filter=data"]');
        $I->dontSee('Seiten- und Datenfeld', '.admin-filters');
        $I->see('dropdownlist', '.admin-field-types-table code');
        $I->see('text', '.admin-field-types-table code');
        $I->dontSee('mediaimage', '.admin-field-types-table code');

        $I->amOnPage('/index.php/admin/fieldtypes?filter=page');
        $I->see('mediaimage', '.admin-field-types-table code');
        $I->see('text', '.admin-field-types-table code');
        $I->dontSee('dropdownlist', '.admin-field-types-table code');
    }

    public function testPageFieldsManagement(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pagefields');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seitenfelder', 'h1.page-title');
        $I->seeElement('.admin-menu a.is-active');
        $I->see('image', '.admin-pagefields-table code');
        $I->seeElement('.admin-pagefields-table .admin-table-label svg.admin-icon');
        $I->seeElement('a[href*="pagefields/new"]');

        $I->see('Site', '.admin-pagefields-table');
        $I->see('Kernfeld', '.admin-pagefields-table');
        $I->see('Alle', '.admin-filters');
        $I->seeElement('.card-header.gap-2 .admin-filters.ms-auto');
        $I->seeElement('a[href*="pagefields/edit?key=title"]');
        $I->dontSeeElement($this->deleteForm('title', 'key'));
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->sendAjaxPostRequest('/index.php/admin/pagefields/delete', [
            '_csrf' => $token,
            'key' => 'title',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeInSource('Plugin-Felder können nicht gelöscht werden.');

        $I->amOnPage('/index.php/admin/pagefields/edit?key=title');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Kernfeld überschreiben', 'h1.page-title');
        $I->see('Dieses Feld stammt aus dem Plugin-Standard.', '.admin-hint');
        $I->submitForm('form.admin-form', [
            'key' => 'title',
            'label' => 'Titel (Site)',
            'group' => 'General',
            'enabled' => '1',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feld wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame('Titel (Site)', $config['plugins']['admin']['pageFields']['title']['label'] ?? null);

        $I->amOnPage('/index.php/admin/pagefields');
        $I->see('Überschrieben', '.admin-pagefields-table');
        $I->seeElement($this->deleteForm('title', 'key'));
        $I->submitForm($this->deleteForm('title', 'key'), []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Plugin-Standard wiederhergestellt.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('title', $config['plugins']['admin']['pageFields'] ?? []);

        $I->amOnPage('/index.php/admin/pagefields?filter=defaults');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('title', '.admin-pagefields-table code');
        $I->dontSee('image', '.admin-pagefields-table code');

        $I->amOnPage('/index.php/admin/pagefields/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feld hinzufügen', 'h1.page-title');
        $I->seeElement('form.admin-form input[name="_csrf"]');
        $I->see('Datum', 'select[name="type"] option[value="date"]');
        $I->submitForm('form.admin-form', [
            'key' => 'teaser_text',
            'label' => 'Teaser',
            'type' => 'text',
            'group' => 'General',
            'placeholder' => 'Optional',
            'hint' => 'Shown on every page',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feld wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame([
            'label' => 'Teaser',
            'type' => 'text',
            'group' => 'General',
            'placeholder' => 'Optional',
            'hint' => 'Shown on every page',
        ], $config['plugins']['admin']['pageFields']['teaser_text'] ?? null);

        // New fields are unassigned by default; attach the teaser to the
        // page type so it shows on the pages checked below.
        $I->amOnPage('/index.php/admin/pagetypes/edit?value=page');
        $I->submitForm('form.admin-form', [
            'value' => 'page',
            'label' => 'Page',
            'fields' => ['image', 'teaser_text'],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Typ wurde gespeichert.', '.alert-success');

        foreach (['@page/index.html', '@page/plugins/index.html'] as $id) {
            $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode($id));
            $I->seeResponseCodeIs(HttpCode::OK);
            $I->seeElement('input[name="data[teaser_text]"]');
        }

        $I->amOnPage('/index.php/admin/pagefields');
        $I->seeElement('a[href*="fields/edit?key=teaser_text"]');
        $I->amOnPage('/index.php/admin/pagefields/edit?key=teaser_text');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feld bearbeiten', 'h1.page-title');
        $I->seeElement('form.admin-form input[name="key"][readonly].admin-readonly[aria-readonly="true"]');
        $I->see('Der Feldname kann nach dem Anlegen nicht geändert werden.', '.admin-hint');
        $I->seeInField('input[name="label"]', 'Teaser');
        $I->submitForm('form.admin-form', [
            'key' => 'teaser_text',
            'label' => 'Changed teaser',
            'type' => 'textarea',
            'group' => 'Media',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feld wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame('Changed teaser', $config['plugins']['admin']['pageFields']['teaser_text']['label'] ?? null);
        Assert::assertSame('textarea', $config['plugins']['admin']['pageFields']['teaser_text']['type'] ?? null);
        Assert::assertSame('Media', $config['plugins']['admin']['pageFields']['teaser_text']['group'] ?? null);

        $I->amOnPage('/index.php/admin/pagefields/edit?key=missing');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);
        $I->see('Fehler 404', 'h1');
        $I->see('Nicht gefunden.', '.admin-error-message');
        $I->see('Zum Dashboard', '.admin-login-card .admin-button');

        $I->amOnPage('/index.php/admin/pagefields/new');
        $I->submitForm('form.admin-form', [
            'key' => 'Bad-Key',
            'label' => 'Invalid',
            'type' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ungültiger Feldname.', '.admin-field-error');
        $I->dontSeeElement('form.admin-form input[name="key"][readonly]');

        $I->sendAjaxPostRequest('/index.php/admin/pagefields/new', [
            'key' => 'no_token',
            'type' => 'text',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amOnPage('/index.php/admin/pagefields');
        $I->submitForm($this->deleteForm('teaser_text', 'key'), []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feld wurde entfernt.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('teaser_text', $config['plugins']['admin']['pageFields'] ?? []);
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/index.html'));
        $I->dontSeeElement('input[name="data[teaser_text]"]');
    }

    public function testPageTypeFieldsOnlyShowForMatchingType(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);

        // Create a custom field: the definition stays plain, and the field
        // starts out unassigned (creation writes no type assignment).
        $I->amOnPage('/index.php/admin/pagefields/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', [
            'key' => 'price',
            'label' => 'Price',
            'type' => 'number',
            'group' => 'General',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feld wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame(
            ['label' => 'Price', 'type' => 'number', 'group' => 'General'],
            $config['plugins']['admin']['pageFields']['price'] ?? null,
        );
        Assert::assertSame(
            ['label' => 'Page', 'fields' => [
                'menu_title', 'excerpt', 'status', 'publish_at', 'unpublish_at',
                'hidden', 'redirect', 'date', 'created', 'modified',
                'format', 'keep_extension', 'content_type', 'twig', 'cached',
                'tags', 'categories', 'authors', 'image',
            ]],
            $config['plugins']['admin']['pageTypes']['page'] ?? null,
        );

        // Unassigned, the field appears on no page yet.
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/index.html'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeElement('input[name="data[price]"]');

        // Assign it to the "page" type in the page type form.
        $I->amOnPage('/index.php/admin/pagetypes/edit?value=page');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', [
            'value' => 'page',
            'label' => 'Page',
            'fields' => ['image', 'price'],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Typ wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame(
            ['label' => 'Page', 'fields' => ['image', 'price']],
            $config['plugins']['admin']['pageTypes']['page'] ?? null,
        );

        // Assign the field to a new "event" page type as well.
        $I->amOnPage('/index.php/admin/pagetypes/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', [
            'value' => 'event',
            'label' => 'Event',
            'fields' => ['price'],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Typ wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame(
            ['label' => 'Event', 'fields' => ['price']],
            $config['plugins']['admin']['pageTypes']['event'] ?? null,
        );

        // And a defined type without the price field for the preview checks.
        $I->amOnPage('/index.php/admin/pagetypes/new');
        $I->submitForm('form.admin-form', [
            'value' => 'landing',
            'label' => 'Landing',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Typ wurde gespeichert.', '.alert-success');

        // The fixture index page has no type and resolves to the default
        // page type, so the assigned field shows there.
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/index.html'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('input[name="data[price]"]');

        // A new page previewed with another type does not show it; with
        // the matching type it appears without reloading the field setup.
        $I->amOnPage('/index.php/admin/pages/new');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'form_preview' => '1',
            'data[title]' => 'Typed price page',
            'data[type]' => 'landing',
            'filename' => self::PAGE,
            'parent' => '',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeElement('input[name="data[price]"]');

        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'form_preview' => '1',
            'data[title]' => 'Typed price page',
            'data[type]' => 'event',
            'filename' => self::PAGE,
            'parent' => '',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('input[name="data[price]"]');

        // Saving stores the type-assigned value.
        $I->submitForm('form.admin-form', [
            'data[price]' => '9.5',
            'segments[default][content]' => "Typed content\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde erstellt.', '.alert-success');
        Assert::assertFileExists($this->pagePath);
        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->pagePath));
        $stored = Yaml::parse($yaml);
        Assert::assertSame(9.5, $stored['price'] ?? null);
        Assert::assertSame('event', $stored['type'] ?? null);

        // The stored value stays visible even after switching to a type
        // the field is not assigned to.
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->seeElement('input[name="data[price]"]');
        $I->seeInField('input[name="data[price]"]', '9.5');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'form_preview' => '1',
            'data[type]' => 'landing',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('input[name="data[price]"]');
        $I->seeInField('input[name="data[price]"]', '9.5');

        // The enabled switch parks the field without losing its assignment:
        // disabling hides it everywhere, re-enabling restores it as-is.
        $I->amOnPage('/index.php/admin/pagefields/edit?key=price');
        $I->seeElement('input[name="enabled"][checked]');
        $I->uncheckOption('input[name="enabled"]');
        $I->submitForm('form.admin-form', [
            'key' => 'price',
            'label' => 'Price',
            'type' => 'number',
            'group' => 'General',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feld wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertFalse($config['plugins']['admin']['pageFields']['price']['enabled'] ?? true);
        Assert::assertSame(['price'], $config['plugins']['admin']['pageTypes']['event']['fields'] ?? null);

        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->dontSeeElement('input[name="data[price]"]');

        $I->amOnPage('/index.php/admin/pagefields/edit?key=price');
        $I->dontSeeElement('input[name="enabled"][checked]');
        $I->submitForm('form.admin-form', [
            'key' => 'price',
            'label' => 'Price',
            'type' => 'number',
            'group' => 'General',
            'enabled' => '1',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('enabled', $config['plugins']['admin']['pageFields']['price'] ?? []);

        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->seeElement('input[name="data[price]"]');
    }

    public function testCoreFieldCanBeDisabledViaFieldsList(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pagefields/edit?key=publish_at');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Kernfeld überschreiben', 'h1.page-title');
        $I->seeElement('form.admin-form input[name="key"][readonly].admin-readonly[aria-readonly="true"]');
        $I->seeElement('input[name="enabled"][checked]');
        $I->uncheckOption('input[name="enabled"]');
        $I->submitForm('form.admin-form', [
            'key' => 'publish_at',
            'label' => 'Veröffentlichen am',
            'group' => 'Publishing',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feld wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame('Veröffentlichen am', $config['plugins']['admin']['pageFields']['publish_at']['label'] ?? null);
        Assert::assertSame('datetime', $config['plugins']['admin']['pageFields']['publish_at']['type'] ?? null);
        Assert::assertFalse($config['plugins']['admin']['pageFields']['publish_at']['enabled'] ?? true);

        // The disabled core field disappears from the page form.
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/index.html'));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeElement('input[name="data[publish_at]"]');
        $I->seeElement('input[name="data[unpublish_at]"]');

        // The disabled core field is absent from the always-shown overview,
        // but its assignment checkbox in the type form is marked disabled.
        $I->amOnPage('/index.php/admin/pagetypes/edit?value=page');
        $I->dontSeeElement('//div[contains(@class, "admin-corefields-overview")]//code[normalize-space()="publish_at"]');
        $I->seeElement('//div[contains(@class, "admin-corefields-overview")]//code[normalize-space()="title"]');
        $I->seeElement('//label[.//input[@name="fields[]"][@value="publish_at"] and contains(., "(deaktiviert)")]');

        // Restoring the plugin default brings label and visibility back.
        $I->amOnPage('/index.php/admin/pagefields');
        $I->see('Überschrieben', '.admin-pagefields-table');
        $I->submitForm($this->deleteForm('publish_at', 'key'), []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Plugin-Standard wiederhergestellt.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('publish_at', $config['plugins']['admin']['pageFields'] ?? []);

        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/index.html'));
        $I->seeElement('input[name="data[publish_at]"]');

        // Non-mandatory core fields can change their widget type in the
        // same unified list (excerpt: textarea -> text).
        $I->amOnPage('/index.php/admin/pagefields/edit?key=excerpt');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('select[name="type"] option[value="textarea"][selected]');
        $I->submitForm('form.admin-form', [
            'key' => 'excerpt',
            'label' => 'Auszug',
            'type' => 'text',
            'group' => 'General',
            'enabled' => '1',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Feld wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame('text', $config['plugins']['admin']['pageFields']['excerpt']['type'] ?? null);

        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/index.html'));
        $I->seeElement('input[name="data[excerpt]"]');
        $I->dontSeeElement('textarea[name="data[excerpt]"]');
    }

    public function testDisabledFieldsKeepStoredValuesOnSave(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);

        file_put_contents($this->pagePath, "---\ntitle: Disabled Values\nimage: 'keep-me.jpg'\npublish_at: '2026-12-05T09:30'\ntags: [one, two]\n---\n\nBody\n");

        // Disable a custom field (image), a datetime core field
        // (publish_at) and a multitext core field (tags, array value).
        $I->amOnPage('/index.php/admin/pagefields/edit?key=image');
        $I->uncheckOption('input[name="enabled"]');
        $I->submitForm('form.admin-form', [
            'key' => 'image',
            'label' => 'Image',
            'type' => 'mediaimage',
            'group' => 'Media',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amOnPage('/index.php/admin/pagefields/edit?key=publish_at');
        $I->uncheckOption('input[name="enabled"]');
        $I->submitForm('form.admin-form', [
            'key' => 'publish_at',
            'label' => 'Publish at',
            'group' => 'Publishing',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amOnPage('/index.php/admin/pagefields/edit?key=tags');
        $I->uncheckOption('input[name="enabled"]');
        $I->submitForm('form.admin-form', [
            'key' => 'tags',
            'label' => 'Tags',
            'group' => 'Tags',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);

        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->dontSeeElement('input[name="data[image]"]');
        $I->dontSeeElement('input[name="data[publish_at]"]');
        $I->seeElement('input[name="data[title]"]');

        // Saving while the fields are disabled must not lose their
        // stored values.
        $I->submitForm('form.admin-form', []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde gespeichert.', '.alert-success');

        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->pagePath));
        $stored = Yaml::parse($yaml);
        Assert::assertSame('keep-me.jpg', $stored['image'] ?? null);
        Assert::assertStringContainsString('2026-12-05', (string)($stored['publish_at'] ?? ''));
        Assert::assertSame(['one', 'two'], $stored['tags'] ?? null);
    }

    public function testLayoutsManagement(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/layouts');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Layouts', 'h1.page-title');
        $I->seeElement('.admin-menu a.is-active');
        $I->see('default.twig', '.admin-layouts-table code');
        $I->seeElement('.admin-layouts-table .admin-table-label svg.admin-icon');
        $I->see('Alle', '.admin-filters');
        $I->seeElement('.card-header.gap-2 .admin-filters.ms-auto');
        $I->see('Dateistatus', '.admin-layouts-table th');
        $I->see('Datei vorhanden', '.admin-layouts-table .badge.text-bg-success');
        $I->seeElement('a[href*="layouts/new"]');

        $schema = $this->dataSchemaService();
        $schema->removeLayout('default.twig');
        $I->amOnPage('/index.php/admin/layouts');
        $I->see('Plugin', '.admin-layouts-table');
        $I->seeElement('a[href*="layouts/edit?file=default.twig"]');
        $I->dontSeeElement($this->deleteForm('default.twig', 'file'));
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->sendAjaxPostRequest('/index.php/admin/layouts/delete', [
            '_csrf' => $token,
            'file' => 'default.twig',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeInSource('Plugin-Layouts können nicht gelöscht werden.');

        $I->amOnPage('/index.php/admin/layouts/edit?file=default.twig');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Layout überschreiben', 'h1.page-title');
        $I->see('Dieses Layout stammt aus dem Plugin-Standard.', '.admin-hint');
        $I->submitForm('form.admin-form', [
            'file' => 'default.twig',
            'segments[0][key]' => '',
            'segments[0][label]' => 'Content (Site)',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Layout wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame(
            'Content (Site)',
            $config['plugins']['admin']['layouts']['default.twig']['segments'][''] ?? null,
        );

        $I->amOnPage('/index.php/admin/layouts');
        $I->see('Überschrieben', '.admin-layouts-table');
        $I->seeElement($this->deleteForm('default.twig', 'file'));
        $I->submitForm($this->deleteForm('default.twig', 'file'), []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Plugin-Standard wiederhergestellt.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('default.twig', $config['plugins']['admin']['layouts'] ?? []);

        $I->amOnPage('/index.php/admin/layouts?filter=defaults');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('default.twig', '.admin-layouts-table code');
        $I->dontSee('error.twig', '.admin-layouts-table code');

        $I->amOnPage('/index.php/admin/layouts/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Layout hinzufügen', 'h1.page-title');
        $I->seeElement('form.admin-form input[name="_csrf"]');
        $I->dontSeeElement('form.admin-form input[name="file"][readonly]');
        $I->seeInField('input[name="segments[0][key]"]', '');
        $I->seeInField('input[name="segments[0][label]"]', 'Inhalt');
        $I->submitForm('form.admin-form', [
            'file' => 'error.twig',
            'segments[0][key]' => '',
            'segments[0][label]' => 'Content',
            'segments[1][key]' => 'sidebar',
            'segments[1][label]' => 'Sidebar',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Layout wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame([
            'segments' => ['' => 'Content', 'sidebar' => 'Sidebar'],
        ], $config['plugins']['admin']['layouts']['error.twig'] ?? null);

        $I->amOnPage('/index.php/admin/layouts');
        $I->see('error.twig', '.admin-layouts-table code');
        $I->see('Sidebar', '.admin-layouts-table');
        $I->seeElement('.admin-layouts-table .badge.text-bg-success');

        $I->amOnPage('/index.php/admin/layouts?filter=site');
        $I->seeElement('a[href*="layouts/edit?file=error.twig"][href*="filter=site"]');
        $I->amOnPage('/index.php/admin/layouts/edit?file=error.twig&filter=site');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Layout bearbeiten', 'h1.page-title');
        $I->seeElement('form.admin-form[action*="filter=site"]');
        $I->seeElement('form.admin-form input[name="file"][readonly].admin-readonly[aria-readonly="true"]');
        $I->see('Der Dateiname kann nach dem Anlegen nicht geändert werden.', '.admin-hint');
        $I->seeInField('input[name="file"]', 'error.twig');
        $I->submitForm('form.admin-form', [
            'file' => 'error.twig',
            'segments[0][key]' => '',
            'segments[0][label]' => 'Main content',
            'segments[1][key]' => 'sidebar',
            'segments[1][label]' => 'Sidebar',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Layout wurde gespeichert.', '.alert-success');
        $I->seeInCurrentUrl('filter=site');
        $config = $this->siteConfig();
        Assert::assertSame('Main content', $config['plugins']['admin']['layouts']['error.twig']['segments'][''] ?? null);

        $I->amOnPage('/index.php/admin/layouts/edit?file=missing.twig');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->amOnPage('/index.php/admin/layouts/new');
        $I->submitForm('form.admin-form', [
            'file' => 'does-not-exist.twig',
            'segments[0][key]' => '',
            'segments[0][label]' => 'Content',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Datei nicht gefunden.', '.admin-field-error');

        $I->amOnPage('/index.php/admin/layouts/new');
        $I->submitForm('form.admin-form', [
            'file' => 'error.twig',
            'segments[0][key]' => '',
            'segments[0][label]' => '',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ungültiger Segmentname oder -inhalt.', '.admin-field-error');

        $token = $I->grabValueFrom('form.admin-form input[name="_csrf"]');
        $I->sendAjaxPostRequest('/index.php/admin/layouts/new', [
            '_csrf' => $token,
            'file' => 'main.twig',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ungültiger Segmentname oder -inhalt.', '.admin-field-error');

        $I->sendAjaxPostRequest('/index.php/admin/layouts/new', [
            'file' => 'main.twig',
            'segments[0][key]' => '',
            'segments[0][label]' => 'Content',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amOnPage('/index.php/admin/layouts?filter=site');
        $I->submitForm($this->deleteForm('error.twig', 'file'), []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Layout wurde entfernt.', '.alert-success');
        $I->seeInCurrentUrl('filter=site');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('error.twig', $config['plugins']['admin']['layouts'] ?? []);
    }

    public function testTypesManagement(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/pagetypes');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seitentypen', 'h1.page-title');
        $I->seeElement('.admin-menu a.is-active');
        $I->see('page', '.admin-pagetypes-table code');
        $I->see('Überschrieben', '.admin-pagetypes-table');
        $I->seeElement('.admin-hint-toggle');
        $I->click('.admin-hint-toggle summary');
        $I->see('Diese Seitentypen erscheinen im Seitenformular unter Layout › Seitentyp.', '.admin-hint-panel');
        $I->click('.admin-hint-toggle summary');
        $I->see('Alle', '.admin-filters');
        $I->seeElement('.card-header.gap-2 .admin-filters.ms-auto');
        $I->seeElement('a[href*="types/new"]');
        // The fixture assigns the `image` field to the page type, so
        // `page` is already a site override (restore button visible).
        $I->seeElement($this->deleteForm('page', 'value'));

        $I->amOnPage('/index.php/admin/pagetypes/edit?value=page');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seitentyp bearbeiten', 'h1.page-title');
        $I->seeElement('//div[contains(@class, "admin-corefields-overview")]//code[normalize-space()="title"]');
        $I->submitForm('form.admin-form', [
            'value' => 'page',
            'label' => 'Eigene Seite',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Typ wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame(['label' => 'Eigene Seite', 'fields' => [
            'menu_title', 'excerpt', 'status', 'publish_at', 'unpublish_at',
            'hidden', 'redirect', 'tags', 'categories', 'authors',
            'date', 'created', 'modified', 'format', 'keep_extension',
            'content_type', 'twig', 'cached', 'image',
        ]], $config['plugins']['admin']['pageTypes']['page'] ?? null);

        $I->amOnPage('/index.php/admin/pagetypes');
        $I->see('Überschrieben', '.admin-pagetypes-table');
        $I->seeElement($this->deleteForm('page', 'value'));
        $I->submitForm($this->deleteForm('page', 'value'), []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Plugin-Standard wiederhergestellt.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('page', $config['plugins']['admin']['pageTypes'] ?? []);

        // The restored plugin default itself cannot be deleted.
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->sendAjaxPostRequest('/index.php/admin/pagetypes/delete', [
            '_csrf' => $token,
            'value' => 'page',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeInSource('Plugin-Typen können nicht gelöscht werden.');

        $I->amOnPage('/index.php/admin/pagetypes?filter=defaults');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('page', '.admin-pagetypes-table code');
        $I->dontSee('recipe', '.admin-pagetypes-table code');

        $I->amOnPage('/index.php/admin/pagetypes/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seitentyp hinzufügen', 'h1.page-title');
        $I->seeElement('form.admin-form input[name="_csrf"]');
        $I->dontSeeElement('form.admin-form input[name="value"][readonly]');
        $I->submitForm('form.admin-form', [
            'value' => 'recipe',
            'label' => 'Recipe',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Typ wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame(['label' => 'Recipe', 'fields' => [
            'menu_title', 'excerpt', 'status', 'publish_at', 'unpublish_at',
            'hidden', 'redirect', 'tags', 'categories', 'authors',
            'date', 'created', 'modified', 'format', 'keep_extension',
            'content_type', 'twig', 'cached',
        ]], $config['plugins']['admin']['pageTypes']['recipe'] ?? null);

        $I->amOnPage('/index.php/admin/pagetypes');
        $I->see('recipe', '.admin-pagetypes-table code');
        $I->see('Recipe', '.admin-pagetypes-table');
        $I->see('Site', '.admin-pagetypes-table');
        $I->seeElement('.admin-pagetypes-table .admin-table-label svg.admin-icon');

        $I->amOnPage('/index.php/admin/pages/new');
        $I->seeElement('form.admin-form .admin-field[data-type="pagetype"] select[name="data[type]"]');
        $I->see('Recipe', 'select[name="data[type]"] option[value="recipe"]');
        $I->see('Seite', 'select[name="data[type]"] option[value="page"]');

        $I->amOnPage('/index.php/admin/pagetypes?filter=site');
        $I->seeElement('a[href*="types/edit?value=recipe"][href*="filter=site"]');
        $I->amOnPage('/index.php/admin/pagetypes/edit?value=recipe&filter=site');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seitentyp bearbeiten', 'h1.page-title');
        $I->seeElement('form.admin-form[action*="filter=site"]');
        $I->seeElement('form.admin-form input[name="value"][readonly].admin-readonly[aria-readonly="true"]');
        $I->see('Der Wert kann nach dem Anlegen nicht geändert werden.', '.admin-hint');
        $I->seeInField('input[name="value"]', 'recipe');
        $I->submitForm('form.admin-form', [
            'value' => 'recipe',
            'label' => 'Recipes',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Typ wurde gespeichert.', '.alert-success');
        $I->seeInCurrentUrl('filter=site');
        $config = $this->siteConfig();
        Assert::assertSame('Recipes', $config['plugins']['admin']['pageTypes']['recipe']['label'] ?? null);

        $I->amOnPage('/index.php/admin/pagetypes/edit?value=missing');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->amOnPage('/index.php/admin/pagetypes/new');
        $I->submitForm('form.admin-form', [
            'value' => 'recipe',
            'label' => 'Duplicate',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ein Typ mit diesem Wert existiert bereits.', '.admin-field-error');

        $I->amOnPage('/index.php/admin/pagetypes/new');
        $I->submitForm('form.admin-form', [
            'value' => 'Bad Value',
            'label' => 'Invalid',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ungültiger Seitentyp.', '.admin-field-error');

        $I->sendAjaxPostRequest('/index.php/admin/pagetypes/new', [
            'value' => 'post',
            'label' => 'Post',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amOnPage('/index.php/admin/pagetypes?filter=site');
        $I->submitForm($this->deleteForm('recipe', 'value'), []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Typ wurde entfernt.', '.alert-success');
        $I->seeInCurrentUrl('filter=site');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('recipe', $config['plugins']['admin']['pageTypes'] ?? []);
        Assert::assertArrayNotHasKey('page', $config['plugins']['admin']['pageTypes'] ?? []);
    }

    public function testPageKeepsUnmanagedTypeValue(AcceptanceTester $I): void
    {
        /** @var Web $I */
        file_put_contents(
            $this->pagePath,
            "---\ntitle: Legacy page\ntype: legacy_type\n---\nLegacy content\n",
        );
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('form.admin-form select[name="data[type]"]');
        $I->seeElement('select[name="data[type]"] option[value="legacy_type"][selected]');

        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
            'filename' => self::PAGE,
            'data[title]' => 'Legacy page',
            'data[type]' => 'legacy_type',
            'segments[default][content]' => "Legacy content\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde gespeichert.', '.alert-success');
        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->pagePath));
        Assert::assertSame('legacy_type', Yaml::parse($yaml)['type'] ?? null);
    }

    public function testContentTypesManagement(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/contenttypes');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Inhaltstypen', 'h1.page-title');
        $I->seeElement('.admin-menu a.is-active');
        $I->see('text/html', '.admin-content-types-table code');
        $I->see('Plugin', '.admin-content-types-table');
        $I->seeElement('.admin-hint-toggle');
        $I->click('.admin-hint-toggle summary');
        $I->see('Diese Inhaltstypen erscheinen im Seitenformular unter Layout › Inhaltstyp.', '.admin-hint-panel');
        $I->click('.admin-hint-toggle summary');
        $I->see('Alle', '.admin-filters');
        $I->seeElement('.card-header.gap-2 .admin-filters.ms-auto');
        $I->seeElement('a[href*="contenttypes/new"]');
        $I->dontSeeElement($this->deleteForm('text/html', 'value'));

        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->sendAjaxPostRequest('/index.php/admin/contenttypes/delete', [
            '_csrf' => $token,
            'value' => 'text/html',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeInSource('Plugin-Inhaltstypen können nicht gelöscht werden.');

        $I->amOnPage('/index.php/admin/contenttypes/edit?value=text%2Fhtml');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Inhaltstyp überschreiben', 'h1.page-title');
        $I->see('Dieser Inhaltstyp stammt aus dem Plugin-Standard.', '.admin-hint');
        $I->submitForm('form.admin-form', [
            'value' => 'text/html',
            'label' => 'Eigenes HTML',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Inhaltstyp wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame(
            ['label' => 'Eigenes HTML'],
            $config['plugins']['admin']['contentTypes']['text/html'] ?? null,
        );

        $I->amOnPage('/index.php/admin/contenttypes');
        $I->see('Überschrieben', '.admin-content-types-table');
        $I->seeElement($this->deleteForm('text/html', 'value'));
        $I->submitForm($this->deleteForm('text/html', 'value'), []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Plugin-Standard wiederhergestellt.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('text/html', $config['plugins']['admin']['contentTypes'] ?? []);

        $I->amOnPage('/index.php/admin/contenttypes?filter=defaults');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('text/html', '.admin-content-types-table code');
        $I->dontSee('application/pdf', '.admin-content-types-table code');

        $I->amOnPage('/index.php/admin/contenttypes/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Inhaltstyp hinzufügen', 'h1.page-title');
        $I->seeElement('form.admin-form input[name="_csrf"]');
        $I->dontSeeElement('form.admin-form input[name="value"][readonly]');
        $I->submitForm('form.admin-form', [
            'value' => 'application/pdf',
            'label' => 'PDF',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Inhaltstyp wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame(
            ['label' => 'PDF'],
            $config['plugins']['admin']['contentTypes']['application/pdf'] ?? null,
        );

        $I->amOnPage('/index.php/admin/contenttypes');
        $I->see('application/pdf', '.admin-content-types-table code');
        $I->see('PDF', '.admin-content-types-table');
        $I->see('Site', '.admin-content-types-table');
        $I->seeElement('.admin-content-types-table .admin-table-label svg.admin-icon');

        $I->amOnPage('/index.php/admin/pages/new');
        $I->seeElement('form.admin-form .admin-field[data-type="contenttype"] select[name="data[content_type]"]');
        $I->see('PDF', 'select[name="data[content_type]"] option[value="application/pdf"]');
        $I->see('HTML', 'select[name="data[content_type]"] option[value="text/html"]');

        $I->amOnPage('/index.php/admin/contenttypes?filter=site');
        $I->seeElement('a[href*="contenttypes/edit?value=application%2Fpdf"][href*="filter=site"]');
        $I->amOnPage('/index.php/admin/contenttypes/edit?value=application%2Fpdf&filter=site');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Inhaltstyp bearbeiten', 'h1.page-title');
        $I->seeElement('form.admin-form[action*="filter=site"]');
        $I->seeElement('form.admin-form input[name="value"][readonly].admin-readonly[aria-readonly="true"]');
        $I->see('Der Wert kann nach dem Anlegen nicht geändert werden.', '.admin-hint');
        $I->seeInField('input[name="value"]', 'application/pdf');
        $I->submitForm('form.admin-form', [
            'value' => 'application/pdf',
            'label' => 'PDF document',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Inhaltstyp wurde gespeichert.', '.alert-success');
        $I->seeInCurrentUrl('filter=site');
        $config = $this->siteConfig();
        Assert::assertSame(
            'PDF document',
            $config['plugins']['admin']['contentTypes']['application/pdf']['label'] ?? null,
        );

        $I->amOnPage('/index.php/admin/contenttypes/edit?value=missing');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->amOnPage('/index.php/admin/contenttypes/new');
        $I->submitForm('form.admin-form', [
            'value' => 'application/pdf',
            'label' => 'Duplicate',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ein Inhaltstyp mit diesem Wert existiert bereits.', '.admin-field-error');

        $I->amOnPage('/index.php/admin/contenttypes/new');
        $I->submitForm('form.admin-form', [
            'value' => 'text',
            'label' => 'Invalid',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ungültiger Inhaltstyp.', '.admin-field-error');

        $I->sendAjaxPostRequest('/index.php/admin/contenttypes/new', [
            'value' => 'application/rss+xml',
            'label' => 'RSS',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amOnPage('/index.php/admin/contenttypes?filter=site');
        $I->submitForm($this->deleteForm('application/pdf', 'value'), []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Inhaltstyp wurde entfernt.', '.alert-success');
        $I->seeInCurrentUrl('filter=site');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('application/pdf', $config['plugins']['admin']['contentTypes'] ?? []);
        Assert::assertArrayNotHasKey('text/html', $config['plugins']['admin']['contentTypes'] ?? []);
    }

    public function testPageKeepsUnmanagedContentTypeValue(AcceptanceTester $I): void
    {
        /** @var Web $I */
        file_put_contents(
            $this->pagePath,
            "---\ntitle: Legacy content type\ncontent_type: text/calendar\n---\nLegacy content\n",
        );
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('form.admin-form select[name="data[content_type]"]');
        $I->seeElement('select[name="data[content_type]"] option[value="text/calendar"][selected]');

        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
            'filename' => self::PAGE,
            'data[title]' => 'Legacy content type',
            'data[content_type]' => 'text/calendar',
            'segments[default][content]' => "Legacy content\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde gespeichert.', '.alert-success');
        [$yaml] = FlatFilePagePersistence::parseFileContent((string)file_get_contents($this->pagePath));
        Assert::assertSame('text/calendar', Yaml::parse($yaml)['content_type'] ?? null);
    }

    public function testUsersManagement(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/users');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Benutzer', 'h1.visually-hidden');
        $I->see('Benutzer', '.admin-title-breadcrumb [aria-current="page"]');
        $I->seeElement('.admin-menu a.is-active');
        $I->seeElement('.navbar-footer .avatar-sm');
        $I->see('AD', '.navbar-footer .avatar-sm');
        $I->dontSeeElement('.navbar-footer a[href*="/admin/users"]');
        $I->dontSeeElement('.admin-users-table th.w-1');
        $I->seeElement('.admin-users-table .admin-table-label svg.admin-icon');
        $I->see('admin', '.admin-users-table code');
        $I->seeElement('.admin-users-table .avatar');
        $I->see('AD', '.admin-users-table .avatar');
        $I->seeElement('a[href*="users/new"]');
        $I->see('Rolle', 'th');
        $I->see('Admin', '.admin-users-table');
        $I->dontSeeElement('.admin-users-table .badge');

        $I->amOnPage('/index.php/admin/users/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Benutzer hinzufügen', 'h1.visually-hidden');
        $I->see('Benutzer hinzufügen', '.admin-title-breadcrumb [aria-current="page"]');
        $I->seeElement('.admin-title-breadcrumb a[href*="/admin/users"]');
        $I->seeElement('form.admin-form input[name="_csrf"]');
        $I->seeElement('form.admin-form select[name="role"] option[value="admin"]');
        $I->seeElement('form.admin-form select[name="role"] option[value="editor"][selected]');
        $I->dontSeeElement('form.admin-form input[name="user"][readonly]');
        $I->submitForm('form.admin-form', [
            'user' => 'acceptance_user',
            'language' => 'en',
            'password' => 'secret',
            'confirmPassword' => 'secret',
            'firstName' => 'Ada',
            'lastName' => 'Lovelace',
            'avatar' => 'avatars/ada.png',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Benutzer wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        $created = $config['plugins']['admin']['users']['acceptance_user'] ?? null;
        Assert::assertIsArray($created);
        Assert::assertSame('en', $created['language'] ?? null);
        Assert::assertSame('Ada', $created['firstName'] ?? null);
        Assert::assertSame('Lovelace', $created['lastName'] ?? null);
        Assert::assertSame('avatars/ada.png', $created['avatar'] ?? null);
        Assert::assertSame('editor', $created['role'] ?? null);
        Assert::assertTrue(password_verify('secret', (string)($created['password'] ?? '')));

        $I->amOnPage('/index.php/admin/users');
        $I->see('acceptance_user', '.admin-users-table code');
        $I->see('Ada Lovelace', '.admin-users-table');
        $I->see('English', '.admin-users-table');
        $I->seeElement('.admin-users-table .avatar[style*="avatars/ada.png"]');

        $I->amOnPage('/index.php/admin/users/edit?user=acceptance_user');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Benutzer bearbeiten', 'h1.visually-hidden');
        $I->see('Benutzer bearbeiten', '.admin-title-breadcrumb [aria-current="page"]');
        $I->seeElement('form.admin-form input[name="user"][readonly].admin-readonly[aria-readonly="true"]');
        $I->see('Der Benutzername kann nach dem Anlegen nicht geändert werden.', '.admin-hint');
        $I->seeInField('input[name="user"]', 'acceptance_user');
        $I->seeInField('input[name="firstName"]', 'Ada');
        $I->seeInField('input[name="lastName"]', 'Lovelace');
        $I->seeInField('input[name="avatar"]', 'avatars/ada.png');
        $I->submitForm('form.admin-form', [
            'user' => 'acceptance_user',
            'language' => 'fr',
            'password' => '',
            'confirmPassword' => '',
            'firstName' => 'Grace',
            'lastName' => 'Hopper',
            'avatar' => 'https://example.org/grace.png',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Benutzer wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        $updated = $config['plugins']['admin']['users']['acceptance_user'] ?? [];
        Assert::assertSame('fr', $updated['language'] ?? null);
        Assert::assertSame('Grace', $updated['firstName'] ?? null);
        Assert::assertSame('Hopper', $updated['lastName'] ?? null);
        Assert::assertSame('https://example.org/grace.png', $updated['avatar'] ?? null);
        Assert::assertSame($created['password'], $updated['password'] ?? null);

        $I->amOnPage('/index.php/admin/users');
        $I->see('Grace Hopper', '.admin-users-table');
        $I->seeElement('.admin-users-table .avatar[style*="https://example.org/grace.png"]');

        $I->amOnPage('/index.php/admin/users/new');
        $I->submitForm('form.admin-form', [
            'user' => 'Bad Name',
            'language' => 'de',
            'password' => 'secret',
            'confirmPassword' => 'secret',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ungültiger Benutzername.', '.admin-field-error');

        $I->amOnPage('/index.php/admin/users/new');
        $I->submitForm('form.admin-form', [
            'user' => 'admin',
            'language' => 'de',
            'password' => 'secret',
            'confirmPassword' => 'secret',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ein Benutzer mit diesem Namen existiert bereits.', '.admin-field-error');

        $token = $I->grabValueFrom('form.admin-form input[name="_csrf"]');
        $I->sendAjaxPostRequest('/index.php/admin/users/new', [
            '_csrf' => $token,
            'user' => 'other_user',
            'language' => 'es',
            'password' => 'secret',
            'confirmPassword' => 'secret',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeInSource('Diese Sprache wird nicht unterstützt.');

        $I->sendAjaxPostRequest('/index.php/admin/users/new', [
            'user' => 'other_user',
            'language' => 'de',
            'password' => 'secret',
            'confirmPassword' => 'secret',
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);

        $I->amOnPage('/index.php/admin/users/new');
        $I->submitForm('form.admin-form', [
            'user' => 'avatar_user',
            'language' => 'de',
            'password' => 'secret',
            'confirmPassword' => 'secret',
            'avatar' => 'x);background:red',
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Ungültiger Avatar-Pfad.', '.admin-field-error');

        $I->amOnPage('/index.php/admin/users/edit?user=missing_user');
        $I->seeResponseCodeIs(HttpCode::NOT_FOUND);

        $I->amOnPage('/index.php/admin/users');
        $I->submitForm($this->deleteForm('admin', 'user'), []);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->see('Der angemeldete Benutzer kann nicht gelöscht werden.', '.admin-error-message');

        $I->amOnPage('/index.php/admin/users');
        $I->submitForm($this->deleteForm('acceptance_user', 'user'), []);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Benutzer wurde entfernt.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertArrayNotHasKey('acceptance_user', $config['plugins']['admin']['users']);
    }

    public function testUserLanguageIsAppliedOnLogin(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/users/new');
        $I->submitForm('form.admin-form', [
            'user' => 'language_user',
            'language' => 'en',
            'password' => 'secret',
            'confirmPassword' => 'secret',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Benutzer wurde gespeichert.', '.alert-success');

        $I->submitForm('form.admin-logout', []);
        $I->amOnPage('/index.php/admin/login');
        $I->submitForm('form.admin-form', [
            'username' => 'language_user',
            'password' => 'secret',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Logged in.', '.alert-success');
        $I->seeElement('html[lang="en"]');
        $I->see('Pages', '.admin-menu .nav-link-title');

        $I->submitForm('form.admin-logout', []);
        $this->login($I);
    }

    public function testEditorRoleCanManageContentButNotDesign(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $this->login($I);
        $I->amOnPage('/index.php/admin/users/new');
        $I->submitForm('form.admin-form', [
            'user' => 'role_editor',
            'role' => 'editor',
            'language' => 'de',
            'password' => 'secret',
            'confirmPassword' => 'secret',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Benutzer wurde gespeichert.', '.alert-success');
        $config = $this->siteConfig();
        Assert::assertSame('editor', $config['plugins']['admin']['users']['role_editor']['role'] ?? null);

        $I->amOnPage('/index.php/admin/users');
        $I->see('Editor', '.admin-users-table');
        $I->see('Admin', '.admin-users-table');
        $I->submitForm('form.admin-logout', []);

        $this->login($I, 'role_editor');
        $I->amOnPage('/index.php/admin/');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seiten', '.admin-menu .nav-link-title');
        $I->see('Daten', '.admin-menu .nav-link-title');
        $I->see('Medien', '.admin-menu .nav-link-title');
        foreach (['pagefields', 'fieldtypes', 'layouts', 'pagetypes', 'contenttypes', 'dataschemas', 'users', 'tools'] as $area) {
            $I->dontSeeElement('.admin-menu a[href*="/admin/' . $area . '"]');
            $I->amOnPage('/index.php/admin/' . $area);
            $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
            $I->see('Kein Zugriff auf diesen Bereich.', '.admin-error-message');
        }
        $I->amOnPage('/index.php/admin/');
        $I->dontSeeElement('.admin-cache-quick');
        $I->dontSeeElement('.admin-system-card');

        foreach (['dataschemas/new', 'dataschemas/edit?name=menu', 'dataschemas/delete'] as $route) {
            $I->amOnPage('/index.php/admin/' . $route);
            $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        }
        $I->amOnPage('/index.php/admin/data');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeElement('a[href*="/admin/data/create_file"]');
        $I->dontSeeElement('.admin-orphan-table');

        $I->amOnPage('/index.php/admin/pages/new');
        $I->submitForm('form.admin-form', [
            'data[title]' => 'Editor page',
            'data[layout]' => 'default',
            'data[type]' => 'page',
            'filename' => self::PAGE,
            'parent' => '',
            'segments[default][content]' => "Editor content\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde erstellt.', '.alert-success');
        Assert::assertFileExists($this->pagePath);

        file_put_contents($this->dataPath, "---\n- title: Editor\n  enabled: false\n  tags: [one]\n  params: [{name: old, value: '0'}]\n  format: raw\n  radios: a\n  choices: [a]\n  extra: {n: 1}\n");
        $I->amOnPage('/index.php/admin/data/edit?name=' . self::DATA);
        $I->seeResponseCodeIs(HttpCode::OK);
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'name' => self::DATA,
            'records[0][title]' => 'Edited by editor',
            'records[0][enabled]' => '1',
            'records[0][tags][]' => 'changed',
            'records[0][params][0][name]' => 'a',
            'records[0][params][0][value]' => '1',
            'records[0][format]' => 'markdown',
            'records[0][radios]' => 'b',
            'records[0][choices][]' => 'b',
            'records[0][extra]' => '{n: 2}',
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Datendatei wurde gespeichert.', '.alert-success');
        $records = Yaml::parse((string)file_get_contents($this->dataPath));
        Assert::assertSame('Edited by editor', $records[0]['title'] ?? null);

        $I->amOnPage('/index.php/admin/pages?view=flat');
        $I->submitForm($this->deleteForm('@page/' . self::PAGE, 'id'), [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seite wurde in den Papierkorb verschoben.', '.alert-success');
        Assert::assertFileDoesNotExist($this->pagePath);

        // Editors can restore the entry from the trash, but cannot purge it.
        $I->amOnPage('/index.php/admin/trash');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see(self::PAGE);
        $I->seeElement('.admin-trash-restore');
        $I->dontSeeElement('.admin-trash-purge-all');
        $I->dontSeeElement('.admin-trash-table form.admin-delete');
        $trashForm = '//form[contains(concat(" ", normalize-space(@class), " "), " admin-trash-restore ")]';
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm($trashForm, ['_csrf' => $token]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Eintrag wurde wiederhergestellt.', '.alert-success');
        Assert::assertFileExists($this->pagePath);
    }

    public function testTrashRestoreRequiresDeletePermission(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $config = $this->siteConfig();
        $roles = $config['plugins']['admin']['roles'] ?? [];
        $roles['author'] = [
            'label' => 'Author',
            'permissions' => ['pages.view', 'pages.update', 'trash.view', 'trash.update'],
        ];
        $users = $config['plugins']['admin']['users'] ?? [];
        $users['author_user'] = [
            'password' => password_hash('secret', PASSWORD_BCRYPT),
            'language' => 'de',
            'role' => 'author',
        ];
        unset($config['plugins']['admin']['roles'], $config['plugins']['admin']['users']);
        file_put_contents($this->configPath, '<?php return ' . var_export($config, true) . ';');
        $this->writeRoles($roles);
        $this->writeUsers($users);

        file_put_contents($this->pagePath, "---\ntitle: Restore guard\nlayout: default\n---\nGuarded\n");
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages?view=flat');
        $token = $I->grabValueFrom($this->deleteForm('@page/' . self::PAGE, 'id') . '//input[@name="_csrf"]');
        $I->submitForm($this->deleteForm('@page/' . self::PAGE, 'id'), [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFileDoesNotExist($this->pagePath);

        $I->amOnPage('/index.php/admin/trash');
        $trashId = $I->grabValueFrom(
            '//form[contains(concat(" ", normalize-space(@class), " "), " admin-trash-restore ")]//input[@name="id"]',
        );
        $I->submitForm('form.admin-logout', []);

        // The author may edit pages but not delete them, so the trashed page
        // is neither listed for restore nor restorable via a crafted POST.
        $this->login($I, 'author_user');
        $I->amOnPage('/index.php/admin/trash');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Der Papierkorb ist leer.');
        $I->dontSeeElement('.admin-trash-restore');
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->sendAjaxPostRequest('/index.php/admin/trash/restore', [
            '_csrf' => $token,
            'id' => $trashId,
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        Assert::assertFileDoesNotExist($this->pagePath);
    }

    public function testConfiguredRoleControlsAccess(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $config = $this->siteConfig();
        $roles = $config['plugins']['admin']['roles'] ?? [];
        $roles['reader'] = [
            'label' => 'Reader',
            'permissions' => ['pages.view'],
        ];
        $users = $config['plugins']['admin']['users'] ?? [];
        $users['reader_user'] = [
            'password' => password_hash('secret', PASSWORD_BCRYPT),
            'language' => 'de',
            'role' => 'reader',
        ];
        unset($config['plugins']['admin']['roles'], $config['plugins']['admin']['users']);
        file_put_contents($this->configPath, '<?php return ' . var_export($config, true) . ';');
        $this->writeRoles($roles);
        $this->writeUsers($users);

        $this->login($I, 'reader_user');
        $I->amOnPage('/index.php/admin/pages');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Seiten', '.admin-menu .nav-link-title');
        foreach (['pagefields', 'users', 'tools'] as $area) {
            $I->dontSeeElement('.admin-menu a[href*="/admin/' . $area . '"]');
            $I->amOnPage('/index.php/admin/' . $area);
            $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        }
    }

    public function testReadOnlyAccountCanOpenFormsButCannotSave(AcceptanceTester $I): void
    {
        /** @var Web $I */
        $config = $this->siteConfig();
        $users = $config['plugins']['admin']['users'] ?? [];
        $users['demo_user'] = [
            'password' => password_hash('secret', PASSWORD_BCRYPT),
            'language' => 'de',
            'role' => 'admin',
            'readOnly' => true,
        ];
        unset($config['plugins']['admin']['users']);
        file_put_contents($this->configPath, '<?php return ' . var_export($config, true) . ';');
        $this->writeUsers($users);
        file_put_contents($this->pagePath, "---\ntitle: Original title\nlayout: default\n---\nOriginal content\n");

        $this->login($I, 'demo_user');

        // Every form the role permits opens (GET) - including create/edit.
        $I->amOnPage('/index.php/admin/pages/new');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->amOnPage('/index.php/admin/pages/edit?id=' . urlencode('@page/' . self::PAGE));
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->seeInField('input[name="data[title]"]', 'Original title');
        $I->see('Das Speichern ist deaktiviert');

        // The effectively writing request (POST) is rejected and the
        // page file stays untouched.
        $token = $I->grabValueFrom('input[name="_csrf"]');
        $I->submitForm('form.admin-form', [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
            'filename' => self::PAGE,
            'parent' => '',
            'data[title]' => 'Changed title',
            'data[layout]' => 'default',
            'data[type]' => 'page',
            'segments[default][content]' => "Changed content\n",
        ]);
        $I->seeResponseCodeIs(HttpCode::FORBIDDEN);
        $I->see('Das Speichern ist deaktiviert');
        Assert::assertStringContainsString('Original title', (string)file_get_contents($this->pagePath));
        Assert::assertStringNotContainsString('Changed title', (string)file_get_contents($this->pagePath));

        // Even the automatic expiry purge that runs when the (GET) trash
        // list is viewed must not delete anything for a read-only account.
        $I->amOnPage('/index.php/admin/pages');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-logout', []);
        $this->login($I);
        $I->amOnPage('/index.php/admin/pages?view=flat');
        $token = $I->grabValueFrom($this->deleteForm('@page/' . self::PAGE, 'id') . '//input[@name="_csrf"]');
        $I->submitForm($this->deleteForm('@page/' . self::PAGE, 'id'), [
            '_csrf' => $token,
            'id' => '@page/' . self::PAGE,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFileDoesNotExist($this->pagePath);

        $metaFiles = glob(codecept_data_dir() . '/site/runtime/admin-trash/*/meta.json') ?: [];
        Assert::assertCount(1, $metaFiles);
        $meta = json_decode((string)file_get_contents($metaFiles[0]), true);
        $meta['deletedAt'] = date('c', time() - 31 * 86400);
        file_put_contents($metaFiles[0], json_encode($meta));

        $I->submitForm('form.admin-logout', []);
        $this->login($I, 'demo_user');
        $I->amOnPage('/index.php/admin/trash');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFileExists($metaFiles[0]);

        // A writable account can still purge expired entries - explicitly
        // via POST, not as a side effect of viewing the list above.
        $I->submitForm('form.admin-logout', []);
        $this->login($I);
        $I->amOnPage('/index.php/admin/trash');
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFileExists($metaFiles[0]);
        $token = $I->grabValueFrom('//form[contains(concat(" ", normalize-space(@class), " "), " admin-trash-purge-expired ")]//input[@name="_csrf"]');
        $I->submitForm('//form[contains(concat(" ", normalize-space(@class), " "), " admin-trash-purge-expired ")]', ['_csrf' => $token]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('1 abgelaufene Einträge wurden endgültig gelöscht.', '.alert-success');
        Assert::assertFileDoesNotExist($metaFiles[0]);
    }

    private function login(AcceptanceTester $I, string $username = 'admin', string $password = 'secret'): void
    {
        /** @var Web $I */
        $I->amOnPage('/index.php/admin/login');
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->submitForm('form.admin-form', [
            'username' => $username,
            'password' => $password,
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $I->see('Anmeldung erfolgreich.', '.alert-success');
    }

    private function reformatForm(string $name): string
    {
        return '//form[contains(concat(" ", normalize-space(@class), " "), " admin-reformat ")'
            . ' and ./input[@name="name" and @value="' . $name . '"]]';
    }

    private function deleteForm(string $name, string $field = 'name'): string
    {
        return '//form[contains(concat(" ", normalize-space(@class), " "), " admin-delete ")'
            . ' and ./input[@name="' . $field . '" and @value="' . $name . '"]]';
    }

    private function clipboardForm(string $mode, string $name): string
    {
        return '//form[contains(concat(" ", normalize-space(@class), " "), " admin-clipboard-action ")'
            . ' and ./input[@name="mode" and @value="' . $mode . '"]'
            . ' and ./input[@name="name" and @value="' . $name . '"]]';
    }

    private function restoreConfig(): void
    {
        if (isset($this->configBackup) && $this->configBackup !== '') {
            file_put_contents($this->configPath, $this->configBackup);
        }
        $this->restoreConfigData();
    }

    private function dataSchemaService(): DataSchemaService
    {
        $alias = new Alias(['@site' => $this->sitePath]);
        return new DataSchemaService($alias, [], new TrashService($alias));
    }

    /** Assembled site config: slim main.php with JSON sections applied. */
    private function siteConfig(): array
    {
        $config = require $this->configPath;
        return (new SiteConfigDataLoader($this->sitePath, null, true))->apply($config);
    }

    /** Snapshots the tracked JSON config data files of the fixture site. */
    private function captureConfigData(): void
    {
        $this->configDataBackup = [];
        $dir = $this->sitePath . '/config/data';
        if (!is_dir($dir)) {
            return;
        }
        $collect = function (string $path) use (&$collect, $dir): void {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $full = $path . '/' . $entry;
                if (is_dir($full) && !is_link($full)) {
                    $collect($full);
                } elseif (is_file($full)) {
                    $this->configDataBackup[substr($full, strlen($dir) + 1)] = (string)file_get_contents($full);
                }
            }
        };
        $collect($dir);
    }

    /** Restores the snapshotted JSON config data (removes test writes). */
    private function restoreConfigData(): void
    {
        $dir = ($this->sitePath ?? '') . '/config/data';
        if ($dir !== '/config/data' && is_dir($dir)) {
            $remove = function (string $path) use (&$remove): void {
                foreach (scandir($path) ?: [] as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $full = $path . '/' . $entry;
                    if (is_dir($full) && !is_link($full)) {
                        $remove($full);
                    } elseif (is_file($full)) {
                        unlink($full);
                    }
                }
                rmdir($path);
            };
            $remove($dir);
        }
        foreach ($this->configDataBackup as $relative => $content) {
            $path = $dir . '/' . $relative;
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }
            file_put_contents($path, $content);
        }
        SiteConfigDataLoader::invalidateCacheFor($this->sitePath ?? '');
    }

    /** @param array<string, mixed> $users */
    private function writeUsers(array $users): void
    {
        $dir = $this->sitePath . '/config/data';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($dir . '/users.json', JsonConfigFile::encode($users, true));
        SiteConfigDataLoader::invalidateCacheFor($this->sitePath);
    }

    /** @param array<string, mixed> $roles */
    private function writeRoles(array $roles): void
    {
        $dir = $this->sitePath . '/config/data';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($dir . '/roles.json', JsonConfigFile::encode($roles, true));
        SiteConfigDataLoader::invalidateCacheFor($this->sitePath);
    }

    /**
     * Login failures are throttled persistently per user name and IP
     * (site/runtime/admin-login-throttle/attempts.json). Without a reset,
     * failed attempts accumulate across tests and runs in the shared
     * test workspace until the IP lockout (30 attempts) trips mid-suite
     * and every following login fails.
     */
    private function resetThrottles(): void
    {
        foreach ([
            '/site/runtime/admin-login-throttle/attempts.json',
            '/site/runtime/admin-password-reset/tokens.json',
        ] as $file) {
            $path = codecept_data_dir() . $file;
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function cleanup(): void
    {
        foreach ([
            $this->pagePath ?? '',
            $this->dataPath ?? '',
            $this->schemaDataPath ?? '',
            ($this->schemaDataPath ?? '') !== '' ? dirname($this->schemaDataPath) . '/admin-schema.json' : '',
            $this->orphanDataPath ?? '',
            ($this->orphanDataPath ?? '') !== '' ? dirname($this->orphanDataPath) . '/orphan.json' : '',
            ($this->dataPath ?? '') !== '' ? dirname($this->dataPath) . '/admin-renamed.yml' : '',
            ($this->dataPath ?? '') !== '' ? dirname($this->dataPath) . '/admin-acceptance.json' : '',
            $this->uploadPath ?? '',
            $this->twigCachePath ?? '',
            $this->parentPath ?? '',
            $this->childPath ?? '',
            $this->movedPath ?? '',
            ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/' . self::SPECIAL_PAGE : '',
            ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/' . self::TEXT_PAGE : '',
            ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/' . self::DUPLICATE_A : '',
            ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/' . self::DUPLICATE_B : '',
            ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/' . self::DRAFT_PAGE : '',
            ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/' . self::SCHEDULED_PAGE : '',
            ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/' . self::EXPIRED_PAGE : '',
            ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/' . self::INVALID_PAGE : '',
            ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/admin-search/index.md' : '',
            ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/admin-search/child.md' : '',
        ] as $file) {
            if ($file !== '' && is_file($file)) {
                unlink($file);
            }
        }
        $folder = ($this->mediaDir ?? '') . '/' . self::FOLDER;
        if (is_dir($folder)) {
            foreach (glob($folder . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($folder);
        }
        $searchFolder = ($this->pagePath ?? '') !== '' ? dirname($this->pagePath) . '/admin-search' : '';
        if ($searchFolder !== '' && is_dir($searchFolder)) {
            rmdir($searchFolder);
        }
        $pages = $this->pageFolder ?? '';
        if (is_dir($pages)) {
            foreach (glob($pages . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($pages);
        }
        $runtime = isset($this->pagePath) ? dirname(dirname($this->pagePath)) . '/runtime' : '';
        if ($runtime !== '') {
            $this->removeDirectoryTree($runtime . '/admin-trash');
            if (!is_dir($runtime . '/admin-trash') && !@mkdir($runtime . '/admin-trash', 0755, true) && !is_dir($runtime . '/admin-trash')) {
                // Runtime directory is not writable; nothing to clean up.
            } else {
                file_put_contents($runtime . '/admin-trash/.gitignore', "*\n!.gitignore\n");
            }
            $this->removeDirectoryTree($runtime . '/admin-backups/pages/' . self::PAGE);
        }
    }

    private function removeDirectoryTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectoryTree($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
