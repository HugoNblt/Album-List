<?php

namespace App\Tests\Functional;

use App\Entity\Review;
use App\Entity\ReviewDraft;
use App\Tests\Mock\SpotifyMockResponseFactory;

/**
 * Retours visuels des actions : toasts de confirmation, mise en avant de la critique concernée,
 * et points d'accroche du JS (compteurs de caractères, aperçu de la photo).
 */
class FeedbackTest extends AppWebTestCase
{
    public function testPublishingShowsToastAndHighlightsTheReview(): void
    {
        $this->client->loginUser($this->createUser());

        $this->postReview(SpotifyMockResponseFactory::ALBUM_ID, 9, 'Super album.');
        self::assertSame('/profile', $this->json()['redirect']);
        $review = $this->em()->getRepository(Review::class)->findOneBy([]);

        $this->client->request('GET', '/profile');
        $this->client->followRedirect();

        self::assertSelectorTextContains('#toasts .toast--success', 'Critique publiée.');
        self::assertSelectorExists('li#critique-' . $review->getId() . '.is-highlighted');

        // Une seule fois : rien au rechargement
        $this->client->request('GET', '/user/alice');
        self::assertSelectorNotExists('#toasts .toast');
        self::assertSelectorNotExists('.is-highlighted');
    }

    public function testNewVersionOfAReviewIsAnnouncedAsRevision(): void
    {
        $user = $this->createUser();
        $album = $this->createAlbum();
        $this->createReview($user, $album, 6, 'Première écoute');
        $this->client->loginUser($user);

        $this->postReview($album->getSpotifyId(), 9, 'Après plusieurs écoutes');
        $this->client->request('GET', '/profile');
        $this->client->followRedirect();

        self::assertSelectorTextContains('#toasts .toast--success', 'Révision publiée.');
    }

    public function testEditingShowsToastAndHighlightsTheReview(): void
    {
        $user = $this->createUser();
        $review = $this->createReview($user, $this->createAlbum());
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/modal/edit/' . $review->getId());
        $this->client->request('POST', '/modal/edit/' . $review->getId(), ['review' => [
            'rating' => 3,
            'content' => 'Avis revu à la baisse.',
            '_token' => $crawler->filter('input[name="review[_token]"]')->attr('value'),
        ]]);
        self::assertSame('success', $this->json()['status']);

        $this->client->request('GET', '/profile');
        $this->client->followRedirect();

        self::assertSelectorTextContains('#toasts .toast--success', 'Critique modifiée.');
        self::assertSelectorExists('li#critique-' . $review->getId() . '.is-highlighted');
    }

    public function testDeletingShowsToast(): void
    {
        $user = $this->createUser();
        $this->createReview($user, $this->createAlbum());
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/user/alice');
        $this->client->submit($crawler->filter('.disc-row form')->form());
        $this->client->followRedirect();
        $this->client->followRedirect();

        self::assertSelectorTextContains('#toasts .toast--success', 'Critique supprimée.');
    }

    public function testDeletingWithExpiredTokenShowsPersistentError(): void
    {
        $user = $this->createUser();
        $review = $this->createReview($user, $this->createAlbum());
        $this->client->loginUser($user);

        $this->client->request('POST', '/post/delete/' . $review->getId(), ['_token' => 'jeton-perime']);
        $this->client->followRedirect();
        $this->client->followRedirect();

        self::assertNotNull($this->reload($review), 'rien supprimé');
        // Erreur : annoncée tout de suite (alert) et sans disparition automatique
        self::assertSelectorTextContains('#toasts .toast--error[role="alert"]', 'La demande a expiré');
        self::assertSelectorNotExists('#toasts .toast--error.toast--auto');
    }

    public function testSavedDraftIsHighlightedOnProfile(): void
    {
        $this->client->loginUser($this->createUser());
        $album = $this->createAlbum();

        $crawler = $this->client->request('GET', '/modal/write/' . $album->getSpotifyId());
        $this->client->request('POST', '/modal/write/' . $album->getSpotifyId(), [
            'review' => ['rating' => null, 'content' => 'Idée', '_token' => $crawler->filter('input[name="review[_token]"]')->attr('value')],
            'save_draft' => '1',
        ]);
        $draft = $this->em()->getRepository(ReviewDraft::class)->findOneBy([]);

        $this->client->request('GET', '/profile');
        $this->client->followRedirect();

        self::assertSelectorExists('#brouillon-' . $draft->getId() . '.is-highlighted');
        // Message long : affiché plus longtemps
        self::assertSelectorExists('#toasts .toast--success.toast--auto.toast--long');
    }

    public function testShortConfirmationDisappearsQuickly(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/profile/edit');
        $this->client->submit($crawler->selectButton('Enregistrer')->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('#toasts .toast--success[role="status"]', 'Profil mis à jour.');
        self::assertSelectorExists('#toasts .toast--success.toast--auto:not(.toast--long)');
        self::assertSelectorExists('#toasts .toast [data-toast-close][aria-label="Fermer le message"]');
    }

    public function testToastRegionAndTemplateAreAlwaysPresent(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorExists('#toasts');
        self::assertSelectorNotExists('#toasts .toast');
        self::assertSelectorExists('template#toast-template');
    }

    public function testReviewFormHasCharacterCounter(): void
    {
        $user = $this->createUser();
        $review = $this->createReview($user, $this->createAlbum(), 8, 'Douze lettres');
        $this->client->loginUser($user);

        $this->client->request('GET', '/modal/edit/' . $review->getId());

        self::assertSelectorExists('textarea[data-char-count][maxlength="3000"][aria-describedby="review_content-count"]');
        self::assertSelectorTextSame('#review_content-count [data-char-count-value]', '13');
        self::assertSelectorExists('.field-meta [data-autosave-status]');
        self::assertSelectorExists('.field-meta [data-char-count-live][aria-live="polite"]');
    }

    public function testProfileEditHasBioCounterAndAvatarPreviewHooks(): void
    {
        $this->client->loginUser($this->createUser());

        $this->client->request('GET', '/profile/edit');

        self::assertSelectorExists('textarea[data-char-count][maxlength="500"][aria-describedby="bio-hint bio-count"]');
        self::assertSelectorTextContains('#bio-count', '/ 500');
        self::assertSelectorExists('[data-avatar-box][data-initial="A"] input[type="file"][data-avatar-input]');
        self::assertSelectorExists('[data-avatar-hint][aria-live="polite"]');
    }
}
