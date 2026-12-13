<?php

namespace App\Controller;

use App\Entity\ReviewDraft;
use App\Entity\User;
use App\Service\ReviewDrafts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Suppression d'un brouillon de critique (la reprise passe par la modale d'écriture).
 */
class DraftController extends AbstractController
{
    #[Route('/draft/{id}/delete', name: 'app_draft_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(ReviewDraft $draft, Request $request, ReviewDrafts $reviewDrafts): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }
        if ($draft->getUser()->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException();
        }

        if (!$this->isCsrfTokenValid('delete_draft' . $draft->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', 'La demande a expiré, recharge la page et réessaie.');
        } else {
            $reviewDrafts->remove($draft);
            $this->addFlash('success', 'Brouillon supprimé.');
        }

        return $this->redirectToRoute('app_profile');
    }
}
