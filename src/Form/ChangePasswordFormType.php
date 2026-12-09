<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;

/**
 * Changement de mot de passe depuis « Modifier le profil » : mot de passe actuel + nouveau saisi deux fois.
 *
 * @extends AbstractType<array<string, mixed>>
 */
class ChangePasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'Mot de passe actuel',
                'attr' => ['class' => 'form-input', 'autocomplete' => 'current-password'],
                // Un champ vide est aussi refusé par UserPassword
                'constraints' => [new UserPassword(message: 'Mot de passe incorrect.')],
            ])
            ->add('newPassword', RepeatedType::class, PasswordRules::repeatedOptions());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_token_id' => 'change_password',
        ]);
    }
}
