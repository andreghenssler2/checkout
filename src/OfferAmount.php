<?php

declare(strict_types=1);

/** Valores em reais das ofertas. Mantém os palpites independentes. */
final class OfferAmount
{
    public static function parse(mixed $raw): float
    {
        $text = is_string($raw) || is_int($raw) || is_float($raw)
            ? trim((string)$raw) : '';

        // DECIMAL(10,2). Não arredondar frações inválidas nem aceitar expoentes.
        if (preg_match('/^[1-9]\d{0,2}(?:\.\d{3}){1,2},\d{1,2}$/D', $text)) {
            $text = str_replace('.', '', $text);
        }
        if (!preg_match('/^(\d{1,8})(?:[,.](\d{1,2}))?$/D', $text, $parts)) {
            throw new InvalidArgumentException(
                'Informe um valor em reais com até duas casas decimais, por exemplo, 5,50.'
            );
        }

        $cents = (int)$parts[1] * 100
            + (int)str_pad($parts[2] ?? '', 2, '0');
        if ($cents < 1) {
            throw new InvalidArgumentException('O valor da oferta deve ser maior que zero.');
        }
        return $cents / 100;
    }

    public static function fixedList(string $text): array
    {
        // "10, 20, 50" e "10,00, 20,50" são formatos de cadastros anteriores.
        $items = preg_split('/(?:[;\r\n]+|,\s+)/', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        $result = [];
        foreach ($items ?: [] as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if (preg_match('/^\d+(?:,\d+){2,}$/D', $item)) {
                foreach (explode(',', $item) as $integer) {
                    $result[] = self::parse($integer);
                }
            } else {
                $result[] = self::parse($item);
            }
        }
        return array_values(array_unique($result));
    }

    /** Revalida o mínimo atual e as opções da campanha, inclusive em formulários antigos. */
    public static function fromCheckout(array $offer, array $post): float
    {
        $free = $post['valor_livre'] ?? '';
        $hasFree = !is_string($free) || trim($free) !== '';
        $value = self::parse($hasFree ? $free : ($post['valor_escolhido'] ?? ''));
        self::checkMinimum($offer, $value);

        if ($hasFree) {
            if (empty($offer['permitir_valor_livre'])) {
                throw new RuntimeException('Esta oferta não permite valor livre.');
            }
        } else {
            $allowed = array_map(
                static fn (array $row): float => (float)$row['valor'],
                OfertaRepository::values((int)$offer['idOferta'])
            );
            if (!in_array($value, $allowed, true)) {
                throw new RuntimeException('Selecione um valor permitido.');
            }
        }
        return $value;
    }

    public static function checkMinimum(array $offer, float $value): void
    {
        $minimum = SiteSettings::minimumOffer($offer);
        if (!is_finite($value) || $value < $minimum) {
            throw new RuntimeException(
                'O valor mínimo desta oferta é ' . Support::money($minimum) . '.'
            );
        }
    }
}
