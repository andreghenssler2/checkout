<?php

declare(strict_types=1);

final class PublicationService
{
    public const STATUSES = [
        'Publicado',
        'Rascunho',
        'Agendado',
        'Encerrado',
    ];

    public static function normalize(
        string $status,
        ?string $publishAt,
        ?string $closeAt
    ): array {
        $status = in_array($status, self::STATUSES, true)
            ? $status
            : 'Publicado';

        $publishAt = self::dateTime($publishAt);
        $closeAt = self::dateTime($closeAt);

        if ($status === 'Agendado' && $publishAt === null) {
            throw new RuntimeException(
                'Informe a data e hora de publicação para conteúdo agendado.'
            );
        }

        if (
            $publishAt !== null
            && $closeAt !== null
            && strtotime($closeAt) <= strtotime($publishAt)
        ) {
            throw new RuntimeException(
                'A data de encerramento deve ser posterior à publicação.'
            );
        }

        return [$status, $publishAt, $closeAt];
    }

    /**
     * Algumas instalações usam apenas ativo e data_fim. Consulta o esquema
     * uma vez por requisição, sem alterar tabelas ou importar migrações.
     */
    public static function hasColumn(string $table, string $column): bool
    {
        static $fields = null;

        if ($fields === null) {
            $stmt = Database::connection()->query(
                "SELECT TABLE_NAME, COLUMN_NAME
                   FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_NAME IN ('ofertas', 'palpites_eventos')
                    AND COLUMN_NAME IN ('ativo', 'status_publicacao', 'publicar_em', 'encerrar_em')"
            );
            $fields = [];
            foreach ($stmt->fetchAll(PDO::FETCH_NUM) as [$name, $field]) {
                $fields[strtolower($name)][strtolower($field)] = true;
            }
        }

        return isset($fields[$table][$column]);
    }

    public static function syncDue(): void
    {
        static $done = false;
        if ($done) {
            return;
        }

        $db = Database::connection();
        foreach (['ofertas', 'palpites_eventos'] as $table) {
            if (!self::hasColumn($table, 'status_publicacao')) {
                continue;
            }

            // Primeiro encerra as campanhas vencidas, inclusive as agendadas.
            if (self::hasColumn($table, 'encerrar_em')) {
                $db->exec(
                    "UPDATE {$table}
                     SET status_publicacao='Encerrado'
                     WHERE status_publicacao IN ('Publicado','Agendado')
                       AND encerrar_em IS NOT NULL AND encerrar_em <= NOW()"
                );
            }

            if (self::hasColumn($table, 'publicar_em')) {
                $db->exec(
                    "UPDATE {$table}
                     SET status_publicacao='Publicado'
                     WHERE status_publicacao='Agendado'
                       AND publicar_em IS NOT NULL AND publicar_em <= NOW()"
                );
            }
        }
        $done = true;
    }

    public static function isPublic(array $row): bool
    {
        self::syncDue();

        return !empty($row['ativo'])
            && ($row['status_publicacao'] ?? 'Publicado') === 'Publicado';
    }

    private static function dateTime(?string $value): ?string
    {
        $value = trim((string)$value);

        if ($value === '') {
            return null;
        }

        $value = str_replace('T', ' ', $value);

        return strlen($value) === 16
            ? $value . ':00'
            : $value;
    }
}
