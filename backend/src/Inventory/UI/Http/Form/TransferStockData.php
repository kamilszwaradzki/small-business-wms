<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http\Form;

use Symfony\Component\Validator\Constraints as Assert;

final class TransferStockData
{
    #[Assert\NotBlank(message: 'Wybierz produkt.')]
    public ?string $productId = null;

    #[Assert\NotBlank(message: 'Wybierz magazyn źródłowy.')]
    public ?string $fromWarehouseId = null;

    #[Assert\NotBlank(message: 'Wybierz magazyn docelowy.')]
    #[Assert\NotEqualTo(propertyPath: 'fromWarehouseId', message: 'Wybierz inny magazyn niż źródłowy.')]
    public ?string $toWarehouseId = null;

    #[Assert\NotBlank(message: 'Podaj ilość.')]
    public ?string $quantity = null;

    public ?string $referenceSystem = null;

    public ?string $referenceId = null;
}
