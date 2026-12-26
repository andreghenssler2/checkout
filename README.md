# Checkout IECLB Parobé — v2.2.1

# Checkout IECLB Parobé — v1.4.6

Aplicação independente para:

- Campanhas de ofertas;
- Formulários de palpites de jogos;
- Pagamentos via PIX;
- Pagamentos via Cartão de Crédito;
- Integração com Asaas API v3;
- Administração própria;
- Webhook próprio do Asaas.

Domínio oficial:

`https://checkout.ieclbparobe.com.br/`

## Palpites

O administrador pode criar um formulário para um jogo contendo:

- título;
- equipe 1;
- equipe 2;
- data/hora do jogo;
- início e encerramento das participações;
- descrição/regras;
- opções de placar, uma por linha;
- opção "Outro";
- valores fixos;
- valor livre opcional;
- valor mínimo nunca inferior a R$ 10,00;
- PIX;
- Cartão de Crédito;
- imagem;
- ativação do formulário.

O participante informa:

- palpite;
- valor;
- nome completo;
- CPF;
- e-mail;
- telefone/WhatsApp;
- forma de pagamento.

Os dados completos do cartão não são armazenados no banco de dados.

## Atualização de v1.0.2 para v1.4.6

1. Faça backup dos arquivos e do banco.
2. Importe:
   `database/migrations/20260808_palpites.sql`
3. Substitua os arquivos pelos da versão 1.1.0.
4. Garanta permissão de escrita em:
   `uploads/palpites/`
5. Acesse:
   `https://checkout.ieclbparobe.com.br/admin/palpites/`

Não execute novamente o instalador em uma aplicação que já esteja instalada.

## Instalação nova

Acesse:

`https://checkout.ieclbparobe.com.br/install/`

O instalador utiliza `database/schema.sql`, que já contém as tabelas de Ofertas e Palpites.

## Webhook Asaas

`https://checkout.ieclbparobe.com.br/api/asaas/webhook.php`

Ofertas e palpites utilizam a mesma configuração Asaas da aplicação Checkout.

## HTTPS

HTTPS é obrigatório no domínio de produção para evitar Mixed Content e proteger os dados enviados no checkout.


## v1.4.6

- Tela personalizada para Oferta ou Palpite inexistente, futuro, encerrado ou desativado.
- Estado personalizado na página inicial quando não há opções disponíveis.
- Ao selecionar PIX, o checkout mostra:
  "O QR Code e código do Pix serão exibidos após clicar no botão Pagar agora".
- Nenhuma alteração de banco é necessária para atualizar da v1.1.0 para v1.4.6.


## Slugs automáticos — v1.4.6

Os slugs não são mais digitados pelo administrador.

### Oferta

É criado diretamente do nome da Oferta.

Exemplo:

`Missão no Sínodo Mato Grosso`

gera:

`missao-no-sinodo-mato-grosso`

### Palpite

É criado pela data do jogo, Equipe 1 e Equipe 2.

Exemplo:

Data: `09/08/2026`
Equipe 1: `Brasil`
Equipe 2: `Escócia`

gera:

`09-08-2026-brasil-escocia`

Se já existir um slug igual, o sistema acrescenta automaticamente `-2`,
`-3` e assim por diante.

Não é necessária alteração no banco de dados.


## Slug do Palpite — v1.4.6

O slug do Palpite passa a ser gerado diretamente pelo título.

Exemplo:

Título:

`Copa do Mundo da JEP - Brasil x Escócia`

gera:

`copa-do-mundo-da-jep-brasil-x-escocia`

A data e as equipes continuam sendo obrigatórias no cadastro do jogo,
mas não fazem mais parte do slug.

Não é necessária alteração no banco de dados.


## Boleto nas Ofertas — v1.4.6

O Checkout passa a aceitar Boleto somente nas Ofertas.

### Regras

- Palpites continuam com PIX e Cartão de Crédito; Boleto não é permitido.
- O vencimento do Boleto é 1 dia útil após a geração.
- Se o vencimento calculado cair em sábado ou domingo, passa para o próximo
  dia útil.
- Se a data de encerramento da Oferta for no mesmo dia do vencimento ou antes,
  a opção Boleto não é disponibilizada.
- Isso impede, por exemplo, gerar Boleto quando a Oferta fecha no dia seguinte
  e o Boleto venceria nesse mesmo dia.
- O backend repete a validação, portanto não é possível forçar a geração
  alterando o HTML do checkout.

### Asaas

A cobrança é criada como `billingType=BOLETO`. Depois da criação, o sistema
recupera a linha digitável pelo endpoint da cobrança e salva também a URL do
boleto retornada pelo Asaas.

### Atualização

Para atualizar uma instalação v1.1.x:

1. Faça backup do banco e dos arquivos.
2. Importe `database/migrations/20260808_boleto_ofertas.sql`.
3. Substitua os arquivos pelos da v1.4.6.
4. Entre em Admin > Ofertas e habilite Boleto nas campanhas desejadas.


## E-mails e comprovante — v1.4.6

O Checkout passa a enviar dois e-mails automáticos:

1. ao criar uma Oferta/Palpite e gerar o pagamento;
2. quando o pagamento é aprovado.

Quando o pagamento é aprovado, o sistema cria um comprovante único contendo:

- número do comprovante;
- nome do pagador;
- CPF parcialmente mascarado;
- Oferta ou Palpite;
- palpite escolhido, quando aplicável;
- valor pago;
- forma de pagamento;
- data e hora;
- código da transação;
- status Pago.

O comprovante possui uma URL segura com token aleatório e pode ser impresso ou
salvo como PDF pelo navegador.

### Configuração do e-mail

Acesse:

`Admin > E-mail`

O envio usa a função `mail()` do PHP da hospedagem. Configure um remetente do
domínio e faça um envio de teste.

### Fila e reenvio

Todos os e-mails ficam registrados em `emails_envios`.

O sistema tenta enviar imediatamente. Se houver falha, o cron pode repetir os
envios pendentes.

Exemplo de comando:

`php /CAMINHO/checkout/cron/processar-emails.php`

No cPanel, recomenda-se executar a cada 5 minutos.

### Atualização da v1.2.0

1. Faça backup dos arquivos e banco.
2. Importe `database/migrations/20260808_email_comprovante.sql`.
3. Substitua os arquivos pelos da v1.4.6.
4. Entre em `Admin > E-mail` e confira remetente e Reply-To.
5. Envie um e-mail de teste.
6. Configure o cron de reenvio.


## Transparência sobre os pagamentos — v1.4.6

As páginas públicas de Oferta e Palpite exibem, antes do botão de pagamento,
um aviso de transparência informando que:

- os pagamentos são processados em nome de André Gustavo Henssler;
- André atua somente como intermediador do recebimento;
- o recebimento ocorre em parceria com a IECLB Parobé;
- 100% do valor arrecadado é repassado à IECLB Parobé.

Uma versão resumida também aparece na página de pagamento e no comprovante.

Não é necessária alteração no banco de dados.


## Notificações do Asaas — v1.4.6

As notificações padrão de cobrança do Asaas ficam desabilitadas para o
pagador. O Checkout é responsável pelos e-mails de criação da cobrança e
aprovação do pagamento.

O sistema envia `notificationDisabled = true`:

- ao criar um novo cliente no Asaas;
- ao reutilizar um cliente já existente, antes de criar nova cobrança.

Em `Admin > Asaas > Gerenciar notificações Asaas` existe uma ação para
aplicar a configuração imediatamente a todos os clientes já vinculados ao
Checkout.

Não é necessária alteração no banco de dados.


## Diagnóstico do PIX — v1.4.6

Em `Admin > Asaas` existe agora a área `Diagnóstico do PIX`.

Ela utiliza a mesma API Key e o mesmo ambiente selecionados no Checkout para:

- consultar `GET /v3/pix/addressKeys?status=ACTIVE`;
- informar se existe uma chave Pix ativa;
- listar as chaves `ACTIVE` encontradas;
- no Sandbox, criar uma chave aleatória `EVP` usando
  `POST /v3/pix/addressKeys`.

No Sandbox há um botão `Criar chave aleatória no Sandbox`.

Por limitação do Banco Central informada pelo Asaas, deve-se aguardar
pelo menos 1 minuto entre criações de novas chaves.

### Bloqueio automático

O resultado do teste fica salvo separadamente para Sandbox e Produção.

A Oferta e o Palpite consultam esse estado e, quando o ambiente está
confirmadamente sem chave Pix ativa:

- a opção PIX deixa de ser selecionável;
- aparece `PIX indisponível`;
- o backend também bloqueia tentativas manuais de forçar PIX.

A verificação é atualizada automaticamente, com cache de aproximadamente
10 minutos, para evitar uma chamada ao Asaas em cada carregamento.

### Atualização da v1.3.x

1. Faça backup do banco e arquivos.
2. Importe `database/migrations/20260808_pix_diagnostico.sql`.
3. Substitua os arquivos pelos da v1.4.6.
4. Entre em `Admin > Asaas`.
5. Selecione Sandbox e clique em `Testar PIX`.
6. Se não houver chave, use `Criar chave aleatória no Sandbox`.


## Diagnóstico de criação de cobranças — v1.4.6

Esta versão melhora o diagnóstico quando o Asaas cria o cliente, mas recusa
a cobrança.

### Situação cadastral

`Admin > Asaas` consulta:

`GET /v3/myAccount/status/`

e mostra:

- aprovação geral;
- dados comerciais;
- documentação;
- conta bancária.

No Sandbox, se a conta não estiver aprovada, há um botão:

`Aprovar conta Sandbox`

que chama:

`POST /v3/sandbox/myAccount/approve`

### Validação antes da cobrança

Antes de criar/reutilizar o cliente e emitir a cobrança, o Checkout verifica
se `general = APPROVED`.

Isso evita criar clientes quando o ambiente ainda não está habilitado para
receber cobranças.

### Erros mais completos

Os erros da API agora registram:

- status HTTP;
- endpoint;
- código retornado pelo Asaas;
- descrição do erro.

Exemplo:

`Asaas HTTP 400 em POST /payments: [invalid_billingType] ...`

Esses erros aparecem também em:

`Admin > Pagamentos > Erro / retorno`

Não é necessária alteração no banco de dados.


## PIX Sandbox com fallback — v1.4.6

Foi confirmado um cenário no Sandbox em que:

- situação cadastral = APPROVED;
- existem chaves Pix ACTIVE;
- mesmo assim `POST /v3/payments` com `billingType=PIX`
  retorna `invalid_billingType`.

O Checkout agora trata esse caso automaticamente.

### Sandbox

1. tenta criar a cobrança como `PIX`;
2. se funcionar, segue normalmente;
3. se retornar especificamente `invalid_billingType`, cria a cobrança
   novamente como `UNDEFINED`;
4. recupera o QR Code em `/payments/{id}/pixQrCode`;
5. para o usuário do Checkout, a forma continua sendo PIX.

### Produção

Não existe fallback em Produção. A cobrança continua sendo criada
diretamente com `billingType=PIX`.

Não é necessária alteração no banco de dados.


## Correção PIX indisponível no Sandbox — v1.4.6

O diagnóstico administrativo e a disponibilidade do PIX no formulário agora
são tratados separadamente.

No Sandbox, se a integração Asaas estiver ativa e existir API Key configurada,
o PIX permanece disponível no formulário. O resultado armazenado do teste de
chaves não bloqueia mais Oferta ou Palpite.

O processamento continua seguro:

1. tenta `billingType=PIX`;
2. em Sandbox, somente se houver `invalid_billingType`, tenta `UNDEFINED`;
3. recupera o QR Code em `/payments/{id}/pixQrCode`.

Em Produção, o diagnóstico normal de chave ativa continua sendo respeitado e
não existe fallback para `UNDEFINED`.

Não é necessária alteração no banco de dados.


## Cobrança criada antes do QR Code — v1.4.6

Foi corrigido o fluxo observado no Sandbox:

1. `POST /payments` com PIX pode falhar;
2. o fallback `UNDEFINED` pode criar a cobrança com sucesso;
3. o Asaas envia imediatamente `PAYMENT_CREATED`;
4. `GET /payments/{id}/pixQrCode` pode falhar com
   `pix.receivingWithPixDisabled`.

Antes, a aplicação só salvava `asaasPaymentId` depois de obter o QR Code.
Assim, uma falha no QR Code fazia uma cobrança já criada no Asaas aparecer
como recusada na aplicação.

Agora:

- a cobrança é salva imediatamente após o sucesso de `POST /payments`;
- a obtenção do QR Code é uma segunda etapa;
- falha no QR Code mantém o pagamento como `Pendente`;
- a tela informa que a cobrança já existe e não deve ser criada novamente;
- existe o botão `Tentar carregar QR Code novamente`, que NÃO cria outra
  cobrança;
- o webhook `PAYMENT_CREATED` pode reconciliar usando
  `payment.externalReference = pagamentos.codigo`, mesmo se chegar antes
  de a resposta do POST ser persistida;
- `Admin > Pagamentos` possui o botão `Reconciliar` para cobranças antigas
  que foram criadas no Asaas, mas ficaram sem `asaasPaymentId` local.

A reconciliação consulta:

`GET /v3/payments?externalReference={codigo}`

e não cria nenhuma nova cobrança.

Não é necessária alteração no banco de dados.


## Webhook Sandbox/Produção — v1.4.6

Foi corrigida a autenticação do endpoint de webhook.

Antes, `api/asaas/webhook.php` validava somente o token do ambiente
selecionado no Admin. Como Sandbox e Produção utilizam a mesma URL pública,
trocar o ambiente podia fazer o outro ambiente receber HTTP 401.

Agora o endpoint aceita os dois tokens configurados:

- `webhook_token_sandbox`;
- `webhook_token_producao`.

Cada requisição continua precisando apresentar um token válido no header
`asaas-access-token`.

### Eventos

O endpoint do Checkout é destinado a cobranças.

Eventos que não começam com `PAYMENT_`, como `ACCESS_TOKEN_CREATED`, são
autenticados e respondidos com HTTP 200, mas não são processados nem alteram
pagamentos.

### Sincronização pelo Admin

Em `Admin > Asaas` existe o botão:

`Sincronizar webhook de pagamentos`

Ele usa a API do ambiente selecionado para criar ou atualizar o webhook,
configurando:

- URL oficial do Checkout;
- token do ambiente atual;
- `enabled = true`;
- `interrupted = false`;
- envio sequencial;
- somente eventos relevantes de pagamento.

Isso também permite reativar uma fila que tenha sofrido penalização por
retornos 401 anteriores.

Não é necessária alteração no banco de dados.


## Pix desabilitado no Sandbox — v1.4.6

Quando o Asaas retorna `pix.receivingWithPixDisabled`, a aplicação reconhece
que a cobrança já foi criada e que a indisponibilidade é específica do
recebimento Pix da conta Sandbox.

A tela pública não exibe mais o erro técnico e não oferece repetição
indefinida da busca do QR Code nesse caso.

Em vez disso, informa que:

- a cobrança de teste já existe;
- o QR Code não está disponível nessa conta Sandbox;
- a cobrança não deve ser criada novamente;
- a confirmação pode ser feita manualmente no painel do Asaas Sandbox;
- o webhook continuará atualizando o status do pagamento.

Produção não foi alterada.

Não é necessária alteração no banco de dados.


## Limpeza do fluxo PIX — v1.4.7

Após a correção da configuração da conta Asaas, foi removido o fallback
temporário utilizado no Sandbox.

A partir da v1.4.7:

- PIX é criado sempre com `billingType=PIX`;
- não existe mais tentativa automática com `billingType=UNDEFINED`;
- Sandbox e Produção usam a mesma regra de criação de cobrança PIX;
- a opção PIX só fica disponível quando a integração está ativa,
  existe API Key configurada e o diagnóstico encontra chave Pix `ACTIVE`;
- permanece a validação da situação cadastral da conta;
- permanece o diagnóstico de chaves Pix;
- permanece o tratamento separado entre criação da cobrança e obtenção
  do QR Code;
- permanece a reconciliação por webhook e `externalReference`;
- permanece a sincronização de webhook de Sandbox e Produção;
- permanece o tratamento amigável para erros de QR Code e para
  `pix.receivingWithPixDisabled`, caso a opção de recebimento seja
  desabilitada novamente no Asaas.

### Configuração necessária no Asaas

Além de possuir chave Pix `ACTIVE`, a conta do ambiente atual precisa estar
com o recebimento via Pix habilitado.

Não é necessária alteração no banco de dados.


## Transparência sobre tarifas — v1.4.8

O texto de transparência foi atualizado para diferenciar:

- valor bruto pago pela pessoa;
- eventuais tarifas cobradas pelo meio de pagamento;
- valor líquido efetivamente recebido;
- repasse integral do valor líquido à IECLB Parobé.

O Checkout não informa uma tarifa fixa, pois as tarifas podem variar conforme
o meio de pagamento, contrato e condições aplicadas pelo prestador financeiro.

O aviso completo aparece nos formulários de Oferta e Palpite. A página de
pagamento e o comprovante usam versões resumidas coerentes com o mesmo texto.

Não é necessária alteração no banco de dados.


## Validade do Pix Copia e Cola — v1.4.9

Foi adicionado o aviso de que a chave Pix Copia e Cola tem validade de
1 hora após a geração.

O aviso aparece ao selecionar PIX em Oferta e Palpite e também na página
de pagamento junto ao código Pix Copia e Cola.

Não é necessária alteração no banco de dados.


## Relatórios e acompanhamento de jogos — v1.5.0

### Relatório de Ofertas

Novo menu `Admin > Relatórios > Relatório de Ofertas`.

Permite filtrar por:

- Oferta;
- forma de pagamento;
- data inicial/final;
- agrupamento por dia, mês ou ano.

Mostra:

- quantidade de pagamentos recebidos;
- valor bruto;
- valor líquido informado pelo Asaas;
- tarifas registradas;
- valores separados por PIX, Cartão e Boleto;
- pagamentos individuais e pagador.

### Valor líquido e tarifa

A v1.5.0 passa a armazenar `netValue` retornado pelo Asaas em
`pagamentos.valorLiquido`.

Quando o Asaas informa `value` e `netValue`, o Checkout calcula a tarifa como:

`taxa = valor bruto - valor líquido`

Pagamentos anteriores à v1.5.0 podem não possuir esses valores históricos.

### Relatório de Palpites

Novo menu `Admin > Relatórios > Relatório de Palpites`.

Mostra:

- total de palpites;
- palpites pagos;
- valor recebido;
- valor líquido/tarifas;
- quem pagou;
- telefone/e-mail/CPF;
- qual palpite foi marcado;
- resumo por opção de palpite;
- ganhadores de jogos finalizados.

### Acompanhamento do jogo

Em `Admin > Palpites` existe o botão `Acompanhar`.

O administrador pode:

- marcar o jogo como Agendado, Em andamento ou Finalizado;
- atualizar o placar durante a partida;
- filtrar quem está acertando;
- filtrar quem não está acertando;
- filtrar pagos e não pagos;
- finalizar o jogo.

Quando o jogo é finalizado:

- participantes que acertaram exatamente o placar final e possuem
  pagamento `Pago` são considerados ganhadores;
- os ganhadores aparecem primeiro;
- ficam destacados no acompanhamento, participações e relatório.

### Banco de dados

Execute:

`database/migrations/20260808_relatorios_acompanhamento_v1.5.0.sql`

antes de utilizar a v1.5.0 em banco existente.


## Exportação de relatórios em PDF com Dompdf — v1.5.1

Os relatórios de Ofertas e Palpites agora possuem o botão `Exportar PDF`.

A exportação respeita os filtros aplicados na tela.

### Relatório de Ofertas em PDF

Inclui:

- filtros utilizados;
- pagamentos recebidos;
- valor bruto;
- valor líquido;
- tarifas;
- recebimentos agrupados por dia, mês ou ano;
- valores por PIX, Cartão e Boleto;
- resumo por forma de pagamento;
- lista detalhada dos pagamentos e pagadores.

### Relatório de Palpites em PDF

Inclui:

- filtros utilizados;
- total de palpites e palpites pagos;
- valor bruto e líquido;
- ganhadores dos jogos finalizados;
- resumo por palpite marcado;
- participante, contato, CPF, palpite, pagamento, forma e valor;
- ganhadores destacados e listados primeiro.

### Instalação do Dompdf

Na raiz do Checkout execute:

`composer install --no-dev --optimize-autoloader`

O `composer.json` da v1.5.1 inclui:

`dompdf/dompdf: ^3.1.5`

Se o servidor não disponibilizar Composer, também é possível utilizar a
distribuição oficial empacotada do Dompdf, extraindo-a em:

`/lib/dompdf`

de forma que exista:

`/lib/dompdf/autoload.inc.php`

A pasta `vendor`/biblioteca do Dompdf não é incluída no ZIP desta atualização;
ela deve ser instalada no servidor.

### Segurança

- somente administradores autenticados podem gerar os PDFs;
- recursos remotos ficam desativados no Dompdf;
- os PDFs são gerados como download;
- os filtros são revalidados pelo backend.

Não é necessária alteração no banco de dados.


## Correções dos relatórios / Dompdf — v1.5.2

### Warning `Undefined array key "agrupar"`

Corrigido em:

- `admin/relatorios/ofertas.php`
- `admin/relatorios/ofertas-pdf.php`

O filtro agora é normalizado em uma variável antes de montar o array de
filtros, portanto abrir o relatório sem o parâmetro `agrupar` não gera mais
warning.

### Dompdf não instalado

A ausência do Dompdf não gera mais `Fatal error`.

Enquanto a biblioteca não estiver instalada:

- o botão `Exportar PDF` é substituído por `Configurar Dompdf`;
- `Admin > Relatórios` avisa que a dependência está pendente;
- existe `Admin > Relatórios > Diagnóstico do Dompdf`;
- acessar diretamente uma rota `*-pdf.php` retorna uma página amigável com
  as instruções de instalação, em vez de uma exceção não tratada.

### Instalação recomendada

Na raiz do Checkout:

`composer install --no-dev --optimize-autoloader`

A aplicação procura o autoload nestes locais:

- `/checkout/vendor/autoload.php`
- `../vendor/autoload.php`
- `/checkout/lib/dompdf/autoload.inc.php`
- `/checkout/dompdf/autoload.inc.php`

Não há alteração no banco de dados.


## Escolha dos dados no PDF de Palpites — v1.5.3

Ao clicar em `Exportar PDF` no relatório de Palpites, o administrador não
gera mais o arquivo imediatamente.

Primeiro é aberta uma tela para escolher o conteúdo da exportação.

É possível selecionar as seções:

- Resumo geral;
- Ganhadores;
- Resumo por palpite marcado;
- Participantes.

Também é possível escolher quais participantes aparecem:

- Todos;
- Somente pagos;
- Somente ganhadores.

Na tabela de participantes podem ser selecionados individualmente:

- Resultado;
- Jogo;
- Nome;
- E-mail;
- Telefone;
- CPF;
- Palpite;
- Status do pagamento;
- Forma de pagamento;
- Valor pago;
- Valor líquido;
- Data;
- Código Asaas.

Há ainda a opção de mostrar ou ocultar os filtros utilizados no topo do PDF.

Não é necessária alteração no banco de dados.


## Acompanhamento automático dos palpites — v1.5.4

Na tela `Admin > Palpites > Acompanhar`, o placar agora é salvo
automaticamente via AJAX.

Durante o jogo:

- ao alterar o placar, a tabela é recalculada sem clicar em Atualizar;
- quem está acertando o placar atual aparece primeiro;
- filtros de acertando, não acertando, pagos e não pagos funcionam sem
  recarregar a página;
- a tela atualiza novamente a cada 5 segundos para refletir pagamentos
  ou mudanças feitas em outra aba.

Ao finalizar:

- o jogo fica bloqueado para edição;
- o placar final não pode mais ser alterado nem por requisição manual;
- ganhadores pagos aparecem sempre primeiro;
- o filtro Ganhadores é liberado;
- ganhadores recebem e-mail automático.

O e-mail `PalpiteGanhador` é único por pagamento. Se um pagamento vencedor
for aprovado depois de o jogo já estar finalizado, o e-mail também é enviado
automaticamente.

Não é necessária alteração no banco de dados.


## Página inicial somente com Ofertas — v1.5.5

A página pública `index.php` agora mostra somente campanhas de Oferta.

Os formulários de Palpite continuam funcionando normalmente por seus
links diretos (`/palpite/<slug>`), mas não aparecem mais na página inicial.

As Ofertas são exibidas no `index.php` somente quando:

- estão ativas;
- a data/hora inicial já foi alcançada, quando informada;
- a data/hora final ainda não foi alcançada, quando informada.

Assim que `data_fim` é atingida, a Oferta deixa de aparecer na página inicial
e também deixa de ser acessível como Oferta ativa pelo link público.

Quando não houver nenhuma Oferta disponível, a página inicial mostra apenas
a mensagem de que não existem campanhas de oferta abertas.

Não é necessária alteração no banco de dados.


## Correção da barra horizontal — v1.5.6

Corrigida a barra de rolagem horizontal que aparecia nas páginas públicas
de Palpite e Oferta mesmo com o navegador em 100%.

A origem era o campo antispam `website`, que estava invisível mas era
posicionado com `left:-10000px`. O navegador considerava essa posição na
área rolável da página.

O campo agora utiliza `.honeypot-field`, ficando recortado em 1px sem sair
da viewport.

Também foram reforçadas as colunas do Checkout com `min-width:0` e quebra
de textos longos, evitando novos overflows horizontais.

Arquivos alterados:

- `palpite.php`
- `oferta.php`
- `assets/css/app.css`

Não é necessária alteração no banco de dados.


## Correção definitiva do scroll horizontal — v1.5.7

Foi encontrada uma segunda causa para a barra horizontal nas páginas de
Oferta e Palpite.

Além do honeypot corrigido na v1.5.6, os inputs `radio` dos valores e das
formas de pagamento herdavam a regra global `input { width:100% }`.

Esses radios eram invisíveis e `position:absolute`, mas podiam ocupar 100%
da largura da viewport a partir da posição de cada opção, aumentando a largura
real do documento para além da tela.

Na v1.5.7:

- radios ocultos de valores passam a ocupar apenas 1px;
- radios ocultos de formas de pagamento passam a ocupar apenas 1px;
- os labels passam a ser o containing block desses radios;
- o grid do checkout recebe `min-width:0`;
- `html` e `body` impedem overflow horizontal residual.

Não é necessária alteração no banco de dados.


## Pagamentos com sincronização automática — v1.5.8

A tela `Admin > Pagamentos` agora sincroniza os pagamentos com o Asaas
automaticamente, sem recarregar a página.

### Sincronização

- primeira sincronização aproximadamente 1 segundo após abrir a tela;
- novas sincronizações a cada 10 segundos;
- a tabela é atualizada via AJAX;
- os contadores também são atualizados sem refresh;
- existe o botão `Sincronizar agora`;
- quando a aba fica em segundo plano, as consultas automáticas são pausadas;
- cada ciclo consulta um lote pequeno de pagamentos pendentes/vencidos para
  evitar excesso de chamadas à API do Asaas;
- pagamentos sem `asaasPaymentId` também podem ser reconciliados
  automaticamente pela `externalReference`;
- quando um pagamento muda para `Pago`, o fluxo de comprovante e e-mail de
  pagamento aprovado é acionado normalmente.

### Filtros

Foram adicionados os filtros:

- Ano;
- Data;
- Tipo: Oferta ou Palpite.

O filtro de data usa `dataPagamento` quando o pagamento já foi confirmado.
Para cobranças ainda não pagas, usa `criadoEm`.

### Resumo

A tela mostra:

- total de pagamentos;
- pagos;
- pendentes;
- vencidos;
- total recebido.

Não é necessária alteração no banco de dados.


## Categorias de Ofertas — v1.5.9

Toda Oferta agora possui uma categoria obrigatória.

As categorias disponíveis são:

- Local;
- Sinodal;
- Nacional;
- Especial.

Ao criar ou editar uma Oferta em `Admin > Ofertas`, o administrador deve
selecionar a categoria.

A categoria também aparece:

- na listagem administrativa de Ofertas;
- no card da Oferta na página inicial;
- no resumo da página pública da Oferta.

Ofertas existentes são classificadas como `Local` durante a atualização.

### Banco de dados

Em instalações existentes, execute:

`database/migrations/20260809_categorias_ofertas_v1.5.9.sql`

antes de utilizar os arquivos da v1.5.9.


## Encurtador de URLs — v1.6.0

Ofertas e Palpites agora possuem um link curto próprio.

Formato:

`https://checkout.ieclbparobe.com.br/s/xxxxxxxx`

### Regras

- o código curto é único em todo o Checkout;
- o banco possui `UNIQUE KEY` em `links_curtos.codigo`, impedindo repetição
  mesmo em requisições simultâneas;
- cada Oferta ou Palpite possui apenas um link curto estável;
- novos códigos são gerados aleatoriamente com 8 caracteres;
- se ocorrer colisão, o sistema gera outro código automaticamente;
- alterar o título/slug da Oferta ou Palpite não altera o link curto;
- o link curto redireciona para o slug atual do conteúdo;
- links antigos continuam funcionando enquanto a Oferta/Palpite existir.

No Admin, o link curto aparece:

- na edição da Oferta;
- na listagem de Ofertas;
- na edição do Palpite;
- na listagem de Palpites.

Também existe o botão `Copiar link`.

### Registros existentes

A migração cria automaticamente um link curto único para todas as Ofertas e
Palpites que já estavam cadastrados antes da v1.6.0.

### Banco de dados

Execute:

`database/migrations/20260811_encurtador_url_v1.6.0.sql`

antes de utilizar os arquivos da v1.6.0.


## Links curtos alfanuméricos — v1.6.1

Os novos links curtos agora misturam:

- letras maiúsculas;
- letras minúsculas;
- números.

Exemplo:

`https://checkout.ieclbparobe.com.br/s/G7mK4qNp`

Cada novo código de 8 caracteres possui obrigatoriamente pelo menos uma
letra maiúscula, uma letra minúscula e um número.

A coluna `links_curtos.codigo` passou a usar `ascii_bin`, portanto a busca
preserva corretamente maiúsculas e minúsculas. A `UNIQUE KEY` continua
impedindo a repetição de qualquer código.

Links antigos em letras minúsculas continuam funcionando normalmente.

### Banco de dados

Execute:

`database/migrations/20260811_link_curto_alfanumerico_v1.6.1.sql`

antes de utilizar os arquivos da v1.6.1.


## Regeneração dos links curtos existentes — v1.6.2

A v1.6.2 troca também os códigos que já haviam sido criados nas versões
anteriores.

Assim, códigos antigos como:

`o0000002`

`p0000001`

são substituídos por códigos no novo padrão, contendo:

- letra maiúscula;
- letra minúscula;
- número.

A atualização preserva a unicidade global dos links através da
`UNIQUE KEY uq_link_curto_codigo`.

### Atenção

Ao executar esta atualização, os links curtos antigos deixam de funcionar,
pois todos os códigos existentes são substituídos.

Os links completos por slug, como:

`/oferta/<slug>`

e

`/palpite/<slug>`

não são alterados.

### Atualização

Execute:

`database/migrations/20260811_regenerar_links_curtos_v1.6.2.sql`

após já ter aplicado a estrutura do encurtador das versões v1.6.0/v1.6.1.


## Google Analytics 4 — v1.6.3

Foi adicionada uma configuração própria do Google Analytics no Checkout.

Menu:

`Admin > Google Analytics`

O administrador pode:

- informar o Measurement ID no formato `G-XXXXXXXXXX`;
- ativar ou desativar o Analytics sem editar arquivos;
- consultar o status da integração.

Quando ativo, a tag é inserida automaticamente nas páginas públicas:

- página inicial;
- Oferta;
- Palpite;
- Pagamento;
- Comprovante.

O painel administrativo não recebe a tag para evitar misturar acessos
internos do administrador com as estatísticas públicas.

### Funções

Para carregar a tag em uma nova página pública:

`<?= AnalyticsService::renderHead() ?>`

Para eventos personalizados:

`<?= AnalyticsService::renderEvent('nome_do_evento', ['chave' => 'valor']) ?>`

### Banco de dados

Execute:

`database/migrations/20260811_google_analytics_v1.6.3.sql`

antes de utilizar a configuração no Admin.


## Menu hamburger do Admin — v1.6.4

O painel administrativo agora possui menu hamburger.

### Desktop

- o botão hamburger fica no topo do painel;
- ao clicar, a barra lateral é recolhida;
- ao clicar novamente, a barra lateral reaparece;
- a preferência de menu aberto/fechado é salva no navegador.

### Celular e tablet

- a barra lateral começa fechada;
- o hamburger abre o menu como painel lateral;
- é exibido um fundo escuro sobre a página;
- clicar fora do menu, no botão X ou pressionar ESC fecha o menu;
- ao escolher uma opção, o menu também fecha automaticamente.

A alteração vale para todo o painel administrativo, incluindo Dashboard,
Ofertas, Palpites, Pagamentos, Relatórios, Asaas, E-mail e Google Analytics.

Não é necessária alteração no banco de dados.


## Correção do menu hamburger — v1.6.5

A implementação anterior podia carregar o HTML novo junto com uma versão
antiga do CSS em cache. Isso fazia o botão interno aparecer como um pequeno
`X` padrão e deixava o layout do Admin incorreto.

Na v1.6.5:

- o CSS do Admin usa cache busting `app.css?v=1.6.5`;
- foi removido o botão X interno da barra lateral;
- existe apenas o botão hamburger no topo da área administrativa;
- no desktop, o hamburger recolhe e expande a barra lateral;
- no celular/tablet, o mesmo botão abre e fecha o menu lateral;
- clicar no fundo escuro ou pressionar ESC também fecha no mobile;
- regras antigas do CSS foram sobrescritas com seletores específicos do Admin.

Não é necessária alteração no banco de dados.


## Novo index de Ofertas — v1.6.6

A página inicial foi organizada em duas áreas.

### Ofertas do mês

No topo aparecem no máximo 4 Ofertas relacionadas ao mês atual.

Exemplo em agosto:

`Agosto 2026`

São exibidas até quatro campanhas cuja vigência cruza o mês atual e que ainda
não tenham encerrado.

### Próximas ofertas

Logo abaixo aparece a seção:

`Próximas ofertas`

Ela lista campanhas programadas para depois do mês atual, em ordem de data.

Caso ainda não existam campanhas futuras programadas, a seção pode utilizar
outras campanhas ativas que não tenham entrado entre as quatro principais.

Palpites continuam fora do `index.php`.

Ofertas encerradas continuam sem aparecer na página inicial.

Não é necessária alteração no banco de dados.


## Filtro por ano em Ofertas e Palpites — v1.6.7

Foram adicionados filtros por ano nas telas:

- `Admin > Ofertas`;
- `Admin > Palpites`.

O campo `Ano` é carregado automaticamente com os anos que possuem registros.

Ao selecionar um ano, a listagem é atualizada e exibe somente os registros
daquele período.

### Regra do ano

Para Ofertas, o ano é baseado em:

`data_inicio`

e, quando não houver data inicial:

`criadoEm`

Para Palpites, o ano é baseado primeiro em:

`data_jogo`

depois em `data_inicio` e, se necessário, `criadoEm`.

Existe também a opção `Todos os anos` e um botão `Limpar filtro`.

Não é necessária alteração no banco de dados.


## Ofertas anteriores no index — v1.6.8

A página inicial agora possui três grupos de Ofertas:

1. Ofertas do mês;
2. Próximas ofertas;
3. Ofertas anteriores.

### Ofertas anteriores

Quando `data_inicio` de uma Oferta é menor que a data/hora atual, ela deixa
de ser tratada como uma nova Oferta do mês e passa para:

`Ofertas anteriores`

Essa mudança é apenas de organização da página inicial.

Se a Oferta ainda estiver ativa e dentro de sua data final, o link público
continua funcionando normalmente e ainda pode receber pagamentos.

As Ofertas anteriores são ordenadas da mais recente para a mais antiga.

Palpites continuam fora do `index.php`.

Não é necessária alteração no banco de dados.


## Correção da organização do index — v1.6.9

A regra das três seções do `index.php` foi ajustada.

### 1. Ofertas do mês

As quatro primeiras posições mostram Ofertas cuja `data_inicio` pertence
ao mês atual.

Exemplo em agosto:

- 08/08/2026 continua em `Agosto 2026`, mesmo após o dia 8;
- 10/08/2026 continua em `Agosto 2026`;
- 30/08/2026 também aparece em `Agosto 2026`.

São exibidas no máximo quatro, em ordem de `data_inicio`.

### 2. Próximas ofertas

Mostra Ofertas que ainda não começaram (`data_inicio >= NOW()`) e que não
foram usadas nas quatro posições da seção do mês.

Assim podem aparecer:

- Ofertas restantes do próprio mês;
- Ofertas de setembro, outubro e demais meses futuros.

### 3. Ofertas anteriores

Mostra Ofertas cuja `data_inicio` é anterior ao primeiro dia do mês atual.

Exemplo em agosto:

- 01/07/2026 -> `Ofertas anteriores`;
- 08/08/2026 -> continua em `Agosto 2026`, e não em anteriores.

Ofertas já encerradas (`data_fim <= NOW()`) permanecem ocultas do index.

Palpites continuam fora do `index.php`.

Não é necessária alteração no banco de dados.


## Ofertas anteriores paginadas e próximas limitadas — v1.7.0

### Próximas ofertas

A seção `Próximas ofertas` do `index.php` agora mostra somente as 4 próximas
campanhas, em ordem de `data_inicio`.

### Ofertas anteriores

O `index.php` mantém uma prévia das Ofertas anteriores e agora possui o botão:

`Ver todas as ofertas anteriores`

Nova página pública:

`/ofertas-anteriores`

Nela é possível filtrar o histórico por:

- Ano;
- Categoria: Local, Sinodal, Nacional ou Especial.

O histórico possui paginação de 12 Ofertas por página.

Os filtros são preservados ao navegar entre as páginas.

Ofertas anteriores são aquelas cuja `data_inicio` é anterior ao primeiro dia
do mês atual.

Não é necessária alteração no banco de dados.


## Doações antecipadas em Ofertas — v1.7.1

As Ofertas podem receber doações mesmo quando a `data_inicio` ainda não
chegou.

A partir desta versão:

- `data_inicio` serve para organizar a Oferta no `index.php`;
- uma Oferta futura pode ser aberta pelo link normal ou link curto;
- PIX, Cartão e Boleto podem ser utilizados normalmente, quando habilitados;
- o recebimento continua bloqueado quando a Oferta estiver inativa;
- o recebimento é bloqueado quando `data_fim` for atingida.

Na página de uma Oferta futura aparece o aviso:

`Doações antecipadas abertas`

informando a data programada da campanha e que a contribuição já pode ser
realizada.

O comportamento dos Palpites não foi alterado: neles o período de
participação continua sendo respeitado.

Não é necessária alteração no banco de dados.


## Aviso de doação antecipada no resumo — v1.7.2

O aviso `Doações antecipadas abertas` foi movido.

Antes ele aparecia no topo de toda a página da Oferta.

Agora ele aparece no painel lateral `Oferta Selecionada`, logo abaixo do
bloco `Total`.

O aviso continua mostrando:

- a data programada da Oferta;
- que a campanha já pode receber doações;
- que a data inicial serve para organização no calendário.

Não é necessária alteração no banco de dados.


## Resultado público após encerramento do Palpite — v1.7.3

Depois que o período de participação do Palpite termina, o mesmo link público:

`/palpite/<slug>`

deixa de mostrar a tela genérica de indisponibilidade e passa a mostrar uma
tela de resultado.

### Antes do jogo ser finalizado

A página informa:

- que os palpites estão encerrados;
- o placar disponível, quando já houver placar salvo;
- que o resultado final ainda está sendo aguardado.

A página se atualiza automaticamente a cada 30 segundos enquanto aguarda a
finalização.

### Depois do jogo ser finalizado

A página mostra:

- nome do jogo;
- equipes;
- placar final;
- se houve ganhador ou não.

Se houver ganhador, aparece apenas:

`Houve ganhador!`

Se não houver:

`Não houve ganhador.`

Nenhum nome, CPF, telefone, e-mail ou palpite individual é exibido
publicamente.

A regra de ganhador continua sendo: palpite exato do placar final com
pagamento confirmado.

Não é necessária alteração no banco de dados.


## Resumo público das opções de Palpite — v1.7.4

A tela pública exibida após o encerramento dos Palpites agora mostra também
a distribuição das participações confirmadas.

Exemplo:

`Partida: Copa do Mundo`

`Palpites`

`3 para 0 x 0`

`2 para 1 x 0`

`0 para 2 x 1`

Todas as opções configuradas no formulário aparecem, mesmo quando ainda
possuem zero participações.

Se a opção `Outro` estiver habilitada, ela também aparece com sua quantidade
total, sem mostrar o texto personalizado digitado pelos participantes.

A contagem pública considera somente Palpites com pagamento confirmado, pois
são os mesmos que podem concorrer como ganhadores.

Nenhum nome, CPF, telefone, e-mail ou outra identificação de participante é
exibido.

Não é necessária alteração no banco de dados.


## Palpites digitados em "Outro" e destaque do vencedor — v1.7.5

Na tela pública de resultado dos Palpites:

- as opções normais continuam mostrando quantidade por opção;
- quando `Outro` estiver habilitado, os textos digitados pelos participantes
  passam a aparecer;
- palpites personalizados iguais são agrupados e recebem uma única contagem;
- nenhum nome, CPF, telefone ou e-mail é exibido junto ao texto;
- quando o jogo estiver Finalizado, a opção cujo placar corresponde ao
  resultado final recebe destaque visual e o selo `🏆 Placar vencedor`;
- o destaque funciona tanto em opções cadastradas quanto em palpites
  digitados através de `Outro`.

Exemplo:

`3 para 0 x 0`

`2 para 1 x 0   🏆 Placar vencedor`

`1 para 2 x 1`

`1 para Palpite digitado: 3 x 2`

A atualização automática enquanto o resultado ainda não estiver Finalizado
continua funcionando normalmente.

Não é necessária alteração no banco de dados.


## Sem participações — v1.7.6

Quando um Palpite não possuir nenhuma participação com pagamento confirmado,
a tela pública de resultado não lista mais todas as opções com `0`.

Agora aparece:

`Sem participações`

`Não houve nenhum palpite com pagamento confirmado para esta partida.`

Se o jogo já estiver Finalizado, o resultado também informa:

`Sem participações. Não houve palpites confirmados nesta partida, portanto
não houve ganhador.`

Além disso, uma opção que coincida com o placar final só recebe o selo
`🏆 Placar vencedor` quando existir pelo menos uma participação confirmada
naquela opção.

A atualização automática enquanto o jogo ainda aguarda finalização continua
funcionando normalmente.

Não é necessária alteração no banco de dados.


## Histórico público de Palpites — v1.7.7

Nova página pública:

`/palpites/historico`

A página separa os jogos em:

- Jogos a serem realizados;
- Jogos realizados.

Nos próximos jogos aparecem nome, equipes, data/hora, valor mínimo e botão
`Palpitar`.

Nos jogos realizados aparecem nome, placar, quantidade de Palpites pagos,
valor total recebido e botão `Ver histórico`.

Quando não houver pagamento confirmado, aparece `Sem valor recebido`.

O botão `Ver histórico` abre a tela pública do resultado da partida, sem dados
pessoais dos participantes.

Ao chegar o horário de `data_jogo`, novos Palpites são bloqueados tanto na
interface quanto no backend e o link público passa a mostrar somente o
histórico/resultado.

Não é necessária alteração no banco de dados.


## Multi-Gateway — v1.8.0

Foi criada a base para o Checkout trabalhar com mais de um provedor de
pagamentos sem depender diretamente do Asaas.

Arquitetura nova:

- `PaymentGatewayInterface`;
- `PaymentGatewayManager`;
- `PaymentGatewaySettings`;
- `AsaasPaymentGateway`;
- `DoadorGatewayRepository`.

O Asaas continua como provedor padrão de PIX, Cartão e Boleto.

Nova página:

`Admin > Provedores`

O banco passa a registrar `provedor`, `provedorPaymentId` e
`provedorStatus`, mantendo os campos antigos do Asaas por compatibilidade.

Também foi criada `doadores_provedores`, para permitir IDs de cliente
diferentes em cada gateway.

PagBank e Sicredi aparecem como próximos provedores, mas não podem ser
selecionados enquanto seus adapters/credenciais não estiverem implementados.

Execute:

`database/migrations/20260812_multigateway_v1.8.0.sql`


## PagBank — v1.8.1

A camada Multi-Gateway agora possui integração PagBank para:

- PIX;
- Boleto;
- Webhook de atualização de status.

### Configuração

Para banco existente na v1.8.0, execute primeiro:

`database/migrations/20260812_pagbank_v1.8.1.sql`

Depois acesse:

`Admin > PagBank`

Informe o token do ambiente, ative a integração, salve e utilize o teste de
conexão/chave pública.

Em seguida acesse:

`Admin > Provedores`

e escolha `PagBank` para PIX e/ou Boleto.

### PIX

O Checkout cria um pedido PagBank pela API Order com `qr_codes`.

A validade solicitada pelo Checkout é de 1 hora.

A resposta é convertida para os campos já utilizados pelo Checkout:

- QR Code;
- Pix Copia e Cola;
- expiração;
- status.

### Boleto

Quando o PagBank é selecionado como provedor de Boleto, a Oferta solicita
endereço completo do pagador somente quando Boleto for escolhido:

- CEP;
- logradouro;
- número;
- bairro;
- cidade;
- UF;
- complemento opcional.

A resposta é convertida para:

- linha digitável;
- link do boleto;
- vencimento;
- status.

Palpites continuam sem Boleto.

### Webhook

Endpoint:

`/api/pagbank/webhook.php`

A URL é enviada em `notification_urls` dos pedidos PagBank.

A autenticidade é validada usando o corpo bruto recebido e o header
`x-authenticity-token`, com:

`SHA256(token + "-" + payload_bruto)`

A mesma URL reconhece os tokens cadastrados de Sandbox e Produção.

Eventos idênticos são deduplicados pelo SHA-256 do payload bruto.

### Cartão PagBank

O cartão PagBank ainda não pode ser escolhido em `Admin > Provedores`.

A v1.8.1 já deixa preparada a etapa segura:

- consulta/criação da chave pública no Admin;
- armazenamento da chave pública por ambiente;
- `assets/js/pagbank-card.js`;
- integração prevista com `PagSeguro.encryptCard()`;
- o backend deverá receber apenas o cartão criptografado quando a função for
  ativada.

O cartão pelo Asaas continua funcionando normalmente.


## PagBank — e-mail do comprador — v1.8.2

O PagBank rejeita a criação do pedido quando `customer.email` é igual ao
e-mail da conta vendedora que está recebendo o pagamento.

Exemplo do retorno original:

`[40002] buyer email must not be equals to merchant email`

A v1.8.2 traduz esse retorno para a mensagem pública:

`O e-mail do pagador não pode ser o mesmo e-mail cadastrado na conta PagBank.
Informe outro e-mail para o comprador e tente novamente.`

Também foi incluído um aviso em `Admin > PagBank`.

Não há alteração no banco de dados.


## Cartão de Crédito PagBank — v1.8.3

O PagBank agora pode ser selecionado também como provedor de Cartão de
Crédito em:

`Admin > Provedores`

Antes de selecionar, acesse:

`Admin > PagBank`

e utilize:

`Testar conexão / preparar chave pública`

### Segurança

Quando Cartão PagBank é selecionado:

1. o Checkout carrega o SDK oficial PagBank no navegador;
2. `PagSeguro.encryptCard()` criptografa número, validade e CVV;
3. o formulário desabilita número, validade e CVV antes do POST;
4. o backend recebe somente `pagbank_encrypted_card`, nome e CPF do titular;
5. a cobrança envia o criptograma em
   `charges.payment_method.card.encrypted`;
6. `store=false`, portanto o cartão não é solicitado para armazenamento;
7. `installments=1` e `capture=true`, mantendo o Checkout atual em pagamento
   à vista.

Os fluxos Asaas continuam iguais.

### Ofertas e Palpites

Cartão PagBank funciona nos dois fluxos:

- Oferta;
- Palpite.

Para PagBank, CEP e número do endereço do titular deixam de ser exigidos no
cartão. Esses campos permanecem no fluxo de Cartão Asaas.

Não existe alteração no banco de dados nesta versão.


## Correção do seletor Cartão PagBank — v1.8.4

Na v1.8.3 o adapter `PagBankPaymentGateway` já aceitava `Cartao`, porém o
catálogo de métodos em `PaymentGatewayManager::implemented()` ainda listava
o PagBank somente com:

`PIX, Boleto`

Por isso `Admin > Provedores` mostrava apenas `Asaas` no seletor de Cartão.

A v1.8.4 corrige o catálogo para:

`PIX, Cartao, Boleto`

Assim o seletor de Cartão passa a exibir:

- Asaas
- PagBank

A chave pública continua obrigatória para que Cartão PagBank fique
efetivamente disponível no Checkout.

Não existe alteração no banco de dados.


## Correção Cartão PagBank — v1.8.5

A estrutura do titular no payload do Cartão PagBank foi corrigida.

Antes, o Checkout enviava o titular como irmão de `card`:

`charges[0].payment_method.holder`

A API oficial do PagBank exige:

`charges[0].payment_method.card.holder`

Agora o payload utiliza:

- `payment_method.type = CREDIT_CARD`;
- `payment_method.installments = 1`;
- `payment_method.capture = true`;
- `payment_method.card.encrypted`;
- `payment_method.card.store = false`;
- `payment_method.card.holder.name`;
- `payment_method.card.holder.tax_id`.

Também foi melhorado o tratamento de erro. Quando o PagBank devolver
`parameter_name`, o Checkout passa a mostrar exatamente qual campo foi
rejeitado, por exemplo:

`[40002] invalid_parameter — campo: charges[0].payment_method.card.encrypted`

Nenhum dado sensível do cartão é incluído na mensagem.

Não existe alteração no banco de dados.


## Correção de criptografia do Cartão PagBank — v1.8.6

O erro:

`[40002] invalid_parameter — campo: charges[0].payment_method.card.encrypted`

indica que o PagBank não conseguiu validar/descriptografar o criptograma do
cartão.

A v1.8.6 corrige e reforça três pontos:

1. O payload volta a seguir o exemplo oficial de Cartão da API Order:
   `payment_method.card.encrypted` e `payment_method.holder` no mesmo nível
   dentro de `payment_method`.
2. No Sandbox, o Checkout passa a utilizar sempre a chave pública padrão
   oficial documentada pelo PagBank, evitando chave de outra conta/ambiente.
3. Ao trocar o token de Produção, a chave pública de Produção armazenada é
   invalidada e precisa ser consultada novamente pelo botão de teste.

No Sandbox, a interface também lembra que cartões reais não devem ser usados.
Um cartão oficial de teste aprovado é:

- número: `4539620659922097`
- validade: `12/2026`
- CVV: `123`

Depois da atualização, em `Admin > PagBank`, clique uma vez em:

`Testar conexão / preparar chave pública`

Não existe alteração no banco de dados.


## Taxas PagBank — v1.8.7

Quando o PagBank estiver configurado como provedor de uma forma de
pagamento, o Checkout passa a usar a tabela de taxas configurada para
calcular `taxa` e `valorLiquido` dos pagamentos PagBank.

Tabela:

- Débito online: 1 dia — 2,39% (referência; não oferecido no Checkout);
- Cartão à vista, 14 dias — 4,99% + R$ 0,40;
- Cartão à vista, 30 dias — 3,99% + R$ 0,40;
- Pix: na hora — 1,89%;
- Boleto: 3 dias — R$ 3,99;
- Parcelado: pode haver taxa adicional (não habilitado nesta versão).

### Prazo do Cartão

Em `Admin > PagBank` existe o campo:

`Prazo de recebimento do Cartão PagBank`

Opções:

- 14 dias;
- 30 dias.

Por padrão, instalações existentes recebem 30 dias na migração. Ajuste o
campo para a condição contratada na conta PagBank.

### Cálculo

PIX:

`taxa = valor × 1,89%`

Boleto:

`taxa = R$ 3,99`

Cartão 14 dias:

`taxa = valor × 4,99% + R$ 0,40`

Cartão 30 dias:

`taxa = valor × 3,99% + R$ 0,40`

O valor líquido é:

`valorLiquido = valor - taxa`

A taxa calculada é gravada somente enquanto `taxa` e `valorLiquido` ainda
estiverem vazios, preservando o histórico caso o prazo do cartão seja
alterado posteriormente.

### Transparência pública

Se PIX, Cartão ou Boleto estiverem configurados para o PagBank, a caixa de
transparência da Oferta/Palpite mostra somente as taxas PagBank que estão
ativas naquele momento.

Para banco existente, execute:

`database/migrations/20260812_taxas_pagbank_v1.8.7.sql`


## Taxas PagBank somente no administrativo — v1.8.8

As taxas do PagBank continuam sendo utilizadas internamente para:

- calcular `pagamentos.taxa`;
- calcular `pagamentos.valorLiquido`;
- alimentar relatórios administrativos;
- configurar o prazo de recebimento do Cartão PagBank;
- acompanhar o valor líquido no Admin.

As páginas públicas de Oferta, Palpite, Pagamento e Comprovante não exibem
percentuais, valores fixos nem prazos das tarifas do PagBank.

A pessoa pagadora vê somente o texto genérico de transparência, informando
que podem existir tarifas cobradas pelo meio de pagamento e que o valor
líquido efetivamente recebido é repassado integralmente à IECLB Parobé.

A tabela detalhada de taxas permanece disponível somente em:

`Admin > PagBank`

Não existe alteração no banco de dados.


## Configurações gerais do site — v1.8.9

Novo menu:

`Admin > Site`

O administrador pode configurar:

- título do site;
- descrição do site;
- favicon;
- tipo de transparência.

### Título

O título passa a ser utilizado:

- na página inicial;
- nos títulos das páginas de Oferta e Palpite;
- nos históricos públicos;
- no pagamento;
- no comprovante;
- nas telas de indisponibilidade;
- no Admin.

### Descrição

A descrição configurada é utilizada como `meta description` nas páginas
públicas e no Admin.

### Favicon

É possível enviar:

- PNG;
- JPG/JPEG;
- WEBP;
- ICO.

Limite de 1 MB. O arquivo é salvo em `uploads/site/`.

O administrador pode substituir ou remover o favicon.

### Transparência

Existem três modos:

`Completa`

Mantém a explicação detalhada sobre intermediador, parceria, eventuais
tarifas e repasse integral do valor líquido à IECLB Parobé.

`Resumida`

Exibe apenas um aviso curto, sem detalhamento do intermediador:

`Os pagamentos podem ter tarifas descontadas pelo meio de pagamento. O valor
líquido efetivamente recebido é repassado integralmente (100%) à IECLB
Parobé.`

`Oculta`

Não exibe a transparência nas páginas públicas de Oferta, Palpite, Pagamento
e Comprovante.

As taxas específicas dos provedores continuam ocultas da pessoa pagadora.

### Banco

Em banco existente, execute:

`database/migrations/20260812_configuracoes_site_v1.8.9.sql`

Em instalação nova, use somente `database/schema.sql`.


## Rastreamento de abertura de e-mail — v1.9.0

Em `Admin > E-mail` foi adicionada a opção:

`Rastrear abertura dos e-mails enviados`

Quando habilitada, cada novo e-mail recebe um token aleatório exclusivo e
um pixel transparente de 1×1 apontando para:

`/email/abertura.php?token=...`

O endpoint não inicia sessão e não grava cookie.

Quando a imagem é carregada, `emails_envios` registra:

- `abertoEm`: primeira abertura registrada;
- `ultimaAberturaEm`: abertura mais recente;
- `totalAberturas`: quantidade de carregamentos do pixel.

O administrador consegue identificar quem abriu porque cada registro continua
associado ao campo `destinatario` da própria linha de `emails_envios`.

### Privacidade

O rastreamento desta versão não armazena:

- endereço IP;
- User-Agent;
- localização;
- dispositivo.

### Limitações

O rastreamento é indicativo e não é confirmação absoluta de leitura.

Clientes de e-mail que bloqueiam imagens podem impedir o registro. Recursos de
privacidade e proxies, incluindo Apple Mail Privacy Protection e proxies de
imagens de Gmail/Outlook, podem carregar a imagem automaticamente ou de forma
intermediada.

### Administração

`Admin > E-mail` passa a mostrar:

- quantidade de e-mails rastreáveis enviados;
- quantidade com abertura registrada;
- taxa de abertura registrada;
- status `Aberto`, `Não aberto` ou `Sem rastreamento`;
- primeira abertura;
- última abertura;
- total de carregamentos.

### Banco

Em banco existente, execute:

`database/migrations/20260813_rastreamento_email_v1.9.0.sql`

Em instalação nova, use apenas `database/schema.sql`.


# Checkout v2.0.0 — Funções 1 a 10

A v2.0.0 adiciona os dez módulos solicitados sobre a base v1.9.0.

## 1. Área do contribuinte

Nova URL pública:

`/minha-conta/`

O acesso não exige senha permanente. A pessoa informa o e-mail e recebe um
código numérico de 6 dígitos, válido por 15 minutos.

Depois de entrar, pode consultar:

- pagamentos de Ofertas e Palpites;
- status dos pagamentos;
- forma de pagamento e parcelamento;
- links das cobranças;
- comprovantes já emitidos;
- contribuições mensais;
- cancelamento da própria contribuição mensal.

Os códigos são armazenados somente como `password_hash` e cada código possui
limite de tentativas e validade.

## 2. Oferta recorrente mensal

A Oferta possui a opção:

`Permitir contribuição mensal recorrente`

Nesta versão, a recorrência de cartão utiliza o Asaas.

Quando a pessoa marca:

`Tornar esta contribuição mensal`

o Checkout cria uma assinatura mensal e armazena somente o identificador da
recorrência retornado pelo provedor. As cobranças mensais geradas pelo Asaas
são vinculadas automaticamente ao histórico local pelo webhook.

O administrador acompanha em:

`Admin > Recorrências`

O contribuinte também pode cancelar a recorrência em `Minha conta`.

Se o Cartão de Crédito estiver configurado no PagBank, o checkout avulso
continua funcionando, mas a opção mensal não é oferecida.

## 3. Parcelamento no cartão

Ofertas e Palpites possuem:

`Parcelas máximas no cartão`

O administrador escolhe entre 1x e 12x.

No checkout, quando Cartão de Crédito estiver selecionado, a pessoa escolhe o
número de parcelas permitido para aquela campanha.

O número escolhido é salvo em `pagamentos.parcelas` e aparece na Área do
Contribuinte, Admin, página de pagamento e e-mails.

Para contribuição mensal recorrente, o primeiro seletor é fixado em 1x, pois
a periodicidade é mensal.

## 4. Estorno e reembolso

Pagamentos recebidos possuem ação:

`Admin > Pagamentos > Estornar`

O administrador informa:

- valor;
- motivo.

É possível estorno parcial quando o provedor suportar a operação.

O sistema registra um histórico em `pagamentos_estornos` contendo provedor,
valor, motivo, status, ID remoto e eventual link de continuação.

Estados administrativos:

- Solicitado;
- Processando;
- Concluido;
- Erro.

Eventos de reembolso do webhook Asaas atualizam automaticamente o histórico.
No PagBank, o cancelamento da cobrança também reconcilia o registro quando a
notificação chegar.

Caso o provedor devolva um link para coleta de dados bancários, ele fica
disponível no histórico do estorno e no e-mail enviado ao contribuinte.

## 5. Dashboard financeiro

O Dashboard administrativo foi ampliado para mostrar:

- recebido hoje;
- bruto recebido no mês;
- líquido recebido no mês;
- taxas registradas no mês;
- recebido no ano;
- pagamentos pendentes;
- divergências de conciliação;
- recebimentos por mês;
- resumo por forma de pagamento;
- ranking das Ofertas com maior arrecadação;
- progresso das metas.

Os gráficos mensais são renderizados pelo próprio CSS, sem biblioteca de
gráficos externa.

## 6. Conciliação financeira

Nova tela:

`Admin > Conciliação`

Para cada pagamento recebido é possível informar o valor efetivamente
creditado pelo provedor.

O sistema compara:

`valor esperado x valor creditado`

e classifica como:

- Pendente;
- Conferido;
- Divergente.

A tolerância de conferência automática é de R$ 0,01.

## 7. Meta de arrecadação

A Oferta agora aceita:

- Meta de arrecadação;
- Mostrar meta publicamente.

O Admin mostra o valor já arrecadado e o Dashboard mostra o progresso.

Se a opção pública estiver ativa, o checkout mostra uma barra com:

`valor arrecadado / meta`

e o percentual atingido.

Estornos concluídos/solicitados são descontados da arrecadação usada na meta.

## 8. Contribuição anônima

A Oferta possui:

`Permitir contribuição anônima`

Quando habilitada, a pessoa pode marcar `Contribuição anônima`.

Nome, CPF, e-mail e telefone continuam sendo coletados para processamento,
comprovantes, controles internos e obrigações administrativas, mas o pagamento
fica marcado com `pagamentos.anonimo=1`.

No Admin o nome continua acessível para controle interno e é identificado como
anônimo. Páginas públicas não divulgam os dados do contribuinte.

## 9. Origem da contribuição

Os links de Oferta e Palpite aceitam:

`?origem=instagram`

Exemplos:

- `origem=instagram`;
- `origem=whatsapp`;
- `origem=cartaz`;
- `origem=boletim`;
- `origem=evento`.

O valor é sanitizado e salvo em `pagamentos.origem`.

No formulário de Oferta no Admin há um gerador de link com origem.

Nova tela:

`Admin > Origens`

Ela mostra checkouts registrados, pagamentos confirmados e valores por canal.

Links curtos `/s/...` preservam automaticamente a origem ao redirecionar para a
Oferta ou Palpite.

## 10. QR Code automático

Ofertas e Palpites possuem botão:

`Gerar QR Code`

O QR Code aponta para a URL curta da campanha.

O administrador pode opcionalmente informar uma origem, por exemplo:

`cartaz`

e gerar um QR Code que aponta para:

`/s/AbC123x9?origem=cartaz`

A página permite:

- visualizar o QR Code;
- baixar PNG;
- copiar a URL;
- abrir o destino.

A geração visual é feita no navegador com QRCode.js.

## Banco de dados

Para atualizar uma instalação v1.9.0 existente, execute primeiro:

`database/migrations/20260813_funcoes_1_a_10_v2.0.0.sql`

Depois substitua os arquivos.

Para instalação nova, utilize somente:

`database/schema.sql`

Não execute migrations antigas sobre uma instalação nova que já tenha sido
criada pelo `schema.sql` da v2.0.0.

## Observações de segurança

A v2.0.0 mantém as regras existentes de CSRF, prepared statements, sessões
seguras e validação de upload.

A Área do Contribuinte utiliza código temporário enviado ao e-mail cadastrado.
Não armazena o código em texto puro.

Dados de cartão continuam seguindo a integração de cada provedor. O fluxo
PagBank mantém criptografia no navegador e o sistema não persiste número do
cartão, CVV ou validade.

Taxas específicas dos gateways continuam ocultas nas páginas públicas.


# Checkout v2.1.1 — Funções 11 a 20

A v2.1.1 foi construída sobre a v2.0.0 e adiciona os itens 11 a 20, com o item 13 removido porque o Carrinho de Ofertas não será utilizado.

## 11. Modelos de e-mail personalizados

Novo menu:

`Admin > Modelos de e-mail`

Modelos disponíveis:

- pagamento criado por PIX;
- pagamento criado por Boleto;
- pagamento criado por Cartão;
- pagamento aprovado / comprovante;
- ganhador de Palpite;
- estorno solicitado;
- lembrete de pagamento pendente;
- lembrete de boleto.

Cada modelo pode ser ativado/desativado e possui assunto e HTML próprios.

Variáveis suportadas incluem:

`{nome}`, `{titulo}`, `{valor}`, `{forma_pagamento}`, `{status}`,
`{link_pagamento}`, `{link_comprovante}`, `{vencimento}`, `{codigo}` e
`{site_titulo}`.

Os modelos personalizados iniciam desativados. Assim, após a atualização,
os e-mails existentes continuam usando o conteúdo padrão até que o
administrador habilite um modelo.

## 12. Lembretes de pagamento

Em `Admin > E-mail` é possível configurar:

- lembrete de pagamento pendente;
- quantidade de horas após a criação;
- lembrete de boleto;
- quantidade de horas antes do vencimento.

O cron já existente `cron/processar-emails.php` passou a criar os lembretes
antes de processar a fila. Também existe o script específico:

`cron/processar-lembretes.php`

Cada pagamento recebe no máximo um lembrete de cada tipo.

## 13. Removido

O Carrinho de Ofertas não faz parte desta versão.


## 14. Exportação contábil

Novo menu:

`Admin > Contábil`

Exportações:

- CSV UTF-8;
- planilha Excel compatível em SpreadsheetML.

Campos incluem:

- pagamento;
- data;
- pessoa;
- CPF;
- e-mail;
- campanha;
- forma;
- parcelas;
- provedor;
- ID no provedor;
- status;
- bruto;
- taxa;
- líquido;
- origem;
- anonimato.

## 15. LGPD e privacidade

Em `Admin > Site` foram adicionadas:

- Política de Privacidade;
- versão da política;
- opção de exigir aceite antes do pagamento.

Página pública:

`/privacidade`

Quando o aceite estiver habilitado, Oferta e Palpite exigem o
consentimento antes do processamento. O banco registra:

- data/hora do aceite;
- versão aceita.

Nova área:

`Admin > Privacidade / LGPD`

Permite localizar uma pessoa por nome, e-mail ou CPF e exportar seus dados em
JSON.

A exportação administrativa também é registrada no log de auditoria.

## 16. Segurança administrativa avançada

O login administrativo agora possui:

- limite configurável de falhas;
- bloqueio temporário da conta;
- histórico de login;
- sessões persistidas no banco;
- prazo configurável das sessões;
- lista de sessões abertas;
- encerramento manual de sessões;
- autenticação de dois fatores por código enviado ao e-mail.

O segundo fator pode ser ativado individualmente por usuário ou exigido para
todos os usuários com perfil Administrador.

Configuração:

`Admin > Segurança`

## 17. Auditoria

Nova área:

`Admin > Auditoria`

O sistema registra ações administrativas relevantes, incluindo:

- login/logout;
- criação e alteração de administradores;
- configurações de segurança;
- configurações do site;
- alteração de provedores;
- configuração de e-mail;
- modelos de e-mail;
- Oferta e Palpite;
- solicitação de estorno;
- conciliação financeira;
- exportação contábil;
- exportação LGPD.

Dados sensíveis como senha, tokens/API keys e informações de cartão são
filtrados do JSON de auditoria.

## 18. Administradores e permissões

Nova área:

`Admin > Administradores`

Perfis:

- `Administrador`: acesso total;
- `Financeiro`: pagamentos, recorrências, conciliação, relatórios,
  contábil e privacidade;
- `Comunicacao`: Ofertas, Palpites, origens, Site e e-mails;
- `Consulta`: Dashboard e relatórios em modo de consulta.

A permissão é verificada no backend pela rota administrativa e não apenas
escondida no menu.

Cada administrador também pode ter 2FA individual habilitado.

## 19. WhatsApp após o pagamento

Em `Admin > Site` é possível habilitar o botão de WhatsApp e configurar:

- número de destino opcional;
- mensagem pronta.

Variáveis da mensagem pública:

- `{site_titulo}`;
- `{titulo}`;
- `{valor}`;
- `{comprovante}`.

Após a confirmação do pagamento, a pessoa pode abrir/compartilhar a mensagem
pelo WhatsApp. O Checkout não envia mensagens automaticamente nem utiliza API
do WhatsApp.

## 20. Prestação de contas pública

Cada Oferta possui uma área administrativa para publicar:

- título;
- texto;
- valor apresentado;
- ativação pública.

URL pública:

`/prestacao/<slug-da-oferta>`

A página mostra o valor e o número de contribuições confirmadas sem divulgar
nome, CPF, e-mail ou telefone.

Se o valor público não for preenchido, o Checkout usa o valor arrecadado
calculado pela própria aplicação. A página `Ofertas anteriores` mostra o link para a prestação de contas quando
ela estiver publicada.

## Atualização da v2.0.0

1. Faça backup do banco de dados e dos arquivos.
2. Execute:
   `database/migrations/20260813_funcoes_11_a_20_v2.1.1.sql`
3. Substitua os arquivos pelo patch da v2.1.1.
4. Faça novo login no Admin. A nova autenticação utiliza sessões registradas
   no banco, portanto uma sessão antiga da v2.0.0 não é reutilizada.
5. Em `Admin > E-mail`, confira os lembretes.
6. Em `Admin > Site`, revise a Política de Privacidade e o WhatsApp.
7. Em `Admin > Administradores`, revise os perfis dos usuários.
8. Em `Admin > Segurança`, configure bloqueio, duração da sessão e 2FA.
9. Mantenha o cron de e-mails ativo.

## Instalação nova

Em instalação nova use somente:

`database/schema.sql`

Não aplique migrations antigas sobre um banco criado diretamente pelo
`schema.sql` da v2.1.0.

## Privacidade e pagamentos

As taxas específicas dos gateways continuam restritas ao administrativo e
não são exibidas para a pessoa pagadora.

Número do cartão, CVV e validade continuam sem persistência no banco. O fluxo
PagBank mantém criptografia no navegador.


# Checkout v2.1.2 — Recuperação de senha administrativa

A v2.1.2 adiciona recuperação de senha ao login administrativo.

## Fluxo

Em:

`/admin/login.php`

foi adicionado o botão:

`Recuperar senha`

A recuperação funciona assim:

1. o administrador informa seu e-mail;
2. o Checkout responde com uma mensagem genérica, sem revelar se a conta existe;
3. para uma conta administrativa ativa, é criado um token aleatório de uso único;
4. somente o hash SHA-256 do token é armazenado no banco;
5. o link é enviado para o e-mail administrativo;
6. o link é válido por 30 minutos;
7. depois da validação inicial, o token é removido da URL e mantido apenas na sessão;
8. a nova senha é salva com `password_hash`;
9. todos os links de recuperação anteriores são invalidados;
10. todas as sessões administrativas abertas são encerradas.

Também há limite de solicitações por IP e por e-mail.

## Banco de dados

Para atualizar uma instalação v2.1.1 existente, execute:

`database/migrations/20260814_recuperacao_senha_admin_v2.1.2.sql`

A tabela adicionada é:

`admin_recuperacao_senha`

Para instalação nova utilize apenas o `database/schema.sql` da v2.1.2.

## E-mail

O envio utiliza a configuração já existente em:

`Admin > E-mail`

Portanto, antes de testar a recuperação, confirme que o remetente e o envio
de e-mail do Checkout estão funcionando corretamente.


# Checkout v2.1.3 — Meu Perfil administrativo

A v2.1.3 adiciona a tela:

`/admin/meu-perfil.php`

O acesso está disponível para todos os perfis administrativos autenticados.

## Recursos

Na tela Meu Perfil o usuário pode:

- visualizar nome, e-mail e perfil de acesso;
- visualizar data de criação da conta e último login;
- alterar nome;
- alterar e-mail, confirmando a senha atual;
- alterar a própria senha;
- ativar ou desativar autenticação em dois fatores por e-mail;
- consultar sessões administrativas abertas;
- encerrar todas as outras sessões;
- consultar o histórico recente de login.

O tipo de perfil (`Administrador`, `Financeiro`, `Comunicacao` ou `Consulta`)
é somente leitura nessa tela. A alteração de permissões continua restrita a
`Admin > Administradores`.

Quando a própria senha é alterada:

- links de recuperação de senha ainda não utilizados são invalidados;
- outras sessões administrativas são encerradas;
- a sessão atual permanece ativa;
- a alteração é registrada na auditoria.

Se a política de segurança tornar o segundo fator obrigatório para o perfil
Administrador, ele não pode ser desativado em Meu Perfil.

## Acesso

Foi adicionado `Meu Perfil` ao menu lateral e o nome do usuário no topo do
Admin agora também funciona como atalho para a tela.

## Banco de dados

A v2.1.3 não altera a estrutura do banco de dados.

Para atualizar da v2.1.2, basta substituir os arquivos do patch.


# Checkout v2.1.4 — Parcelamento liberado conforme o valor

A v2.1.4 adiciona uma regra automática de parcelamento no Cartão de Crédito
para Ofertas e Palpites.

## Regra

- até R$ 15,00: somente 1x;
- de R$ 15,01 até R$ 100,00: até 5x;
- acima de R$ 100,00: até 12x.

O seletor de parcelas é atualizado imediatamente quando a pessoa troca o
valor fixo ou informa um valor livre.

Exemplos:

- R$ 10,00 → 1x;
- R$ 15,00 → 1x;
- R$ 15,01 → até 5x;
- R$ 50,00 → até 5x;
- R$ 100,00 → até 5x;
- R$ 100,01 → até 12x;
- R$ 250,00 → até 12x.

## Limite configurado pelo administrador

A opção `Parcelas máximas no cartão` continua existindo em cada Oferta e
Palpite e funciona como teto adicional.

Exemplo:

- campanha configurada em 3x;
- valor de R$ 80,00;
- a regra por valor permitiria até 5x;
- o Checkout disponibiliza somente até 3x.

Para utilizar toda a faixa automática, configure a campanha para 12x.

## Segurança

A regra é aplicada tanto no JavaScript quanto no backend PHP. Alterar
manualmente o valor do campo de parcelas no navegador não permite ultrapassar
o limite correspondente ao valor da contribuição.

Contribuições mensais recorrentes continuam sendo cobradas em 1x a cada mês.

## Banco de dados

A v2.1.4 não altera a estrutura do banco de dados.

Para atualizar da v2.1.3, basta aplicar o patch de arquivos.


# Checkout v2.1.5 — Webhook Asaas resiliente

A v2.1.5 altera o fluxo do endpoint:

`/api/asaas/webhook.php`

## Problema corrigido

Até a v2.1.4, o webhook:

1. iniciava uma transação;
2. gravava o evento;
3. executava toda a regra de negócio;
4. se qualquer etapa gerasse exceção, fazia rollback;
5. respondia HTTP 500 com `{"ok":false}`.

Como o registro do próprio webhook também era desfeito no rollback, o
diagnóstico da exceção ficava apenas no log de erros do PHP.

## Novo fluxo

A partir da v2.1.5:

1. o token `asaas-access-token` continua sendo validado;
2. o payload é validado;
3. o evento é persistido primeiro em `asaas_webhook_eventos`;
4. o processamento financeiro ocorre depois da persistência;
5. se a regra de negócio falhar, o erro é salvo no campo `erro`;
6. o evento permanece com `processadoEm=NULL`;
7. o endpoint responde HTTP 200 porque o evento já está armazenado com
   segurança;
8. o evento pode ser reprocessado pelo Admin ou pelo cron.

Somente uma falha que impeça a própria persistência do evento ainda retorna
HTTP 500.

## Idempotência

O campo `eventoId` permanece único.

Eventos já processados respondem HTTP 200 como duplicados e não repetem a
regra financeira.

Um evento duplicado que esteja pendente pode ser tentado novamente.

## Diagnóstico no Admin

Nova página:

`Admin > Asaas > Ver logs dos webhooks`

URL:

`/admin/configuracoes/asaas-webhooks.php`

Ela mostra:

- data de recebimento;
- tipo do evento;
- ID da cobrança Asaas;
- situação;
- erro técnico salvo;
- botão para reprocessar individualmente;
- botão para reprocessar todos os pendentes.

Nenhum token, API Key ou dado de cartão é exibido.

## Reprocessamento automático

Novo script:

`cron/reprocessar-webhooks-asaas.php`

Ele pode ser executado periodicamente para tentar novamente os eventos que
continuam sem `processadoEm`.

## Banco de dados

A v2.1.5 utiliza os campos que já existiam em `asaas_webhook_eventos`.

Não há alteração de estrutura no banco e não é necessário executar SQL.


# Checkout v2.1.6 — Correção SQLSTATE[HY093] no Asaas

A v2.1.6 corrige o erro:

`SQLSTATE[HY093]: Invalid parameter number`

## Causa

O Checkout utiliza PDO com:

`PDO::ATTR_EMULATE_PREPARES => false`

Nesse modo, cada placeholder nomeado de uma instrução preparada deve ser
único.

Havia três consultas do Asaas reutilizando o mesmo placeholder mais de uma
vez na mesma instrução SQL:

- `setAsaas()`;
- `linkAsaasByCode()`;
- `updateWebhook()`.

Exemplo do problema anterior:

`provedorPaymentId=:p` e `asaasPaymentId=:p`

Com prepared statements nativos isso podia gerar `HY093`.

## Correção

Cada campo passou a utilizar seu próprio placeholder:

- `:providerPaymentId`;
- `:asaasPaymentId`;
- `:providerStatus`;
- `:asaasStatus`.

A correção afeta PIX, Boleto e Cartão processados pelo Asaas.

## Webhook que ficou pendente

Se um evento da v2.1.5 aparecer em:

`Admin > Asaas > Ver logs dos webhooks`

como pendente devido ao `HY093`, depois de instalar a v2.1.6 basta clicar em:

`Reprocessar`

ou:

`Reprocessar pendentes`

O `externalReference` do Asaas permite vincular novamente a cobrança ao
pagamento local sem criar outra cobrança.

## Banco de dados

A v2.1.6 não altera a estrutura do banco de dados.

Nenhum SQL precisa ser executado.


# Checkout v2.2.0 — Funções 21 a 30

A v2.2.0 amplia o Checkout com monitoramento operacional, automações,
resiliência de webhooks, segurança contra cobranças duplicadas, declaração
anual, recuperação de recorrências, duplicação de campanhas, agendamento,
funil de conversão e retenção LGPD.

## 21. Central de Saúde do Sistema

Nova área:

`Admin > Saúde do Sistema`

URL:

`/admin/sistema/saude.php`

A tela acompanha:

- conexão com o banco de dados;
- configuração do Asaas;
- configuração do PagBank;
- último webhook Asaas;
- último webhook PagBank;
- fila e erros recentes de e-mail;
- última execução das rotinas automáticas;
- alertas administrativos abertos.

Também permite configurar os limites usados pelos alertas e executar uma
verificação manual.

## 22. Webhook PagBank resiliente

O webhook do PagBank passou a seguir o mesmo padrão de resiliência utilizado
no Asaas:

1. valida assinatura;
2. valida o JSON;
3. persiste o payload em `pagbank_webhook_eventos`;
4. somente depois executa a regra financeira;
5. falhas posteriores à persistência ficam registradas no campo `erro`;
6. o evento fica pendente para reprocessamento;
7. eventos já concluídos continuam idempotentes.

Nova tela:

`Admin > PagBank > Ver logs dos webhooks`

URL:

`/admin/configuracoes/pagbank-webhooks.php`

Novo script:

`cron/reprocessar-webhooks-pagbank.php`

## 23. Alertas administrativos automáticos

O Checkout pode gerar alertas para:

- webhook Asaas pendente/com erro;
- webhook PagBank pendente/com erro;
- erros recentes no envio de e-mail;
- quantidade elevada de pagamentos recusados;
- pagamentos pendentes há muitas horas;
- rotinas automáticas atrasadas.

O administrador pode informar um e-mail para receber os alertas.

Os alertas ficam registrados em `alertas_admin`, evitando depender somente
da entrega do e-mail.

## 24. Proteção contra pagamentos duplicados

Antes de criar uma nova cobrança, o Checkout procura uma cobrança recente
para:

- mesmo CPF;
- mesma Oferta ou Palpite;
- mesmo valor;
- dentro da janela configurada no Admin.

Quando encontra uma possível duplicidade, a cobrança não é criada
imediatamente. A pessoa volta ao formulário com um aviso e os dados básicos,
valor, forma de pagamento e seleção relevante preservados.

Se realmente desejar uma segunda cobrança, basta confirmar novamente.

A confirmação é temporária e vinculada à sessão. Nenhum dado de cartão é
salvo ou reaproveitado.

## 25. Declaração anual do contribuinte

Na Área do Contribuinte foi adicionada a seção:

`Declaração anual`

Para cada ano com pagamentos confirmados é possível gerar um PDF contendo:

- contribuinte;
- CPF;
- ano;
- data;
- Oferta ou Palpite;
- forma de pagamento;
- código;
- valor confirmado;
- total anual.

Estornos parciais registrados são descontados do valor declarado.

URL:

`/minha-conta/declaracao-anual.php?ano=AAAA`

O PDF utiliza a infraestrutura Dompdf já existente no Checkout.

## 26. Recuperação de recorrências com falha

Quando o Asaas informar atraso/falha de uma cobrança vinculada a uma
assinatura mensal, a recorrência pode entrar em:

`Atencao`

O sistema registra o motivo e pode enviar um e-mail ao contribuinte.

Na página pública da própria recorrência, a pessoa pode informar um novo
cartão e regularizar a contribuição sem criar um novo cadastro local de
recorrência.

Também foram adicionadas ações no:

`Admin > Recorrências`

para:

- enviar novamente o e-mail de recuperação;
- abrir a página da recorrência;
- cancelar uma recorrência que esteja em atenção/erro.

Número do cartão, validade e CVV continuam sem persistência no banco.

## 27. Duplicar Oferta ou Palpite

Nas listas administrativas foi adicionado:

`Duplicar`

A cópia preserva as principais configurações da campanha, como:

- descrição;
- imagem;
- valores;
- métodos de pagamento;
- regras;
- categoria/equipes;
- limites de parcelamento.

A nova campanha é criada como:

`Rascunho`

com título iniciado por:

`Cópia de ...`

Assim ela pode ser revisada antes de ser publicada.

## 28. Agendamento de publicação

Ofertas e Palpites agora possuem:

- `Publicado`;
- `Rascunho`;
- `Agendado`;
- `Encerrado`.

Também podem ter:

- data/hora de publicação;
- data/hora de encerramento automático.

Conteúdo em Rascunho ou Agendado antes do horário não aceita novos
pagamentos publicamente.

A sincronização ocorre tanto pela rotina automática quanto ao acessar
listagens/páginas públicas relevantes, reduzindo a dependência de um único
cron para a virada de status.

Script opcional dedicado:

`cron/processar-agendamentos.php`

## 29. Funil de conversão

Nova área:

`Admin > Funil`

URL:

`/admin/marketing/funil.php`

O relatório compara:

- visualizações;
- início do Checkout;
- cobranças criadas;
- pagamentos confirmados;
- taxa de conversão;
- valor recebido.

Há visão por Oferta/Palpite e também por origem/canal.

Visualizações e inícios do Checkout são deduplicados por sessão e dia.
O identificador armazenado no funil é um hash; o relatório não precisa
armazenar IP em texto aberto.

## 30. Política automática de retenção LGPD

Nova área:

`Admin > Privacidade / LGPD > Retenção LGPD`

URL:

`/admin/privacidade/retencao.php`

O administrador define:

- se a rotina automática fica ativa;
- quantos meses sem movimentação devem transcorrer antes da anonimização.

Antes de executar, a tela informa quantos cadastros estão aptos.

A rotina não anonimiza contribuintes com recorrência ativa/criando/em
atenção. Para os registros elegíveis, remove mapeamentos de cliente dos
gateways e substitui os dados pessoais por identificadores anônimos,
preservando os registros financeiros e estatísticos.

O prazo de retenção não é definido automaticamente pelo Checkout. A
organização deve configurar o prazo adequado às suas obrigações
administrativas, contábeis e jurídicas.

## Rotinas automáticas recomendadas

A v2.2.0 adiciona:

`cron/manutencao.php`

Essa rotina central:

- sincroniza publicações agendadas;
- reprocessa webhooks pendentes do Asaas;
- reprocessa webhooks pendentes do PagBank;
- verifica alertas;
- executa retenção LGPD quando habilitada;
- registra o heartbeat da manutenção.

O cron de e-mails existente:

`cron/processar-emails.php`

continua responsável pela fila de e-mail e agora também registra heartbeat.

Uma configuração prática no painel da hospedagem é executar
`processar-emails.php` frequentemente e `manutencao.php` periodicamente.
O agendamento exato deve ser configurado no cron da hospedagem de acordo
com a frequência desejada.

## Banco de dados

Esta versão altera a estrutura do banco.

Para atualizar uma instalação v2.1.6 existente, faça backup e execute:

`database/migrations/20260912_funcoes_21_a_30_v2.2.0.sql`

Depois substitua os arquivos pelo patch v2.2.0.

Para uma instalação nova utilize somente:

`database/schema.sql`

Não execute migrations antigas sobre um banco recém-criado a partir do
schema da v2.2.0.

## Privacidade e pagamento

As taxas específicas dos gateways continuam restritas ao administrativo.

Dados de cartão, CVV e validade não são persistidos pelo Checkout. O fluxo
de recuperação de recorrência envia esses dados diretamente ao serviço
Asaas durante a requisição e mantém somente os identificadores da assinatura
e os dados financeiros necessários ao controle.


# Checkout v2.2.1 — Bloqueio total de indexação

A v2.2.1 configura o domínio inteiro para não ser indexado por mecanismos
de busca.

## Camadas aplicadas

### robots.txt

Foi criado:

`/robots.txt`

com:

`User-agent: *`
`Disallow: /`

Isso solicita a todos os robôs compatíveis com o padrão robots.txt que não
rastreiem nenhuma URL do Checkout.

### X-Robots-Tag no PHP

O `bootstrap.php` envia em todas as requisições PHP:

`X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex`

Isso abrange páginas públicas, Minha Conta, Admin, APIs, webhooks e demais
endpoints PHP que carregam o bootstrap.

### X-Robots-Tag no Apache

O `.htaccess` também envia o mesmo cabeçalho por `mod_headers`.

Essa camada amplia a proteção para arquivos estáticos, imagens, PDFs e
outras respostas servidas diretamente pelo Apache quando o módulo estiver
disponível.

### Meta robots

Os layouts que utilizam `SiteSettings::renderFavicon()` também recebem:

`<meta name="robots" content="noindex,nofollow,noarchive,nosnippet,noimageindex">`

e a diretiva equivalente para o Googlebot.

## Banco de dados

A v2.2.1 não altera o banco de dados.

Para atualizar da v2.2.0 basta aplicar o patch de arquivos.

## Observação sobre URLs já indexadas

O bloqueio impede novas indexações e solicita a remoção quando o buscador
consegue consultar as diretivas. Uma URL que já apareça em um índice externo
pode levar algum tempo para desaparecer, conforme o ciclo do próprio
mecanismo de busca.
