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

    public static function showPredictionsInMenu(): bool
    {
        // Nas instalações anteriores à v2.3.1 a coluna ainda pode não existir.
        return in_array(self::get()['exibir_palpites_menu'] ?? null, [1, '1', true], true);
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

    public static function saveGeneral(
        string $title,
        string $description,
        string $transparencyType,
        ?string $favicon = null,
        bool $changeFavicon = false,
        ?bool $showPredictions = null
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

        $fields = 'titulo=:t, descricao=:d, transparencia_tipo=:tr';
        $values = [':t' => $title, ':d' => $description, ':tr' => $transparencyType];
        if ($changeFavicon) {
            $fields .= ', favicon=:f';
            $values[':f'] = $favicon;
        }
        // Formulários antigos não enviam a preferência. Desativar é explícito.
        if ($showPredictions !== null) {
            $hasColumn = array_key_exists('exibir_palpites_menu', self::get());
            if ($showPredictions && !$hasColumn) {
                self::installPredictionsMenuColumn();
            }
            if ($hasColumn || $showPredictions) {
                $fields .= ', exibir_palpites_menu=:palpites';
                $values[':palpites'] = (int)$showPredictions;
            }
        }
        self::updateSection($fields, $values);
    }

    private static function installPredictionsMenuColumn(): void
    {
        // Somente na primeira ativação pelo painel, nunca durante a navegação pública.
        try {
            Database::connection()->exec(
                'ALTER TABLE configuracoes_site ADD COLUMN exibir_palpites_menu TINYINT(1) NOT NULL DEFAULT 0'
            );
        } catch (PDOException $e) {
            // Outra requisição pode ter criado a coluna no mesmo instante.
            if ((int)($e->errorInfo[1] ?? 0) !== 1060) {
                throw new RuntimeException(
                    'Não foi possível ativar Palpites. Importe o arquivo '
                    . 'database/migrations/20261228_menu_palpites_v2.3.1.sql no banco do checkout '
                    . 'e salve novamente.', 0, $e
                );
            }
        }
    }

    public static function saveOfferMinimum(mixed $amount): float
    {
        if (Auth::currentProfile() !== 'Administrador') {
            throw new RuntimeException('Somente o administrador pode alterar o valor mínimo das ofertas.');
        }
        $minimum = OfferAmount::parse($amount);
        self::ensureOfferMinimumColumn();
        self::updateSection('valor_minimo_ofertas=:minimum', [
            ':minimum' => number_format($minimum, 2, '.', ''),
        ]);
        return $minimum;
    }

    public static function savePrivacyPolicy(string $version, string $text, bool $requireConsent): void
    {
        $version = trim($version);
        if ($version === '' || mb_strlen($version) > 30) {
            throw new InvalidArgumentException('Informe uma versão com até 30 caracteres.');
        }
        if (trim($text) === '') {
            throw new InvalidArgumentException('Informe o texto da Política de Privacidade.');
        }
        self::updateSection(
            'politica_versao=:version, politica_privacidade=:policy, exigir_aceite_privacidade=:consent',
            [':version' => $version, ':policy' => $text, ':consent' => (int)$requireConsent]
        );
    }

    public static function saveWhatsApp(bool $enabled, string $number, string $message): void
    {
        $digits = preg_replace('/\D+/', '', $number) ?? '';
        $message = trim($message);
        if ((trim($number) !== '' && $digits === '') || strlen($digits) > 25) {
            throw new InvalidArgumentException('Confira o número do WhatsApp, incluindo o código do país e o DDD.');
        }
        if (mb_strlen($message) > 600) {
            throw new InvalidArgumentException('A mensagem pode ter no máximo 600 caracteres.');
        }
        self::updateSection(
            'whatsapp_ativo=:enabled, whatsapp_numero=:phone, whatsapp_mensagem=:message',
            [
                ':enabled' => (int)$enabled,
                ':phone' => $digits !== '' ? $digits : null,
                ':message' => $message !== '' ? $message : null,
            ]
        );
    }

    // Cada chamada informa somente as colunas fixas da própria seção. Não há
    // leitura e regravação dos valores que pertencem aos outros formulários.
    private static function updateSection(string $fields, array $params): void
    {
        $db = Database::connection();
        $stmt = $db->prepare('UPDATE configuracoes_site SET ' . $fields . ' WHERE idConfiguracao=1');
        $stmt->execute($params);
        self::$cache = null;
        if ($stmt->rowCount() === 0
            && !$db->query('SELECT 1 FROM configuracoes_site WHERE idConfiguracao=1')->fetchColumn()) {
            throw new RuntimeException('O registro principal das configurações do site não foi encontrado.');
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
