<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\ResetPasswordFormType;
use App\Form\ResetPasswordRequestFormType;
use App\Repository\UserRepository;
use App\Service\AccountMailer;
use App\Util\TextSanitizer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordToken;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * « Mot de passe oublié » (symfonycasts/reset-password-bundle) :
 * demande → e-mail avec lien (30 min, usage unique) → nouveau mot de passe → page de connexion.
 *
 * La réponse à une demande est toujours la même, que l'adresse ait un compte ou non :
 * on ne révèle pas quelles adresses sont inscrites.
 */
#[Route('/reset-password')]
class ResetPasswordController extends AbstractController
{
    use ResetPasswordControllerTrait;

    public function __construct(
        private ResetPasswordHelperInterface $resetPasswordHelper,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('', name: 'app_forgot_password_request', methods: ['GET', 'POST'])]
    public function request(
        Request $request,
        UserRepository $users,
        AccountMailer $mailer,
        #[Autowire(service: 'limiter.password_reset_request')] RateLimiterFactoryInterface $requestLimiter
    ): Response {
        // Depuis « Modifier mon profil » : l'adresse du compte connecté est déjà remplie
        $user = $this->getUser();
        $form = $this->createForm(ResetPasswordRequestFormType::class, $user instanceof User ? ['email' => $user->getEmail()] : null);
        $form->handleRequest($request);

        if ($form->isSubmitted() && !$requestLimiter->create($request->getClientIp())->consume()->isAccepted()) {
            $form->addError(new FormError('Trop de demandes depuis ta connexion : réessaie dans une heure.'));

            return $this->render('reset_password/request.html.twig', ['form' => $form], new Response('', Response::HTTP_TOO_MANY_REQUESTS));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $email = mb_strtolower((string) TextSanitizer::line($form->get('email')->getData()));
            $user = $users->findOneBy(['email' => $email]);

            $resetToken = $user ? $this->sendResetEmail($user, $mailer) : null;

            // Jeton factice si aucun e-mail n'est parti : la page suivante est identique dans tous les cas
            $this->setTokenObjectInSession($resetToken ?? $this->resetPasswordHelper->generateFakeResetToken());

            return $this->redirectToRoute('app_check_email');
        }

        return $this->render('reset_password/request.html.twig', ['form' => $form]);
    }

    #[Route('/check-email', name: 'app_check_email', methods: ['GET'])]
    public function checkEmail(): Response
    {
        $resetToken = $this->getTokenObjectFromSession();
        if (null === $resetToken) {
            return $this->redirectToRoute('app_forgot_password_request');
        }

        return $this->render('reset_password/check_email.html.twig', [
            'validity' => AccountMailer::validity(new \DateTimeImmutable(sprintf('+%d seconds', $this->resetPasswordHelper->getTokenLifetime()))),
        ]);
    }

    #[Route('/reset/{token}', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function reset(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        AccountMailer $mailer,
        ?string $token = null
    ): Response {
        if ($token) {
            // Le jeton est rangé en session puis retiré de l'URL (historique, Referer, scripts tiers)
            $this->storeTokenInSession($token);

            return $this->redirectToRoute('app_reset_password');
        }

        $token = $this->getTokenFromSession();
        if (null === $token) {
            return $this->invalidLink();
        }

        try {
            /** @var User $user */
            $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        } catch (ResetPasswordExceptionInterface) {
            $this->cleanSessionAfterReset();

            return $this->invalidLink();
        }

        $form = $this->createForm(ResetPasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Lien à usage unique
            $this->resetPasswordHelper->removeResetRequest($token);

            $user->setPassword($passwordHasher->hashPassword($user, (string) $form->get('newPassword')->getData()));
            $this->em->flush();
            $this->cleanSessionAfterReset();

            try {
                $mailer->sendPasswordChanged($user);
            } catch (TransportExceptionInterface $e) {
                $this->logger->error('Alerte « mot de passe modifié » non envoyée : {message}', ['message' => $e->getMessage()]);
            }

            $this->addFlash('success', 'Mot de passe modifié : connecte-toi avec ton nouveau mot de passe.');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('reset_password/reset.html.twig', ['form' => $form]);
    }

    /**
     * Envoie le lien ; renvoie null si rien n'est parti (limite de 15 minutes, panne d'envoi).
     */
    private function sendResetEmail(User $user, AccountMailer $mailer): ?ResetPasswordToken
    {
        try {
            $resetToken = $this->resetPasswordHelper->generateResetToken($user);
        } catch (ResetPasswordExceptionInterface) {
            // Un lien a déjà été envoyé il y a moins de 15 minutes : rien de plus (et rien ne le laisse deviner)
            return null;
        }

        try {
            $mailer->sendPasswordReset($user, $resetToken->getToken(), $resetToken->getExpiresAt());
        } catch (TransportExceptionInterface $e) {
            // Envoi raté : la demande est retirée pour que l'utilisateur puisse réessayer tout de suite
            $this->resetPasswordHelper->removeResetRequest($resetToken->getToken());
            $this->logger->error('E-mail de réinitialisation non envoyé : {message}', ['message' => $e->getMessage()]);

            return null;
        }

        return $resetToken;
    }

    private function invalidLink(): Response
    {
        $this->addFlash('error', 'Ce lien de réinitialisation est invalide ou a expiré : fais une nouvelle demande.');

        return $this->redirectToRoute('app_forgot_password_request');
    }
}
