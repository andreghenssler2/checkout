<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('administradores');

$action = trim((string)($_GET['acao'] ?? ''));

$where = [];
$params = [];

if ($action !== '') {
    $where[] = 'l.acao=:a';
    $params[':a'] = $action;
}

$sql =
    "SELECT
        l.*,
        a.nome AS adminNome,
        a.email AS adminEmail
     FROM admin_auditoria l
     LEFT JOIN administradores a
       ON a.idAdministrador=l.idAdministrador";

if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY l.criadoEm DESC LIMIT 300';

$stmt = Database::connection()->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$actions = Database::connection()->query(
    'SELECT DISTINCT acao
     FROM admin_auditoria
     ORDER BY acao'
)->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Auditoria';
require dirname(__DIR__) . '/_header.php';
?>

<div class="panel">
    <span class="content-type-badge">
        Auditoria
    </span>

    <h2>Registro de alterações</h2>

    <form method="get" class="actions">
        <select name="acao">
            <option value="">Todas as ações</option>

            <?php foreach ($actions as $item): ?>
                <option
                    value="<?= Support::e($item) ?>"
                    <?= $action === $item ? 'selected' : '' ?>
                >
                    <?= Support::e($item) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button class="btn" type="submit">
            Filtrar
        </button>
    </form>
</div>

<div class="panel tablewrap">
    <table>
        <thead>
        <tr>
            <th>Data</th>
            <th>Administrador</th>
            <th>Ação</th>
            <th>Entidade</th>
            <th>Descrição</th>
            <th>IP</th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($logs as $log): ?>
            <tr>
                <td><?= Support::e($log['criadoEm']) ?></td>
                <td>
                    <?= Support::e($log['adminNome'] ?? 'Sistema') ?>
                    <?php if (!empty($log['adminEmail'])): ?>
                        <br>
                        <small><?= Support::e($log['adminEmail']) ?></small>
                    <?php endif; ?>
                </td>
                <td><code><?= Support::e($log['acao']) ?></code></td>
                <td>
                    <?= Support::e($log['entidade'] ?? '—') ?>
                    <?php if (!empty($log['idEntidade'])): ?>
                        #<?= Support::e($log['idEntidade']) ?>
                    <?php endif; ?>
                </td>
                <td><?= Support::e($log['descricao'] ?? '') ?></td>
                <td><?= Support::e($log['ip'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>

        <?php if (!$logs): ?>
            <tr>
                <td colspan="6">Nenhum registro encontrado.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
