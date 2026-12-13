<?php

namespace App\Tests\Functional;

use App\Entity\EmailChangeRequest;
use App\Entity\User;

/**
 * Comptes bêta créés avec une adresse provisoire (userN@exemple.fr).
 */
class PlaceholderEmailTest extends AppWebTestCase
{
    private function createBetaUser(): User
    {
        $user = $this->createUser('user1');
        $user->setEmail('user1@exemple.fr');
        $this->em()->flush();

        return $user;
    }

    /**
     * @param array<string, string> $values
     */
    private function submit(string $formSelector, array $values): void
    {
        $crawler = $this->client->request('GET', '/profile/edit');
        $this->client->submit($crawler->filter($formSelector)->form(), $values);
    }

    public function testEditPageExplainsPlaceholderAndLocksPassword(): void
    {
        $this->client->loginUser($this->createBetaUser());

        $this->client->request('GET', '/profile/edit');

        self::assertSelectorTextContains('.settings-pending', 'Adresse provisoire de la bêta');
        self::assertSelectorExists('.password-locked');
        self::assertSelectorNotExists('form.password-form');
    }

    public function testFirstEmailChangeIsImmediateWithoutEmails(): void
    {
        $user = $this->createBetaUser();
        $this->client->loginUser($user);

        $this->submit('form.email-form', [
            'change_email_form[newEmail]' => 'Vraie.Adresse@Example.test',
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);

        self::assertResponseRedirects('/profile/edit');
        self::assertCount(0, $this->sentEmails());
        self::assertSame('vraie.adresse@example.test', $this->emailOf($user));
        self::assertSame(0, $this->em()->getRepository(EmailChangeRequest::class)->count([]));

        // Le changement de mot de passe est maintenant disponible
        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast', 'Adresse enregistrée');
        self::assertSelectorExists('form.password-form');
        self::assertSelectorNotExists('.password-locked');
    }

    public function testFirstChangeStillRequiresPassword(): void
    {
        $user = $this->createBetaUser();
        $this->client->loginUser($user);

        $this->submit('form.email-form', [
            'change_email_form[newEmail]' => 'vraie@example.test',
            'change_email_form[currentPassword]' => 'mauvais',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('user1@exemple.fr', $this->emailOf($user));
    }

    public function testAnotherPlaceholderAddressIsRefused(): void
    {
        $user = $this->createBetaUser();
        $this->client->loginUser($user);

        $this->submit('form.email-form', [
            'change_email_form[newEmail]' => 'user9@exemple.fr',
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.email-form .form-error', 'adresse e-mail réelle');
        self::assertSame('user1@exemple.fr', $this->emailOf($user));
    }

    public function testSecondChangeRequiresConfirmation(): void
    {
        $user = $this->createBetaUser();
        $this->client->loginUser($user);
        $this->submit('form.email-form', [
            'change_email_form[newEmail]' => 'vraie@example.test',
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);

        $this->submit('form.email-form', [
            'change_email_form[newEmail]' => 'encore.une@example.test',
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);

        self::assertCount(2, $this->sentEmails(), 'lien à la nouvelle adresse + alerte à l\'ancienne');
        self::assertSame('vraie@example.test', $this->emailOf($user));
    }

    public function testPasswordChangeIsRefusedWithPlaceholderEmail(): void
    {
        $user = $this->createBetaUser();
        $oldHash = $user->getPassword();
        $this->client->loginUser($user);

        $this->client->request('POST', '/profile/password', ['change_password_form' => [
            'currentPassword' => 'MotDePasse!42',
            'newPassword' => ['first' => 'NouveauSecret!73', 'second' => 'NouveauSecret!73'],
        ]]);

        self::assertResponseRedirects('/profile/edit');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast--error', 'Change d\'abord ton adresse e-mail');
        $fresh = $this->reload($user);
        self::assertInstanceOf(User::class, $fresh);
        self::assertSame($oldHash, $fresh->getPassword());
    }

    public function testNoResetEmailIsSentToPlaceholderAddress(): void
    {
        $this->createBetaUser();

        $this->client->request('GET', '/reset-password');
        $this->client->submitForm('Envoyer le lien', ['reset_password_request_form[email]' => 'user1@exemple.fr']);

        self::assertResponseRedirects('/reset-password/check-email');
        self::assertCount(0, $this->sentEmails());
    }
}
