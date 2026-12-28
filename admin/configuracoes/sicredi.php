<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('configuracoes');
header('Cache-Control: private, no-store');
$pageTitle = 'Sicredi';
$siteSettingsScreen = true;
$installed = SicrediSettings::installed();
$error = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) throw new RuntimeException('Sessão expirada.');
        $id=(string)($_POST['modulo'] ?? '');
        $action=(string)($_POST['acao'] ?? '');
        if (!$installed || !isset(SicrediSettings::LABELS[$id]) || !in_array($action,['testar','ativar','desativar'],true)) {
            throw new RuntimeException('Operação indisponível.');
        }
        if ($action==='testar') {
            (new SicrediApi($id))->test();
            $note='Autenticação confirmada. Valide as operações com o banco antes de ativar.';
        } else {
            SicrediSettings::activate($id,$action==='ativar');
            $note=$action==='ativar'?'Serviço ativado.':'Serviço desativado. Confira as cobranças em andamento.';
        }
        AuditLog::record('sicredi_'.$action,'sicredi_modulos',null,SicrediSettings::LABELS[$id]);
        Support::flash('success',SicrediSettings::LABELS[$id].' · '.$note);
        Support::redirect('/admin/configuracoes/sicredi.php');
    } catch (Throwable $e) {
        $error=get_class($e)===RuntimeException::class ? $e->getMessage() : 'Confira os dados privados, as permissões e a migração.';
    }
}
try { $env=SicrediSettings::data(); } catch (Throwable) { $env=[]; }
$live=($env['ambiente'] ?? '')==='producao';
$checks=[
    'PHP 8.1 ou superior'=>PHP_VERSION_ID>=80100,
    'Conexões HTTPS via cURL'=>function_exists('curl_version') && in_array('https',curl_version()['protocols'] ?? [],true),
    'Criptografia de tokens'=>function_exists('openssl_encrypt') && function_exists('openssl_decrypt') &&
        in_array('aes-256-gcm',openssl_get_cipher_methods(),true),
    'Chave do checkout'=>defined('APP_KEY') && strlen((string)APP_KEY)>=32,
    'Certificados de cliente'=>function_exists('openssl_x509_read') && function_exists('openssl_x509_check_private_key'),
];
$details=[
    'automatico'=>['repeat','O doador autoriza o valor mensal no aplicativo do banco. A primeira cobrança fica agendada para outra data.'],
    'boleto'=>['giving','O doador escolhe entre Pix e linha digitável. Após ativar, selecione o Sicredi em Formas de pagamento.'],
    'saldo'=>['wallet','Consulte o saldo em Financeiro. Configure o endereço da API, o escopo e o campo de saldo liberados para a conta.'],
    'extrato'=>['checklist','Confira os créditos dos pagamentos Sicredi. A conciliação exige um identificador único e o valor esperado.'],
];
$modules=[];
$ready=0;
foreach (SicrediSettings::LABELS as $key=>$name) {
    $item=$installed?SicrediSettings::one('SELECT ativo,configuracao,autenticadoEm FROM sicredi_modulos WHERE servico=?',[$key]):[];
    $cfg=null;
    $tested=$on=false;
    try {
        $cfg=SicrediSettings::config($key);
        $tested=!empty($item['autenticadoEm']) && hash_equals($item['configuracao'],$cfg['signature']);
        $on=$tested && $cfg['allowed'] && !empty($item['ativo']);
        $reason=$tested ? 'Autenticação em '.date('d/m/Y \à\s H:i',strtotime($item['autenticadoEm'])).'.'
            : 'Teste a autenticação com as credenciais configuradas.';
        if ($tested && !$cfg['allowed']) $reason.=' Produção bloqueada.';
        if (!empty($cfg['sem_referencias'])) $reason.=' Sem referências bancárias, apenas consulta do extrato.';
    } catch (Throwable $e) {
        $reason=get_class($e)===RuntimeException::class?$e->getMessage():'Revise a configuração deste serviço.';
    }
    if (!$installed) $reason='Importe a migração do Sicredi para iniciar a configuração.';
    if ($on) ++$ready;
    $modules[$key]=['on'=>$on,'tested'=>$tested,'canTest'=>$installed && $cfg!==null,
        'canEnable'=>$tested && !empty($cfg['allowed']),'requested'=>!empty($item['ativo']),'reason'=>$reason];
}
$alerts=$installed?Database::connection()->query("SELECT tipo,idLocal,chave,aviso,etapa FROM sicredi_operacoes
    WHERE aviso IS NOT NULL OR etapa='Enviando' ORDER BY criadoEm DESC LIMIT 15")->fetchAll():[];
require dirname(__DIR__).'/_header.php';
?>
<link rel="stylesheet" href="<?= Support::e(APP_URL) ?>/assets/css/sicredi.css?v=2.4.0">
<div class="sc-page">
    <?php if ($error): ?><div role="alert" class="alert error"><?= Support::e($error) ?></div><?php endif; ?>
    <section class="sc-card si-top">
        <header class="sc-heading">
            <div>
                <h2>Integração com o Sicredi</h2>
                <p><?= $ready ?> de 4 serviços ativos. Configure e teste os serviços separadamente.</p>
            </div>
            <span class="si-mode <?= $live?'live':'' ?>"><?= !$env?'Aguardando configuração':($live?'Produção':'Homologação') ?></span>
        </header>
        <div class="si-actions">
            <a class="btn primary" href="<?= Support::e(APP_URL) ?>/admin/configuracoes/pagamentos.php"><?= AdminMenu::icon('sliders') ?> Formas de pagamento</a>
            <a class="btn" href="<?= Support::e(APP_URL) ?>/admin/financeiro/sicredi.php"><?= AdminMenu::icon('bank') ?> Conta Sicredi</a>
        </div>
        <div class="si-steps">
            <?php foreach ([[$installed,'Migração'],[(bool)$env,'Arquivo privado'],[in_array(true,array_column($modules,'tested'),true),'Autenticação'],[$ready>0,'Ativação']] as $i=>[$ok,$label]): ?>
                <span class="<?= $ok?'is-ok':'' ?>"><i><?= $ok?'✓':$i+1 ?></i> <?= Support::e($label) ?></span>
            <?php endforeach; ?>
        </div>
    </section>
    <?php if ($alerts): ?>
        <section class="sc-card">
            <header class="sc-heading"><div><h2>Operações a conferir</h2><p>Até 15 registros recentes. Confirme no banco antes de repetir um envio.</p></div></header>
            <div class="si-table"><table><thead><tr><th>Registro</th><th>Referência</th><th>Situação</th></tr></thead><tbody>
            <?php foreach ($alerts as $row): ?>
                <tr><td><?= Support::e(['bol'=>'Boleto','rec'=>'Autorização','pix'=>'Pix'][$row['tipo']] ?? 'Operação') ?> #<?= (int)$row['idLocal'] ?></td>
                <td><?= Support::e($row['chave']) ?></td><td><?= Support::e($row['aviso'] ?? $row['etapa']) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
        </section>
    <?php endif; ?>
    <div class="si-section">
    <?php foreach ($modules as $key=>$state): ?>
        <section class="sc-card si-service">
            <header class="sc-heading">
                <h2><?= AdminMenu::icon($details[$key][0]) ?> <?= Support::e(SicrediSettings::LABELS[$key]) ?></h2>
                <span class="badge <?= $state['on']?'paid':'muted' ?>"><?= $state['on']?'Ativo':($state['requested']?'Revisar':($state['tested']?'Autenticado':'Desativado')) ?></span>
            </header>
            <p><?= Support::e($details[$key][1]) ?></p>
            <div class="si-reason"><?= Support::e($state['reason']) ?></div>
            <?php if ($state['canTest'] || $state['requested']): ?>
            <form method="post" class="si-buttons">
                <input type="hidden" name="_csrf" value="<?= Support::csrf() ?>">
                <input type="hidden" name="modulo" value="<?= $key ?>">
                <?php if ($state['canTest']): ?><button class="btn" name="acao" value="testar">Testar autenticação</button><?php endif; ?>
                <?php if ($state['on'] || ($state['requested'] && !$state['canEnable'])): ?>
                    <button class="btn" name="acao" value="desativar">Desativar</button>
                <?php elseif ($state['canEnable']): ?>
                    <button class="btn primary" name="acao" value="ativar"><?= $live?'Ativar em produção':'Ativar no teste local' ?></button>
                <?php endif; ?>
            </form>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
    </div>
    <section class="sc-card">
        <header class="sc-heading"><div><h2>Cartões on-line</h2>
            <p>Confirme a solução de e-commerce com a cooperativa e solicite o manual de integração. Os provedores atuais continuam valendo.</p></div></header>
        <div class="si-actions"><a class="si-link" target="_blank" rel="noopener noreferrer" href="https://www.sicredi.com.br/site/maquina-de-cartoes/e-commerce/">Conhecer o e-commerce do Sicredi ↗</a></div>
        <?php foreach (['Cartão de crédito','Cartão de débito'] as $type): ?>
        <div class="si-line"><strong class="si-label"><?= AdminMenu::icon('card') ?> <?= $type ?></strong><span class="badge muted">Aguardando manual</span></div>
        <?php endforeach; ?>
    </section>
    <details class="sc-card si-details">
        <summary>Diagnóstico do servidor · <?= count(array_filter($checks)) ?> de <?= count($checks) ?> disponíveis</summary>
        <?php foreach ($checks as $title=>$ok): ?>
            <div class="si-line"><?= Support::e($title) ?><span class="badge <?= $ok?'paid':'muted' ?>"><?= $ok?'Disponível':'Verificar' ?></span></div>
        <?php endforeach; ?>
        <div class="si-line"><a href="https://developers.sicredi.com.br/public/docs/general-information" target="_blank" rel="noopener noreferrer">Documentação do Sicredi ↗</a>
        <a href="<?= Support::e(APP_URL) ?>/admin/configuracoes/sicredi.php">Verificar novamente</a></div>
    </details>
</div>
<?php require dirname(__DIR__).'/_footer.php'; ?>
