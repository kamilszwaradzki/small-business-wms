<?php

declare(strict_types=1);

namespace App\Catalog\UI\Http\Form;

use App\Catalog\Domain\Model\Unit;
use App\Catalog\UI\Http\UnitLabel;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ProductData>
 */
final class ProductType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('sku', TextType::class, [
                'label' => 'SKU',
                'disabled' => $options['is_edit'],
                'help' => $options['is_edit'] ? 'SKU nie można zmienić.' : null,
            ])
            ->add('name', TextType::class, [
                'label' => 'Nazwa',
            ])
            ->add('unit', EnumType::class, [
                'label' => 'Jednostka',
                'class' => Unit::class,
                'choice_label' => static fn (Unit $unit): string => UnitLabel::for($unit),
                'placeholder' => 'Wybierz jednostkę',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Opis',
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ProductData::class,
            'is_edit' => false,
        ]);
        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
