<?php

namespace App\Tests\Functional;

use App\Entity\Review;
use App\Entity\User;

/**
 * Fil de l'accueil : 24 critiques, puis « Voir plus de critiques ».
 */
class FeedPaginationTest extends AppWebTestCase
{
    /** Toutes à la même seconde, pour vérifier aussi l'ordre à date égale. */
    private function createFeed(int $count): void
    {
        $user = $this->createUser();
        $album = $this->createAlbum();
        $date = new \DateTimeImmutable('2026-12-01 12:00:00');
        for ($i = 0; $i < $count; ++$i) {
            $this->createReview($user, $album)->setCreatedAt($date);
        }
        $this->em()->flush();
    }

    /** @return list<string> identifiants HTML des critiques affichées */
    private function shown(): array
    {
        return $this->client->getCrawler()->filter('.review-card')->extract(['id']);
    }

    private function nextUrl(): string
    {
        return (string) $this->client->getCrawler()->filter('[data-load-more]')->attr('href');
    }

    public function testFeedIsLoadedByBatchesOf24(): void
    {
        $this->createFeed(50);

        $this->client->request('GET', '/');
        self::assertSelectorTextContains('.home-head .eyebrow', '50 entrées');
        self::assertSelectorTextContains('[data-load-more]', 'Voir plus de critiques');
        $first = $this->shown();
        $this->client->request('GET', $this->nextUrl());
        $second = $this->shown();
        $this->client->request('GET', $this->nextUrl());
        $third = $this->shown();

        self::assertSame([24, 24, 2], [count($first), count($second), count($third)]);
        self::assertCount(50, array_unique([...$first, ...$second, ...$third]), 'ni doublon ni oubli');
        self::assertSelectorNotExists('[data-load-more]');
    }

    public function testNoButtonWhenEverythingFits(): void
    {
        $this->createFeed(24);

        $this->client->request('GET', '/');

        self::assertCount(24, $this->shown());
        self::assertSelectorNotExists('[data-load-more]');
    }

    public function testReviewPublishedMeanwhileShiftsNothing(): void
    {
        $this->createFeed(30);
        $this->client->request('GET', '/');
        $first = $this->shown();
        $next = $this->nextUrl();

        $user = $this->em()->getRepository(User::class)->findOneBy(['username' => 'alice']);
        self::assertInstanceOf(User::class, $user);
        $this->createReview($user, $this->createAlbum('album0000000000000002', 'Vol. 3'));
        // La dernière critique affichée est supprimée : la suite reste accessible
        $last = $this->em()->find(Review::class, (int) substr($first[23], strlen('critique-')));
        self::assertInstanceOf(Review::class, $last);
        $this->em()->remove($last);
        $this->em()->flush();

        $this->client->request('GET', $next);
        self::assertCount(6, $this->shown());
        self::assertSame([], array_intersect($first, $this->shown()));
    }

    public function testSearchResultsAreBatchedToo(): void
    {
        $this->createFeed(25);

        $this->client->request('GET', '/?q=iowa');
        self::assertCount(24, $this->shown());
        self::assertStringContainsString('q=iowa', $this->nextUrl());
        $this->client->request('GET', $this->nextUrl());
        self::assertCount(1, $this->shown());
    }

    public function testInvalidPositionRestartsTheFeed(): void
    {
        $this->createFeed(1);

        foreach (['/?after=abc', '/?after[]=1', '/?after=20261399999999-1'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertCount(1, $this->shown());
        }
    }
}
