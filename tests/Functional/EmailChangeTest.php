<?php

namespace App\Tests\Functional;

use App\Entity\User;

class EmailChangeTest extends AppWebTestCase
{
    /**
     * @param array<string, string> $values
     */
    private function submitEmailForm(array $values): void
    {
        $crawler = $this->client->request('GET', '/profile/edit');
        $form = $crawler->filter('form.email-form')->form();
        $this->client->submit($form, $values);
    }

    public function testEditPageShowsCurrentEmail(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('GET', '/profile/edit');

        self::assertSelectorTextContains('.settings-section', 'alice@example.test');
    }

    public function testEmailIsChangedAndUsableForLogin(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->submitEmailForm([
            'change_email_form[newEmail]' => '  Alice.Nouvelle@Example.TEST ',
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);

        self::assertResponseRedirects('/profile/edit');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash-message', 'Adresse e-mail mise à jour');
        self::assertSame('alice.nouvelle@example.test', $this->emailOf($user));

        // Toujours connecté, puis connexion possible avec la nouvelle adresse
        $this->client->request('GET', '/profile/edit');
        self::assertResponseIsSuccessful();

        $this->client->restart();
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', [
            '_username' => 'alice.nouvelle@example.test',
            '_password' => 'MotDePasse!42',
        ]);
        $this->client->request('GET', '/profile');
        self::assertResponseRedirects('/user/alice');
    }

    public function testWrongPasswordKeepsEmail(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->submitEmailForm([
            'change_email_form[newEmail]' => 'autre@example.test',
            'change_email_form[currentPassword]' => 'mauvais',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.settings-section .form-error', 'Mot de passe incorrect');
        self::assertSame('alice@example.test', $this->emailOf($user));
    }

    public function testEmailAlreadyUsedIsRejected(): void
    {
        $user = $this->createUser();
        $this->createUser('bob');
        $this->client->loginUser($user);

        $this->submitEmailForm([
            'change_email_form[newEmail]' => 'BOB@example.test',
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.settings-section .form-error', 'déjà utilisée');
        self::assertSame('alice@example.test', $this->emailOf($user));
    }

    public function testInvalidEmailIsRejected(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->submitEmailForm([
            'change_email_form[newEmail]' => 'pas-une-adresse',
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('alice@example.test', $this->emailOf($user));
    }

    public function testAttemptsAreRateLimited(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        for ($i = 0; $i < 5; ++$i) {
            $this->submitEmailForm([
                'change_email_form[newEmail]' => 'autre@example.test',
                'change_email_form[currentPassword]' => 'mauvais',
            ]);
            self::assertResponseStatusCodeSame(422);
        }

        // 6e tentative, même avec le bon mot de passe : bloquée
        $this->submitEmailForm([
            'change_email_form[newEmail]' => 'autre@example.test',
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);

        self::assertResponseStatusCodeSame(429);
        self::assertSelectorTextContains('.settings-section .form-error', 'Trop de tentatives');
        self::assertSame('alice@example.test', $this->emailOf($user));
    }

    public function testRequestWithoutCsrfTokenIsRejected(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('POST', '/profile/email', ['change_email_form' => [
            'newEmail' => 'autre@example.test',
            'currentPassword' => 'MotDePasse!42',
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('alice@example.test', $this->emailOf($user));
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('POST', '/profile/email');
        self::assertResponseRedirects('/login');
    }

    private function emailOf(User $user): ?string
    {
        $fresh = $this->reload($user);
        self::assertInstanceOf(User::class, $fresh);

        return $fresh->getEmail();
    }
}
