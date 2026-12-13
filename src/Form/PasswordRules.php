<?php

namespace App\Form;

use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;

/**
 * Règles communes à tout nouveau mot de passe (inscription, réinitialisation, changement depuis le profil).
 */
final class PasswordRules
{
    /**
     * @return list<Constraint>
     */
    public static function constraints(): array
    {
        return [
            new NotBlank(message: 'Veuillez saisir un mot de passe.'),
            new Length(
                min: 8,
                max: 4096,
                minMessage: 'Votre mot de passe doit faire au moins {{ limit }} caractères.',
            ),
            // Vérifie (de façon anonyme) que le mot de passe n'apparaît pas dans une fuite connue
            new NotCompromisedPassword(
                message: 'Ce mot de passe apparaît dans une fuite de données connue, choisis-en un autre.',
                skipOnError: true,
            ),
        ];
    }

    /**
     * Options d'un champ RepeatedType « nouveau mot de passe » saisi deux fois.
     *
     * @return array<string, mixed>
     */
    public static function repeatedOptions(): array
    {
        $attr = ['class' => 'form-input', 'autocomplete' => 'new-password'];

        return [
            'type' => PasswordType::class,
            'mapped' => false,
            'invalid_message' => 'Les deux mots de passe ne correspondent pas.',
            'first_options' => ['label' => 'Nouveau mot de passe', 'attr' => $attr + ['aria-describedby' => 'password-rules-hint']],
            'second_options' => ['label' => 'Confirme le nouveau mot de passe', 'attr' => $attr],
            'constraints' => self::constraints(),
        ];
    }
}
