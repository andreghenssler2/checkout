<?php

declare(strict_types=1);

final class AdminPermissionService
{
    public static function profiles(): array
    {
        return [
            'Administrador' => 'Acesso total',
            'Financeiro' =>
                'Pagamentos, recorrências, conciliação, relatórios, contábil e privacidade',
            'Comunicacao' =>
                'Ofertas, palpites, origens, site e e-mails',
            'Consulta' =>
                'Dashboard e relatórios em modo de consulta',
        ];
    }

    public static function can(
        string $permission,
        ?string $profile = null
    ): bool {
        $profile = $profile
            ?: (string)(
                $_SESSION['admin_perfil']
                ?? 'Consulta'
            );

        if (
            $permission === 'perfil'
        ) {
            return true;
        }

        if ($profile === 'Administrador') {
            return true;
        }

        $map = [
            'Financeiro' => [
                'dashboard',
                'financeiro',
                'relatorios',
                'contabil',
                'privacidade',
            ],
            'Comunicacao' => [
                'dashboard',
                'ofertas',
                'palpites',
                'marketing',
                'email',
                'site',
            ],
            'Consulta' => [
                'dashboard',
                'relatorios',
            ],
        ];

        return in_array(
            $permission,
            $map[$profile] ?? [],
            true
        );
    }

    public static function requirePermission(
        string $permission
    ): void {
        if (!self::can($permission)) {
            http_response_code(403);
            die('Acesso não permitido para este perfil.');
        }
    }

    public static function permissionForPath(
        string $path
    ): string {
        $path = strtolower($path);

        if (
            str_contains(
                $path,
                '/admin/meu-perfil'
            )
        ) {
            return 'perfil';
        }

        if (
            str_contains(
                $path,
                '/admin/administradores'
            )
            || str_contains(
                $path,
                '/admin/seguranca'
            )
            || str_contains(
                $path,
                '/admin/auditoria'
            )
        ) {
            return 'administradores';
        }

        if (
            str_contains(
                $path,
                '/admin/configuracoes/email'
            )
            || str_contains(
                $path,
                '/admin/emails/'
            )
        ) {
            return 'email';
        }

        if (
            str_contains(
                $path,
                '/admin/configuracoes/site'
            )
        ) {
            return 'site';
        }

        if (
            str_contains(
                $path,
                '/admin/configuracoes/'
            )
        ) {
            return 'configuracoes';
        }

        if (str_contains($path, '/admin/ofertas')) {
            return 'ofertas';
        }

        if (str_contains($path, '/admin/palpites')) {
            return 'palpites';
        }

        if (
            str_contains($path, '/admin/pagamentos')
            || str_contains($path, '/admin/recorrencias')
            || str_contains($path, '/admin/financeiro')
        ) {
            return 'financeiro';
        }

        if (str_contains($path, '/admin/marketing')) {
            return 'marketing';
        }

        if (str_contains($path, '/admin/relatorios')) {
            return 'relatorios';
        }

        if (str_contains($path, '/admin/contabil')) {
            return 'contabil';
        }

        if (str_contains($path, '/admin/privacidade')) {
            return 'privacidade';
        }

        return 'dashboard';
    }

    public static function assertCurrentPath(): void
    {
        $path = (string)(
            $_SERVER['SCRIPT_NAME']
            ?? ''
        );

        self::requirePermission(
            self::permissionForPath($path)
        );
    }
}
