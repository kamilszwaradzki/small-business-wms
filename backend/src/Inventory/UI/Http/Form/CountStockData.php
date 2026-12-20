<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http\Form;

use Symfony\Component\Validator\Constraints as Assert;

final class CountStockData
{
    #[Assert\NotBlank(message: 'Wybierz produkt.')]
    public ?string $productId = null;

    #[Assert\NotBlank(message: 'Wybierz magazyn.')]
    public ?string $warehouseId = null;

    #[Assert\NotBlank(message: 'Podaj policzoną ilość.')]
    public ?string $counted = null;

    // Leaves room for the "Inwentaryzacja: " prefix within the 255 characters of a reason.
    #[Assert\Length(max: 200, maxMessage: 'Uwagi mogą mieć najwyżej {{ limit }} znaków.')]
    public ?string $note = null;
}
