<?php

declare(strict_types=1);

namespace App\Form;

use App\Catalog\ReferenceCatalogue;
use App\Entity\CarListing;
use App\Entity\CarModel;
use App\Enum\BodyType;
use App\Enum\FuelType;
use App\Enum\Transmission;
use App\Enum\VehicleCondition;
use App\Repository\BrandRepository;
use App\Repository\CarModelRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The publish-a-listing form. Labels, help and placeholders are keys of translations/messages.fr.yaml ("publish.*").
 * Two buttons: "saveDraft" saves the listing as it is (a draft stays private), "send" sends it to the moderators.
 * To edit a listing, the option "listing" gives the listing: the form then offers to remove its photos, and the
 * buttons are the ones named by "save_label" and "send_label" (no "send" button when it is null).
 */
final class ListingType extends AbstractType
{
    public function __construct(private readonly BrandRepository $brands)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $years = range((int) date('Y') + 1, CarListing::MIN_YEAR);

        // The colours of the list; a listing written before the list existed keeps its own word as one more choice.
        $colors = array_combine(array_keys(ReferenceCatalogue::COLORS), array_keys(ReferenceCatalogue::COLORS));
        $own = $options['listing'] instanceof CarListing ? $options['listing']->getColor() : null;
        if (null !== $own && !isset($colors[$own])) {
            $colors[$own] = $own;
        }

        $builder
            // The brand only narrows the list of models (assets/publish.js): it is not saved.
            ->add('brand', ChoiceType::class, [
                'label' => 'publish.brand',
                'mapped' => false,
                'required' => false,
                'placeholder' => 'publish.brand_choose',
                'choices' => $this->brands->findActiveWithModels(),
                'choice_value' => 'slug',
                'choice_label' => 'name',
                'choice_translation_domain' => false,
                'attr' => ['data-brand-select' => ''],
            ])
            ->add('carModel', EntityType::class, [
                'label' => 'publish.model',
                'class' => CarModel::class,
                'placeholder' => 'publish.model_choose',
                'query_builder' => static fn (CarModelRepository $models) => $models->createQueryBuilder('m')
                    ->join('m.brand', 'b')
                    ->andWhere('m.isActive = true')
                    ->andWhere('b.isActive = true')
                    ->orderBy('b.name', 'ASC')
                    ->addOrderBy('m.name', 'ASC'),
                'choice_label' => 'name',
                'group_by' => static fn (CarModel $model): string => $model->getBrand()->getName(),
                'choice_attr' => static fn (CarModel $model): array => ['data-brand' => $model->getBrand()->getSlug()],
                'choice_translation_domain' => false,
                'attr' => ['data-model-select' => ''],
            ])
            ->add('year', ChoiceType::class, [
                'label' => 'publish.year',
                'placeholder' => 'publish.year_choose',
                'choices' => array_combine($years, $years),
                'choice_translation_domain' => false,
            ])
            ->add('condition', EnumType::class, [
                'label' => 'publish.condition',
                'class' => VehicleCondition::class,
                'expanded' => true,
            ])
            ->add('bodyType', EnumType::class, [
                'label' => 'publish.body',
                'class' => BodyType::class,
                'placeholder' => 'publish.body_choose',
            ])
            ->add('fuelType', EnumType::class, [
                'label' => 'publish.fuel',
                'class' => FuelType::class,
                'placeholder' => 'publish.fuel_choose',
            ])
            ->add('transmission', EnumType::class, [
                'label' => 'publish.transmission',
                'class' => Transmission::class,
                'placeholder' => 'publish.transmission_choose',
            ])
            ->add('mileage', IntegerType::class, [
                'label' => 'publish.mileage',
                'attr' => ['min' => 0, 'inputmode' => 'numeric'],
            ])
            // A choice of swatches (the template draws them), not a free word: "Rouge" is always written the same way.
            ->add('color', ChoiceType::class, [
                'label' => 'publish.color',
                'required' => false,
                'expanded' => true,
                'placeholder' => 'publish.color_none',
                'choices' => $colors,
                'choice_translation_domain' => false,
                'choice_attr' => static fn (string $name): array => isset(ReferenceCatalogue::COLORS[$name]) ? ['data-swatch' => ReferenceCatalogue::COLORS[$name]] : [],
            ])
            ->add('doors', IntegerType::class, [
                'label' => 'publish.doors',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 6, 'inputmode' => 'numeric'],
            ])
            ->add('seats', IntegerType::class, [
                'label' => 'publish.seats',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 20, 'inputmode' => 'numeric'],
            ])
            ->add('horsePower', IntegerType::class, [
                'label' => 'publish.horse_power',
                'required' => false,
                'attr' => ['min' => 1, 'inputmode' => 'numeric'],
            ])
            ->add('fiscalHorsePower', IntegerType::class, [
                'label' => 'publish.fiscal_horse_power',
                'required' => false,
                'attr' => ['min' => 1, 'max' => 100, 'inputmode' => 'numeric'],
            ])
            ->add('engineDisplacement', IntegerType::class, [
                'label' => 'publish.engine_displacement',
                'required' => false,
                'attr' => ['min' => 1, 'inputmode' => 'numeric'],
            ])
            ->add('photos', FileType::class, [
                'label' => 'publish.section.photos',
                'multiple' => true,
                'required' => false,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('price', IntegerType::class, [
                'label' => 'publish.price',
                'attr' => ['min' => 1, 'inputmode' => 'numeric'],
            ])
            ->add('region', ChoiceType::class, [
                'label' => 'publish.region',
                'placeholder' => 'publish.region_choose',
                'choices' => array_combine(ReferenceCatalogue::GOVERNORATES, ReferenceCatalogue::GOVERNORATES),
                'choice_translation_domain' => false,
            ])
            ->add('city', TextType::class, [
                'label' => 'publish.city',
                'attr' => ['autocomplete' => 'address-level2'],
            ])
            ->add('title', TextType::class, [
                'label' => 'publish.title_field',
                'help' => 'publish.title_help',
                'attr' => ['maxlength' => 160],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'publish.description',
                'help' => 'publish.description_help',
                'attr' => ['rows' => 6],
            ])
            ->add('contactPhone', TelType::class, [
                'label' => 'publish.phone',
                'help' => 'publish.phone_help',
                'required' => false,
                'attr' => ['autocomplete' => 'tel'],
            ])
            ->add('saveDraft', SubmitType::class, [
                'label' => $options['save_label'],
                'attr' => ['class' => 'button button--outline'],
            ]);

        // Not named "submit": a field with that name hides the submit() method of the form in JavaScript.
        if (null !== $options['send_label']) {
            $builder->add('send', SubmitType::class, [
                'label' => $options['send_label'],
                'attr' => ['class' => 'button'],
            ]);
        }

        // Editing: the photos the listing already has can be ticked to be removed.
        if ($options['listing'] instanceof CarListing) {
            $ids = $options['listing']->getImages()->map(static fn ($image): int => (int) $image->getId())->toArray();
            $builder->add('removePhotos', ChoiceType::class, [
                'label' => 'publish.photos.remove',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'choices' => array_combine($ids, $ids),
                'choice_translation_domain' => false,
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ListingData::class,
            'listing' => null,
            'save_label' => 'publish.save_draft',
            'send_label' => 'publish.submit',
            // Sending a NEW listing for review needs a photo; the rule of an edited listing is checked by the
            // controller, which knows the photos it already has.
            'validation_groups' => static function (FormInterface $form): array {
                $sending = $form->has('send') && $form->get('send')->isClicked();

                return $sending && null === $form->getConfig()->getOption('listing') ? ['Default', 'photos_required'] : ['Default'];
            },
            // Raised by the field "photos" when the whole request is larger than PHP accepts (post_max_size).
            'post_max_size_message' => 'listing_photos.request_too_large',
        ]);
        $resolver->setAllowedTypes('listing', ['null', CarListing::class]);
        $resolver->setAllowedTypes('send_label', ['null', 'string']);
    }
}
