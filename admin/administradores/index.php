<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('administradores');

$error = '';
$editId = (int)(
    $_GET['id']
    ?? $_POST['idAdministrador']
    ?? 0
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada.');
        }

        $action = (string)($_POST['acao'] ?? 'salvar');

        if ($action === 'salvar') {
            $name = trim((string)($_POST['nome'] ?? ''));
            $email = strtolower(
                trim((string)($_POST['email'] ?? ''))
            );
            $profile = (string)($_POST['perfil'] ?? 'Consulta');
            $password = (string)($_POST['senha'] ?? '');
            $active = !empty($_POST['ativo']) ? 1 : 0;
            $twoFactor = !empty($_POST['dois_fatores_ativo']) ? 1 : 0;

            if ($name === '') {
                throw new RuntimeException('Informe o nome.');
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Informe um e-mail válido.');
            }

            if (!isset(AdminPermissionService::profiles()[$profile])) {
                throw new RuntimeException('Perfil inválido.');
            }

            if (
                $editId === (int)($_SESSION['admin_id'] ?? 0)
                && !$active
            ) {
                throw new RuntimeException(
                    'Você não pode desativar o próprio usuário.'
                );
            }

            $db = Database::connection();

            $dup = $db->prepare(
                'SELECT idAdministrador
                 FROM administradores
                 WHERE email=:e
                   AND idAdministrador<>:id
                 LIMIT 1'
            );
            $dup->execute([
                ':e' => $email,
                ':id' => $editId,
            ]);

            if ($dup->fetchColumn()) {
                throw new RuntimeException(
                    'Já existe um administrador com este e-mail.'
                );
            }

            if ($editId > 0) {
                $sql =
                    'UPDATE administradores
                     SET
                        nome=:n,
                        email=:e,
                        perfil=:p,
                        dois_fatores_ativo=:df,
                        ativo=:a';

                $params = [
                    ':n'=>$name,
                    ':e'=>$email,
                    ':p'=>$profile,
                    ':df'=>$twoFactor,
                    ':a'=>$active,
                    ':id'=>$editId,
                ];

                if ($password !== '') {
                    if (strlen($password) < 8) {
                        throw new RuntimeException(
                            'A nova senha deve ter pelo menos 8 caracteres.'
                        );
                    }

                    $sql .= ',senha=:s';
                    $params[':s'] = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );
                }

                $sql .= ' WHERE idAdministrador=:id';

                $db->prepare($sql)->execute($params);

                AuditLog::record(
                    'administrador_atualizado',
                    'administradores',
                    $editId,
                    'Cadastro administrativo atualizado.',
                    [
                        'nome'=>$name,
                        'email'=>$email,
                        'perfil'=>$profile,
                        'ativo'=>$active,
                        'dois_fatores'=>$twoFactor,
                    ]
                );
            } else {
                if (strlen($password) < 8) {
                    throw new RuntimeException(
                        'A senha deve ter pelo menos 8 caracteres.'
                    );
                }

                $db->prepare(
                    'INSERT INTO administradores (
                        nome,email,senha,perfil,
                        dois_fatores_ativo,ativo
                     ) VALUES (
                        :n,:e,:s,:p,:df,:a
                     )'
                )->execute([
                    ':n'=>$name,
                    ':e'=>$email,
                    ':s'=>password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    ),
                    ':p'=>$profile,
                    ':df'=>$twoFactor,
                    ':a'=>$active,
                ]);

                $editId = (int)$db->lastInsertId();

                AuditLog::record(
                    'administrador_criado',
                    'administradores',
                    $editId,
                    'Novo administrador criado.',
                    [
                        'nome'=>$name,
                        'email'=>$email,
                        'perfil'=>$profile,
                    ]
                );
            }

            Support::flash(
                'success',
                'Administrador salvo.'
            );

            Support::redirect(
                '/admin/administradores/?id='
                . $editId
            );
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$edit = null;

if ($editId > 0) {
    $stmt = Database::connection()->prepare(
        'SELECT *
         FROM administradores
         WHERE idAdministrador=:id
         LIMIT 1'
    );
    $stmt->execute([':id'=>$editId]);
    $edit = $stmt->fetch() ?: null;
}

$admins = Database::connection()->query(
    'SELECT *
     FROM administradores
     ORDER BY ativo DESC,nome'
)->fetchAll();

$pageTitle = 'Administradores';
require dirname(__DIR__) . '/_header.php';
?>

<?php if ($error): ?>
    <div class="alert error">
        <?= Support::e($error) ?>
    </div>
<?php endif; ?>

<div class="dashboard-grid-two">
    <section class="panel">
        <span class="content-type-badge">
            <?= $edit ? 'Editar' : 'Novo' ?>
        </span>

        <h2>
            <?= $edit ? 'Editar administrador' : 'Novo administrador' ?>
        </h2>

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
            <input
                type="hidden"
                name="idAdministrador"
                value="<?= (int)($edit['idAdministrador'] ?? 0) ?>"
            >

            <label>
                Nome
                <input
                    name="nome"
                    value="<?= Support::e($edit['nome'] ?? '') ?>"
                    required
                >
            </label>

            <label>
                E-mail
                <input
                    type="email"
                    name="email"
                    value="<?= Support::e($edit['email'] ?? '') ?>"
                    required
                >
            </label>

            <label>
                Perfil
                <select name="perfil">
                    <?php foreach (
                        AdminPermissionService::profiles()
                        as $profile => $description
                    ): ?>
                        <option
                            value="<?= Support::e($profile) ?>"
                            <?= ($edit['perfil'] ?? 'Consulta') === $profile
                                ? 'selected'
                                : '' ?>
                        >
                            <?= Support::e($profile) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label>
                <?= $edit ? 'Nova senha (opcional)' : 'Senha' ?>
                <input
                    type="password"
                    name="senha"
                    autocomplete="new-password"
                    <?= $edit ? '' : 'required' ?>
                >
            </label>

            <div class="checks">
                <label>
                    <input
                        type="checkbox"
                        name="ativo"
                        value="1"
                        <?= !isset($edit['ativo']) || !empty($edit['ativo'])
                            ? 'checked'
                            : '' ?>
                    >
                    Usuário ativo
                </label>

                <label>
                    <input
                        type="checkbox"
                        name="dois_fatores_ativo"
                        value="1"
                        <?= !empty($edit['dois_fatores_ativo'])
                            ? 'checked'
                            : '' ?>
                    >
                    Exigir código por e-mail no login
                </label>
            </div>

            <button
                class="btn primary"
                type="submit"
            >
                Salvar
            </button>

            <?php if ($edit): ?>
                <a
                    class="btn"
                    href="<?= APP_URL ?>/admin/administradores/"
                >
                    Novo administrador
                </a>
            <?php endif; ?>
        </form>
    </section>

    <aside class="panel">
        <h2>Perfis</h2>

        <?php foreach (
            AdminPermissionService::profiles()
            as $profile => $description
        ): ?>
            <div class="admin-profile-help">
                <strong>
                    <?= Support::e($profile) ?>
                </strong>
                <span>
                    <?= Support::e($description) ?>
                </span>
            </div>
        <?php endforeach; ?>
    </aside>
</div>

<div class="panel tablewrap">
    <h2>Usuários administrativos</h2>

    <table>
        <thead>
        <tr>
            <th>Nome</th>
            <th>E-mail</th>
            <th>Perfil</th>
            <th>2FA</th>
            <th>Status</th>
            <th>Último login</th>
            <th></th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($admins as $admin): ?>
            <tr>
                <td>
                    <?= Support::e($admin['nome']) ?>
                </td>
                <td>
                    <?= Support::e($admin['email']) ?>
                </td>
                <td>
                    <?= Support::e($admin['perfil']) ?>
                </td>
                <td>
                    <?= !empty($admin['dois_fatores_ativo'])
                        ? 'Ativo'
                        : 'Não' ?>
                </td>
                <td>
                    <span class="badge <?= !empty($admin['ativo']) ? 'paid' : 'muted' ?>">
                        <?= !empty($admin['ativo'])
                            ? 'Ativo'
                            : 'Inativo' ?>
                    </span>
                </td>
                <td>
                    <?= !empty($admin['ultimo_login'])
                        ? Support::e($admin['ultimo_login'])
                        : '—' ?>
                </td>
                <td>
                    <a
                        href="<?= APP_URL ?>/admin/administradores/?id=<?= (int)$admin['idAdministrador'] ?>"
                    >
                        Editar
                    </a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
