<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('administradores');

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada.');
        }

        $action = (string)($_POST['acao'] ?? 'salvar');

        if ($action === 'salvar') {
            $max = max(
                3,
                min(
                    20,
                    (int)($_POST['max_falhas_login'] ?? 5)
                )
            );

            $minutes = max(
                1,
                min(
                    1440,
                    (int)($_POST['bloqueio_minutos'] ?? 15)
                )
            );

            $hours = max(
                1,
                min(
                    168,
                    (int)($_POST['sessao_horas'] ?? 12)
                )
            );

            Database::connection()->prepare(
                'UPDATE configuracoes_seguranca
                 SET
                    max_falhas_login=:m,
                    bloqueio_minutos=:b,
                    sessao_horas=:h,
                    dois_fatores_obrigatorio_admin=:d
                 WHERE idConfiguracao=1'
            )->execute([
                ':m'=>$max,
                ':b'=>$minutes,
                ':h'=>$hours,
                ':d'=>!empty($_POST['dois_fatores_obrigatorio_admin'])
                    ? 1
                    : 0,
            ]);

            AuditLog::record(
                'seguranca_atualizada',
                'configuracoes_seguranca',
                1,
                'Configuração de segurança administrativa atualizada.'
            );

            Support::flash(
                'success',
                'Configuração de segurança salva.'
            );

            Support::redirect('/admin/seguranca/');
        }

        if ($action === 'encerrar_sessao') {
            Auth::revokeSession(
                (int)($_POST['idSessao'] ?? 0)
            );

            Support::flash(
                'success',
                'Sessão encerrada.'
            );

            Support::redirect('/admin/seguranca/');
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$settings = AdminSecuritySettings::get();
$sessions = Auth::sessions();

$history = Database::connection()->prepare(
    'SELECT *
     FROM admin_login_historico
     WHERE idAdministrador=:a
     ORDER BY criadoEm DESC
     LIMIT 30'
);
$history->execute([
    ':a'=>(int)($_SESSION['admin_id'] ?? 0),
]);
$history = $history->fetchAll();

$pageTitle = 'Segurança administrativa';
require dirname(__DIR__) . '/_header.php';
?>

<?php if ($error): ?>
    <div class="alert error">
        <?= Support::e($error) ?>
    </div>
<?php endif; ?>

<div class="panel">
    <span class="content-type-badge">
        Segurança
    </span>

    <h2>Proteção do login</h2>

    <form method="post">
        <input
            type="hidden"
            name="_csrf"
            value="<?= Support::csrf() ?>"
        >
        <input
            type="hidden"
            name="acao"
            value="salvar"
        >

        <div class="grid2">
            <label>
                Tentativas antes do bloqueio
                <input
                    type="number"
                    name="max_falhas_login"
                    min="3"
                    max="20"
                    value="<?= (int)($settings['max_falhas_login'] ?? 5) ?>"
                >
            </label>

            <label>
                Duração do bloqueio (minutos)
                <input
                    type="number"
                    name="bloqueio_minutos"
                    min="1"
                    max="1440"
                    value="<?= (int)($settings['bloqueio_minutos'] ?? 15) ?>"
                >
            </label>

            <label>
                Validade da sessão (horas)
                <input
                    type="number"
                    name="sessao_horas"
                    min="1"
                    max="168"
                    value="<?= (int)($settings['sessao_horas'] ?? 12) ?>"
                >
            </label>
        </div>

        <label>
            <input
                type="checkbox"
                name="dois_fatores_obrigatorio_admin"
                value="1"
                <?= !empty($settings['dois_fatores_obrigatorio_admin'])
                    ? 'checked'
                    : '' ?>
            >
            Exigir segundo fator para todos os usuários com perfil Administrador
        </label>

        <button
            class="btn primary"
            type="submit"
        >
            Salvar segurança
        </button>
    </form>
</div>

<div class="panel tablewrap">
    <h2>Sessões abertas</h2>

    <table>
        <thead>
        <tr>
            <th>IP</th>
            <th>Navegador</th>
            <th>Último uso</th>
            <th>Expira</th>
            <th></th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($sessions as $session): ?>
            <tr>
                <td><?= Support::e($session['ip'] ?? '') ?></td>
                <td>
                    <small>
                        <?= Support::e(
                            mb_strimwidth(
                                (string)($session['user_agent'] ?? ''),
                                0,
                                80,
                                '…'
                            )
                        ) ?>
                    </small>
                </td>
                <td><?= Support::e($session['ultimoUsoEm']) ?></td>
                <td><?= Support::e($session['expiraEm']) ?></td>
                <td>
                    <form method="post">
                        <input
                            type="hidden"
                            name="_csrf"
                            value="<?= Support::csrf() ?>"
                        >
                        <input
                            type="hidden"
                            name="acao"
                            value="encerrar_sessao"
                        >
                        <input
                            type="hidden"
                            name="idSessao"
                            value="<?= (int)$session['idSessao'] ?>"
                        >
                        <button
                            class="btn small"
                            type="submit"
                        >
                            Encerrar
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="panel tablewrap">
    <h2>Histórico recente de login</h2>

    <table>
        <thead>
        <tr>
            <th>Data</th>
            <th>Resultado</th>
            <th>Motivo</th>
            <th>IP</th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($history as $row): ?>
            <tr>
                <td><?= Support::e($row['criadoEm']) ?></td>
                <td>
                    <span class="badge <?= !empty($row['sucesso']) ? 'paid' : 'muted' ?>">
                        <?= !empty($row['sucesso'])
                            ? 'Sucesso'
                            : 'Falha' ?>
                    </span>
                </td>
                <td><?= Support::e($row['motivo'] ?? '') ?></td>
                <td><?= Support::e($row['ip'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
