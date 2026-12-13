<?php

namespace App\Controller;

use App\Entity\EmailChangeRequest;
use App\Entity\User;
use App\Service\EmailChangeManager;
use App\Util\EmailMask;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Liens reçus par e-mail lors d'un changement d'adresse : confirmation (nouvelle adresse) et annulation (ancienne).
 *
 * Le lien n'agit jamais directement : il mène à une page avec un bouton (POST + CSRF), pour que les antivirus
 * des messageries qui « ouvrent » les liens ne confirment ni n'annulent rien à la place de l'utilisateur.
 * Le jeton est rangé en session puis retiré de l'URL (il ne fuit pas dans l'historique ni via le Referer).
 * Pas besoin d'être connecté : le jeton secret prouve l'accès à la boîte mail.
 */
class EmailChangeController extends AbstractController
{
    private const CONFIRM_SESSION_KEY = 'email_change_confirm_token';
    private const CANCEL_SESSION_KEY = 'email_change_cancel_token';

    public function __construct(private EmailChangeManager $emailChangeManager)
    {
    }

    #[Route('/email/confirm/{token}', name: 'app_email_change_confirm_link', methods: ['GET'])]
    public function confirmLink(Request $request, string $token): Response
    {
        $request->getSession()->set(self::CONFIRM_SESSION_KEY, $token);

        return $this->redirectToRoute('app_email_change_confirm');
    }

    #[Route('/email/confirm', name: 'app_email_change_confirm', methods: ['GET', 'POST'])]
    public function confirm(Request $request): Response
    {
        $session = $request->getSession();
        $token = $session->get(self::CONFIRM_SESSION_KEY);
        $pending = is_string($token) ? $this->emailChangeManager->findByConfirmToken($token) : null;

        if (!$pending) {
            $session->remove(self::CONFIRM_SESSION_KEY);

            return $this->invalidLink('Ce lien de confirmation est invalide ou a expiré. Refais la demande depuis « Modifier le profil ».');
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('email_change_confirm', $request->request->getString('_token'))) {
                $this->addFlash('error', 'La demande a expiré, réessaie.');

                return $this->redirectToRoute('app_email_change_confirm');
            }

            $session->remove(self::CONFIRM_SESSION_KEY);
            $user = $pending->getUser();
            $newEmail = $pending->getNewEmail();

            if (!$this->emailChangeManager->confirm($pending)) {
                return $this->invalidLink('Cette adresse est désormais utilisée par un autre compte : le changement est annulé.');
            }

            $this->addFlash('success', sprintf('Adresse e-mail confirmée : connecte-toi désormais avec %s.', $newEmail));

            return $this->redirectAfterAction($user);
        }

        return $this->render('email_change/confirm.html.twig', [
            'pending' => $pending,
        ]);
    }

    #[Route('/email/cancel/{token}', name: 'app_email_change_cancel_link', methods: ['GET'])]
    public function cancelLink(Request $request, string $token): Response
    {
        $request->getSession()->set(self::CANCEL_SESSION_KEY, $token);

        return $this->redirectToRoute('app_email_change_cancel');
    }

    #[Route('/email/cancel', name: 'app_email_change_cancel', methods: ['GET', 'POST'])]
    public function cancel(Request $request): Response
    {
        $session = $request->getSession();
        $token = $session->get(self::CANCEL_SESSION_KEY);
        $pending = is_string($token) ? $this->emailChangeManager->findByCancelToken($token) : null;

        if (!$pending) {
            $session->remove(self::CANCEL_SESSION_KEY);

            return $this->invalidLink('Ce lien d\'annulation est invalide ou a expiré : la demande a peut-être déjà été annulée, confirmée ou a expiré d\'elle-même.');
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('email_change_cancel_link', $request->request->getString('_token'))) {
                $this->addFlash('error', 'La demande a expiré, réessaie.');

                return $this->redirectToRoute('app_email_change_cancel');
            }

            $session->remove(self::CANCEL_SESSION_KEY);
            $user = $pending->getUser();
            $this->emailChangeManager->cancel($pending);
            $this->addFlash('success', 'Demande annulée : ton adresse e-mail ne change pas. Par sécurité, change aussi ton mot de passe.');

            return $this->redirectAfterAction($user);
        }

        return $this->render('email_change/cancel.html.twig', [
            'pending' => $pending,
            'maskedEmail' => EmailMask::mask($pending->getNewEmail()),
        ]);
    }

    /**
     * Connecté au compte concerné → paramètres du compte ; sinon → page de connexion.
     */
    private function redirectAfterAction(User $user): Response
    {
        $current = $this->getUser();
        if ($current instanceof User && $current->getId() === $user->getId()) {
            return $this->redirectToRoute('app_profile_edit');
        }

        return $this->redirectToRoute('app_login');
    }

    private function invalidLink(string $message): Response
    {
        return $this->render('email_change/invalid.html.twig', [
            'message' => $message,
        ], new Response('', Response::HTTP_GONE));
    }
}
