<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\Model\ProductId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;
use Override;

final class ProductIdType extends GuidType
{
    #[Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?ProductId
    {
        switch (\gettype($value)) {
            case 'string':
                return ProductId::fromString($value);
            case 'NULL':
                return null;
            default:
                throw ValueNotConvertible::new($value, self::class);
        }
    }

    #[Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        switch (\gettype($value)) {
            case 'object':
                if ($value instanceof ProductId) {
                    return $value->value()->toRfc4122();
                }
                throw InvalidType::new($value, self::class, ['null', ProductId::class]);
            case 'NULL':
                return null;
            default:
                throw InvalidType::new($value, self::class, ['null', ProductId::class]);
        }
    }
}
