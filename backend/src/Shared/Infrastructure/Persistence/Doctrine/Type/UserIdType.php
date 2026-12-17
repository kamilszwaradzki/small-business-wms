<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\Model\UserId;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\GuidType;
use Override;

final class UserIdType extends GuidType
{
    #[Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?UserId
    {
        switch (\gettype($value)) {
            case 'string':
                return UserId::fromString($value);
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
                if ($value instanceof UserId) {
                    return $value->value()->toRfc4122();
                }
                throw InvalidType::new($value, self::class, ['null', UserId::class]);
            case 'NULL':
                return null;
            default:
                throw InvalidType::new($value, self::class, ['null', UserId::class]);
        }
    }
}
