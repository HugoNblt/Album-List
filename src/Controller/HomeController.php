<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\ReviewRepository;
use App\Repository\UserRepository;
use App\Service\PinnedAlbums;
use App\Util\ReviewView;
use App\Util\SearchQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
public function index(
    Request $request, 
    ReviewRepository $reviewRepository, 
    UserRepository $userRepository,
    PinnedAlbums $pinnedAlbums
): Response {
    $q = SearchQuery::normalize($request->query->get('q'));

    if ($q !== '') {
        $reviews = $reviewRepository->search($q);
        // On récupère les utilisateurs correspondants
        $users = $userRepository->searchByUsername($q);
    } else {
        $reviews = $reviewRepository->findBy([], ['createdAt' => 'DESC']);
        $users = [];
    }

    $user = $this->getUser();

    $response = $this->render('home/index.html.twig', [
    'view' => ReviewView::resolve($request, 'home', ReviewView::GRID),
    // Albums épinglés de l'utilisateur connecté : état du bouton « Épingler » sur ses critiques
    'pinnedAlbumIds' => $user instanceof User ? $pinnedAlbums->albumIdsFor($user) : [],
    'reviews' => $reviews,
    'users' => $users,
    'q' => $q,
    'query' => $q, // 👈 Ajoute cette ligne si ton template attend "query"
]);

    return ReviewView::remember($request, $response, 'home');
}
}