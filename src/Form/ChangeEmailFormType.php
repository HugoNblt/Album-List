<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Changement d'adresse e-mail : formulaire non lié à l'entité (le mot de passe actuel est redemandé).
 *
 * @extends AbstractType<array<string, mixed>>
 */
class ChangeEmailFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('newEmail', EmailType::class, [
                'label' => 'Nouvelle adresse e-mail',
                'attr' => ['class' => 'form-input', 'maxlength' => 180, 'autocomplete' => 'email'],
                'constraints' => [
                    new NotBlank(message: 'Saisis ta nouvelle adresse e-mail.'),
                    new Email(message: 'L\'adresse {{ value }} n\'est pas valide.'),
                    new Length(max: 180, maxMessage: 'L\'adresse ne doit pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('currentPassword', PasswordType::class, [
                'label' => 'Mot de passe actuel',
                'attr' => ['class' => 'form-input', 'autocomplete' => 'current-password'],
                // Un champ vide est aussi refusé par UserPassword
                'constraints' => [new UserPassword(message: 'Mot de passe incorrect.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_token_id' => 'change_email',
        ]);
    }
}
