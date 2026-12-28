<?php

declare(strict_types=1);

final class AdminYearFilter
{
    /**
     * @param int[] $availableYears
     * @return array{0: ?int, 1: list<int>}
     */
    public static function resolve(mixed $requested, array $availableYears): array
    {
        $currentYear = (int)date('Y');
        $selected = $currentYear;

        // Sem parâmetro, abre no ano atual. Apenas ?ano= pede todos os anos.
        if ($requested === '') {
            $selected = null;
        } elseif (is_string($requested) && preg_match('/^[0-9]{4}$/D', trim($requested))) {
            $year = (int)$requested;
            if ($year >= 2000 && $year <= 2100) {
                $selected = $year;
            }
        }

        // O ano atual continua disponível mesmo sem cadastros na virada do ano.
        $availableYears[] = $currentYear;
        if ($selected !== null) {
            $availableYears[] = $selected;
        }
        $years = array_unique($availableYears);
        rsort($years, SORT_NUMERIC);

        return [$selected, $years];
    }
}
