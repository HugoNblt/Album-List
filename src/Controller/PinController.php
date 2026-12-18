<?php

namespace App\Controller;

use App\Entity\Album;
use App\Entity\User;
use App\Repository\ReviewRepository;
use App\Service\PinnedAlbums;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Albums épinglés en haut du profil : choix d'un album, texte facultatif, retrait, ordre.
 */
class PinController extends AbstractController
{
    private const EXPIRED = 'La demande a expiré, recharge la page et réessaie.';

    public function __construct(private PinnedAlbums $pinnedAlbums)
    {
    }

    /** Cartes vides « + » du profil : liste des albums critiqués qui ne sont pas encore épinglés. */
    #[Route('/modal/pin', name: 'app_modal_pin_picker', methods: ['GET'])]
    public function picker(ReviewRepository $reviewRepository): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new Response('Non autorisé', Response::HTTP_FORBIDDEN);
        }

        $reviews = $reviewRepository->findLatestByAlbum($user);

        return $this->render('pin/_modal_picker.html.twig', [
            'reviews' => array_diff_key($reviews, array_flip($this->pinnedAlbums->albumIdsFor($user))),
            'hasReviews' => $reviews !== [],
        ]);
    }

    /** Épingler un album, modifier son texte ou le retirer (bouton « unpin » du même formulaire). */
    #[Route('/modal/pin/{id}', name: 'app_modal_pin', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function pin(Album $album, Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new Response('Non autorisé', Response::HTTP_FORBIDDEN);
        }
        if (!$this->pinnedAlbums->canPin($user, $album)) {
            return new Response('Album non critiqué', Response::HTTP_NOT_FOUND);
        }

        if ($request->isMethod('POST')) {
            return $this->handleSubmit($user, $album, $request);
        }

        $pin = $this->pinnedAlbums->find($user, $album);
        $pins = $this->pinnedAlbums->listFor($user);

        return $this->render('pin/_modal_form.html.twig', [
            'album' => $album,
            'pin' => $pin,
            // Places toutes prises : l'utilisateur choisit l'album à remplacer
            'replaceable' => !$pin && count($pins) >= PinnedAlbums::MAX_PER_USER ? $pins : [],
            'maxPins' => PinnedAlbums::MAX_PER_USER,
            'maxLength' => PinnedAlbums::MAX_NOTE_LENGTH,
            'fromPicker' => $request->query->getBoolean('picker'),
        ]);
    }

    /** Nouvel ordre des albums épinglés (boutons ← → du profil). */
    #[Route('/pin/order', name: 'app_pin_order', methods: ['POST'])]
    public function order(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Connecte-toi pour modifier ton profil.'], Response::HTTP_UNAUTHORIZED);
        }
        if (!$this->isCsrfTokenValid('pin_order', $request->headers->get('X-CSRF-Token'))) {
            return $this->json(['error' => self::EXPIRED], Response::HTTP_FORBIDDEN);
        }
        if (!$this->pinnedAlbums->reorder($user, $request->request->all('ids'))) {
            return $this->json(['error' => 'Tes albums épinglés ont changé entre-temps : recharge la page.'], Response::HTTP_CONFLICT);
        }

        return $this->json(['status' => 'success']);
    }

    private function handleSubmit(User $user, Album $album, Request $request): JsonResponse
    {
        if (!$this->isCsrfTokenValid('pin_album', $request->request->getString('_token'))) {
            return $this->json(['status' => 'error', 'message' => self::EXPIRED], Response::HTTP_BAD_REQUEST);
        }

        $pin = $this->pinnedAlbums->find($user, $album);

        if ($request->request->has('unpin')) {
            if ($pin) {
                $this->pinnedAlbums->remove($pin);
            }
            $this->addFlash('success', 'Album retiré des épinglés.');
        } else {
            $replaced = $request->request->getString('replace');
            $result = $this->pinnedAlbums->save(
                $user,
                $album,
                $request->request->getString('note'),
                ctype_digit($replaced) ? (int) $replaced : null,
            );
            if (is_string($result)) {
                return $this->json(['status' => 'error', 'message' => $result], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $this->addFlash('success', $pin ? 'Texte mis à jour.' : 'Album épinglé sur ton profil.');
            $this->addFlash('highlight', 'epingle-' . $result->getId());
        }

        return $this->json(['status' => 'success', 'redirect' => $this->generateUrl('app_profile')]);
    }
}
