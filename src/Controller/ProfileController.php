<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ChangeEmailFormType;
use App\Form\ChangePasswordFormType;
use App\Form\ProfileFormType;
use App\Repository\ResetPasswordRequestRepository;
use App\Repository\ReviewRepository;
use App\Service\AccountDeleter;
use App\Service\AccountMailer;
use App\Service\AvatarUploader;
use App\Service\EmailChangeManager;
use App\Service\PinnedAlbums;
use App\Service\PlaceholderEmailChecker;
use App\Service\ReviewDrafts;
use App\Util\ReviewView;
use App\Util\SearchQuery;
use App\Util\TextSanitizer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class ProfileController extends AbstractController
{
    public function __construct(
        private AccountDeleter $accountDeleter,
        private EmailChangeManager $emailChangeManager,
        private PlaceholderEmailChecker $placeholderEmails,
    ) {
    }

    #[Route('/profile', name: 'app_profile')]
    public function profile(): Response
    {
        /** @var User|null $user */
        $user = $this->getUser();
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }

        return $this->redirectToRoute('app_profile_show', [
            'username' => $user->getUsername()
        ]);
    }

    #[Route('/profile/edit', name: 'app_profile_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        EntityManagerInterface $em,
        Security $security,
        AvatarUploader $avatarUploader,
        #[Autowire('%app.avatar_dir%')] string $avatarDir
    ): Response {
        /** @var User|null $user */
        $user = $this->getUser();
        if (!$user) {
            return $this->redirectToRoute('app_login');
        }

        $oldUsername = $user->getUsername();
        $form = $this->createForm(ProfileFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && !$form->isValid()) {
            // Annule les modifications en mémoire pour ne pas désynchroniser la session
            $em->refresh($user);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $filesystem = new Filesystem();
            $oldAvatar = $user->getAvatar();

            /** @var UploadedFile|null $avatarFile */
            $avatarFile = $form->get('avatarFile')->getData();

            if ($avatarFile) {
                try {
                    $user->setAvatar($avatarUploader->upload($avatarFile));
                } catch (\RuntimeException) {
                    $em->refresh($user);
                    $form->get('avatarFile')->addError(new FormError('Impossible de lire cette image, essaie avec un autre fichier.'));

                    return $this->renderEditPage($user, profileForm: $form);
                }
            } elseif ($form->get('removeAvatar')->getData()) {
                $user->setAvatar(null);
            }

            if ($oldAvatar && $oldAvatar !== $user->getAvatar()) {
                $filesystem->remove($avatarDir . '/' . $oldAvatar);
            }

            $em->flush();

            // L'identifiant de session est le pseudo : on régénère le token s'il a changé
            if ($user->getUsername() !== $oldUsername) {
                $security->login($user, 'form_login', 'main');
            }

            $this->addFlash('success', 'Profil mis à jour.');

            return $this->redirectToRoute('app_profile_show', [
                'username' => $user->getUsername(),
            ]);
        }

        return $this->renderEditPage($user, profileForm: $form);
    }

    /**
     * Demande de changement d'adresse e-mail (identifiant de connexion) : mot de passe actuel redemandé,
     * tentatives limitées pour empêcher de deviner le mot de passe depuis une session ouverte.
     * L'adresse ne change qu'après le clic sur le lien envoyé à la nouvelle adresse (EmailChangeController).
     */
    #[Route('/profile/email', name: 'app_profile_email', methods: ['POST'])]
    public function changeEmail(
        Request $request,
        EntityManagerInterface $em,
        LoggerInterface $logger,
        #[Autowire(service: 'limiter.account_settings')] RateLimiterFactoryInterface $settingsLimiter
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $emailForm = $this->createEmailForm();
        $emailForm->handleRequest($request);

        if (!$emailForm->isSubmitted()) {
            return $this->redirectToRoute('app_profile_edit');
        }

        if (!$settingsLimiter->create('user_' . $user->getId())->consume()->isAccepted()) {
            $emailForm->addError(new FormError('Trop de tentatives : réessaie dans quelques minutes.'));

            return $this->renderEditPage($user, emailForm: $emailForm, status: Response::HTTP_TOO_MANY_REQUESTS);
        }

        if ($emailForm->isValid()) {
            $newEmail = mb_strtolower((string) TextSanitizer::line($emailForm->get('newEmail')->getData()));

            if ($newEmail === $user->getEmail()) {
                $emailForm->get('newEmail')->addError(new FormError('C\'est déjà ton adresse actuelle.'));
            } elseif ($this->emailChangeManager->isEmailTaken($newEmail)) {
                $emailForm->get('newEmail')->addError(new FormError('Cette adresse est déjà utilisée.'));
            } elseif ($this->placeholderEmails->isPlaceholder($newEmail)) {
                $emailForm->get('newEmail')->addError(new FormError('Saisis une adresse e-mail réelle.'));
            } elseif ($this->placeholderEmails->isPlaceholder($user->getEmail())) {
                // Compte bêta à adresse provisoire : impossible de prévenir l'ancienne adresse ou d'attendre une
                // confirmation venant d'elle, le premier changement est donc immédiat
                $this->emailChangeManager->removePending($user);
                $user->setEmail($newEmail);
                $em->flush();
                $this->addFlash('success', sprintf(
                    'Adresse enregistrée : connecte-toi désormais avec %s. Tu peux maintenant changer ton mot de passe.',
                    $newEmail,
                ));

                return $this->redirectToRoute('app_profile_edit');
            } else {
                try {
                    $pending = $this->emailChangeManager->request($user, $newEmail);
                    $this->addFlash('success', sprintf(
                        'Lien de confirmation envoyé à %s (valable %s). Ton adresse changera quand tu l\'auras ouvert.',
                        $newEmail,
                        AccountMailer::validity($pending->getExpiresAt()),
                    ));

                    return $this->redirectToRoute('app_profile_edit');
                } catch (TransportExceptionInterface $e) {
                    $logger->error('E-mail de confirmation non envoyé : {message}', ['message' => $e->getMessage()]);
                    $emailForm->addError(new FormError('L\'e-mail de confirmation n\'a pas pu être envoyé. Réessaie dans quelques minutes.'));
                }
            }
        }

        return $this->renderEditPage($user, emailForm: $emailForm);
    }

    /**
     * Renvoi du lien de confirmation de la nouvelle adresse (au plus un toutes les 15 minutes).
     */
    #[Route('/profile/email/resend', name: 'app_profile_email_resend', methods: ['POST'])]
    public function resendEmailConfirmation(Request $request, LoggerInterface $logger): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $pending = $this->emailChangeManager->findPending($user);

        if (!$this->isCsrfTokenValid('email_change_resend', $request->request->getString('_token'))) {
            $this->addFlash('error', 'La demande a expiré, recharge la page et réessaie.');
        } elseif (!$pending) {
            $this->addFlash('error', 'Aucun changement d\'adresse en attente.');
        } elseif (($wait = $this->emailChangeManager->secondsBeforeResend($pending)) > 0) {
            $this->addFlash('error', sprintf('Un lien vient d\'être envoyé : attends encore %d min avant d\'en redemander un.', (int) ceil($wait / 60)));
        } else {
            try {
                $this->emailChangeManager->resend($pending);
                $this->addFlash('success', sprintf('Nouveau lien envoyé à %s. Le précédent ne fonctionne plus.', $pending->getNewEmail()));
            } catch (TransportExceptionInterface $e) {
                $logger->error('E-mail de confirmation non renvoyé : {message}', ['message' => $e->getMessage()]);
                $this->addFlash('error', 'L\'e-mail n\'a pas pu être envoyé. Réessaie dans quelques minutes.');
            }
        }

        return $this->redirectToRoute('app_profile_edit');
    }

    /**
     * Annulation, depuis le profil, du changement d'adresse en attente.
     */
    #[Route('/profile/email/cancel', name: 'app_profile_email_cancel', methods: ['POST'])]
    public function cancelEmailChange(Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('email_change_cancel', $request->request->getString('_token'))) {
            $this->addFlash('error', 'La demande a expiré, recharge la page et réessaie.');
        } else {
            $this->emailChangeManager->removePending($user);
            $this->addFlash('success', 'Changement d\'adresse annulé.');
        }

        return $this->redirectToRoute('app_profile_edit');
    }

    /**
     * Changement de mot de passe : mot de passe actuel redemandé (mêmes limites que l'e-mail).
     * Les autres sessions sont déconnectées par Symfony (le hash enregistré dans la session ne correspond plus) ;
     * la session en cours est reconnectée. Une alerte part à l'adresse du compte.
     */
    #[Route('/profile/password', name: 'app_profile_password', methods: ['POST'])]
    public function changePassword(
        Request $request,
        EntityManagerInterface $em,
        Security $security,
        UserPasswordHasherInterface $passwordHasher,
        ResetPasswordRequestRepository $resetRequests,
        AccountMailer $mailer,
        LoggerInterface $logger,
        #[Autowire(service: 'limiter.account_settings')] RateLimiterFactoryInterface $settingsLimiter
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        // Adresse provisoire de bêta : l'alerte et le « mot de passe oublié » n'arriveraient nulle part
        if ($this->placeholderEmails->isPlaceholder($user->getEmail())) {
            $this->addFlash('error', 'Change d\'abord ton adresse e-mail : ton adresse actuelle est provisoire.');

            return $this->redirectToRoute('app_profile_edit');
        }

        $passwordForm = $this->createPasswordForm();
        $passwordForm->handleRequest($request);

        if (!$passwordForm->isSubmitted()) {
            return $this->redirectToRoute('app_profile_edit');
        }

        if (!$settingsLimiter->create('user_' . $user->getId())->consume()->isAccepted()) {
            $passwordForm->addError(new FormError('Trop de tentatives : réessaie dans quelques minutes.'));

            return $this->renderEditPage($user, passwordForm: $passwordForm, status: Response::HTTP_TOO_MANY_REQUESTS);
        }

        if (!$passwordForm->isValid()) {
            return $this->renderEditPage($user, passwordForm: $passwordForm);
        }

        $user->setPassword($passwordHasher->hashPassword($user, (string) $passwordForm->get('newPassword')->getData()));
        // Les liens « mot de passe oublié » encore valables ne servent plus à rien
        $resetRequests->removeRequests($user);
        $em->flush();

        $security->login($user, 'form_login', 'main');

        try {
            $mailer->sendPasswordChanged($user);
        } catch (TransportExceptionInterface $e) {
            $logger->error('Alerte « mot de passe modifié » non envoyée : {message}', ['message' => $e->getMessage()]);
        }

        $this->addFlash('success', 'Mot de passe modifié. Tes autres appareils ont été déconnectés.');

        return $this->redirectToRoute('app_profile_edit');
    }

    /**
     * Ancre dans l'adresse d'envoi : le navigateur revient sur la bonne ligne, message d'erreur visible.
     *
     * @return FormInterface<array<string, mixed>|null>
     */
    private function createEmailForm(): FormInterface
    {
        return $this->createForm(ChangeEmailFormType::class, null, [
            'action' => $this->generateUrl('app_profile_email', ['_fragment' => 'adresse-email']),
        ]);
    }

    /**
     * @return FormInterface<array<string, mixed>|null>
     */
    private function createPasswordForm(): FormInterface
    {
        return $this->createForm(ChangePasswordFormType::class, null, [
            'action' => $this->generateUrl('app_profile_password', ['_fragment' => 'mot-de-passe']),
        ]);
    }

    /**
     * Page « Modifier le profil » : profil, adresse e-mail, mot de passe et suppression du compte.
     * Un formulaire soumis et invalide donne une réponse 422 (voir AbstractController::render()).
     *
     * @param FormInterface<User>|null                       $profileForm
     * @param FormInterface<array<string, mixed>|null>|null $emailForm
     * @param FormInterface<array<string, mixed>|null>|null $passwordForm
     */
    private function renderEditPage(
        User $user,
        ?FormInterface $profileForm = null,
        ?FormInterface $emailForm = null,
        ?FormInterface $passwordForm = null,
        int $status = Response::HTTP_OK
    ): Response {
        return $this->render('profile/edit.html.twig', [
            'form' => $profileForm ?? $this->createForm(ProfileFormType::class, $user),
            'emailForm' => $emailForm ?? $this->createEmailForm(),
            'passwordForm' => $passwordForm ?? $this->createPasswordForm(),
            'pendingEmailChange' => $this->emailChangeManager->findPending($user),
            'hasPlaceholderEmail' => $this->placeholderEmails->isPlaceholder($user->getEmail()),
            'reviewCount' => $this->accountDeleter->countReviews($user),
        ], $status === Response::HTTP_OK ? null : new Response('', $status));
    }

    /**
     * Suppression définitive du compte (droit à l'effacement) : mot de passe redemandé, jeton CSRF obligatoire.
     */
    #[Route('/profile/delete', name: 'app_profile_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        AccountDeleter $accountDeleter,
        UserPasswordHasherInterface $passwordHasher,
        TokenStorageInterface $tokenStorage
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('delete_account', $request->request->getString('_token'))) {
            $this->addFlash('error', 'La demande a expiré, recharge la page et réessaie.');

            return $this->redirectToRoute('app_profile_edit');
        }

        if (!$passwordHasher->isPasswordValid($user, $request->request->getString('password'))) {
            $this->addFlash('error', 'Mot de passe incorrect : ton compte n\'a pas été supprimé.');

            return $this->redirectToRoute('app_profile_edit');
        }

        $accountDeleter->delete($user);

        // Déconnexion : on oublie l'utilisateur et on repart d'une session vierge
        $tokenStorage->setToken(null);
        $request->getSession()->invalidate();
        $this->addFlash('success', 'Ton compte et toutes tes critiques ont été supprimés.');

        return $this->redirectToRoute('app_home');
    }

    #[Route('/user/{username}', name: 'app_profile_show')]
    public function show(
        #[MapEntity(mapping: ['username' => 'username'])] User $user,
        Request $request,
        ReviewRepository $reviewRepository,
        ReviewDrafts $reviewDrafts,
        PinnedAlbums $pinnedAlbums
    ): Response {
        $q = SearchQuery::normalize($request->query->get('q'));

        $reviews = $q !== ''
            ? $reviewRepository->searchInUserReviews($user, $q)
            : $reviewRepository->findBy(['user' => $user], ['createdAt' => 'DESC']);

        $pins = $pinnedAlbums->listFor($user);
        $pinnedAlbumIds = array_map(static fn ($pin) => (int) $pin->getAlbum()->getId(), $pins);

        $response = $this->render('profile/index.html.twig', [
            'view' => ReviewView::resolve($request, 'profile', ReviewView::LIST),
            'user' => $user,
            'pins' => $pins,
            'pinnedAlbumIds' => $pinnedAlbumIds,
            // Note affichée sous la pochette : celle de la dernière révision, même pendant une recherche
            'pinReviews' => $reviewRepository->findLatestByAlbum($user, $pinnedAlbumIds),
            'maxPins' => PinnedAlbums::MAX_PER_USER,
            'reviews' => $reviews,
            'q' => $q,
            'stats' => $reviewRepository->getUserStats($user),
            // Brouillons : visibles uniquement par le propriétaire du profil
            'drafts' => $this->getUser() instanceof User && $this->getUser()->getId() === $user->getId() ? $reviewDrafts->listFor($user) : [],
        ]);

        return ReviewView::remember($request, $response, 'profile');
    }
}