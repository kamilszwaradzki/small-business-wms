<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine\Type;

use App\Shared\Domain\Model\ExternalReference;
use App\Shared\Domain\Model\InvalidExternalReference;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\StringType;
use Override;

final class ExternalReferenceType extends StringType
{
    #[Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?ExternalReference
    {
        if (null === $value) {
            return null;
        }
        if (!\is_string($value) || !str_contains($value, ':')) {
            throw ValueNotConvertible::new($value, self::class);
        }

        [$system, $id] = explode(':', $value, 2);

        try {
            return new ExternalReference($system, $id);
        } catch (InvalidExternalReference $e) {
            throw ValueNotConvertible::new($value, self::class, null, $e);
        }
    }

    #[Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if (null === $value) {
            return null;
        }
        if (!$value instanceof ExternalReference) {
            throw InvalidType::new($value, self::class, ['null', ExternalReference::class]);
        }

        return $value->toString();
    }
}
