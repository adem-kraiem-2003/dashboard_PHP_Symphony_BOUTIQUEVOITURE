<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The form of the professional space: creating it, then editing the public profile of the dealer.
 * Labels: "dealer_form.*" in translations/messages.fr.yaml. The option "submit_label" is the key of the button;
 * "has_logo" adds the box that removes the logo the profile already has.
 */
final class DealerProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('companyName', TextType::class, [
                'label' => 'dealer_form.company_name',
                'attr' => ['maxlength' => 150, 'autocomplete' => 'organization'],
            ])
            ->add('phone', TelType::class, [
                'label' => 'dealer_form.phone',
                'attr' => ['autocomplete' => 'tel'],
            ])
            ->add('city', TextType::class, [
                'label' => 'dealer_form.city',
                'attr' => ['maxlength' => 80, 'autocomplete' => 'address-level2'],
            ])
            ->add('address', TextType::class, [
                'label' => 'dealer_form.address',
                'required' => false,
                'attr' => ['maxlength' => 255, 'autocomplete' => 'street-address'],
            ])
            ->add('contactEmail', EmailType::class, [
                'label' => 'dealer_form.contact_email',
                'help' => 'dealer_form.contact_email_help',
                'required' => false,
            ])
            ->add('website', UrlType::class, [
                'label' => 'dealer_form.website',
                'required' => false,
                // "garage-exemple.tn" is completed with "https://".
                'default_protocol' => 'https',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'dealer_form.description',
                'help' => 'dealer_form.description_help',
                'required' => false,
                'attr' => ['rows' => 6],
            ])
            ->add('logo', FileType::class, [
                'label' => 'dealer_form.logo',
                'help' => 'dealer_form.logo_help',
                'required' => false,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ]);

        // The profile already has a logo: it can be taken off.
        if ($options['has_logo']) {
            $builder->add('removeLogo', CheckboxType::class, [
                'label' => 'dealer_form.logo_remove',
                'required' => false,
            ]);
        }

        $builder->add('save', SubmitType::class, [
            'label' => $options['submit_label'],
            'attr' => ['class' => 'button'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => DealerProfileData::class,
            'submit_label' => 'dealer_form.save',
            'has_logo' => false,
            // Raised by the field "logo" when the whole request is larger than PHP accepts (post_max_size).
            'post_max_size_message' => 'listing_photos.request_too_large',
        ]);
        $resolver->setAllowedTypes('has_logo', 'bool');
    }
}
