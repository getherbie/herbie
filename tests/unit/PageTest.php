<?php

namespace herbie\tests\unit;

use Ausi\SlugGenerator\SlugGenerator;
use BadMethodCallException;
use Codeception\Test\Unit;
use DateTimeImmutable;
use DateTimeZone;
use herbie\Alias;
use herbie\Cache;
use herbie\Finder;
use herbie\FlatFilePagePersistence;
use herbie\FlatFilePageRepository;
use herbie\NullCache;
use herbie\Page;
use herbie\PageFactory;
use InvalidArgumentException;
use LogicException;

use function herbie\date_format;

final class PageTest extends Unit
{
    protected FlatFilePageRepository $repository;

    public function testAuthors(): void
    {
        $page = new Page([], null, new SlugGenerator());
        $this->assertFalse($page->hasAuthor('None Existing'));
        $this->assertEquals('', $page->getAuthor('None Existing'));

        $page->setAuthor(' Jaco Pastorius ');
        $page->setAuthor("\n\nJames Jamerson\t\n\r");
        $this->assertTrue($page->hasAuthor('Jaco Pastorius'));
        $this->assertTrue($page->hasAuthor('James Jamerson'));
        $this->assertEquals('Jaco Pastorius', $page->getAuthor('Jaco Pastorius'));
        $this->assertEquals('James Jamerson', $page->getAuthor('James Jamerson'));

        $page->setAuthors(['Carol Kaye', 'Mark King']);
        $this->assertTrue($page->hasAuthor('Carol Kaye'));
        $this->assertTrue($page->hasAuthor('Mark King'));

    }

    public function testCached(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals(true, $page->getCached());
        // setter/getter
        $page->setCached(false);
        $this->assertFalse($page->getCached());
        $this->assertFalse(!isset($page->cached));
        // magic setter/getter
        $page->cached = true;
        $this->assertTrue($page->cached);
        $this->assertTrue(isset($page->cached));
    }

    // ---------------------------------------------------------
    // Tests for...
    // ---------------------------------------------------------
    // string[] $authors

    public function testCacheId(): void
    {
        // default value
        $page = new Page();
        $this->assertTrue(isset($page->cacheId));
        $this->assertEquals('page-', $page->cacheId);
        $page['id'] = 'path-to-page';
        $this->assertEquals('page-path-to-page', $page->cacheId);
        $page['cacheId'] = 'some-value'; // read-only
        $this->assertEquals('page-path-to-page', $page->cacheId); // still same value as before
    }

    // bool $cached

    public function testCategories(): void
    {
        $page = new Page([], null, new SlugGenerator());
        $this->assertFalse($page->hasCategory('None Existing Category'));
        $this->assertEquals('', $page->getCategory('None Existing Category'));

        $page->setCategory('Cool Jazz');
        $page->setCategory('Modern Jazz');
        $this->assertTrue($page->hasCategory('Cool Jazz'));
        $this->assertTrue($page->hasCategory('Modern Jazz'));
        $this->assertEquals('Cool Jazz', $page->getCategory('Cool Jazz'));
        $this->assertEquals('Modern Jazz', $page->getCategory('Modern Jazz'));

        $page->setCategories(['New-Orleans-Jazz', 'Soul-Jazz']);
        $this->assertTrue($page->hasCategory('New-Orleans-Jazz'));
        $this->assertTrue($page->hasCategory('Soul-Jazz'));

    }

    public function testContentType(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('text/html', $page->getContentType());
        // setter/getter
        $page->setContentType(" application/json \t"); // with whitespace
        $this->assertEquals('application/json', $page->getContentType());
        // magic setter/getter
        $page->content_type = "\n application/xml "; // with whitespace
        $this->assertEquals('application/xml', $page->content_type);
    }

    // string[] $categories

    public function testCreated(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('', $page->getCreated());
        // setter/getter
        $page->setCreated("2022-11-22"); // with whitespace
        $this->assertEquals('2022-11-22T00:00:00+00:00', $page->getCreated());
        // magic setter/getter
        $page->created = "2022-10-20"; // with whitespace
        $this->assertEquals('2022-10-20T00:00:00+00:00', $page->created);
        // rest is tested in dateTest
    }

    // string $content_type

    public function testDate(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('', $page->getDate());
        // invalid date
        $page->setDate('invalid date');
        $this->assertEquals('', $page->getDate());
        $page->setDate(true);
        $this->assertEquals('', $page->getDate());
        $page->setDate(42.273424);
        $this->assertEquals('', $page->getDate());
        // setter/getter
        $page->setDate(" 2022-11-22 \t"); // with whitespace
        $this->assertEquals('2022-11-22T00:00:00+00:00', $page->getDate());
        // magic setter/getter
        $page->date = "\n 1667640550 "; // with whitespace
        $this->assertEquals('2022-11-05T09:29:10+00:00', $page->date);
        $page->date = 1667330550; // as integer
        $this->assertEquals('2022-11-01T19:22:30+00:00', $page->date);
    }

    // string $created

    public function testExcert(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('', $page->getExcerpt());
        // setter/getter
        $page->setExcerpt(" This is an excerpt. \t"); // with whitespace
        $this->assertEquals('This is an excerpt.', $page->getExcerpt());
        // magic setter/getter
        $page->excerpt = "\n This is another excerpt. "; // with whitespace
        $this->assertEquals('This is another excerpt.', $page->excerpt);
    }

    // array<int|string, mixed> $customData
    // string $date

    public function testFormat(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('raw', $page->getFormat());
        // setter/getter
        $page->setFormat(" md \t"); // with whitespace
        $this->assertEquals('markdown', $page->getFormat());
        $page->setFormat("\n markdown "); // with whitespace
        $this->assertEquals('markdown', $page->getFormat());
        // magic setter/getter
        $page->format = 'textile';
        $this->assertEquals('textile', $page->format);
        $page->format = 'rst';
        $this->assertEquals('rst', $page->format);
        $page->format = 'raw';
        $this->assertEquals('raw', $page->format);
        $page->format = 'not-existin-format';
        $this->assertEquals('raw', $page->format);
    }

    // string $excerpt

    public function testHidden(): void
    {
        // default value
        $page = new Page();
        $this->assertFalse($page->getHidden());
        // setter/getter
        $page->setHidden(true);
        $this->assertTrue($page->getHidden());
        $this->assertTrue(isset($page->hidden));
        // magic setter/getter
        $page->hidden = false;
        $this->assertFalse($page->hidden);
        $this->assertFalse(!isset($page->hidden));
    }

    // string $format

    public function testKeepExtension(): void
    {
        // default value
        $page = new Page();
        $this->assertFalse($page->getKeepExtension());
        // setter/getter
        $page->setKeepExtension(true);
        $this->assertTrue($page->getKeepExtension());
        $this->assertTrue(isset($page->keep_extension));
        // magic setter/getter
        $page->keep_extension = false;
        $this->assertFalse($page->keep_extension);
        $this->assertFalse(!isset($page->keep_extension));
    }

    // bool $hidden

    public function testLayout(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('default', $page->getLayout());
        // setter/getter
        $page->setLayout(" main \t"); // with whitespace
        $this->assertEquals('main', $page->getLayout());
        // magic setter/getter
        $page->layout = "\n default  "; // with whitespace
        $this->assertEquals('default', $page->layout);
    }

    // bool $keep_extension

    public function testMenuTitle(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('', $page->getMenuTitle());
        // if title set but menuTitle not
        $page->setTitle('My title');
        $this->assertEquals('My title', $page->getMenuTitle());
        // setter/getter
        $page->setMenuTitle(" Title \t"); // with whitespace
        $this->assertEquals('Title', $page->getMenuTitle());
        // magic setter/getter
        $page->menu_title = "\n New Title "; // with whitespace
        $this->assertEquals('New Title', $page->menu_title);
    }

    // string $layout

    public function testModified(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('', $page->getModified());
        // setter/getter
        $page->setModified("2022-11-22"); // with whitespace
        $this->assertEquals('2022-11-22T00:00:00+00:00', $page->getModified());
        // magic setter/getter
        $page->modified = "2022-10-20"; // with whitespace
        $this->assertEquals('2022-10-20T00:00:00+00:00', $page->modified);
        // rest is tested in dateTest
    }

    // string $menu_title

    public function testPath(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('', $page->getPath());
        // setter/getter
        $page->setPath(" path/to/this \t"); // with whitespace
        $this->assertEquals('path/to/this', $page->getPath());
        // magic setter/getter
        $page->path = "\n path/to/that "; // with whitespace
        $this->assertEquals('path/to/that', $page->path);
    }

    // string $modified

    public function testRedirect(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals([], $page->getRedirect());
        // setter/getter
        $page->setRedirect(" redirect/to/page \t"); // with whitespace
        $this->assertEquals(['redirect/to/page', 302], $page->getRedirect());
        // magic setter/getter
        $page->redirect = ['redirect/to/another/page', 308];
        $this->assertEquals(['redirect/to/another/page', 308], $page->redirect);
        // invalid values with exceptions
        $invalidValues = [
            [42, 'Redirect must be a string or an array{string,int}.'],
            [true, 'Redirect must be a string or an array{string,int}.'],
            ['', 'Redirect must be a non-empty string.'],
            [[], 'Redirect must be a non-empty array.'],
            [['one-entry'], 'Redirect array must be an array{string,int}.'],
            [['/foo', 'no-integer'], 'Redirect array[1] must be a integer.'],
            [[false, 301], 'Redirect array[0] must be a string.'],
            [['', 300], 'Redirect array[0] must be a non-empty string.'],
            [['/foo', 299], 'Redirect array[1] must be a status code between 300 and 308.'],
            [['/bar', 309], 'Redirect array[1] must be a status code between 300 and 308.'],
        ];
        foreach ($invalidValues as $value) {
            try {
                $page->setRedirect($value[0]);
                $this->fail('Testing ' . json_encode($value[0]) . ' should throw an InvalidArgumentException.');
            } catch (InvalidArgumentException $e) {
                $message = 'Testing ' . json_encode($value[0]);
                $this->assertEquals($value[1], $e->getMessage(), $message);
            }
        }
        // boundary status codes are accepted, array values are trimmed
        $page->setRedirect(['/foo', 300]);
        $this->assertEquals(['/foo', 300], $page->getRedirect());
        $page->setRedirect([' /bar ', 301]);
        $this->assertEquals(['/bar', 301], $page->getRedirect());
    }

    // string $path

    public function testRoute(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('', $page->getRoute());
        // setter/getter
        $page->setRoute(" route/to/this \t"); // with whitespace
        $this->assertEquals('route/to/this', $page->getRoute());
        // magic setter/getter
        $page->route = "\n route/to/that "; // with whitespace
        $this->assertEquals('route/to/that', $page->route);
    }

    // array<void>|array{status: int, url: string} $redirect

    public function testSetStatusNormalizesWhitespaceAndCase(): void
    {
        $page = new Page();

        $page->setStatus(' Draft ');
        $this->assertSame('draft', $page->getStatus());

        $page->setStatus('DRAFT');
        $this->assertSame('draft', $page->getStatus());
    }

    public function testSettersTrimWhitespace(): void
    {
        $page = new Page();

        $page->setId(' page-id ');
        $this->assertSame('page-id', $page->getId());

        $page->setParentId(' parent-id ');
        $this->assertSame('parent-id', $page->getParentId());

        $page->setParentRoute(' parent/route ');
        $this->assertSame('parent/route', $page->getParentRoute());

        $page->setTag(' Tag ');
        $this->assertSame(['Tag'], $page->getTags());

        $page->setCategory(' Category ');
        $this->assertSame(['Category'], $page->getCategories());
    }

    public function testTags(): void
    {
        $page = new Page([], null, new SlugGenerator());
        $this->assertFalse($page->hasTag('None Existing Tag'));
        $this->assertEquals('', $page->getTag('None Existing Tag'));

        $page->setTag('Calypso');
        $page->setTag('Son Cubano');
        $this->assertTrue($page->hasTag('Calypso'));
        $this->assertTrue($page->hasTag('Son Cubano'));
        $this->assertEquals('Calypso', $page->getTag('Calypso'));
        $this->assertEquals('Son Cubano', $page->getTag('Son Cubano'));

        $page->setTags(['Merengue', 'Salsa']);
        $this->assertTrue($page->hasTag('Merengue'));
        $this->assertTrue($page->hasTag('Salsa'));

    }

    // string $route

    public function testTitle(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('', $page->getTitle());
        // setter/getter
        $page->setTitle(" Title \t"); // with whitespace
        $this->assertEquals('Title', $page->getTitle());
        // magic setter/getter
        $page->title = "\n New Title "; // with whitespace
        $this->assertEquals('New Title', $page->title);
    }

    // string[] $tags

    public function testTwig(): void
    {
        // default value
        $page = new Page();
        $this->assertTrue($page->getTwig());
        // setter/getter
        $page->setTwig(false);
        $this->assertFalse($page->getTwig());
        $this->assertFalse(!isset($page->twig));
        // magic setter/getter
        $page->twig = true;
        $this->assertTrue($page->twig);
        $this->assertTrue(isset($page->twig));
    }

    // string $title

    public function testType(): void
    {
        // default value
        $page = new Page();
        $this->assertEquals('page', $page->getType());
        // setter/getter
        $page->setType(" news \t"); // with whitespace
        $this->assertEquals('news', $page->getType());
        // magic setter/getter
        $page->type = "\n blog "; // with whitespace
        $this->assertEquals('blog', $page->type);
    }

    // bool $twig

    public function testToString(): void
    {
        $page = new Page();
        $this->assertEquals('', (string)$page);
        $page->title = 'Title';
        $this->assertEquals('Title', (string)$page);
    }

    // string $type

    public function testToArray(): void
    {
        $data = [
            // member data
            'authors' => [],
            'cached' => true,
            'categories' => [],
            'content_type' => 'text/html',
            'created' => '',
            'date' => '',
            'excerpt' => '',
            'format' => 'raw',
            'hidden' => false,
            'id' => '@page/index.md',
            'keep_extension' => false,
            'layout' => 'default',
            'menu_title' => '',
            'modified' => '',
            'parent_id' => '',
            'parent_route' => '',
            'path' => dirname(__DIR__) . '/_data/site/pages/herbie-info.html',
            'publish_at' => '',
            'redirect' => ['test', 302],
            'route' => '',
            'status' => 'published',
            'tags' => [],
            'title' => '',
            'twig' => true,
            'type' => 'page',
            'unpublish_at' => '',
            // custom data
            'aaa' => 'a',
            'bbb' => [],
            'ccc' => true,
            'ddd' => 42,
            'eee' => 23.375,
        ];
        $expected = $data;
        $expected = array_merge(
            array_slice($expected, 0, array_search('status', array_keys($expected), true), true),
            ['segments' => ['default' => "\n{{ herbie_info() }}\n"]],
            array_slice($expected, array_search('status', array_keys($expected), true), null, true),
        );
        $expected['sort'] = null;
        $page = new Page($data);
        $this->assertEquals($expected, $page->toArray());
    }

    public function testMagicMethods(): void
    {
        $page = new Page(['title' => 'My Title']);
        $this->assertTrue(isset($page->title));
        $this->assertEquals('My Title', $page->title);
        $page->customTitle = 'Custom Title';
        $this->assertTrue(isset($page->customTitle));
        $this->assertEquals('Custom Title', $page->customTitle);
        $this->assertFalse(isset($page->nonExistingVariable));
        $this->expectExceptionMessage('Field nonExistingVariable does not exist.');
        (string)$page->nonExistingVariable;
    }

    public function testWithSlugGenerator(): void
    {
        $page = new Page(['author' => 'Niels-Henning Ørsted Pedersen']);
        try {
            $page->getAuthor('Niels-Henning Ørsted Pedersen');
            $this->fail('Expected BadMethodCallException');
        } catch (BadMethodCallException $e) {
            $this->assertEquals('SlugGenerator not set.', $e->getMessage());
        }

        $pageWithGenerator = new Page(['author' => 'Niels-Henning Ørsted Pedersen'], null, new SlugGenerator());
        $this->assertEquals('Niels-Henning Ørsted Pedersen', $pageWithGenerator->getAuthor('Niels-Henning Ørsted Pedersen'));
    }

    public function testSetDataWithDataKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Field data is not allowed.');
        new Page(['data' => 'foo/bar']);
    }

    public function testArrayAccessMethods(): void
    {
        $page = new Page();
        $page['title'] = 'Title';
        $this->assertEquals('Title', $page['title']);
        $this->assertTrue(isset($page['title']));
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('Unset is not supported.');
        unset($page['title']);
    }

    public function testConstructor(): \herbie\Page
    {
        $page = new Page();
        $layout = $page->getLayout();
        $this->assertSame('default', $layout);
        return $page;
    }

    public function testGetLayout(): void
    {
        $page = new Page();
        $this->assertSame('default', $page->getLayout());
    }

    // ---------------------------------------------------------

    public function testGetSegment(): void
    {
        $page = new Page();
        $page->setSegments([
            0 => 'Default Segment',
            1 => 'Segment 1',
            2 => 'Segment 2',
            'three' => 'Segment 3',
        ]);
        $this->assertSame('Default Segment', $page->getSegment(0));
        $this->assertSame('Segment 1', $page->getSegment(1));
        $this->assertSame('Segment 2', $page->getSegment(2));
        $this->assertSame('Segment 3', $page->getSegment('three'));
        $this->assertSame('', $page->getSegment('notExistingKey'));
    }

    public function testLoad(): void
    {
        $page = (new PageFactory())->newPage(
            [
                'title' => 'Segments',
            ],
            [
                'default' => 'Default Segment',
                '1' => 'Segment 1',
                '2' => 'Segment 2',
                'three' => 'Segment 3',
                '-1' => 'Invalid Segment',
                'ABCDEFGHIJKLMNOPQRSTUVWXYZ_abcdefghijklmnopqrstuvwxyz_0123456789' => 'Last Segment',
            ],
        );
        $this->assertSame('Segments', $page->getTitle());
        $this->assertSame('default', $page->getLayout());
        $this->assertSame('Default Segment', trim($page->getSegment('default')));
        $this->assertSame('Segment 1', trim($page->getSegment(1)));
        $this->assertSame('Segment 2', trim($page->getSegment(2)));
        $this->assertSame('Segment 3', trim($page->getSegment('three')));
        $this->assertSame('Invalid Segment', trim($page->getSegment(-1)));
        $this->assertSame(
            'Last Segment',
            trim($page->getSegment('ABCDEFGHIJKLMNOPQRSTUVWXYZ_abcdefghijklmnopqrstuvwxyz_0123456789')),
        );
    }

    public function testSetData(): void
    {
        $page = new Page(['title' => 'Test title', 'layout' => 'test']);
        $this->assertSame('Test title', $page->getTitle());
        $this->assertSame('test', $page->getLayout());
    }

    public function testSetDataException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Page(['data' => []]);
    }

    public function testSetSegmentsException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Page(['segments' => []]);
    }

    public function testSetDate(): void
    {
        $previousTimezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Zurich');

        try {
            $page = new Page();

            $page->setDate('');
            $this->assertSame('', $page->getDate());

            $page->setDate(0);
            $this->assertSame('1970-01-01T01:00:00+01:00', $page->getDate());

            $page->setDate(time());
            $this->assertSame(date_format('c'), $page->getDate());

            $page->setDate('2013-12-24');
            $this->assertSame('2013-12-24T00:00:00+01:00', $page->getDate());
        } finally {
            date_default_timezone_set($previousTimezone);
        }
    }

    public function testToArray2()
    {
        $data = [
            'parent' => '',
            'authors' => [],
            'cached' => true,
            'categories' => [],
            'content_type' => 'text/html',
            'created' => '',
            'date' => '2013-12-24T01:00:00+01:00',
            'excerpt' => 'This is a short text.',
            'format' => 'markdown',
            'hidden' => true,
            'id' => '@page/pagedata.md',
            'keep_extension' => false,
            'layout' => 'layout.html',
            'menu_title' => '',
            'modified' => '2022-09-13T04:43:13+02:00',
            'parent_id' => '@page/index.md',
            'parent_route' => '',
            'path' => '@page/pagedata.md',
            'publish_at' => '',
            'redirect' => ['test', 301],
            'route' => 'pagedata',
            'status' => 'published',
            'tags' => [],
            'title' => 'Page Data',
            'twig' => true,
            'type' => 'my_type',
            'unpublish_at' => '',
            'a' => 'A',
            'b' => 2,
            'c' => true,
            'd' => ['one', 'two'],
            'e' => 5.74,
        ];

        $expected = $data;
        $expected['menu_title'] = $expected['title'];
        // segments is an object property in declaration order (after route, before status)
        $expected = array_merge(
            array_slice($expected, 0, array_search('status', array_keys($expected), true), true),
            ['segments' => []],
            array_slice($expected, array_search('status', array_keys($expected), true), null, true),
        );

        $expected['sort'] = null;
        $page = (new PageFactory())->newPage($data, []);
        $this->assertEquals($expected, $page->toArray());

        return $page;
    }

    /**
     * @depends testToArray2
     */
    public function testMagicalGetMethod(Page $page): void
    {
        // Member var
        $this->assertSame('layout.html', $page->layout);
        // User var
        $this->assertSame('This is a short text.', $page->excerpt);
    }

    /**
     * @depends testToArray2
     * @expectedException LogicException
     */
    public function testMagicalGetMethodException(Page $page): void
    {
        $this->expectExceptionMessage("Field notExistingMember does not exist.");
        $page->notExistingMember;
    }

    /**
     * @depends testToArray2
     */
    public function testMagicalIssetMethod(Page $page): void
    {
        // Member var
        $this->assertSame(true, isset($page->layout));
        // User var
        $this->assertSame(true, isset($page->excerpt));
        // Not existing member
        $this->assertSame(false, isset($page->notExistingMember));
    }

    /**
     * @depends testConstructor
     */
    public function testMagicalSetMethod(Page $page): void
    {
        // Member var
        $page->title = 'My Title';
        // User var
        $page->uservar = 'My user var';
        $this->assertSame('My Title', $page->title);
        $this->assertSame('My user var', $page->uservar);
    }

    /**
     * @depends testToArray2
     */
    public function testToString2(Page $page): void
    {
        $this->assertSame('Page Data', (string)$page);
    }

    public function testPublishDefaults(): void
    {
        $page = new Page();
        $this->assertSame('published', $page->getStatus());
        $this->assertSame('', $page->getPublishAt());
        $this->assertSame('', $page->getUnpublishAt());
        $this->assertTrue($page->isPublicAt(new DateTimeImmutable('2026-01-01T12:00:00+00:00')));
    }

    public function testDraftIsNotPublic(): void
    {
        $page = new Page(['status' => 'draft']);
        $this->assertSame('draft', $page->getStatus());
        $this->assertFalse($page->isPublicAt(new DateTimeImmutable('2026-01-01T12:00:00+00:00')));
    }

    public function testInvalidStatusFallsBackToPublished(): void
    {
        $page = new Page(['status' => 'something-else']);
        $this->assertSame('published', $page->getStatus());
    }

    public function testPublishAtAndUnpublishAtBoundaries(): void
    {
        $tz = new DateTimeZone('Europe/Zurich');
        $page = new Page([
            'status' => 'published',
            'publish_at' => '2026-06-01T10:00:00+02:00',
            'unpublish_at' => '2026-06-01T12:00:00+02:00',
        ], null, null, $tz);

        $this->assertFalse($page->isPublicAt(new DateTimeImmutable('2026-06-01T09:59:59+02:00')));
        $this->assertTrue($page->isPublicAt(new DateTimeImmutable('2026-06-01T10:00:00+02:00')));
        $this->assertTrue($page->isPublicAt(new DateTimeImmutable('2026-06-01T11:59:59+02:00')));
        $this->assertFalse($page->isPublicAt(new DateTimeImmutable('2026-06-01T12:00:00+02:00')));
    }

    public function testPublicationStateAt(): void
    {
        $tz = new DateTimeZone('Europe/Zurich');
        $page = new Page([
            'status' => 'published',
            'publish_at' => '2026-06-01T10:00:00+02:00',
            'unpublish_at' => '2026-06-01T12:00:00+02:00',
        ], null, null, $tz);

        $this->assertSame('scheduled', $page->publicationStateAt(new DateTimeImmutable('2026-06-01T09:00:00+02:00')));
        $this->assertSame('published', $page->publicationStateAt(new DateTimeImmutable('2026-06-01T11:00:00+02:00')));
        $this->assertSame('expired', $page->publicationStateAt(new DateTimeImmutable('2026-06-01T12:00:00+02:00')));

        $draft = new Page(['status' => 'draft']);
        $this->assertSame('draft', $draft->publicationStateAt(new DateTimeImmutable('2026-06-01T11:00:00+02:00')));

        $invalid = new Page(['publish_at' => 'not-a-date']);
        $this->assertSame('invalid', $invalid->publicationStateAt(new DateTimeImmutable('2026-06-01T11:00:00+02:00')));

        $plain = new Page();
        $this->assertSame('published', $plain->publicationStateAt(new DateTimeImmutable('2026-06-01T11:00:00+02:00')));
    }

    public function testPublishDatesAreParsedInPageTimezone(): void
    {
        $tz = new DateTimeZone('Europe/Zurich');
        $page = new Page([
            'publish_at' => '2026-06-01 10:00',
        ], null, null, $tz);

        $this->assertSame('2026-06-01T10:00:00+02:00', $page->getPublishAt());
    }

    public function testInvalidPublishDatesFailClosed(): void
    {
        $now = new DateTimeImmutable('2026-06-01T12:00:00+00:00');

        $invalidPublishAt = new Page(['publish_at' => 'tomorrow-ish']);
        $this->assertSame('tomorrow-ish', $invalidPublishAt->getPublishAt());
        $this->assertFalse($invalidPublishAt->isPublicAt($now));

        $invalidUnpublishAt = new Page(['unpublish_at' => 'not-a-date']);
        $this->assertSame('not-a-date', $invalidUnpublishAt->getUnpublishAt());
        $this->assertFalse($invalidUnpublishAt->isPublicAt($now));
    }

    public function testPublishDatesResolveDstGapsAndOverlaps(): void
    {
        $tz = new DateTimeZone('Europe/Zurich');

        // Clocks jump from 02:00 to 03:00, so 02:30 does not exist and moves forward.
        $spring = new Page(['publish_at' => '2026-03-29 02:30'], null, null, $tz);
        $this->assertSame('2026-03-29T03:30:00+02:00', $spring->getPublishAt());

        // 02:30 occurs twice in autumn; PHP resolves it to the second occurrence.
        $autumn = new Page(['publish_at' => '2026-10-25 02:30'], null, null, $tz);
        $this->assertSame('2026-10-25T02:30:00+01:00', $autumn->getPublishAt());
    }

    public function testInvalidPublishDateFailsClosed(): void
    {
        $page = new Page(['publish_at' => 'not a date'], null, null, new DateTimeZone('Europe/Zurich'));

        $this->assertSame('not a date', $page->getPublishAt());
        $this->assertFalse($page->isPublicAt(new DateTimeImmutable('2026-01-01T00:00:00+00:00')));
    }

    protected function _before(): void
    {
        $this->repository = new FlatFilePageRepository(
            new PageFactory(),
            new FlatFilePagePersistence(
                new Alias([
                    '@page' => __DIR__ . '/Fixtures/site/pages',
                ]),
                new Cache(new NullCache()),
                new Finder([
                    'extensions' => ['md'],
                    'path' => dirname(__DIR__) . '/integration/Fixtures/site/pages',
                ]),
            ),
        );
    }

}
