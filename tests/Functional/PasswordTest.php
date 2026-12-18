<?php

namespace App\Tests\Functional;

use App\Entity\ResetPasswordRequest;
use App\Entity\User;

/**
 * Mot de passe oublié (lien par e-mail) et changement de mot de passe depuis le profil.
 */
class PasswordTest extends AppWebTestCase
{
    private const NEW_PASSWORD = 'NouveauSecret!73';

    private function passwordOf(User $user): string
    {
        $fresh = $this->reload($user);
        self::assertInstanceOf(User::class, $fresh);

        return (string) $fresh->getPassword();
    }

    private function requestReset(string $email): void
    {
        $this->client->request('GET', '/reset-password');
        $this->client->submitForm('Envoyer le lien', ['reset_password_request_form[email]' => $email]);
    }

    private function assertCanLogIn(string $email, string $password): void
    {
        $this->client->restart();
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => $email, '_password' => $password]);
        $this->client->request('GET', '/profile');
        self::assertResponseRedirects('/user/alice');
    }

    // --- Mot de passe oublié ---

    public function testLoginPageLinksToForgottenPassword(): void
    {
        $crawler = $this->client->request('GET', '/login');
        self::assertCount(1, $crawler->filter('a[href="/reset-password"]'));
    }

    public function testForgottenPasswordFromProfile(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/profile/edit');
        $this->client->click($crawler->filter('#mot-de-passe .settings-forgot a')->link());

        // Adresse du compte déjà remplie, retour vers le profil
        self::assertSelectorExists('input[type="email"][value="alice@example.test"]');
        self::assertSelectorExists('.register-footer-link a[href="/profile/edit"]');
        $this->client->submitForm('Envoyer le lien');
        $link = $this->linkIn($this->emailTo('alice@example.test'), '/reset-password/reset/');

        $this->client->request('GET', $link);
        $this->client->followRedirect();
        $this->client->submitForm('Enregistrer', [
            'reset_password_form[newPassword][first]' => self::NEW_PASSWORD,
            'reset_password_form[newPassword][second]' => self::NEW_PASSWORD,
        ]);

        // Toutes les sessions sont fermées, celle-ci comprise : reconnexion avec le nouveau mot de passe
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast', 'connecte-toi avec ton nouveau mot de passe');
        $this->client->request('GET', '/profile');
        self::assertResponseRedirects('/login');
        $this->assertCanLogIn('alice@example.test', self::NEW_PASSWORD);
    }

    public function testUnknownEmailGetsSameAnswerAndNoEmail(): void
    {
        $this->requestReset('inconnu@example.test');

        self::assertResponseRedirects('/reset-password/check-email');
        self::assertCount(0, $this->sentEmails());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.register-card', 'Si un compte correspond');
    }

    public function testFullResetFlow(): void
    {
        $user = $this->createUser();
        $oldHash = $this->passwordOf($user);

        $this->requestReset('  ALICE@example.test ');

        self::assertResponseRedirects('/reset-password/check-email');
        $email = $this->emailTo('alice@example.test');
        self::assertStringContainsString('30 minutes', (string) $email->getTextBody());
        $link = $this->linkIn($email, '/reset-password/reset/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.register-card', '30 minutes');

        // Le jeton est retiré de l'URL
        $this->client->request('GET', $link);
        self::assertResponseRedirects('/reset-password/reset');
        $this->client->followRedirect();
        $this->client->submitForm('Enregistrer', [
            'reset_password_form[newPassword][first]' => self::NEW_PASSWORD,
            'reset_password_form[newPassword][second]' => self::NEW_PASSWORD,
        ]);

        self::assertResponseRedirects('/login');
        self::assertStringContainsString('a été modifié', (string) $this->emailTo('alice@example.test')->getSubject());
        self::assertNotSame($oldHash, $this->passwordOf($user));
        self::assertSame(0, $this->em()->getRepository(ResetPasswordRequest::class)->count([]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast', 'Mot de passe modifié');

        // Lien à usage unique
        $this->client->request('GET', $link);
        $this->client->followRedirect();
        self::assertResponseRedirects('/reset-password');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast--error', 'invalide ou a expiré');

        $this->assertCanLogIn('alice@example.test', self::NEW_PASSWORD);
    }

    public function testMismatchedPasswordsAreRejected(): void
    {
        $user = $this->createUser();
        $oldHash = $this->passwordOf($user);
        $this->requestReset('alice@example.test');
        $link = $this->linkIn($this->emailTo('alice@example.test'), '/reset-password/reset/');

        $this->client->request('GET', $link);
        $this->client->followRedirect();
        $this->client->submitForm('Enregistrer', [
            'reset_password_form[newPassword][first]' => self::NEW_PASSWORD,
            'reset_password_form[newPassword][second]' => 'AutreChose!99',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'ne correspondent pas');
        self::assertSame($oldHash, $this->passwordOf($user));
    }

    public function testTooShortPasswordIsRejected(): void
    {
        $this->createUser();
        $this->requestReset('alice@example.test');
        $link = $this->linkIn($this->emailTo('alice@example.test'), '/reset-password/reset/');

        $this->client->request('GET', $link);
        $this->client->followRedirect();
        $this->client->submitForm('Enregistrer', [
            'reset_password_form[newPassword][first]' => 'court',
            'reset_password_form[newPassword][second]' => 'court',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'au moins 8 caractères');
    }

    public function testSecondRequestWithin15MinutesSendsNothing(): void
    {
        $this->createUser();
        $this->requestReset('alice@example.test');
        self::assertCount(1, $this->sentEmails());

        $this->requestReset('alice@example.test');
        self::assertResponseRedirects('/reset-password/check-email');
        self::assertCount(0, $this->sentEmails());
    }

    public function testExpiredLinkIsRejected(): void
    {
        $this->createUser();
        $this->requestReset('alice@example.test');
        $link = $this->linkIn($this->emailTo('alice@example.test'), '/reset-password/reset/');

        $this->em()->createQuery('UPDATE App\Entity\ResetPasswordRequest r SET r.expiresAt = :past')
            ->setParameter('past', new \DateTimeImmutable('-1 minute'))
            ->execute();

        $this->client->request('GET', $link);
        $this->client->followRedirect();
        self::assertResponseRedirects('/reset-password');
    }

    public function testInvalidTokenIsRejected(): void
    {
        $this->client->request('GET', '/reset-password/reset/jetonbidonjetonbidonjetonbidonjetonbidon');
        $this->client->followRedirect();

        self::assertResponseRedirects('/reset-password');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast--error', 'invalide ou a expiré');
    }

    public function testRequestsAreLimitedPerIp(): void
    {
        for ($i = 0; $i < 5; ++$i) {
            $this->requestReset('inconnu' . $i . '@example.test');
            self::assertResponseRedirects('/reset-password/check-email');
        }

        $this->requestReset('inconnu@example.test');
        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('.form-alert', 'Trop de demandes');
    }

    public function testCheckEmailPageRequiresARequest(): void
    {
        $this->client->request('GET', '/reset-password/check-email');
        self::assertResponseRedirects('/reset-password');
    }

    // --- Changement depuis le profil ---

    /**
     * @param array<string, string> $values
     */
    private function submitPasswordForm(array $values): void
    {
        $crawler = $this->client->request('GET', '/profile/edit');
        $this->client->submit($crawler->filter('form.password-form')->form(), $values);
    }

    public function testPasswordChangeFromProfile(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->submitPasswordForm([
            'change_password_form[currentPassword]' => 'MotDePasse!42',
            'change_password_form[newPassword][first]' => self::NEW_PASSWORD,
            'change_password_form[newPassword][second]' => self::NEW_PASSWORD,
        ]);

        self::assertResponseRedirects('/profile/edit');
        self::assertStringContainsString('a été modifié', (string) $this->emailTo('alice@example.test')->getSubject());

        // La session en cours reste connectée
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#toasts .toast', 'Mot de passe modifié');

        $this->assertCanLogIn('alice@example.test', self::NEW_PASSWORD);
    }

    public function testPasswordChangeInvalidatesPendingResetLinks(): void
    {
        $user = $this->createUser();
        $this->requestReset('alice@example.test');
        $link = $this->linkIn($this->emailTo('alice@example.test'), '/reset-password/reset/');

        $this->client->loginUser($user);
        $this->submitPasswordForm([
            'change_password_form[currentPassword]' => 'MotDePasse!42',
            'change_password_form[newPassword][first]' => self::NEW_PASSWORD,
            'change_password_form[newPassword][second]' => self::NEW_PASSWORD,
        ]);

        $this->client->request('GET', $link);
        $this->client->followRedirect();
        self::assertResponseRedirects('/reset-password');
    }

    public function testWrongCurrentPasswordIsRejected(): void
    {
        $user = $this->createUser();
        $oldHash = $this->passwordOf($user);
        $this->client->loginUser($user);

        $this->submitPasswordForm([
            'change_password_form[currentPassword]' => 'mauvais',
            'change_password_form[newPassword][first]' => self::NEW_PASSWORD,
            'change_password_form[newPassword][second]' => self::NEW_PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#mot-de-passe details[open] .password-form .form-error', 'Mot de passe incorrect');
        self::assertCount(0, $this->sentEmails());
        self::assertSame($oldHash, $this->passwordOf($user));
    }

    public function testMismatchedNewPasswordsAreRejectedInProfile(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->submitPasswordForm([
            'change_password_form[currentPassword]' => 'MotDePasse!42',
            'change_password_form[newPassword][first]' => self::NEW_PASSWORD,
            'change_password_form[newPassword][second]' => 'AutreChose!99',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.password-form .form-error', 'ne correspondent pas');
    }

    public function testPasswordAttemptsAreRateLimited(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        for ($i = 0; $i < 5; ++$i) {
            $this->submitPasswordForm([
                'change_password_form[currentPassword]' => 'mauvais',
                'change_password_form[newPassword][first]' => self::NEW_PASSWORD,
                'change_password_form[newPassword][second]' => self::NEW_PASSWORD,
            ]);
        }

        $this->submitPasswordForm([
            'change_password_form[currentPassword]' => 'MotDePasse!42',
            'change_password_form[newPassword][first]' => self::NEW_PASSWORD,
            'change_password_form[newPassword][second]' => self::NEW_PASSWORD,
        ]);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('.password-form .form-alert', 'Trop de tentatives');
    }

    public function testAnonymousCannotChangePassword(): void
    {
        $this->client->request('POST', '/profile/password');
        self::assertResponseRedirects('/login');
    }
}
