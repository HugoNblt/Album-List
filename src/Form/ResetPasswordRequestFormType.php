<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * « Mot de passe oublié » : adresse e-mail du compte.
 *
 * @extends AbstractType<array<string, mixed>>
 */
class ResetPasswordRequestFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'Adresse e-mail du compte',
            'attr' => ['class' => 'form-input', 'maxlength' => 180, 'autocomplete' => 'email', 'autofocus' => true],
            'constraints' => [
                new NotBlank(message: 'Saisis l\'adresse e-mail de ton compte.'),
                new Email(message: 'L\'adresse {{ value }} n\'est pas valide.'),
                new Length(max: 180),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'csrf_token_id' => 'reset_password_request',
        ]);
    }
}
