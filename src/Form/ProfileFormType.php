<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Image;

/**
 * @extends AbstractType<User>
 */
class ProfileFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('username', TextType::class, [
                'label' => 'Pseudo',
                'attr' => ['class' => 'form-input', 'maxlength' => 20, 'pattern' => '[A-Za-z0-9_.\\-]{3,20}'],
            ])
            ->add('bio', TextareaType::class, [
                'label' => 'Description',
                'required' => false,
                'attr' => [
                    'class' => 'form-input',
                    'rows' => 4,
                    'maxlength' => 500,
                    'placeholder' => 'Parle un peu de tes goûts musicaux...',
                    // Entrée enregistre le profil, Maj+Entrée va à la ligne (voir app.js)
                    'data-submit-on-enter' => 'true',
                    // Compteur de caractères sous le champ (voir app.js et profile/edit.html.twig)
                    'data-char-count' => 'true',
                    'aria-describedby' => 'bio-hint bio-count',
                ],
            ])
            ->add('avatarFile', FileType::class, [
                'label' => 'Photo de profil',
                'mapped' => false,
                'required' => false,
                // data-avatar-input : aperçu de la photo choisie avant l'enregistrement (voir app.js)
                'attr' => ['class' => 'form-input', 'accept' => 'image/jpeg,image/png,image/webp,image/gif', 'data-avatar-input' => 'true'],
                'constraints' => [
                    new Image(
                        maxSize: '2M',
                        mimeTypes: ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
                        mimeTypesMessage: 'Formats acceptés : JPG, PNG, WEBP ou GIF.',
                        maxSizeMessage: 'L\'image ne doit pas dépasser {{ limit }} {{ suffix }}.',
                    ),
                ],
            ])
            ->add('removeAvatar', CheckboxType::class, [
                'label' => 'Supprimer la photo actuelle',
                'mapped' => false,
                'required' => false,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
        ]);
    }
}
