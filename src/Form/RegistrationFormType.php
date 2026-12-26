<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $passwordConstraints = [
            new Assert\NotBlank(message: 'Password is required.'),
            new Assert\Length(min: 8, max: 4096, minMessage: 'Password must be at least {{ limit }} characters.'),
            new Assert\Regex(
                pattern: '/^(?=.*[A-Za-z])(?=.*\d).+$/',
                message: 'Password must contain at least one letter and one number.'
            ),
        ];

        $builder
            ->add('firstName', TextType::class, [
                'label' => 'First name',
                'attr' => ['placeholder' => 'Jane', 'autocomplete' => 'given-name'],
                'constraints' => [
                    new Assert\NotBlank(message: 'First name is required.'),
                    new Assert\Length(max: 100),
                ],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Last name',
                'attr' => ['placeholder' => 'Doe', 'autocomplete' => 'family-name'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Last name is required.'),
                    new Assert\Length(max: 100),
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Email address',
                'attr' => ['placeholder' => 'you@example.com', 'autocomplete' => 'email'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Email is required.'),
                    new Assert\Email(message: 'Please enter a valid email address.'),
                    new Assert\Length(max: 180),
                ],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'invalid_message' => 'The password fields must match.',
                'first_options' => [
                    'label' => 'Password',
                    'attr' => ['placeholder' => 'At least 8 characters', 'autocomplete' => 'new-password'],
                    'constraints' => $passwordConstraints,
                ],
                'second_options' => [
                    'label' => 'Confirm password',
                    'attr' => ['placeholder' => 'Repeat your password', 'autocomplete' => 'new-password'],
                ],
            ])
            ->add('agreeTerms', CheckboxType::class, [
                'label' => 'I agree to the Eventify terms of service and privacy policy',
                'mapped' => false,
                'required' => true,
                'constraints' => [
                    new Assert\IsTrue(message: 'You must accept the terms to create an account.'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'csrf_token_id' => 'register',
        ]);
    }
}
