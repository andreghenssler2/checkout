<?php

declare(strict_types=1);

final class CartService
{
    private const KEY = '_checkout_cart';

    public static function items(): array
    {
        $raw = $_SESSION[self::KEY] ?? [];

        if (!is_array($raw)) {
            return [];
        }

        $items = [];

        foreach ($raw as $offerId => $item) {
            $offerId = (int)$offerId;

            if (
                $offerId <= 0
                || !is_array($item)
            ) {
                continue;
            }

            $offer = OfertaRepository::find(
                $offerId
            );

            if (
                !$offer
                || empty($offer['ativo'])
                || (
                    !empty($offer['data_fim'])
                    && strtotime(
                        (string)$offer['data_fim']
                    ) <= time()
                )
            ) {
                continue;
            }

            $value = round(
                (float)($item['valor'] ?? 0),
                2
            );

            $min = max(
                APP_MIN_OFFER,
                (float)$offer['valor_minimo']
            );

            if ($value < $min) {
                continue;
            }

            $fixed = array_map(
                static fn (array $row): float =>
                    round((float)$row['valor'], 2),
                OfertaRepository::values(
                    $offerId
                )
            );

            if (
                !in_array($value, $fixed, true)
                && empty($offer['permitir_valor_livre'])
            ) {
                continue;
            }

            $items[] = [
                'idOferta' => $offerId,
                'titulo' => (string)$offer['titulo'],
                'slug' => (string)$offer['slug'],
                'imagem' => $offer['imagem'] ?? null,
                'valor' => $value,
                'anonimo' =>
                    !empty($item['anonimo'])
                    && !empty($offer['permitir_anonimo']),
                'origem' =>
                    MarketingService::sanitizeSource(
                        $item['origem']
                        ?? null
                    ),
                'pix_ativo' =>
                    !empty($offer['pix_ativo']),
                'cartao_ativo' =>
                    !empty($offer['cartao_ativo']),
                'boleto_ativo' =>
                    !empty($offer['boleto_ativo']),
                'parcelas_maximas' =>
                    max(
                        1,
                        min(
                            12,
                            (int)(
                                $offer['parcelas_maximas']
                                ?? 1
                            )
                        )
                    ),
                '_offer' => $offer,
            ];
        }

        return $items;
    }

    public static function count(): int
    {
        return count(self::items());
    }

    public static function total(): float
    {
        return round(
            array_sum(
                array_column(
                    self::items(),
                    'valor'
                )
            ),
            2
        );
    }

    public static function add(
        int $offerId,
        float $value,
        bool $anonymous = false,
        ?string $source = null
    ): void {
        $offer = OfertaRepository::find(
            $offerId
        );

        if (
            !$offer
            || empty($offer['ativo'])
        ) {
            throw new RuntimeException(
                'Oferta indisponível.'
            );
        }

        if (
            !empty($offer['data_fim'])
            && strtotime(
                (string)$offer['data_fim']
            ) <= time()
        ) {
            throw new RuntimeException(
                'Esta Oferta já encerrou o recebimento.'
            );
        }

        $value = round($value, 2);

        $min = max(
            APP_MIN_OFFER,
            (float)$offer['valor_minimo']
        );

        if ($value < $min) {
            throw new RuntimeException(
                'O valor mínimo desta Oferta é '
                . Support::money($min)
                . '.'
            );
        }

        $fixed = array_map(
            static fn (array $row): float =>
                round((float)$row['valor'], 2),
            OfertaRepository::values(
                $offerId
            )
        );

        if (
            !in_array($value, $fixed, true)
            && empty($offer['permitir_valor_livre'])
        ) {
            throw new RuntimeException(
                'Selecione um valor permitido.'
            );
        }

        if (
            !isset($_SESSION[self::KEY])
            || !is_array(
                $_SESSION[self::KEY]
            )
        ) {
            $_SESSION[self::KEY] = [];
        }

        $_SESSION[self::KEY][$offerId] = [
            'valor' => $value,
            'anonimo' =>
                $anonymous
                && !empty($offer['permitir_anonimo']),
            'origem' =>
                MarketingService::sanitizeSource(
                    $source
                ),
        ];
    }

    public static function remove(
        int $offerId
    ): void {
        unset(
            $_SESSION[self::KEY][$offerId]
        );
    }

    public static function clear(): void
    {
        unset($_SESSION[self::KEY]);
    }

    public static function maxInstallments(): int
    {
        $items = self::items();

        if (!$items) {
            return 1;
        }

        return min(
            array_map(
                static fn (array $item): int =>
                    (int)$item['parcelas_maximas'],
                $items
            )
        );
    }

    public static function methods(): array
    {
        $items = self::items();

        if (!$items) {
            return [];
        }

        $pix = true;
        $card = true;
        $boleto = true;

        foreach ($items as $item) {
            $pix = $pix
                && !empty($item['pix_ativo']);

            $card = $card
                && !empty($item['cartao_ativo']);

            $boleto = $boleto
                && !empty($item['boleto_ativo']);

            if ($boleto) {
                try {
                    BoletoOfertaService::validarGeracao(
                        $item['_offer']
                    );
                } catch (Throwable) {
                    $boleto = false;
                }
            }
        }

        $methods = [];

        if ($pix) {
            $methods[] = 'PIX';
        }

        if ($card) {
            $methods[] = 'Cartao';
        }

        if ($boleto) {
            $methods[] = 'Boleto';
        }

        return $methods;
    }

    public static function allocationsForPayment(
        int $paymentId
    ): array {
        $stmt = Database::connection()->prepare(
            'SELECT
                r.*,
                o.titulo,
                o.slug
             FROM pagamentos_rateios r
             JOIN ofertas o
               ON o.idOferta=r.idOferta
             WHERE r.idPagamento=:p
             ORDER BY r.idRateio'
        );

        $stmt->execute([
            ':p' => $paymentId,
        ]);

        return $stmt->fetchAll();
    }
}
