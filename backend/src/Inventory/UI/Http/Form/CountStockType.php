<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<CountStockData>
 */
final class CountStockType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('productId', ChoiceType::class, [
                'label' => 'Produkt',
                'choices' => $options['products'],
                'placeholder' => 'Wybierz produkt',
            ])
            ->add('warehouseId', ChoiceType::class, [
                'label' => 'Magazyn',
                'choices' => $options['warehouses'],
                'placeholder' => 'Wybierz magazyn',
            ])
            ->add('counted', TextType::class, [
                'label' => 'Policzona ilość',
                'help' => 'Ile jest na półce, np. 7 albo 2,5. Różnicę zapiszemy jako korektę.',
                'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off'],
            ])
            ->add('note', TextareaType::class, [
                'label' => 'Uwagi',
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CountStockData::class,
            'products' => [],
            'warehouses' => [],
        ]);
        $resolver->setAllowedTypes('products', 'array');
        $resolver->setAllowedTypes('warehouses', 'array');
    }
}
