<?php

declare(strict_types=1);

namespace App\Inventory\UI\Http\Form;

use App\Inventory\Domain\Model\Warehouse;
use Symfony\Component\Validator\Constraints as Assert;

final class WarehouseData
{
    #[Assert\NotBlank(message: 'Podaj kod magazynu.')]
    #[Assert\Regex('/^[A-Za-z0-9-]{2,10}$/', message: 'Kod: 2–10 znaków, litery, cyfry lub myślnik.')]
    public ?string $code = null;

    #[Assert\NotBlank(message: 'Podaj nazwę magazynu.')]
    #[Assert\Length(max: 100, maxMessage: 'Nazwa może mieć najwyżej {{ limit }} znaków.')]
    public ?string $name = null;

    #[Assert\Length(max: 255, maxMessage: 'Adres może mieć najwyżej {{ limit }} znaków.')]
    public ?string $address = null;

    public static function fromWarehouse(Warehouse $warehouse): self
    {
        $data = new self();
        $data->code = $warehouse->code()->value();
        $data->name = $warehouse->name();
        $data->address = $warehouse->address();

        return $data;
    }
}
