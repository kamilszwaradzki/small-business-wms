<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<TransferStockData>
 */
final class TransferStockType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('productId', ChoiceType::class, [
                'label' => 'Produkt',
                'choices' => $options['products'],
                'placeholder' => 'Wybierz produkt',
            ])
            ->add('fromWarehouseId', ChoiceType::class, [
                'label' => 'Magazyn źródłowy',
                'choices' => $options['warehouses'],
                'placeholder' => 'Wybierz magazyn źródłowy',
            ])
            ->add('toWarehouseId', ChoiceType::class, [
                'label' => 'Magazyn docelowy',
                'choices' => $options['warehouses'],
                'placeholder' => 'Wybierz magazyn docelowy',
            ])
            ->add('quantity', TextType::class, [
                'label' => 'Ilość',
                'help' => 'Np. 3 albo 2,5. Sztuki i kartony tylko w całości.',
                'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off'],
            ])
            ->add('referenceSystem', TextType::class, [
                'label' => 'System',
                'required' => false,
                'help' => 'Np. tms, razem z numerem zlecenia.',
            ])
            ->add('referenceId', TextType::class, [
                'label' => 'Numer zlecenia',
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => TransferStockData::class,
            'products' => [],
            'warehouses' => [],
        ]);
        $resolver->setAllowedTypes('products', 'array');
        $resolver->setAllowedTypes('warehouses', 'array');
    }
}
