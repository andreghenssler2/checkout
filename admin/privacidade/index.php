<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('privacidade');

$query = trim(
    (string)(
        $_GET['q']
        ?? ''
    )
);

$donors = [];

if ($query !== '') {
    $digits = preg_replace(
        '/\D+/',
        '',
        $query
    ) ?? '';

    $stmt = Database::connection()->prepare(
        "SELECT
            d.*,
            COUNT(DISTINCT p.idPagamento) AS pagamentos,
            COALESCE(
                SUM(
                    CASE
                        WHEN p.status='Pago'
                        THEN p.valor
                        ELSE 0
                    END
                ),
                0
            ) AS recebido
         FROM doadores d
         LEFT JOIN pagamentos p
           ON p.idDoador=d.idDoador
         WHERE
            LOWER(d.email) LIKE :q
            OR d.nome LIKE :q2
            OR d.cpf=:cpf
         GROUP BY d.idDoador
         ORDER BY d.nome
         LIMIT 50"
    );

    $like = '%' . strtolower($query) . '%';

    $stmt->execute([
        ':q' => $like,
        ':q2' => '%' . $query . '%',
        ':cpf' => $digits,
    ]);

    $donors = $stmt->fetchAll();
}

$pageTitle = 'Privacidade e LGPD';

require dirname(__DIR__) . '/_header.php';
?>

<div class="panel">
    <span class="content-type-badge">
        LGPD
    </span>

    <h2>Localizar dados de uma pessoa</h2>

    <p>
        Pesquise por nome, e-mail ou CPF.
        Os dados são exibidos somente no administrativo.
    </p>

    <form
        method="get"
        class="actions"
    >
        <input
            name="q"
            value="<?= Support::e($query) ?>"
            placeholder="Nome, e-mail ou CPF"
            required
        >

        <button
            class="btn primary"
            type="submit"
        >
            Pesquisar
        </button>
    </form>
</div>

<?php if ($query !== ''): ?>
    <div class="panel tablewrap">
        <h2>Resultados</h2>

        <table>
            <thead>
            <tr>
                <th>Pessoa</th>
                <th>CPF</th>
                <th>Telefone</th>
                <th>Pagamentos</th>
                <th>Recebido</th>
                <th>Dados</th>
            </tr>
            </thead>

            <tbody>
            <?php foreach ($donors as $donor): ?>
                <tr>
                    <td>
                        <strong>
                            <?= Support::e(
                                $donor['nome']
                            ) ?>
                        </strong>
                        <br>
                        <small>
                            <?= Support::e(
                                $donor['email']
                            ) ?>
                        </small>
                    </td>

                    <td>
                        <?= Support::e(
                            $donor['cpf']
                        ) ?>
                    </td>

                    <td>
                        <?= Support::e(
                            $donor['telefone']
                        ) ?>
                    </td>

                    <td>
                        <?= (int)$donor['pagamentos'] ?>
                    </td>

                    <td>
                        <?= Support::money(
                            (float)$donor['recebido']
                        ) ?>
                    </td>

                    <td>
                        <a
                            class="btn small"
                            href="<?= APP_URL ?>/admin/privacidade/exportar.php?id=<?= (int)$donor['idDoador'] ?>"
                        >
                            Exportar dados
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$donors): ?>
                <tr>
                    <td colspan="6">
                        Nenhum cadastro encontrado.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<div class="panel">
    <h2>Política publicada</h2>

    <p>
        Versão atual:
        <strong>
            <?= Support::e(
                SiteSettings::privacyVersion()
            ) ?>
        </strong>
    </p>

    <a
        class="btn"
        href="<?= APP_URL ?>/privacidade"
        target="_blank"
    >
        Ver política pública
    </a>

    <?php if (
        AdminPermissionService::can('site')
    ): ?>
        <a
            class="btn"
            href="<?= APP_URL ?>/admin/configuracoes/site.php"
        >
            Editar política
        </a>
    <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
