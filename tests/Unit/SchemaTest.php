<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WpSeo\Company;
use WpSeo\Crumb;
use WpSeo\Entry;
use WpSeo\Facts;
use WpSeo\HowTo;
use WpSeo\Image;
use WpSeo\Kind;
use WpSeo\Page;
use WpSeo\Person;
use WpSeo\Question;
use WpSeo\Schema;
use WpSeo\Site;

final class SchemaTest extends TestCase
{
    private const HOME = 'https://example.com/';
    private const POST = 'https://example.com/a-plain-post/';

    /** @return array<array-key, mixed> each piece by its id */
    private static function graph(Facts $facts): array
    {
        return array_column((new Schema($facts))->graph(), null, '@id');
    }

    private static function site(?Company $company = null, ?Person $person = null): Site
    {
        return new Site(self::HOME, 'Sample Roastery', 'Coffee &amp; more', otherName: 'The Roastery', company: $company, person: $person);
    }

    private static function page(Kind $kind = Kind::Single, string $url = self::POST): Page
    {
        return new Page($kind, canonical: $url, ownTitle: 'A plain post - Sample Roastery');
    }

    /** @return list<Crumb> */
    private static function trail(): array
    {
        return [new Crumb('Home', self::HOME), new Crumb('A plain post', self::POST)];
    }

    private static function morgan(): Person
    {
        return new Person('#morgan', 'Morgan Demo', new Image('https://example.com/m.png'), 'Roasts.', url: self::HOME . 'author/morgan/', links: ['https://x.com/morgan']);
    }

    public function testAShopIsNamedWithoutItsPageNumber(): void
    {
        $shop = self::HOME . 'shop/';
        $graph = self::graph(new Facts(new Page(Kind::Single, canonical: "{$shop}page/2/", ownUrl: $shop), self::site(), $shop, self::trail()));

        self::assertArrayHasKey("{$shop}#breadcrumb", $graph);
        self::assertArrayNotHasKey("{$shop}page/2/#breadcrumb", $graph);
    }

    public function testAPost(): void
    {
        $entry = new Entry('A plain post', '2026-01-15', '2026-01-16', true, articleType: ['Article'], words: 25, comments: 0, commentable: true, keywords: ['Filter'], sections: ['Beans']);
        $graph = self::graph(new Facts(self::page(), self::site(), self::POST, self::trail(), $entry, self::morgan(), new Image('https://example.com/wide.png', 1600, 900, caption: 'Wide'), 'https://example.com/wide-1x1.png'));
        $picture = ['@id' => self::POST . '#primaryimage'];

        self::assertSame([
            '@type' => 'Article',
            '@id' => self::POST . '#article',
            'isPartOf' => ['@id' => self::POST],
            'author' => ['name' => 'Morgan Demo', '@id' => '#morgan'],
            'headline' => 'A plain post',
            'datePublished' => '2026-01-15',
            'dateModified' => '2026-01-16',
            'mainEntityOfPage' => ['@id' => self::POST],
            'wordCount' => 25,
            'commentCount' => 0,
            'image' => $picture,
            'thumbnailUrl' => 'https://example.com/wide-1x1.png',
            'keywords' => ['Filter'],
            'articleSection' => ['Beans'],
            'inLanguage' => 'en-US',
            'potentialAction' => [['@type' => 'CommentAction', 'name' => 'Comment', 'target' => [self::POST . '#respond']]],
        ], $graph[self::POST . '#article']);
        self::assertSame([
            '@type' => 'WebPage',
            '@id' => self::POST,
            'url' => self::POST,
            'name' => 'A plain post - Sample Roastery',
            'isPartOf' => ['@id' => self::HOME . '#website'],
            'primaryImageOfPage' => $picture,
            'image' => $picture,
            'thumbnailUrl' => 'https://example.com/wide-1x1.png',
            'datePublished' => '2026-01-15',
            'dateModified' => '2026-01-16',
            'author' => ['@id' => '#morgan'],
            'breadcrumb' => ['@id' => self::POST . '#breadcrumb'],
            'inLanguage' => 'en-US',
            'potentialAction' => [['@type' => 'ReadAction', 'target' => [self::POST]]],
        ], $graph[self::POST]);
        self::assertSame([
            '@type' => 'ImageObject',
            'inLanguage' => 'en-US',
            '@id' => self::POST . '#primaryimage',
            'url' => 'https://example.com/wide.png',
            'contentUrl' => 'https://example.com/wide.png',
            'width' => 1600,
            'height' => 900,
            'caption' => 'Wide',
        ], $graph[self::POST . '#primaryimage']);
        self::assertSame([
            '@type' => 'BreadcrumbList',
            '@id' => self::POST . '#breadcrumb',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => self::HOME],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'A plain post'],
            ],
        ], $graph[self::POST . '#breadcrumb']);
        self::assertSame([
            '@type' => 'Person',
            '@id' => '#morgan',
            'name' => 'Morgan Demo',
            'image' => ['@type' => 'ImageObject', 'inLanguage' => 'en-US', '@id' => 'https://example.com/m.png', 'url' => 'https://example.com/m.png', 'contentUrl' => 'https://example.com/m.png'],
            'description' => 'Roasts.',
            'sameAs' => ['https://x.com/morgan'],
            'url' => self::HOME . 'author/morgan/',
        ], $graph['#morgan']);
        self::assertCount(6, $graph);
    }

    public function testACompanysSite(): void
    {
        $company = new Company('Roastery Ltd', new Image('https://example.com/logo.png', 10, 10, caption: 'Roastery Ltd'), 'Ltd', ['https://x.com/example']);
        $graph = self::graph(new Facts(self::page(Kind::FrontPage, self::HOME), self::site($company), self::HOME, [new Crumb('Home', self::HOME)], new Entry('Welcome', pageType: 'ProfilePage')));
        $owner = ['@id' => self::HOME . '#organization'];
        $page = $graph[self::HOME];
        $organization = $graph[self::HOME . '#organization'];
        $website = $graph[self::HOME . '#website'];

        self::assertIsArray($page);
        self::assertSame([['WebPage', 'ProfilePage'], $owner, ['@id' => self::HOME . '#breadcrumb']], [$page['@type'], $page['about'], $page['breadcrumb']]);
        self::assertIsArray($website);
        self::assertSame([$owner, 'The Roastery', 'Coffee &amp; more'], [$website['publisher'], $website['alternateName'], $website['description']]);
        self::assertIsArray($organization);
        self::assertSame(
            ['Roastery Ltd', 'Ltd', ['@id' => self::HOME . '#/schema/logo/image/'], ['https://x.com/example'], ['@id' => self::HOME]],
            [$organization['name'], $organization['alternateName'], $organization['image'], $organization['sameAs'], $organization['mainEntityOfPage']],
        );
    }

    public function testAPersonsSite(): void
    {
        $morgan = self::morgan();
        $other = new Person('#kim', 'Kim Demo');
        $entry = new Entry('A plain post', isPost: true, articleType: ['Article', 'BlogPosting']);
        $own = self::graph(new Facts(self::page(), self::site(person: $morgan), self::POST, self::trail(), $entry, $morgan));
        self::assertIsArray($own['#morgan']);
        self::assertSame([['Person', 'Organization'], ['@id' => 'https://example.com/m.png'], self::HOME . 'author/morgan/'], [$own['#morgan']['@type'], $own['#morgan']['logo'], $own['#morgan']['url']]);
        self::assertIsArray($own[self::POST]);
        self::assertArrayNotHasKey('author', $own[self::POST]);

        $guest = self::graph(new Facts(self::page(), self::site(person: $other), self::POST, self::trail(), $entry, $morgan));
        self::assertSame(['@type' => ['Person', 'Organization'], '@id' => '#kim', 'name' => 'Kim Demo', 'logo' => ['@id' => self::HOME . '#/schema/person/image/']], $guest['#kim']);
        self::assertIsArray($guest['#morgan']);
        self::assertSame('Person', $guest['#morgan']['@type']);
    }

    public function testLists(): void
    {
        $url = self::HOME . 'author/morgan/';
        $graph = self::graph(new Facts(self::page(Kind::Author, $url), self::site(), $url, self::trail(), author: self::morgan()));
        self::assertIsArray($graph[$url]);
        self::assertIsArray($graph['#morgan']);
        self::assertSame(['ProfilePage', ['@id' => $url]], [$graph[$url]['@type'], $graph['#morgan']['mainEntityOfPage']]);
        self::assertArrayNotHasKey('url', $graph['#morgan']);

        $category = self::graph(new Facts(self::page(Kind::Term), self::site(), self::POST, self::trail()))[self::POST];
        self::assertIsArray($category);
        self::assertSame('CollectionPage', $category['@type']);
        self::assertArrayNotHasKey('potentialAction', $category);
        $posts = self::graph(new Facts(self::page(Kind::PostsPage), self::site(), self::POST, self::trail(), new Entry(pageType: 'WebPage')))[self::POST];
        self::assertIsArray($posts);
        self::assertSame(['WebPage', 'CollectionPage'], $posts['@type']);
    }

    public function testASearchHasNoAddressOfItsOwn(): void
    {
        $id = self::HOME . '?s=coffee';
        $graph = self::graph(new Facts(self::page(Kind::Search), self::site(), $id, self::trail()));

        self::assertIsArray($graph[$id]);
        self::assertSame([['CollectionPage', 'SearchResultsPage'], $id, ['@id' => '#breadcrumb']], [$graph[$id]['@type'], $graph[$id]['url'], $graph[$id]['breadcrumb']]);
        self::assertArrayHasKey('#breadcrumb', $graph);
    }

    public function testNotFoundSaysNothingButTheSite(): void
    {
        self::assertSame([self::HOME . '#website'], array_keys(self::graph(new Facts(self::page(Kind::NotFound, ''), self::site(), trail: self::trail()))));
    }

    public function testATrailOfOneStepIsLeftOut(): void
    {
        $graph = self::graph(new Facts(self::page(), self::site(), self::POST, [new Crumb('Home', self::HOME)]));

        self::assertArrayNotHasKey(self::POST . '#breadcrumb', $graph);
        self::assertIsArray($graph[self::POST]);
        self::assertArrayNotHasKey('breadcrumb', $graph[self::POST]);
    }

    public function testBehindAPassword(): void
    {
        $graph = self::graph(new Facts(self::page(), self::site(), self::POST, self::trail(), new Entry('Secret', '2026-01-15', locked: true, pageType: 'AboutPage', articleType: ['Article']), self::morgan(), new Image('https://example.com/secret.png'), 'https://example.com/secret.png'));

        self::assertSame([self::POST, self::HOME . '#website'], array_keys($graph));
        self::assertSame([
            '@type' => 'WebPage',
            '@id' => self::POST,
            'url' => self::POST,
            'name' => 'A plain post - Sample Roastery',
            'isPartOf' => ['@id' => self::HOME . '#website'],
            'datePublished' => '2026-01-15',
            'breadcrumb' => ['@id' => self::POST . '#breadcrumb'],
            'inLanguage' => 'en-US',
        ], $graph[self::POST]);
    }

    public function testQuestions(): void
    {
        $questions = Question::ofBlocks([['questions' => [['id' => 'q1', 'jsonQuestion' => 'Fresh?', 'jsonAnswer' => 'Weekly.']]]]);
        $graph = self::graph(new Facts(self::page(), self::site(), self::POST, self::trail(), new Entry('Questions', questions: $questions)));

        self::assertIsArray($graph[self::POST]);
        self::assertSame([['WebPage', 'FAQPage'], [['@id' => self::POST . '#q1']]], [$graph[self::POST]['@type'], $graph[self::POST]['mainEntity']]);
        self::assertSame([
            '@type' => 'Question',
            '@id' => self::POST . '#q1',
            'position' => 1,
            'url' => self::POST . '#q1',
            'name' => 'Fresh?',
            'answerCount' => 1,
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Weekly.', 'inLanguage' => 'en-US'],
            'inLanguage' => 'en-US',
        ], $graph[self::POST . '#q1']);
    }

    public function testInstructions(): void
    {
        $picture = ['type' => 'img', 'props' => ['src' => 'https://example.com/grind.png']];
        $howTo = HowTo::ofBlock(['hasDuration' => true, 'hours' => 1, 'steps' => [
            ['id' => 's1', 'jsonName' => 'Grind', 'jsonText' => '<b>Coarse</b> &amp; even.', 'images' => [$picture]],
            ['id' => 's2', 'jsonName' => 'Pour'],
            ['id' => 's3', 'jsonText' => 'Wait.'],
        ]], static fn(string $address): Image => new Image($address));
        $graph = self::graph(new Facts(self::page(), self::site(), self::POST, self::trail(), new Entry('Brewing', articleType: ['Article'], howTos: [$howTo])));

        self::assertSame([
            '@type' => 'HowTo',
            '@id' => self::POST . '#howto-1',
            'name' => 'Brewing',
            'mainEntityOfPage' => ['@id' => self::POST . '#article'],
            'totalTime' => 'P0DT1H0M',
            'step' => [
                [
                    '@type' => 'HowToStep',
                    'url' => self::POST . '#s1',
                    'name' => 'Grind',
                    'itemListElement' => [['@type' => 'HowToDirection', 'text' => 'Coarse & even.']],
                    'image' => [
                        '@type' => 'ImageObject',
                        'inLanguage' => 'en-US',
                        '@id' => self::POST . '#schema-image-' . md5('https://example.com/grind.png'),
                        'url' => 'https://example.com/grind.png',
                        'contentUrl' => 'https://example.com/grind.png',
                    ],
                ],
                ['@type' => 'HowToStep', 'url' => self::POST . '#s2', 'text' => 'Pour'],
                ['@type' => 'HowToStep', 'url' => self::POST . '#s3', 'text' => 'Wait.'],
            ],
            'inLanguage' => 'en-US',
            'description' => '',
        ], $graph[self::POST . '#howto-1']);
    }
}
