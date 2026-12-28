<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('financeiro');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
$pageTitle='Conta Sicredi';
$siteSettingsScreen=true;
$balance=$rows=null;
$error='';
$from=(string)($_POST['de'] ?? date('Y-m-d',strtotime('-4 days')));
$to=(string)($_POST['ate'] ?? date('Y-m-d'));
$canBalance=SicrediSettings::enabled('saldo');
$canStatement=SicrediSettings::enabled('extrato');
$sync=[];
try {
    $sync=SicrediSettings::one("SELECT executadoEm,status,detalhe FROM monitoramento_execucoes WHERE chave='sicredi'");
} catch (Throwable) {}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $action=(string)($_POST['acao'] ?? '');
    if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
        $error='Sessão expirada. Atualize a página.';
    } elseif (($action==='saldo' && $canBalance) || ($action==='extrato' && $canStatement)) {
        try {
            if ($action==='saldo') $balance=SicrediAccount::balance();
            else $rows=SicrediAccount::statement($from,$to);
            AuditLog::record('sicredi_consulta_'.$action,'sicredi_modulos',null,'Consulta financeira realizada.');
        } catch (Throwable) {
            $error='Consulta indisponível. Confira o período, a conexão com o Sicredi e o mapeamento dos campos.';
        }
    } else $error='Serviço indisponível para consulta.';
}
require dirname(__DIR__).'/_header.php';
?>
<link rel="stylesheet" href="<?= Support::e(APP_URL) ?>/assets/css/sicredi.css?v=2.4.0">
<div class="sc-page">
    <?php if ($error): ?><div class="alert error" role="alert"><?= Support::e($error) ?></div><?php endif; ?>
    <section class="sc-card">
        <header class="sc-heading"><div><h2>Saldo disponível</h2>
            <p><?= $canBalance?'O saldo aparece somente após a consulta.':'O serviço de saldo está desativado.' ?></p></div>
            <?php if ($canBalance): ?>
                <form method="post">
                    <input type="hidden" name="_csrf" value="<?= Support::csrf() ?>">
                    <button class="btn primary" name="acao" value="saldo">Consultar saldo</button>
                </form>
            <?php endif; ?>
        </header>
        <?php if ($balance!==null): ?>
            <div class="sc-form"><strong class="si-balance"><?= Support::money($balance/100) ?></strong>
            <p>Consulta realizada em <?= date('d/m/Y \à\s H:i') ?>.</p></div>
        <?php endif; ?>
    </section>
    <section class="sc-card">
        <header class="sc-heading"><div><h2>Extrato da conta</h2>
        <p><?= $canStatement?'Selecione um período de até 31 dias. Os dados aparecem somente nesta consulta.':'O serviço de extrato está desativado.' ?></p></div></header>
        <?php if ($canStatement): ?>
            <form method="post" class="si-actions si-filter">
                <input type="hidden" name="_csrf" value="<?= Support::csrf() ?>">
                <label>De<input type="date" name="de" required max="<?= date('Y-m-d') ?>" value="<?= Support::e($from) ?>"></label>
                <label>Até<input type="date" name="ate" required max="<?= date('Y-m-d') ?>" value="<?= Support::e($to) ?>"></label>
                <button class="btn primary" name="acao" value="extrato">Consultar extrato</button>
            </form>
            <?php if ($rows!==null): ?>
                <div class="si-table">
                <table>
                    <thead><tr><th>Data</th><th>Descrição</th><th>Tipo</th><th>Valor</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr><td><?= date('d/m/Y',strtotime($row['data'])) ?></td>
                        <td><?= Support::e($row['descricao'] ?: 'Movimento bancário') ?></td>
                        <td><?= $row['credito']?'Crédito':Support::e($row['natureza']) ?></td>
                        <td><?= Support::money($row['centavos']/100) ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?><tr><td colspan="4">Sem movimentos no período.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <section class="sc-card">
        <header class="sc-heading"><div><h2>Conciliação automática</h2>
            <p>O agendamento do servidor compara os créditos com os pagamentos Sicredi confirmados. Valores divergentes, identificadores ausentes ou duplicados exigem conferência manual.</p></div></header>
        <div class="si-note">
        <?php if ($sync): ?>
            Última execução em <?= date('d/m/Y \à\s H:i',strtotime($sync['executadoEm'])) ?> ·
            <?= Support::e($sync['status'].' · '.$sync['detalhe']) ?>
        <?php else: ?>
            Ainda não há registro de execução da rotina do Sicredi.
        <?php endif; ?>
        </div>
        <div class="si-actions">
            <a class="btn" href="<?= Support::e(APP_URL) ?>/admin/financeiro/conciliacao.php">Ver conciliação</a>
            <?php if (AdminPermissionService::can('configuracoes')): ?>
                <a class="btn" href="<?= Support::e(APP_URL) ?>/admin/configuracoes/sicredi.php">Configurar Sicredi</a>
            <?php endif; ?>
        </div>
    </section>
</div>
<?php require dirname(__DIR__).'/_footer.php'; ?>
