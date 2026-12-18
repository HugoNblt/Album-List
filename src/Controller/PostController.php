<?php

namespace App\Controller;

use App\Service\SpotifyService;
use App\Entity\Album;
use App\Entity\Review;
use App\Entity\User;
use App\Form\ReviewType;
use App\Service\PinnedAlbums;
use App\Service\ReviewDrafts;
use App\Util\SearchQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Component\Routing\Annotation\Route;

class PostController extends AbstractController
{
   
    #[Route('/modal/search-form', name: 'app_modal_search_form', methods: ['GET'])]
    public function modalSearchForm(ReviewDrafts $reviewDrafts): Response
    {
        $user = $this->getUser();

        return $this->render('post/_modal_search.html.twig', [
            'drafts' => $user instanceof User ? $reviewDrafts->listFor($user) : [],
        ]);
    }

    #[Route('/modal/search-results', name: 'app_modal_search_results', methods: ['GET'])]
    public function modalSearchResults(
        Request $request,
        \App\Service\SpotifyService $spotifyService,
        #[Autowire(service: 'limiter.spotify_search')] RateLimiterFactoryInterface $searchLimiter
    ): Response {
        $query = SearchQuery::normalize($request->query->get('q'));
        $error = null;
        $albums = [];

        $user = $this->getUser();
        $limiterKey = $user instanceof User ? 'user_' . $user->getId() : 'ip_' . $request->getClientIp();

        if ($query && !$searchLimiter->create($limiterKey)->consume()->isAccepted()) {
            $error = 'Trop de recherches d\'un coup : patiente une minute avant de relancer.';
        } elseif ($query) {
            try {
                $albums = $spotifyService->searchAlbums($query);
            } catch (HttpClientExceptionInterface) {
                $error = 'Spotify est momentanément indisponible, réessaie dans quelques instants.';
            }
        }

        return $this->render('post/_modal_results.html.twig', [
            'albums' => $albums,
            'query' => $query,
            'error' => $error,
        ]);
    }

    #[Route('/modal/write/{spotifyId}', name: 'app_modal_write', requirements: ['spotifyId' => '[A-Za-z0-9-]{1,64}'], methods: ['GET', 'POST'])]
    public function modalWrite(
        string $spotifyId,
        Request $request,
        SpotifyService $spotifyService,
        \App\Repository\AlbumRepository $albumRepository,
        \Doctrine\ORM\EntityManagerInterface $em,
        ReviewDrafts $reviewDrafts,
        #[Autowire(service: 'limiter.review_publish')] RateLimiterFactoryInterface $publishLimiter
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new Response('Non autorisé', 403);
        }

        $album = $albumRepository->findOneBy(['spotifyId' => $spotifyId]);
        if (!$album) {
            try {
                $spotifyData = $spotifyService->getAlbum($spotifyId);
            } catch (HttpClientExceptionInterface) {
                return new Response('<p class="form-alert">Spotify est momentanément indisponible, réessaie dans quelques instants.</p>', 503);
            }
            if (!$spotifyData) {
                return new Response('Album introuvable sur Spotify', 404);
            }

            $album = new \App\Entity\Album();
            $album->setSpotifyId($spotifyId);
            $album->setTitle($spotifyData['name']);
            $album->setArtist($spotifyData['artists'][0]['name']);
            $album->setReleaseYear((int) substr($spotifyData['release_date'], 0, 4));
            $album->setCoverImage($spotifyData['images'][1]['url'] ?? $spotifyData['images'][0]['url'] ?? null);
            
            $em->persist($album);
        }

        $draft = $reviewDrafts->find($user, $album);
        $review = new \App\Entity\Review();
        if ($draft && !$request->isMethod('POST')) {
            // Reprise du brouillon enregistré
            $review->setRating($draft->getRating());
            $review->setContent((string) $draft->getContent());
        }
        $form = $this->createForm(\App\Form\ReviewType::class, $review, [
            'action' => $this->generateUrl('app_modal_write', ['spotifyId' => $spotifyId]),
        ]);
        // « Sauvegarder en brouillon » : note et texte facultatifs, pas de limite de 15 secondes.
        // Formulaire sans validation métier : seuls le jeton CSRF et le format des champs sont contrôlés ici,
        // le reste par ReviewDrafts::save().
        if ($request->isMethod('POST') && $request->request->has('save_draft')) {
            $draftForm = $this->createForm(\App\Form\ReviewType::class, new \App\Entity\Review(), [
                'action' => $this->generateUrl('app_modal_write', ['spotifyId' => $spotifyId]),
                'validation_groups' => false,
            ]);
            $draftForm->handleRequest($request);

            if (!$draftForm->isSubmitted() || count($draftForm->getErrors()) > 0) {
                return $this->json(['status' => 'error', 'message' => 'La demande a expiré, recharge la page et réessaie.'], Response::HTTP_BAD_REQUEST);
            }
            if (!$draftForm->isValid()) {
                return $this->json(['status' => 'error', 'message' => 'La note doit être comprise entre 1 et 10.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $result = $reviewDrafts->save($user, $album, $draftForm->get('rating')->getData(), $draftForm->get('content')->getData());
            if (is_string($result)) {
                return $this->json(['status' => 'error', 'message' => $result], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $this->addFlash('success', 'Brouillon enregistré : retrouve-le sur ton profil ou dans « + Critique ».');
            $this->addFlash('highlight', 'brouillon-' . $result->getId());

            return $this->json([
                'status' => 'success',
                'redirect' => $this->generateUrl('app_profile'),
            ]);
        }

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Anti-spam : une publication toutes les 15 secondes par utilisateur
            $limit = $publishLimiter->create('user_' . $user->getId())->consume();
            if (!$limit->isAccepted()) {
                return $this->json([
                    'status' => 'error',
                    'message' => 'Doucement : il faut attendre 15 secondes entre deux publications.',
                ], Response::HTTP_TOO_MANY_REQUESTS);
            }

            // Révision : l'utilisateur avait déjà publié une critique sur cet album (album nouveau = première critique)
            $isRevision = $album->getId() !== null
                && $em->getRepository(Review::class)->count(['user' => $user, 'album' => $album]) > 0;

            $review->setAlbum($album);
            $review->setUser($user);
            $review->setCreatedAt(new \DateTimeImmutable());

            $em->persist($review);
            // Le brouillon devient la critique publiée
            if ($draft) {
                $em->remove($draft);
            }
            $em->flush();

            $this->addFlash('success', $isRevision ? 'Révision publiée.' : 'Critique publiée.');
            $this->addFlash('highlight', 'critique-' . $review->getId());

            return $this->json([
                'status' => 'success',
                'redirect' => $this->generateUrl('app_profile')
            ]);
        }

        return $this->render('post/_modal_write.html.twig', [
            'form' => $form->createView(),
            'album' => $album,
            // Mention « brouillon repris » seulement à l'ouverture (pas sur un formulaire réaffiché avec erreurs)
            'draft' => $request->isMethod('POST') ? null : $draft,
        ]);
    }


    #[Route('/modal/edit/{id}', name: 'app_modal_edit', methods: ['GET', 'POST'])]
    public function modalEdit(Review $review, Request $request, \Doctrine\ORM\EntityManagerInterface $em): Response
    {
        if (!$this->getUser() || $this->getUser() !== $review->getUser()) {
            return new Response('Non autorisé', 403);
        }

        $form = $this->createForm(ReviewType::class, $review, [
            'action' => $this->generateUrl('app_modal_edit', ['id' => $review->getId()]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $em->flush();
            $this->addFlash('success', 'Critique modifiée.');
            $this->addFlash('highlight', 'critique-' . $review->getId());

            return $this->json([
                'status' => 'success',
                'redirect' => $this->generateUrl('app_profile')
            ]);
        }

        return $this->render('post/_modal_edit.html.twig', [
            'form' => $form->createView(),
            'review' => $review,
        ]);
    }

    #[Route('/post/delete/{id}', name: 'app_post_delete', methods: ['POST'])]
    public function delete(Review $review, Request $request, \Doctrine\ORM\EntityManagerInterface $em, PinnedAlbums $pinnedAlbums): Response
    {
        if (!$this->getUser() || $this->getUser() !== $review->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $submittedToken = $request->request->get('_token');
        if ($this->isCsrfTokenValid('delete_review_' . $review->getId(), $submittedToken)) {
            $user = $review->getUser();
            $album = $review->getAlbum();
            $em->remove($review);
            $em->flush();
            // Dernière critique de l'album : il n'a plus sa place parmi les albums épinglés
            $unpinned = $album && $pinnedAlbums->removeIfNotReviewed($user, $album);
            $this->addFlash('success', $unpinned ? 'Critique supprimée, album retiré des épinglés.' : 'Critique supprimée.');
        } else {
            $this->addFlash('error', 'La demande a expiré, recharge la page et réessaie.');
        }

        return $this->redirectToRoute('app_profile');
    }

    /** Critique entière, quand le texte ne tient pas dans la carte ou n'est pas affiché (mode liste). */
    #[Route('/modal/review/{id}', name: 'app_modal_review', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function modalReview(Review $review): Response
    {
        return $this->render('post/_modal_review.html.twig', ['review' => $review]);
    }

    #[Route('/modal/history/{id}', name: 'app_modal_history', methods: ['GET'])]
    public function modalHistory(Review $review, \App\Repository\ReviewRepository $reviewRepository): Response
    {
        // Récupère tous les avis de CET utilisateur pour CET album, du plus récent au plus ancien
        $allUserReviews = $reviewRepository->findBy(
            ['album' => $review->getAlbum(), 'user' => $review->getUser()],
            ['createdAt' => 'DESC']
        );

        return $this->render('post/_modal_history.html.twig', [
            'album' => $review->getAlbum(),
            'reviews' => $allUserReviews,
            'reviewUser' => $review->getUser(),
        ]);
    }
}