<?php

namespace App\Tests\Functional;

use App\Entity\Album;
use App\Entity\PinnedAlbum;
use App\Entity\User;
use App\Service\PinnedAlbums;

/**
 * Albums épinglés en haut du profil.
 */
class PinnedAlbumTest extends AppWebTestCase
{
    /** Album critiqué par cet utilisateur. */
    private function reviewedAlbum(User $user, int $number = 1, int $rating = 8): Album
    {
        $album = $this->createAlbum(sprintf('album%017d', $number), 'Album ' . $number, 'Artiste ' . $number);
        $this->createReview($user, $album, $rating);

        return $album;
    }

    /** @return list<PinnedAlbum> */
    private function pinAlbums(User $user, int $count): array
    {
        $service = static::getContainer()->get(PinnedAlbums::class);
        $pins = [];
        for ($i = 1; $i <= $count; ++$i) {
            $pin = $service->save($user, $this->reviewedAlbum($user, $i), 'Texte ' . $i);
            self::assertInstanceOf(PinnedAlbum::class, $pin);
            $pins[] = $pin;
        }

        return $pins;
    }

    /**
     * Envoie le formulaire d'épinglage (le jeton CSRF vient du formulaire affiché).
     *
     * @param array<string, string> $data
     */
    private function submitPin(Album $album, array $data = []): void
    {
        $crawler = $this->client->request('GET', '/modal/pin/' . $album->getId());
        $token = $crawler->filter('#modal-pin-form input[name="_token"]')->attr('value');
        $this->client->request('POST', '/modal/pin/' . $album->getId(), $data + ['_token' => $token]);
    }

    /**
     * Titres des albums épinglés, dans l'ordre d'affichage.
     *
     * @return list<string>
     */
    private function pinnedTitles(User $user): array
    {
        $this->em()->clear();
        $user = $this->em()->find(User::class, $user->getId());

        return array_map(
            static fn (PinnedAlbum $p) => (string) $p->getAlbum()->getTitle(),
            static::getContainer()->get(PinnedAlbums::class)->listFor($user),
        );
    }

    /** @param list<int|null> $ids */
    private function sendOrder(array $ids, ?string $token = null): void
    {
        $token ??= $this->client->request('GET', '/user/alice')->filter('[data-pin-list]')->attr('data-token');
        $this->client->request('POST', '/pin/order', ['ids' => $ids], [], ['HTTP_X_CSRF_TOKEN' => $token]);
    }

    public function testPinAlbumWithNoteShowsItOnProfile(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $album = $this->reviewedAlbum($user, rating: 9);

        $this->submitPin($album, ['note' => "  Mon premier vinyle <b>\u{200B}  "]);
        self::assertResponseIsSuccessful();
        self::assertSame(['status' => 'success', 'redirect' => '/profile'], $this->json());

        $this->client->request('GET', '/profile');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast', 'Album épinglé sur ton profil.');
        self::assertSelectorTextContains('.pin-card.is-highlighted .pin-card__title', 'Album 1');
        self::assertSelectorTextSame('.pin-card__note', 'Mon premier vinyle <b>');
        self::assertSelectorTextSame('.pin-card__rating', '9/10');
        // Mobile : dépliée pour montrer l'album tout juste épinglé, repliée aux visites suivantes
        self::assertSelectorExists('.pins-section.is-open [data-pins-toggle][aria-expanded="true"]');
        self::assertSelectorTextContains('.owner-action--pin.is-pinned', 'Épinglé sur le profil');
    }

    public function testNoteIsOptional(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->submitPin($this->reviewedAlbum($user), ['note' => '   ']);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/user/alice');
        self::assertSelectorCount(1, '.pin-card[data-pin-id]');
        self::assertSelectorNotExists('.pin-list .pin-card__note');
    }

    public function testTooLongNoteIsRejected(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->submitPin($this->reviewedAlbum($user), ['note' => str_repeat('é', PinnedAlbums::MAX_NOTE_LENGTH + 1)]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->pinnedTitles($user));

        $this->submitPin($this->em()->getRepository(Album::class)->findOneBy([]), ['note' => str_repeat('é', PinnedAlbums::MAX_NOTE_LENGTH)]);
        self::assertResponseIsSuccessful();
    }

    public function testPinningAgainUpdatesTheNote(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        [$pin] = $this->pinAlbums($user, 1);

        $crawler = $this->client->request('GET', '/modal/pin/' . $pin->getAlbum()->getId());
        self::assertSame('Texte 1', $crawler->filter('textarea[name="note"]')->text());
        self::assertSelectorExists('button[name="unpin"]');

        $this->submitPin($pin->getAlbum(), ['note' => 'Nouveau texte']);
        self::assertSame(['Album 1'], $this->pinnedTitles($user));
        self::assertSame('Nouveau texte', $this->reload($pin)?->getNote());
    }

    public function testUnpin(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $pins = $this->pinAlbums($user, 2);

        $this->submitPin($pins[0]->getAlbum(), ['unpin' => '1']);
        self::assertResponseIsSuccessful();
        self::assertSame(['Album 2'], $this->pinnedTitles($user));
    }

    public function testOnlyReviewedAlbumsCanBePinned(): void
    {
        $bob = $this->createUser('bob');
        $album = $this->reviewedAlbum($bob);
        $this->client->loginUser($this->createUser());

        $this->client->request('GET', '/modal/pin/' . $album->getId());
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/modal/pin/' . $album->getId(), ['note' => 'x']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testVisitorCannotPin(): void
    {
        $album = $this->reviewedAlbum($this->createUser());

        $this->client->request('GET', '/modal/pin');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/modal/pin/' . $album->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/pin/order');
        self::assertResponseStatusCodeSame(401);
    }

    public function testInvalidTokenIsRejected(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $album = $this->reviewedAlbum($user);

        $this->client->request('POST', '/modal/pin/' . $album->getId(), ['_token' => 'faux']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame([], $this->pinnedTitles($user));
    }

    public function testSixthAlbumMustReplaceAnother(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $pins = $this->pinAlbums($user, 5);
        $sixth = $this->reviewedAlbum($user, 6);

        $this->client->request('GET', '/modal/pin/' . $sixth->getId());
        self::assertSelectorCount(5, 'input[name="replace"]');

        // Sans choix, ou avec l'épingle d'un autre : refusé
        $this->submitPin($sixth);
        self::assertResponseStatusCodeSame(422);
        $this->submitPin($sixth, ['replace' => '999999999']);
        self::assertResponseStatusCodeSame(422);

        $this->submitPin($sixth, ['replace' => (string) $pins[1]->getId()]);
        self::assertResponseIsSuccessful();
        self::assertSame(['Album 1', 'Album 6', 'Album 3', 'Album 4', 'Album 5'], $this->pinnedTitles($user));
    }

    public function testReorder(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $ids = array_map(static fn (PinnedAlbum $p) => $p->getId(), $this->pinAlbums($user, 3));

        $this->sendOrder([$ids[2], $ids[0], $ids[1]]);
        self::assertResponseIsSuccessful();
        self::assertSame(['Album 3', 'Album 1', 'Album 2'], $this->pinnedTitles($user));

        // Liste incomplète, doublon ou jeton invalide : l'ordre ne change pas
        $this->sendOrder([$ids[0], $ids[1]]);
        self::assertResponseStatusCodeSame(409);
        $this->sendOrder([$ids[0], $ids[0], $ids[1]]);
        self::assertResponseStatusCodeSame(409);
        $this->sendOrder($ids, 'faux');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(['Album 3', 'Album 1', 'Album 2'], $this->pinnedTitles($user));
    }

    public function testEmptySlotsAreOnlyShownToTheOwner(): void
    {
        $user = $this->createUser();
        $this->pinAlbums($user, 2);
        $this->createUser('bob');

        // Visiteur : albums seulement, sans bouton ; profil sans épingle : pas de section
        $this->client->request('GET', '/user/alice');
        self::assertSelectorCount(2, '.pin-card');
        self::assertSelectorNotExists('.pin-card--empty, .pin-card__actions, [data-pin-album]');
        self::assertSelectorCount(2, '[data-pin-open]'); // fiche sur mobile, sans actions pour un visiteur
        self::assertSelectorExists('#pin-modal');
        self::assertSelectorExists('.pins-section:not(.is-open) [data-pins-toggle][aria-expanded="false"]');
        $this->client->request('GET', '/user/bob');
        self::assertSelectorNotExists('.pins-section');

        $this->client->loginUser($this->em()->getRepository(User::class)->findOneBy(['username' => 'alice']));
        $this->client->request('GET', '/user/alice');
        self::assertSelectorCount(3, '.pin-card--empty');
        // Entre la bannière et la recherche
        self::assertSelectorExists('.profile-hero ~ .pins-section ~ .profile-search');
    }

    public function testFullSectionHasNoEmptySlot(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->pinAlbums($user, 5);

        $this->client->request('GET', '/user/alice');
        self::assertSelectorCount(5, '.pin-card[data-pin-id]');
        self::assertSelectorNotExists('.pin-card--empty');
    }

    public function testPickerListsReviewedAlbumsNotPinnedYet(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('GET', '/modal/pin');
        self::assertSelectorTextContains('.modal-intro', 'dès que tu auras écrit sa critique');

        $user = $this->em()->find(User::class, $user->getId()); // rechargé : le noyau redémarre à chaque requête
        $this->pinAlbums($user, 1);
        $this->client->request('GET', '/modal/pin');
        self::assertSelectorTextContains('.modal-intro', 'déjà épinglés');

        $user = $this->em()->find(User::class, $user->getId());
        $album = $this->reviewedAlbum($user, 2);
        $this->createReview($user, $album, 3); // révision : l'album n'apparaît qu'une fois
        $this->client->request('GET', '/modal/pin');
        self::assertSelectorCount(1, '.modal-result');
        self::assertSelectorTextContains('.modal-result', 'Album 2');
        self::assertSelectorTextContains('.modal-result', '3/10');
    }

    public function testDeletingTheLastReviewUnpinsTheAlbum(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        [$pin] = $this->pinAlbums($user, 1);
        $revision = $this->createReview($user, $pin->getAlbum(), 10);

        $delete = function (): void {
            $crawler = $this->client->request('GET', '/user/alice');
            $this->client->submit($crawler->filter('.disc-row form')->form());
        };

        // La dernière révision est supprimée, la première critique reste : toujours épinglé
        $delete();
        self::assertSame(['Album 1'], $this->pinnedTitles($user));
        $delete();
        self::assertSame([], $this->pinnedTitles($user));
        self::assertNull($this->em()->find($revision::class, $revision->getId() ?? 0));
    }

    public function testHomeShowsPinButtonOnOwnReviewsOnly(): void
    {
        $user = $this->createUser();
        $this->reviewedAlbum($this->createUser('bob'), 9);
        $this->pinAlbums($user, 1);
        $this->reviewedAlbum($user, 2);
        $this->client->loginUser($user);

        $this->client->request('GET', '/');
        self::assertSelectorCount(3, '.review-card');
        self::assertSelectorCount(2, '.review-card .owner-action--pin');
        self::assertSelectorCount(1, '.review-card .owner-action--pin.is-pinned');
    }

    public function testAccountDeletionRemovesPins(): void
    {
        $user = $this->createUser();
        $this->pinAlbums($user, 2);
        $this->client->loginUser($user);

        static::getContainer()->get(\App\Service\AccountDeleter::class)->delete($user);
        $this->em()->clear();
        self::assertSame(0, $this->em()->getRepository(PinnedAlbum::class)->count([]));
    }
}
