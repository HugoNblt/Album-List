<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Adresses provisoires des comptes créés pour la bêta (ex. user1@exemple.fr) : elles ne reçoivent rien.
 * Tant qu'un compte en a une, son premier changement d'adresse est immédiat (pas de confirmation possible)
 * et le changement de mot de passe est bloqué (l'alerte et le « mot de passe oublié » ne pourraient pas lui parvenir).
 */
class PlaceholderEmailChecker
{
    /**
     * @param list<string> $domains
     */
    public function __construct(
        #[Autowire('%app.placeholder_email_domains%')] private array $domains,
    ) {
    }

    public function isPlaceholder(?string $email): bool
    {
        if (null === $email || !str_contains($email, '@')) {
            return false;
        }

        $domain = mb_strtolower(substr($email, strrpos($email, '@') + 1));

        return in_array($domain, $this->domains, true);
    }
}
