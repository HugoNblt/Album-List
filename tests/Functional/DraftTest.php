<?php

namespace App\Tests\Functional;

use App\Entity\Album;
use App\Entity\Review;
use App\Entity\ReviewDraft;
use App\Entity\User;
use App\Service\ReviewDrafts;
use App\Tests\Mock\SpotifyMockResponseFactory;

/**
 * Brouillons de critiques enregistrés sur le serveur.
 */
class DraftTest extends AppWebTestCase
{
    /** Envoie le formulaire d'écriture avec le bouton « Brouillon ». */
    private function saveDraft(string $spotifyId, ?int $rating, string $content): void
    {
        $crawler = $this->client->request('GET', '/modal/write/' . $spotifyId);
        $token = $crawler->filter('input[name="review[_token]"]')->attr('value');

        $this->client->request('POST', '/modal/write/' . $spotifyId, [
            'review' => ['rating' => $rating, 'content' => $content, '_token' => $token],
            'save_draft' => '1',
        ]);
    }

    /** @return list<ReviewDraft> */
    private function drafts(): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(ReviewDraft::class)->findAll();
    }

    public function testWriteFormHasDraftButtonButEditFormDoesNot(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $album = $this->createAlbum();

        $this->client->request('GET', '/modal/write/' . $album->getSpotifyId());
        self::assertSelectorExists('button.btn-save-draft[name="save_draft"]');

        $review = $this->createReview($user, $album);
        $this->client->request('GET', '/modal/edit/' . $review->getId());
        self::assertSelectorNotExists('.btn-save-draft');
    }

    public function testSaveDraftWithoutRatingOnNewSpotifyAlbum(): void
    {
        $this->client->loginUser($this->createUser());

        $this->saveDraft(SpotifyMockResponseFactory::ALBUM_ID, null, "  Début d'idée…  ");

        self::assertResponseIsSuccessful();
        self::assertSame('success', $this->json()['status']);
        self::assertSame('/profile', $this->json()['redirect']);

        $drafts = $this->drafts();
        self::assertCount(1, $drafts);
        self::assertNull($drafts[0]->getRating());
        self::assertSame("Début d'idée…", $drafts[0]->getContent());
        self::assertSame('Album de test', $drafts[0]->getAlbum()->getTitle(), "l'album est créé depuis Spotify");
        self::assertCount(0, $this->em()->getRepository(Review::class)->findAll(), 'rien de publié');
    }

    public function testSavingAgainUpdatesTheSameDraft(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();

        $this->saveDraft($album->getSpotifyId(), 6, 'Version 1');
        $this->saveDraft($album->getSpotifyId(), null, 'Version 2');

        $drafts = $this->drafts();
        self::assertCount(1, $drafts);
        self::assertSame('Version 2', $drafts[0]->getContent());
        self::assertNull($drafts[0]->getRating());
    }

    public function testEmptyDraftIsRefused(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();

        $this->saveDraft($album->getSpotifyId(), null, "  \n ");

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Rien à sauvegarder', $this->json()['message']);
        self::assertCount(0, $this->drafts());
    }

    public function testTooLongDraftIsRefused(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();

        $this->saveDraft($album->getSpotifyId(), 5, str_repeat('a', 3001));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('3000 caractères', $this->json()['message']);
    }

    public function testInvalidRatingIsRefused(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();

        $this->saveDraft($album->getSpotifyId(), 11, 'Trop bien');

        self::assertResponseStatusCodeSame(422);
        self::assertCount(0, $this->drafts());
    }

    public function testDraftRequiresCsrfToken(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();

        $this->client->request('POST', '/modal/write/' . $album->getSpotifyId(), [
            'review' => ['rating' => 5, 'content' => 'x', '_token' => 'mauvais'],
            'save_draft' => '1',
        ]);

        self::assertResponseStatusCodeSame(400);
        self::assertCount(0, $this->drafts());
    }

    public function testDraftIsNotRateLimitedLikePublishing(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();

        for ($i = 1; $i <= 3; ++$i) {
            $this->saveDraft($album->getSpotifyId(), $i, 'Essai ' . $i);
            self::assertSame('success', $this->json()['status']);
        }
    }

    public function testDraftCountIsCapped(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $service = static::getContainer()->get(ReviewDrafts::class);

        for ($i = 0; $i < ReviewDrafts::MAX_PER_USER; ++$i) {
            $album = $this->createAlbum(sprintf('album%016d', $i), 'Titre ' . $i);
            self::assertInstanceOf(ReviewDraft::class, $service->save($user, $album, 5, 'x'));
        }

        $extra = $this->createAlbum('albumextra0000000001', 'En trop');
        $this->saveDraft($extra->getSpotifyId(), 5, 'Un de plus');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('50 brouillons', $this->json()['message']);
    }

    public function testReopeningPrefillsFormFromDraft(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();
        $this->saveDraft($album->getSpotifyId(), 7, 'Texte en cours');

        $crawler = $this->client->request('GET', '/modal/write/' . $album->getSpotifyId());

        self::assertSame('7', $crawler->filter('input[name="review[rating]"]')->attr('value'));
        self::assertSame('Texte en cours', $crawler->filter('textarea[name="review[content]"]')->text());
        self::assertSelectorTextContains('.draft-note', 'Brouillon du');
        self::assertNotSame('', $crawler->filter('#modal-write-form')->attr('data-server-draft-at'));
    }

    public function testPublishingTurnsDraftIntoReview(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();
        $this->saveDraft($album->getSpotifyId(), 7, 'Texte en cours');

        $this->postReview($album->getSpotifyId(), 8, 'Texte final');

        self::assertSame('success', $this->json()['status']);
        self::assertCount(0, $this->drafts(), 'brouillon supprimé à la publication');
        $reviews = $this->em()->getRepository(Review::class)->findAll();
        self::assertCount(1, $reviews);
        self::assertSame('Texte final', $reviews[0]->getContent());
    }

    public function testOwnerSeesDraftsOnProfileOthersDoNot(): void
    {
        $alice = $this->createUser();
        $this->createUser('bob');
        $album = $this->createAlbum();
        $this->client->loginUser($alice);
        $this->saveDraft($album->getSpotifyId(), 6, 'Idée secrète');

        $this->client->request('GET', '/user/alice');
        self::assertSelectorTextContains('#brouillons', 'Iowa');
        self::assertSelectorTextContains('#brouillons', '6/10');
        self::assertSelectorTextContains('#brouillons', 'Idée secrète');
        self::assertSelectorExists('#brouillons .btn-choose-album[data-spotify-id="' . $album->getSpotifyId() . '"]');

        // Un autre utilisateur, ou un visiteur, ne voit rien
        $this->client->loginUser($this->reloadUser('bob'));
        $this->client->request('GET', '/user/alice');
        self::assertSelectorNotExists('#brouillons');
        self::assertSelectorTextNotContains('body', 'Idée secrète');
    }

    public function testDraftsAreListedInNewReviewModal(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();
        $this->saveDraft($album->getSpotifyId(), null, 'Brouillon');

        $this->client->request('GET', '/modal/search-form');

        self::assertSelectorTextContains('.modal-drafts', 'Reprendre un brouillon');
        self::assertSelectorExists('.modal-drafts .btn-choose-album');
        self::assertSelectorNotExists('.modal-drafts form', 'pas de suppression depuis la modale');
    }

    public function testNoDraftSectionWhenThereIsNone(): void
    {
        $this->client->loginUser($this->createUser());

        $this->client->request('GET', '/modal/search-form');
        self::assertSelectorNotExists('.modal-drafts');

        $this->client->request('GET', '/user/alice');
        self::assertSelectorNotExists('#brouillons');
    }

    public function testOwnerCanDeleteDraft(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();
        $this->saveDraft($album->getSpotifyId(), 4, 'À jeter');

        $crawler = $this->client->request('GET', '/user/alice');
        $this->client->submit($crawler->filter('#brouillons form')->form());

        self::assertResponseRedirects('/profile');
        self::assertCount(0, $this->drafts());
    }

    public function testOtherUserCannotDeleteDraft(): void
    {
        $alice = $this->createUser();
        $album = $this->createAlbum();
        $this->client->loginUser($alice);
        $this->saveDraft($album->getSpotifyId(), 4, 'À moi');
        $draftId = $this->drafts()[0]->getId();

        $this->client->loginUser($this->createUser('bob'));
        $this->client->request('POST', '/draft/' . $draftId . '/delete', ['_token' => 'peu importe']);

        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, $this->drafts());
    }

    public function testDeleteRequiresCsrfToken(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();
        $this->saveDraft($album->getSpotifyId(), 4, 'Gardé');
        $draftId = $this->drafts()[0]->getId();

        $this->client->request('POST', '/draft/' . $draftId . '/delete', ['_token' => 'mauvais']);

        self::assertResponseRedirects('/profile');
        self::assertCount(1, $this->drafts());
    }

    public function testAccountDeletionRemovesDrafts(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();
        $this->saveDraft($album->getSpotifyId(), 4, 'Brouillon');

        $crawler = $this->client->request('GET', '/profile/edit');
        $this->client->submit($crawler->filter('.danger-zone form')->form(['password' => 'MotDePasse!42']));

        self::assertResponseRedirects('/');
        self::assertCount(0, $this->drafts());
        self::assertNotNull($this->em()->getRepository(Album::class)->findOneBy(['spotifyId' => $album->getSpotifyId()]), "l'album reste");
    }

    private function reloadUser(string $username): User
    {
        $this->em()->clear();
        $user = $this->em()->getRepository(User::class)->findOneBy(['username' => $username]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
