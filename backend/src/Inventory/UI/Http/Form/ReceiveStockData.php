<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http\Form;

use Symfony\Component\Validator\Constraints as Assert;

final class ReceiveStockData
{
    #[Assert\NotBlank(message: 'Wybierz produkt.')]
    public ?string $productId = null;

    #[Assert\NotBlank(message: 'Wybierz magazyn.')]
    public ?string $warehouseId = null;

    #[Assert\NotBlank(message: 'Podaj ilość.')]
    public ?string $quantity = null;

    public ?string $referenceSystem = null;

    public ?string $referenceId = null;
}
