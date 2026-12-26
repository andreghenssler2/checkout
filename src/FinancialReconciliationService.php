<?php

declare(strict_types=1);

final class FinancialReconciliationService
{
    public static function save(
        int $paymentId,
        float $credited,
        string $note,
        ?int $adminId
    ): void {
        $payment =
            PagamentoRepository::detailsById(
                $paymentId
            );

        if (!$payment) {
            throw new RuntimeException(
                'Pagamento não encontrado.'
            );
        }

        if (
            (string)$payment['status']
            !== 'Pago'
            && !str_contains(
                (string)$payment['status'],
                'Estornado'
            )
        ) {
            throw new RuntimeException(
                'Concilie somente pagamentos já recebidos.'
            );
        }

        $expected = $payment['valorLiquido'] !== null
            ? (float)$payment['valorLiquido']
            : (
                (float)$payment['valor']
                - (float)($payment['taxa'] ?? 0)
            );

        $credited = round($credited, 2);

        if ($credited < 0) {
            throw new RuntimeException(
                'Informe o valor efetivamente creditado.'
            );
        }

        $difference = round(
            $credited - $expected,
            2
        );

        $status = abs($difference) <= 0.01
            ? 'Conferido'
            : 'Divergente';

        Database::connection()->prepare(
            "INSERT INTO conciliacoes_financeiras (
                idPagamento,idAdministrador,
                valorEsperado,valorCreditado,diferenca,
                status,observacao,conferidoEm
             ) VALUES (
                :p,:a,:e,:c,:d,:s,:o,NOW()
             )
             ON DUPLICATE KEY UPDATE
                idAdministrador=VALUES(idAdministrador),
                valorEsperado=VALUES(valorEsperado),
                valorCreditado=VALUES(valorCreditado),
                diferenca=VALUES(diferenca),
                status=VALUES(status),
                observacao=VALUES(observacao),
                conferidoEm=NOW(),
                atualizadoEm=NOW()"
        )->execute([
            ':p' => $paymentId,
            ':a' => $adminId,
            ':e' => round($expected, 2),
            ':c' => $credited,
            ':d' => $difference,
            ':s' => $status,
            ':o' => trim($note) !== ''
                ? mb_substr(trim($note), 0, 600)
                : null,
        ]);

        AuditLog::record(
            'conciliacao_financeira',
            'pagamentos',
            $paymentId,
            'Pagamento conciliado.',
            [
                'valor_esperado' => round($expected, 2),
                'valor_creditado' => $credited,
                'diferenca' => $difference,
                'status' => $status,
            ]
        );
    }

    public static function items(
        string $status = '',
        int $limit = 200
    ): array {
        $limit = max(1, min(500, $limit));

        $conditions = [
            "p.status IN (
                'Pago',
                'ParcialmenteEstornado',
                'Estornado'
            )",
        ];
        $params = [];

        if (
            in_array(
                $status,
                ['Pendente','Conferido','Divergente'],
                true
            )
        ) {
            if ($status === 'Pendente') {
                $conditions[] =
                    '(c.idConciliacao IS NULL OR c.status=\'Pendente\')';
            } else {
                $conditions[] = 'c.status=:status';
                $params[':status'] = $status;
            }
        }

        $stmt = Database::connection()->prepare(
            "SELECT
                p.*,
                COALESCE(o.titulo,pe.titulo) AS titulo,
                d.nome,d.cpf,
                c.idConciliacao,
                c.valorEsperado,
                c.valorCreditado,
                c.diferenca,
                COALESCE(c.status,'Pendente') AS conciliacaoStatus,
                c.observacao,
                c.conferidoEm
             FROM pagamentos p
             JOIN doadores d
               ON d.idDoador=p.idDoador
             LEFT JOIN ofertas o
               ON o.idOferta=p.idOferta
             LEFT JOIN palpites pl
               ON pl.idPalpite=p.idPalpite
             LEFT JOIN palpites_eventos pe
               ON pe.idEventoPalpite=pl.idEventoPalpite
             LEFT JOIN conciliacoes_financeiras c
               ON c.idPagamento=p.idPagamento
             WHERE "
             . implode(' AND ', $conditions)
             . "
             ORDER BY COALESCE(p.dataPagamento,p.criadoEm) DESC
             LIMIT {$limit}"
        );

        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public static function summary(): array
    {
        $row = Database::connection()->query(
            "SELECT
                SUM(
                    CASE
                        WHEN c.idConciliacao IS NULL
                        THEN 1 ELSE 0
                    END
                ) AS pendentes,
                SUM(c.status='Conferido') AS conferidos,
                SUM(c.status='Divergente') AS divergentes
             FROM pagamentos p
             LEFT JOIN conciliacoes_financeiras c
               ON c.idPagamento=p.idPagamento
             WHERE p.status IN (
                'Pago',
                'ParcialmenteEstornado',
                'Estornado'
             )"
        )->fetch() ?: [];

        return [
            'pendentes' => (int)($row['pendentes'] ?? 0),
            'conferidos' => (int)($row['conferidos'] ?? 0),
            'divergentes' => (int)($row['divergentes'] ?? 0),
        ];
    }
}
