<?php

namespace App\Tests\Functional;

use App\Entity\EmailChangeRequest;

class EmailChangeTest extends AppWebTestCase
{
    private const NEW_EMAIL = 'alice.nouvelle@example.test';

    /**
     * @param array<string, string> $values
     */
    private function submitEmailForm(array $values): void
    {
        $crawler = $this->client->request('GET', '/profile/edit');
        $this->client->submit($crawler->filter('form.email-form')->form(), $values);
    }

    /**
     * Demande valide (bon mot de passe) : renvoie le lien de confirmation et le lien d'annulation.
     *
     * @return array{0: string, 1: string}
     */
    private function requestChange(string $newEmail = self::NEW_EMAIL): array
    {
        $this->submitEmailForm([
            'change_email_form[newEmail]' => $newEmail,
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);
        self::assertResponseRedirects('/profile/edit');

        return [
            $this->linkIn($this->emailTo($newEmail), '/email/confirm/'),
            $this->linkIn($this->emailTo('alice@example.test'), '/email/cancel/'),
        ];
    }

    private function pendingCount(): int
    {
        return $this->em()->getRepository(EmailChangeRequest::class)->count([]);
    }

    private function restartAnonymous(): void
    {
        $this->client->restart();
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
    }

    public function testEditPageShowsCurrentEmail(): void
    {
        $this->client->loginUser($this->createUser());

        $this->client->request('GET', '/profile/edit');

        self::assertSelectorTextContains('#adresse-email .settings-row__value', 'alice@example.test');
        self::assertSelectorNotExists('details[open]', 'formulaires repliés par défaut');
        self::assertSelectorNotExists('.settings-pending');
    }

    public function testRequestSendsConfirmationAndAlertButKeepsEmail(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->submitEmailForm([
            'change_email_form[newEmail]' => '  Alice.Nouvelle@Example.TEST ',
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);

        self::assertResponseRedirects('/profile/edit');
        self::assertCount(2, $this->sentEmails());

        $confirmation = $this->emailTo(self::NEW_EMAIL);
        self::assertStringContainsString('Confirme ta nouvelle adresse', (string) $confirmation->getSubject());
        self::assertStringContainsString('24 heures', (string) $confirmation->getTextBody());
        self::assertSame('no-reply@album-list.hugonoblot.fr', $confirmation->getFrom()[0]->getAddress());
        self::assertStringContainsString('Confirmer cette adresse', (string) $confirmation->getHtmlBody());

        $alert = $this->emailTo('alice@example.test');
        self::assertStringContainsString('a•••@example.test', (string) $alert->getTextBody());
        self::assertStringNotContainsString(self::NEW_EMAIL, (string) $alert->getTextBody(), 'nouvelle adresse masquée');

        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast', 'Lien de confirmation envoyé');
        self::assertSelectorTextContains('.settings-pending', self::NEW_EMAIL);
        self::assertSame('alice@example.test', $this->emailOf($user), 'adresse inchangée avant confirmation');
    }

    public function testConfirmationLinkChangesEmailAndNotifiesOldAddress(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        [$confirmLink] = $this->requestChange();

        // Le lien range le jeton en session et le retire de l'URL ; afficher la page ne change rien
        $this->client->request('GET', $confirmLink);
        self::assertResponseRedirects('/email/confirm');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.register-card', self::NEW_EMAIL);
        self::assertSame('alice@example.test', $this->emailOf($user));

        $this->client->submit($crawler->selectButton('Confirmer cette adresse')->form());

        self::assertResponseRedirects('/profile/edit');
        self::assertStringContainsString('a été modifiée', (string) $this->emailTo('alice@example.test')->getSubject());
        self::assertSame(self::NEW_EMAIL, $this->emailOf($user));
        self::assertSame(0, $this->pendingCount());

        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast', 'Adresse e-mail confirmée');

        // Connexion avec la nouvelle adresse
        $this->restartAnonymous();
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => self::NEW_EMAIL, '_password' => 'MotDePasse!42']);
        $this->client->request('GET', '/profile');
        self::assertResponseRedirects('/user/alice');
    }

    public function testConfirmationLinkWorksWithoutBeingLoggedIn(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        [$confirmLink] = $this->requestChange();

        $this->restartAnonymous();
        $this->client->request('GET', $confirmLink);
        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Confirmer cette adresse')->form());

        self::assertResponseRedirects('/login');
        self::assertSame(self::NEW_EMAIL, $this->emailOf($user));
    }

    public function testCancelLinkFromOldAddressCancelsRequest(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        [$confirmLink, $cancelLink] = $this->requestChange();

        $this->restartAnonymous();
        $this->client->request('GET', $cancelLink);
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.register-card', 'a•••@example.test');
        self::assertSame(1, $this->pendingCount(), 'afficher la page n\'annule rien');

        $this->client->submit($crawler->selectButton('Annuler la demande')->form());
        self::assertResponseRedirects('/login');
        self::assertSame(0, $this->pendingCount());

        // Le lien de confirmation ne marche plus
        $this->client->request('GET', $confirmLink);
        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(410);
        self::assertSame('alice@example.test', $this->emailOf($user));
    }

    public function testExpiredConfirmationLinkIsRejected(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        [$confirmLink] = $this->requestChange();

        $this->em()->createQuery('UPDATE App\Entity\EmailChangeRequest r SET r.expiresAt = :past')
            ->setParameter('past', new \DateTimeImmutable('-1 minute'))
            ->execute();

        $this->client->request('GET', $confirmLink);
        $this->client->followRedirect();

        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextContains('.register-card', 'invalide ou a expiré');
        self::assertSame('alice@example.test', $this->emailOf($user));
        self::assertSame(0, $this->pendingCount(), 'demande expirée supprimée');
    }

    public function testUnknownTokenIsRejected(): void
    {
        $this->client->request('GET', '/email/confirm/jeton-bidon');
        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(410);

        $this->client->request('GET', '/email/cancel/jeton-bidon');
        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(410);
    }

    public function testAddressTakenBeforeConfirmationIsRejected(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        [$confirmLink] = $this->requestChange('bob@example.test');

        // Un autre compte prend l'adresse entre la demande et la confirmation
        $this->createUser('bob');

        $this->client->request('GET', $confirmLink);
        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Confirmer cette adresse')->form());

        self::assertResponseStatusCodeSame(410);
        self::assertSelectorTextContains('.register-card', 'utilisée par un autre compte');
        self::assertSame('alice@example.test', $this->emailOf($user));
    }

    public function testConfirmationRequiresCsrfToken(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        [$confirmLink] = $this->requestChange();

        $this->client->request('GET', $confirmLink);
        $this->client->request('POST', '/email/confirm', ['_token' => 'mauvais']);

        self::assertResponseRedirects('/email/confirm');
        self::assertSame('alice@example.test', $this->emailOf($user));
    }

    public function testResendIsThrottledThenSendsNewLink(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        [$firstLink] = $this->requestChange();

        // Trop tôt
        $crawler = $this->client->request('GET', '/profile/edit');
        $this->client->submit($crawler->selectButton('Renvoyer le lien')->form());
        self::assertCount(0, $this->sentEmails());
        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast--error', 'attends encore 15 min');

        // 15 minutes plus tard
        $this->em()->createQuery('UPDATE App\Entity\EmailChangeRequest r SET r.lastSentAt = :past')
            ->setParameter('past', new \DateTimeImmutable('-16 minutes'))
            ->execute();
        $crawler = $this->client->request('GET', '/profile/edit');
        $this->client->submit($crawler->selectButton('Renvoyer le lien')->form());
        $newLink = $this->linkIn($this->emailTo(self::NEW_EMAIL), '/email/confirm/');
        self::assertNotSame($firstLink, $newLink);

        // L'ancien lien ne fonctionne plus
        $this->client->request('GET', $firstLink);
        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(410);
    }

    public function testPendingChangeCanBeCancelledFromProfile(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->requestChange();

        $crawler = $this->client->request('GET', '/profile/edit');
        $this->client->submit($crawler->filter('.settings-pending')->selectButton('Annuler')->form());

        self::assertResponseRedirects('/profile/edit');
        $this->client->followRedirect();
        self::assertSelectorTextContains('#toasts .toast', 'Changement d\'adresse annulé');
        self::assertSelectorNotExists('.settings-pending');
        self::assertSame(0, $this->pendingCount());
    }

    public function testNewRequestReplacesPendingOne(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        [$firstLink] = $this->requestChange();
        $this->requestChange('alice.autre@example.test');

        self::assertSame(1, $this->pendingCount());
        $this->client->request('GET', $firstLink);
        $this->client->followRedirect();
        self::assertResponseStatusCodeSame(410);
    }

    public function testAccountDeletionRemovesPendingRequest(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->requestChange();

        $crawler = $this->client->request('GET', '/profile/edit');
        $this->client->submit($crawler->filter('.danger-zone form')->form(['password' => 'MotDePasse!42']));

        self::assertResponseRedirects('/');
        self::assertSame(0, $this->pendingCount());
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
        self::assertSelectorTextContains('#adresse-email details[open] .email-form .form-error', 'Mot de passe incorrect');
        self::assertCount(0, $this->sentEmails());
        self::assertSame(0, $this->pendingCount());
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
        self::assertSelectorTextContains('.email-form .form-error', 'déjà utilisée');
        self::assertCount(0, $this->sentEmails());
    }

    public function testSameEmailIsRejected(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->submitEmailForm([
            'change_email_form[newEmail]' => 'Alice@example.test',
            'change_email_form[currentPassword]' => 'MotDePasse!42',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.email-form .form-error', 'déjà ton adresse');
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
        self::assertSame(0, $this->pendingCount());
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
        self::assertSelectorTextContains('.email-form .form-alert', 'Trop de tentatives');
        self::assertSame(0, $this->pendingCount());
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
        self::assertSame(0, $this->pendingCount());
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        foreach (['/profile/email', '/profile/email/resend', '/profile/email/cancel'] as $url) {
            $this->client->request('POST', $url);
            self::assertResponseRedirects('/login');
        }
    }
}
