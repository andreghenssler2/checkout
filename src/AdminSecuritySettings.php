<?php

declare(strict_types=1);

final class AdminSecuritySettings
{
    public static function get(): array
    {
        try {
            return Database::connection()->query(
                'SELECT *
                 FROM configuracoes_seguranca
                 WHERE idConfiguracao=1'
            )->fetch() ?: [];
        } catch (Throwable) {
            return [
                'max_falhas_login' => 5,
                'bloqueio_minutos' => 15,
                'sessao_horas' => 12,
                'dois_fatores_obrigatorio_admin' => 0,
            ];
        }
    }
}
