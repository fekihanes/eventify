<?php

namespace App\Form;

use App\Entity\Category;
use App\Entity\Event;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class EventType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Event title',
                'attr' => ['placeholder' => 'e.g. Summer Music Festival'],
            ])
            ->add('category', EntityType::class, [
                'label' => 'Category',
                'class' => Category::class,
                'choice_label' => 'name',
                'placeholder' => 'Select a category',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Description',
                'attr' => ['rows' => 6, 'placeholder' => 'Describe the event, agenda and what attendees can expect...'],
            ])
            ->add('location', TextType::class, [
                'label' => 'Location',
                'attr' => ['placeholder' => 'Venue, city'],
            ])
            ->add('startDate', DateTimeType::class, [
                'label' => 'Start date & time',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('endDate', DateTimeType::class, [
                'label' => 'End date & time',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('price', NumberType::class, [
                'label' => 'Price',
                'scale' => 2,
                'attr' => ['min' => 0, 'step' => '0.01', 'placeholder' => '0.00'],
                'help' => 'Set 0 for a free event.',
            ])
            ->add('capacity', IntegerType::class, [
                'label' => 'Capacity',
                'attr' => ['min' => 1, 'step' => 1, 'placeholder' => '100'],
                'help' => 'Maximum number of attendees.',
            ])
            ->add('images', FileType::class, [
                'label' => 'Event images',
                'mapped' => false,
                'required' => false,
                'multiple' => true,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp', 'data-max-files' => '6', 'data-preview-target' => 'event-images-preview'],
                'help' => 'JPEG, PNG or WebP. Up to 6 images, 5 MB each.',
                'constraints' => [
                    new Assert\All([
                        new Assert\File(
                            maxSize: '5M',
                            mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                            maxSizeMessage: 'Each image must be 5 MB or smaller.',
                            mimeTypesMessage: 'Only JPEG, PNG and WebP images are allowed.',
                        ),
                    ]),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Event::class,
            'csrf_token_id' => 'event',
        ]);
    }
}
