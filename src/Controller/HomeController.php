<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\ReviewRepository;
use App\Repository\UserRepository;
use App\Service\PinnedAlbums;
use App\Util\FeedCursor;
use App\Util\ReviewView;
use App\Util\SearchQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class HomeController extends AbstractController
{
    /** Critiques affichées au départ, puis à chaque « Voir plus de critiques » */
    private const PER_PAGE = 24;

    #[Route('/', name: 'app_home')]
public function index(
    Request $request, 
    ReviewRepository $reviewRepository, 
    UserRepository $userRepository,
    PinnedAlbums $pinnedAlbums
): Response {
    $q = SearchQuery::normalize($request->query->get('q'));

    // Une critique de plus que nécessaire : on sait ainsi s'il en reste à charger
    $reviews = $reviewRepository->findFeed($q, FeedCursor::parse($request->query->all()['after'] ?? null), self::PER_PAGE + 1);
    $hasMore = count($reviews) > self::PER_PAGE;
    $reviews = array_slice($reviews, 0, self::PER_PAGE);

    // On récupère les utilisateurs correspondants
    $users = $q !== '' ? $userRepository->searchByUsername($q) : [];

    $user = $this->getUser();

    $response = $this->render('home/index.html.twig', [
    'view' => ReviewView::resolve($request, 'home', ReviewView::GRID),
    // Albums épinglés de l'utilisateur connecté : état du bouton « Épingler » sur ses critiques
    'pinnedAlbumIds' => $user instanceof User ? $pinnedAlbums->albumIdsFor($user) : [],
    'reviews' => $reviews,
    'total' => $reviewRepository->countFeed($q),
    'nextCursor' => $hasMore ? FeedCursor::after($reviews[self::PER_PAGE - 1]) : null,
    'users' => $users,
    'q' => $q,
    'query' => $q, // 👈 Ajoute cette ligne si ton template attend "query"
]);

    return ReviewView::remember($request, $response, 'home');
}
}