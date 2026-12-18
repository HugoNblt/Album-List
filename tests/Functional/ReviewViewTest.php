<?php

namespace App\Tests\Functional;

/**
 * Affichage des critiques en grille ou en liste (accueil et profils).
 */
class ReviewViewTest extends AppWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createReview($this->createUser(), $this->createAlbum());
    }

    public function testDefaultViews(): void
    {
        $this->client->request('GET', '/');
        self::assertSelectorExists('.reviews-grid .review-card');
        self::assertSelectorNotExists('.disc-list');
        self::assertNull($this->client->getCookieJar()->get('view_home')); // rien n'est déposé sans choix

        $this->client->request('GET', '/user/alice');
        self::assertSelectorExists('.disc-list .disc-row');
        self::assertSelectorNotExists('.reviews-grid');
    }

    public function testChoiceIsRememberedSeparatelyForEachPage(): void
    {
        $this->client->request('GET', '/?view=list');
        self::assertSelectorExists('.disc-row .disc-row__author[href="/user/alice"]');
        self::assertSelectorTextContains('[data-view-link][aria-current]', 'Liste');
        $this->client->request('GET', '/');
        self::assertSelectorExists('.disc-list');

        $this->client->request('GET', '/user/alice?view=grid');
        self::assertSelectorExists('.reviews-grid');
        $this->client->request('GET', '/user/alice');
        self::assertSelectorExists('.reviews-grid');
        $this->client->request('GET', '/');
        self::assertSelectorExists('.disc-list');
    }

    public function testInvalidViewIsIgnored(): void
    {
        foreach (['/?view=mosaic', '/?view[]=list'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('.reviews-grid');
        }
        self::assertNull($this->client->getCookieJar()->get('view_home'));
    }

    public function testSearchIsKeptWhenSwitching(): void
    {
        $crawler = $this->client->request('GET', '/user/alice?q=iowa');
        self::assertSame('/user/alice?q=iowa&view=grid', $crawler->filter('[data-view-link]')->first()->attr('href'));
    }

    public function testReviewTextCanBeReadFromTheList(): void
    {
        $crawler = $this->client->request('GET', '/?view=list');
        $id = $crawler->filter('.disc-row [data-review-read]')->attr('data-review-read');

        // Même critique entière que « Voir tout » sur les cartes
        $crawler = $this->client->request('GET', '/?view=grid');
        self::assertSame($id, $crawler->filter('.review-card__more')->attr('data-review-read'));

        $this->client->request('GET', '/modal/review/' . $id);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.review-full__text', 'Un très bon disque.');
        self::assertSelectorTextContains('.review-full__meta', 'alice');
        $this->client->request('GET', '/modal/review/999999999');
        self::assertResponseStatusCodeSame(404);
    }
}
