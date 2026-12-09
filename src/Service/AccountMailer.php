<?php

namespace App\Service;

use App\Entity\User;
use App\Util\EmailMask;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * E-mails de sécurité du compte (HTML aux couleurs de l'app + version texte).
 * L'expéditeur est fixé globalement (MAILER_SENDER, config/packages/mailer.yaml).
 * Les envois sont synchrones : une panne du fournisseur lève une TransportExceptionInterface.
 * Rien n'est envoyé aux adresses provisoires des comptes bêta (elles n'existent pas : rebonds chez Brevo).
 */
class AccountMailer
{
    public function __construct(
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        private PlaceholderEmailChecker $placeholderEmails,
    ) {
    }

    /**
     * Lien « mot de passe oublié ».
     *
     * @throws TransportExceptionInterface
     */
    public function sendPasswordReset(User $user, string $token, \DateTimeInterface $expiresAt): void
    {
        $this->send($this->createEmail((string) $user->getEmail(), 'Réinitialise ton mot de passe', 'password_reset', [
            'user' => $user,
            'url' => $this->url('app_reset_password', ['token' => $token]),
            'validity' => self::validity($expiresAt),
        ]));
    }

    /**
     * Alerte : le mot de passe vient d'être modifié.
     *
     * @throws TransportExceptionInterface
     */
    public function sendPasswordChanged(User $user): void
    {
        $this->send($this->createEmail((string) $user->getEmail(), 'Ton mot de passe a été modifié', 'password_changed', [
            'user' => $user,
            'resetUrl' => $this->url('app_forgot_password_request'),
        ]));
    }

    /**
     * Lien de confirmation, envoyé à la NOUVELLE adresse.
     *
     * @throws TransportExceptionInterface
     */
    public function sendEmailChangeConfirmation(User $user, string $newEmail, string $token, \DateTimeInterface $expiresAt): void
    {
        $this->send($this->createEmail($newEmail, 'Confirme ta nouvelle adresse e-mail', 'email_change_confirm', [
            'user' => $user,
            'newEmail' => $newEmail,
            'url' => $this->url('app_email_change_confirm_link', ['token' => $token]),
            'validity' => self::validity($expiresAt),
        ]));
    }

    /**
     * Alerte à l'ANCIENNE adresse : une demande de changement est en cours (avec lien d'annulation).
     *
     * @throws TransportExceptionInterface
     */
    public function sendEmailChangeRequested(User $user, string $newEmail, string $cancelToken, \DateTimeInterface $expiresAt): void
    {
        $this->send($this->createEmail((string) $user->getEmail(), 'Demande de changement de ton adresse e-mail', 'email_change_requested', [
            'user' => $user,
            'maskedEmail' => EmailMask::mask($newEmail),
            'url' => $this->url('app_email_change_cancel_link', ['token' => $cancelToken]),
            'validity' => self::validity($expiresAt),
        ]));
    }

    /**
     * Alerte à l'ANCIENNE adresse : le changement est effectif.
     *
     * @throws TransportExceptionInterface
     */
    public function sendEmailChanged(User $user, string $oldEmail): void
    {
        $this->send($this->createEmail($oldEmail, 'Ton adresse e-mail a été modifiée', 'email_changed', [
            'user' => $user,
            'maskedEmail' => EmailMask::mask((string) $user->getEmail()),
            'resetUrl' => $this->url('app_forgot_password_request'),
        ]));
    }

    /**
     * Durée de validité lisible : « 30 minutes », « 24 heures ».
     */
    public static function validity(\DateTimeInterface $expiresAt): string
    {
        $minutes = max(1, (int) round(($expiresAt->getTimestamp() - time()) / 60));

        if ($minutes >= 60 && $minutes % 60 === 0) {
            $hours = intdiv($minutes, 60);

            return $hours . ' heure' . ($hours > 1 ? 's' : '');
        }

        return $minutes . ' minute' . ($minutes > 1 ? 's' : '');
    }

    /**
     * @param array<string, mixed> $context
     */
    private function createEmail(string $to, string $subject, string $template, array $context): TemplatedEmail
    {
        return (new TemplatedEmail())
            ->to(new Address($to))
            ->subject($subject . ' · Album/List')
            ->htmlTemplate('emails/' . $template . '.html.twig')
            ->textTemplate('emails/' . $template . '.txt.twig')
            ->context($context + ['subject' => $subject]);
    }

    /**
     * @throws TransportExceptionInterface
     */
    private function send(TemplatedEmail $email): void
    {
        foreach ($email->getTo() as $to) {
            if ($this->placeholderEmails->isPlaceholder($to->getAddress())) {
                return;
            }
        }

        $this->mailer->send($email);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function url(string $route, array $parameters = []): string
    {
        return $this->urlGenerator->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
