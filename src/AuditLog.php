<?php

declare(strict_types=1);

final class AuditLog
{
    public static function record(
        string $action,
        ?string $entity = null,
        string|int|null $entityId = null,
        ?string $description = null,
        array $data = []
    ): void {
        try {
            Database::connection()->prepare(
                'INSERT INTO admin_auditoria (
                    idAdministrador,acao,entidade,idEntidade,
                    descricao,dados,ip
                 ) VALUES (
                    :a,:ac,:e,:i,:d,:j,:ip
                 )'
            )->execute([
                ':a' => !empty($_SESSION['admin_id'])
                    ? (int)$_SESSION['admin_id']
                    : null,
                ':ac' => mb_substr(
                    trim($action),
                    0,
                    80
                ),
                ':e' => $entity !== null
                    ? mb_substr(
                        trim($entity),
                        0,
                        80
                    )
                    : null,
                ':i' => $entityId !== null
                    ? mb_substr(
                        (string)$entityId,
                        0,
                        80
                    )
                    : null,
                ':d' => $description !== null
                    ? mb_substr(
                        trim($description),
                        0,
                        600
                    )
                    : null,
                ':j' => $data
                    ? json_encode(
                        self::sanitize($data),
                        JSON_UNESCAPED_UNICODE
                        | JSON_UNESCAPED_SLASHES
                    )
                    : null,
                ':ip' => Support::clientIp(),
            ]);
        } catch (Throwable $e) {
            error_log(
                'Falha no log de auditoria: '
                . $e->getMessage()
            );
        }
    }

    private static function sanitize(
        array $data
    ): array {
        $blocked = [
            'senha',
            'password',
            'api_key',
            'token',
            'card_number',
            'card_ccv',
            'pagbank_encrypted_card',
        ];

        foreach ($data as $key => $value) {
            if (
                in_array(
                    strtolower((string)$key),
                    $blocked,
                    true
                )
            ) {
                $data[$key] = '[PROTEGIDO]';
                continue;
            }

            if (is_array($value)) {
                $data[$key] =
                    self::sanitize($value);
            }
        }

        return $data;
    }
}
