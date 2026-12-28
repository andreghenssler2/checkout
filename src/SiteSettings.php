<?php

declare(strict_types=1);

final class SiteSettings
{
    private const DEFAULT_TITLE =
        'Checkout IECLB Parobé';

    private const DEFAULT_DESCRIPTION =
        'Campanhas de ofertas e palpites da IECLB Parobé';

    private static ?array $cache = null;

    public static function get(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        try {
            $row = Database::connection()
                ->query(
                    'SELECT *
                     FROM configuracoes_site
                     WHERE idConfiguracao=1'
                )
                ->fetch();

            self::$cache = $row ?: self::defaults();
        } catch (Throwable) {
            /*
             * Mantém o site funcionando durante uma atualização em que
             * os arquivos chegaram antes da migration.
             */
            self::$cache = self::defaults();
        }

        return self::$cache;
    }

    public static function configuredOfferMinimum(): ?float
    {
        $stored = self::get()['valor_minimo_ofertas'] ?? null;
        return $stored !== null && (float)$stored > 0 ? (float)$stored : null;
    }

    public static function minimumOffer(?array $offer = null): float
    {
        // Preserva as regras antigas até o primeiro salvamento do mínimo global.
        return self::configuredOfferMinimum()
            ?? max(APP_MIN_OFFER, (float)($offer['valor_minimo'] ?? 0));
    }

    private static function ensureOfferMinimumColumn(): void
    {
        if (array_key_exists('valor_minimo_ofertas', self::get())) {
            return;
        }

        // Executado apenas no primeiro salvamento autorizado, nunca na vitrine.
        $db = Database::connection();
        if (!$db->query('SELECT 1 FROM configuracoes_site WHERE idConfiguracao=1')->fetchColumn()) {
            throw new RuntimeException(
                'O valor mínimo não foi gravado. Confira o registro principal das configurações do site.'
            );
        }
        try {
            $db->exec(
                'ALTER TABLE configuracoes_site
                 ADD COLUMN valor_minimo_ofertas DECIMAL(10,2) NULL DEFAULT NULL'
            );
        } catch (PDOException $e) {
            // Outra requisição ou a migração pode ter acabado de instalar a coluna.
            if ((int)($e->errorInfo[1] ?? 0) !== 1060) {
                throw new RuntimeException(
                    'Não foi possível criar o campo do valor mínimo. Importe '
                    . 'database/migrations/20261226_valor_minimo_ofertas_v2.2.6.sql '
                    . 'no banco do checkout e salve novamente.', 0, $e
                );
            }
        }
    }

    public static function title(): string
    {
        $title = trim(
            (string)(
                self::get()['titulo']
                ?? ''
            )
        );

        return $title !== ''
            ? $title
            : self::DEFAULT_TITLE;
    }

    public static function description(): string
    {
        $description = trim(
            (string)(
                self::get()['descricao']
                ?? ''
            )
        );

        return $description !== ''
            ? $description
            : self::DEFAULT_DESCRIPTION;
    }

    public static function faviconPath(): ?string
    {
        $favicon = trim(
            (string)(
                self::get()['favicon']
                ?? ''
            )
        );

        return $favicon !== ''
            ? ltrim($favicon, '/')
            : null;
    }

    public static function faviconUrl(): ?string
    {
        $path = self::faviconPath();

        return $path !== null
            ? APP_URL . '/' . $path
            : null;
    }

    public static function transparencyType(): string
    {
        $type = (string)(
            self::get()['transparencia_tipo']
            ?? 'Completa'
        );

        return in_array(
            $type,
            [
                'Completa',
                'Resumida',
                'Oculta',
            ],
            true
        )
            ? $type
            : 'Completa';
    }

public static function privacyPolicy(): string
{
    $text = trim(
        (string)(
            self::get()['politica_privacidade']
            ?? ''
        )
    );

    if ($text !== '') {
        return $text;
    }

    return 'Os dados informados no Checkout são utilizados para processar '
        . 'pagamentos, emitir comprovantes, enviar comunicações relacionadas '
        . 'à transação e manter os controles administrativos necessários. '
        . 'Os dados não são divulgados publicamente, salvo quando houver '
        . 'autorização ou obrigação legal.';
}

public static function privacyVersion(): string
{
    $version = trim(
        (string)(
            self::get()['politica_versao']
            ?? '1.0'
        )
    );

    return $version !== ''
        ? mb_substr($version, 0, 30)
        : '1.0';
}

public static function privacyConsentRequired(): bool
{
    return (int)(
        self::get()['exigir_aceite_privacidade']
        ?? 1
    ) === 1;
}

public static function whatsappEnabled(): bool
{
    return (int)(
        self::get()['whatsapp_ativo']
        ?? 0
    ) === 1;
}

public static function whatsappNumber(): string
{
    return preg_replace(
        '/\D+/',
        '',
        (string)(
            self::get()['whatsapp_numero']
            ?? ''
        )
    ) ?? '';
}

public static function whatsappMessage(): string
{
    $message = trim(
        (string)(
            self::get()['whatsapp_mensagem']
            ?? ''
        )
    );

    return $message !== ''
        ? $message
        : 'Olá! Realizei meu pagamento pelo {site_titulo}.';
}

    public static function pageTitle(
        ?string $page = null
    ): string {
        $page = trim(
            (string)$page
        );

        if ($page === '') {
            return self::title();
        }

        return $page . ' - ' . self::title();
    }

    public static function renderFavicon(): void
    {
        /*
         * Camada HTML adicional ao X-Robots-Tag global.
         * Mantida aqui porque este helper já é usado nos layouts
         * públicos e administrativos.
         */
        ?>
        <meta
            name="robots"
            content="noindex,nofollow,noarchive,nosnippet,noimageindex"
        >
        <meta
            name="googlebot"
            content="noindex,nofollow,noarchive,nosnippet,noimageindex"
        >
        <?php

        $url = self::faviconUrl();

        if ($url === null) {
            return;
        }

        ?>
        <link
            rel="icon"
            href="<?= Support::e($url) ?>"
        >
        <?php
    }

    public static function save(
        string $title,
        string $description,
        string $transparencyType,
        ?string $favicon = null,
        bool $changeFavicon = false,
        array $advanced = []
    ): void {
        $title = trim($title);
        $description = trim($description);

        if ($title === '') {
            throw new RuntimeException(
                'Informe o título do site.'
            );
        }

        if (mb_strlen($title) > 160) {
            throw new RuntimeException(
                'O título pode ter no máximo 160 caracteres.'
            );
        }

        if ($description === '') {
            throw new RuntimeException(
                'Informe a descrição do site.'
            );
        }

        if (mb_strlen($description) > 300) {
            throw new RuntimeException(
                'A descrição pode ter no máximo 300 caracteres.'
            );
        }

        if (
            !in_array(
                $transparencyType,
                [
                    'Completa',
                    'Resumida',
                    'Oculta',
                ],
                true
            )
        ) {
            throw new RuntimeException(
                'Tipo de transparência inválido.'
            );
        }

        $privacyVersion = trim(
            (string)(
                $advanced['politica_versao']
                ?? self::privacyVersion()
            )
        );

        if ($privacyVersion === '') {
            $privacyVersion = '1.0';
        }

        $privacyPolicy = (string)(
            $advanced['politica_privacidade']
            ?? self::privacyPolicy()
        );

        $whatsappNumber = preg_replace(
            '/\D+/',
            '',
            (string)(
                $advanced['whatsapp_numero']
                ?? self::whatsappNumber()
            )
        ) ?? '';

        $whatsappMessage = trim(
            (string)(
                $advanced['whatsapp_mensagem']
                ?? self::whatsappMessage()
            )
        );

        $sql = 'UPDATE configuracoes_site
                SET titulo=:t,
                    descricao=:d,
                    transparencia_tipo=:tr,
                    politica_privacidade=:pp,
                    politica_versao=:pv,
                    exigir_aceite_privacidade=:pa,
                    whatsapp_ativo=:wa,
                    whatsapp_numero=:wn,
                    whatsapp_mensagem=:wm';

        $params = [
            ':t' => $title,
            ':d' => $description,
            ':tr' => $transparencyType,
            ':pp' => $privacyPolicy,
            ':pv' => mb_substr($privacyVersion, 0, 30),
            ':pa' => !empty(
                $advanced['exigir_aceite_privacidade']
            ) ? 1 : 0,
            ':wa' => !empty(
                $advanced['whatsapp_ativo']
            ) ? 1 : 0,
            ':wn' => $whatsappNumber !== ''
                ? mb_substr($whatsappNumber, 0, 25)
                : null,
            ':wm' => $whatsappMessage !== ''
                ? mb_substr($whatsappMessage, 0, 600)
                : null,
        ];

        if (array_key_exists('valor_minimo_ofertas', $advanced)) {
            if (Auth::currentProfile() !== 'Administrador') {
                throw new RuntimeException('Somente o administrador pode alterar o valor mínimo das ofertas.');
            }
            $minimum = OfferAmount::parse($advanced['valor_minimo_ofertas']);
            self::ensureOfferMinimumColumn();
            $sql .= ', valor_minimo_ofertas=:mo';
            $params[':mo'] = number_format($minimum, 2, '.', '');
        }

        if ($changeFavicon) {
            $sql .= ', favicon=:f';
            $params[':f'] = $favicon;
        }

        $sql .= ' WHERE idConfiguracao=1';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        self::$cache = null;
        if (isset($minimum) && $stmt->rowCount() === 0
            && self::configuredOfferMinimum() !== $minimum) {
            throw new RuntimeException(
                'O valor mínimo não foi gravado. Confira o registro principal das configurações do site.'
            );
        }
    }

    private static function defaults(): array
    {
        return [
            'idConfiguracao' => 1,
            'titulo' => self::DEFAULT_TITLE,
            'descricao' => self::DEFAULT_DESCRIPTION,
            'favicon' => null,
            'transparencia_tipo' => 'Completa',
            'politica_privacidade' => null,
            'politica_versao' => '1.0',
            'exigir_aceite_privacidade' => 1,
            'whatsapp_ativo' => 0,
            'whatsapp_numero' => null,
            'whatsapp_mensagem' => null,
        ];
    }
}
