<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http\Form;

use Symfony\Component\Validator\Constraints as Assert;

final class AdjustStockData
{
    public const UP = 'up';
    public const DOWN = 'down';

    #[Assert\NotBlank(message: 'Wybierz produkt.')]
    public ?string $productId = null;

    #[Assert\NotBlank(message: 'Wybierz magazyn.')]
    public ?string $warehouseId = null;

    #[Assert\NotBlank(message: 'Wybierz, czy dodać, czy odjąć.')]
    #[Assert\Choice(choices: [self::UP, self::DOWN], message: 'Wybierz, czy dodać, czy odjąć.')]
    public ?string $direction = null;

    #[Assert\NotBlank(message: 'Podaj ilość.')]
    public ?string $quantity = null;

    #[Assert\NotBlank(message: 'Podaj powód korekty.')]
    #[Assert\Length(max: 255, maxMessage: 'Powód może mieć najwyżej {{ limit }} znaków.')]
    public ?string $reason = null;
}
