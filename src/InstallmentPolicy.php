<?php

declare(strict_types=1);

final class InstallmentPolicy
{
    public static function valueLimit(
        float $value
    ): int {
        $value = round(
            max(0, $value),
            2
        );

        if ($value <= 15.00) {
            return 1;
        }

        if ($value <= 100.00) {
            return 5;
        }

        return 12;
    }

    public static function maxAllowed(
        float $value,
        int $configuredMax
    ): int {
        $configuredMax = max(
            1,
            min(
                12,
                $configuredMax
            )
        );

        return min(
            $configuredMax,
            self::valueLimit($value)
        );
    }

    public static function validate(
        float $value,
        int $requested,
        int $configuredMax
    ): int {
        $requested = max(
            1,
            $requested
        );

        $allowed = self::maxAllowed(
            $value,
            $configuredMax
        );

        if ($requested > $allowed) {
            throw new RuntimeException(
                'Para o valor de '
                . Support::money($value)
                . ', o parcelamento disponível é de até '
                . $allowed
                . 'x.'
            );
        }

        return $requested;
    }

    public static function ruleText(): string
    {
        return 'Até R$ 15,00: 1x; '
            . 'de R$ 15,01 até R$ 100,00: até 5x; '
            . 'acima de R$ 100,00: até 12x.';
    }
}
