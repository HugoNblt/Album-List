<?php

namespace App\Service;

use App\Entity\EmailChangeRequest;
use App\Entity\User;
use App\Repository\EmailChangeRequestRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Changement d'adresse e-mail en deux temps :
 *  1. demande (mot de passe vérifié par le formulaire) → lien de confirmation à la nouvelle adresse
 *     + alerte avec lien d'annulation à l'ancienne ;
 *  2. confirmation via le lien → l'adresse change, l'ancienne adresse est prévenue.
 */
class EmailChangeManager
{
    public function __construct(
        private EntityManagerInterface $em,
        private EmailChangeRequestRepository $requests,
        private UserRepository $users,
        private AccountMailer $mailer,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        #[Autowire('%app.email_change_lifetime%')] private int $lifetime,
        #[Autowire('%app.email_resend_delay%')] private int $resendDelay,
    ) {
    }

    public function findPending(User $user): ?EmailChangeRequest
    {
        return $this->requests->findOneBy(['user' => $user]);
    }

    public function isEmailTaken(string $email): bool
    {
        return $this->users->findOneBy(['email' => $email]) !== null;
    }

    /**
     * Remplace l'éventuelle demande en cours et envoie les deux e-mails.
     * Si l'envoi échoue, la demande est retirée et l'exception remonte.
     *
     * @throws TransportExceptionInterface
     */
    public function request(User $user, string $newEmail): EmailChangeRequest
    {
        $this->removePending($user);

        $now = $this->now();
        $confirmToken = self::generateToken();
        $cancelToken = self::generateToken();
        $request = new EmailChangeRequest(
            $user,
            $newEmail,
            self::hash($confirmToken),
            self::hash($cancelToken),
            $now,
            $now->modify(sprintf('+%d seconds', $this->lifetime)),
        );
        $this->em->persist($request);
        $this->em->flush();

        try {
            $this->mailer->sendEmailChangeConfirmation($user, $newEmail, $confirmToken, $request->getExpiresAt());
        } catch (TransportExceptionInterface $e) {
            $this->em->remove($request);
            $this->em->flush();

            throw $e;
        }

        try {
            $this->mailer->sendEmailChangeRequested($user, $newEmail, $cancelToken, $request->getExpiresAt());
        } catch (TransportExceptionInterface $e) {
            // Le lien de confirmation est parti : on garde la demande, l'alerte n'est qu'une sécurité en plus
            $this->logger->error('Alerte de changement d\'e-mail non envoyée : {message}', ['message' => $e->getMessage()]);
        }

        return $request;
    }

    /**
     * Secondes à attendre avant de pouvoir renvoyer le lien (0 = possible maintenant).
     */
    public function secondsBeforeResend(EmailChangeRequest $request): int
    {
        $elapsed = $this->now()->getTimestamp() - $request->getLastSentAt()->getTimestamp();

        return max(0, $this->resendDelay - $elapsed);
    }

    /**
     * Nouveau lien de confirmation (l'ancien ne fonctionne plus), délai de validité repris à zéro.
     *
     * @throws TransportExceptionInterface
     */
    public function resend(EmailChangeRequest $request): void
    {
        $now = $this->now();
        $confirmToken = self::generateToken();
        $request->renewConfirmToken(self::hash($confirmToken), $now, $now->modify(sprintf('+%d seconds', $this->lifetime)));

        $this->mailer->sendEmailChangeConfirmation($request->getUser(), $request->getNewEmail(), $confirmToken, $request->getExpiresAt());
        $this->em->flush();
    }

    public function findByConfirmToken(string $token): ?EmailChangeRequest
    {
        return $this->findValid(['confirmTokenHash' => self::hash($token)]);
    }

    public function findByCancelToken(string $token): ?EmailChangeRequest
    {
        return $this->findValid(['cancelTokenHash' => self::hash($token)]);
    }

    /**
     * Applique le changement. Renvoie false (et supprime la demande) si l'adresse a été prise entre-temps.
     */
    public function confirm(EmailChangeRequest $request): bool
    {
        $user = $request->getUser();
        $oldEmail = (string) $user->getEmail();
        $newEmail = $request->getNewEmail();

        $this->em->remove($request);

        if ($this->isEmailTaken($newEmail)) {
            $this->em->flush();

            return false;
        }

        $user->setEmail($newEmail);
        $this->em->flush();

        try {
            $this->mailer->sendEmailChanged($user, $oldEmail);
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Alerte « adresse modifiée » non envoyée : {message}', ['message' => $e->getMessage()]);
        }

        return true;
    }

    public function cancel(EmailChangeRequest $request): void
    {
        $this->em->remove($request);
        $this->em->flush();
    }

    public function removePending(User $user): void
    {
        $pending = $this->findPending($user);
        if ($pending) {
            $this->cancel($pending);
        }
    }

    /**
     * @param array<string, string> $criteria
     */
    private function findValid(array $criteria): ?EmailChangeRequest
    {
        $request = $this->requests->findOneBy($criteria);

        if ($request && $request->isExpired($this->now())) {
            $this->cancel($request);

            return null;
        }

        return $request;
    }

    private function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now());
    }

    private static function generateToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
