<?php

declare(strict_types=1);

namespace App\Catalog\UI\Http\Form;

use App\Catalog\Domain\Model\Product;
use App\Catalog\Domain\Model\Unit;
use Symfony\Component\Validator\Constraints as Assert;

final class ProductData
{
    #[Assert\NotBlank(message: 'Podaj SKU produktu.')]
    #[Assert\Regex('/^[A-Za-z0-9][A-Za-z0-9._-]{0,31}$/', message: 'SKU: 1–32 znaki, litery, cyfry, kropka, myślnik lub podkreślnik; na początku litera lub cyfra.')]
    public ?string $sku = null;

    #[Assert\NotBlank(message: 'Podaj nazwę produktu.')]
    #[Assert\Length(max: 150, maxMessage: 'Nazwa może mieć najwyżej {{ limit }} znaków.')]
    public ?string $name = null;

    #[Assert\NotNull(message: 'Wybierz jednostkę.')]
    public ?Unit $unit = null;

    #[Assert\Length(max: 2000, maxMessage: 'Opis może mieć najwyżej {{ limit }} znaków.')]
    public ?string $description = null;

    public static function fromProduct(Product $product): self
    {
        $data = new self();
        $data->sku = $product->sku()->value();
        $data->name = $product->name();
        $data->unit = $product->unit();
        $data->description = $product->description();

        return $data;
    }
}
