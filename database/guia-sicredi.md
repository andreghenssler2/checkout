# Checkout IECLB Parobé • Sicredi

**Versão 2.4.0-rc1 para homologação sobre a 2.3.3**  
28 de dezembro de 2026

O pacote é incremental. Pode ser aplicado com ou sem a tela de diagnóstico anterior do Sicredi. A instalação não troca os provedores ativos. Testes locais usaram dados fictícios e respostas simuladas. A cooperativa ainda precisa validar as operações. Não houve publicação no servidor.

## O que pedir à cooperativa

> Olá! Queremos integrar o checkout da IECLB Parobé ao Sicredi. Poderiam confirmar quais serviços estão liberados e qual é o processo de homologação de cada um?
>
> - Pix Automático para recebimento mensal, com autorização por QR Code sem cobrança imediata (jornada 2), geração de cobranças recorrentes, consulta de Pix recebidos e cancelamento.
> - Cobrança por boleto híbrido com Pix, incluindo espécie de documento adequada à oferta, emissão, PDF e consulta de liquidações.
> - Consulta de saldo e extrato da conta corrente. Precisamos do manual ou OpenAPI com endereços, escopos, cabeçalhos, datas, paginação e exemplos anonimizados. Quais identificadores aparecem no crédito de um boleto híbrido ou de um Pix Automático? O crédito é individual ou agrupado? Como as tarifas aparecem?
> - E-commerce para crédito e débito on-line. Qual solução foi liberada e quem é a adquirente? Precisamos do manual, ambiente de testes, fluxo de autenticação, tokenização ou página hospedada, retorno de pagamento, notificações e estornos.
>
> Por favor, orientem como acessar os ambientes e obter as credenciais diretamente pelo canal seguro do Sicredi.

Envie para análise somente manuais ou exemplos sem dados de conta, pessoas, chaves ou cabeçalhos de autenticação. Guarde senhas, certificados e chaves no servidor privado.

## Situação dos recursos

| Recurso | Funcionamento desta versão |
|---|---|
| Pix Automático | Autoriza um valor mensal pelo aplicativo do banco. Sem débito imediato. O sistema consulta a autorização, cria cada cobrança e confere a liquidação. |
| Boleto híbrido | Uma cobrança por oferta avulsa. Linha digitável, PDF e Pix quando o banco devolver QR válido. Se o Pix faltar, aparece um alerta ao administrador. |
| Saldo e extrato | Consultas GET configuráveis, ainda dependentes do formato contratado. Disponíveis em Financeiro → Conta Sicredi para Administrador e Financeiro. |
| Conciliação automática | Usa o extrato para conferir pagamentos Sicredi confirmados. O cron deve ser configurado. A página Conciliação continua disponível para conferência manual. |
| Cartões Sicredi | Crédito e débito ficam pendentes. Não há captura, autorização ou cobrança de cartão pelo Sicredi. Os provedores anteriores continuam com a configuração existente. |

O Pix avulso, os palpites e a mensalidade por cartão seguem os fluxos atuais. A rotina não inicia transferências, não faz estornos automáticos nem concilia depósitos agrupados, Asaas ou PagBank. Não há webhook Sicredi nesta versão. A atualização é feita por consultas periódicas.

## Instalação

1. Faça uma cópia da pasta do checkout e um backup do banco. Compare as personalizações da instalação com os arquivos do pacote, especialmente as rotinas de recorrência, recuperação de cartão e detecção de pagamentos repetidos.
2. Use primeiro uma cópia isolada para homologação. A estrutura de referência é o checkout 2.3.3 com PHP 8.2 ou 8.3, PDO MySQL, cURL HTTPS, OpenSSL, mbstring, banco MySQL ou MariaDB com InnoDB e a mesma `APP_KEY` já usada para os provedores. Preserve a chave existente.
3. No phpMyAdmin, selecione o banco correto e importe `database/migrations/20261228_sicredi_v2.4.0.sql`. São criadas as tabelas `sicredi_modulos`, `sicredi_operacoes` e `sicredi_creditos`. O script pode ser executado de novo sem apagar os registros.
4. Extraia o ZIP na raiz do checkout mantendo a estrutura de pastas, junto de `bootstrap.php`. O pacote não inclui o arquivo de conexão, dados de produção, certificados ou uploads. Confira se as proteções já existentes das pastas config e database continuam ativas.
5. Copie `config/sicredi.exemplo.json` para **fora das pastas públicas** com o nome `sicredi-checkout.json`. Por padrão, ele fica um nível acima da raiz do checkout. Na estrutura informada, use `/home1/ieclbp28/sicredi-checkout.json` se essa pasta for privada. A variável de ambiente `SICREDI_CONFIG` permite escolher outro caminho absoluto. O PHP do site e o do cron precisam ler o mesmo arquivo. Use permissão 600 para o arquivo e a chave quando o PHP rodar sob o proprietário. Não edite o modelo público com valores reais.
6. Acesse **Provedores → Sicredi** como Administrador. Revise o diagnóstico, a migração e a leitura do arquivo. Configure apenas os serviços contratados. A tela informa pendências sem revelar as credenciais.

### Homologação

- Deixe `ambiente` como `homologacao` e `liberar_producao` como `false`. Por padrão, apenas o teste de autenticação é permitido. Esse teste valida a obtenção do token, sem emitir cobranças ou consultar o saldo.
- Para exercitar os fluxos, use uma instalação local com `APP_URL` apontando para localhost ou 127.0.0.1, um banco de teste separado, sem dados reais, e o nome exato desse banco em `banco_teste_local`. Configure apenas credenciais, certificados e URLs de homologação. Desative o envio de e-mails reais e outras integrações externas na cópia.
- Teste a autenticação de cada serviço e selecione **Ativar no teste local**. O boleto usa o caminho de sandbox do Sicredi. Para Pix e conta, confirme com o banco os endereços de homologação. O domínio público não habilita estes fluxos locais.

### Campos do arquivo privado

| Seção | Preenchimento |
|---|---|
| Geral | O campo opcional `aviso_recebedor` personaliza o aviso do Sicredi no checkout, no pagamento e no comprovante quando a transparência estiver ativa. Em branco, mantém o texto anterior sobre o intermediário. Confirme o titular e o repasse antes de ativar. |
| `boleto` | Informe cooperativa com 4 dígitos, posto com 2 e beneficiário com 5, sempre como texto mantendo zeros. Preencha `api_key`, `codigo_acesso` e a `especie_documento` do convênio híbrido. A API de cobrança usa autenticação própria. |
| `automatico` | Preencha cliente, segredo, caminhos absolutos para certificado e chave privada PEM, senha se houver, agência e conta corrente. O convênio é opcional conforme contrato. Confirme os escopos do exemplo e a origem HTTPS em `base_homologacao`, sem o caminho da API. |
| `saldo` e `extrato` | Cada seção aceita cliente, segredo, certificado e chave PEM, senha opcional, `url_token`, `escopo`, `url` e `cabecalhos` adicionais. O adaptador usa OAuth2 Client Credentials com Basic, certificado de cliente e GET com Bearer em subdomínio HTTPS do Sicredi. Não invente endereços nem cabeçalhos. Outros formatos exigem ajuste de código antes de ativar. |

## Como mapear as consultas

Os nomes em `campos` representam caminhos no JSON retornado pelo banco. Separe os níveis com ponto. Por exemplo, se o contrato trouxer o saldo em um campo chamado `disponivel` dentro de `dados`, o caminho será `dados.disponivel`. É um exemplo de sintaxe. Use o caminho indicado no manual da conta.

- Em saldo, use o campo `disponivel` para o saldo a exibir. Confira se o valor inclui ou exclui limites de crédito.
- Em extrato, a URL inclui os marcadores `{inicio}` e `{fim}`. Para paginação numérica, inclua `{pagina}`, informe `pagina_inicial` e configure `campos.mais` com o indicador booleano de próxima página. O limite é de 50 páginas por consulta.
- Defina `formato_data` e, se a resposta usar outro formato, `formato_retorno`. As opções são `Y-m-d`, `d/m/Y`, `d-m-Y`, `Ymd` e `dmY`. O período máximo é de 31 dias.
- `lista` aponta para a lista de movimentos, ou `$` se a raiz for uma lista. Os demais caminhos partem de cada item. Mapeie `id` estável e único, `data`, `valor` em reais, `natureza` e, se disponível, `descricao`. Use `valor_credito` com o indicador exato do contrato, como texto.
- Mapeie `txid`, `e2e` ou `nosso_numero` somente se forem fornecidos em campos próprios. Sem um identificador correspondente, o movimento continua disponível para consulta e fica sem conciliação automática. Valores devem estar em reais com até duas casas, ponto decimal e sem separador de milhares. Créditos precisam de valor positivo. Use a mesma conta recebedora das cobranças.

## Ativação e operação

Após homologar, configure o arquivo privado de produção com os valores reais, `ambiente` em `producao`, `banco_teste_local` vazio e `liberar_producao` em `true`. Só execute estes passos depois de validar as operações e o beneficiário. Em **Provedores → Sicredi**, teste a autenticação novamente e ative cada módulo desejado. Mudança de ambiente, certificado ou credenciais exige novo teste e ativação da configuração alterada.

- Para boletos, escolha **Provedores → Formas de pagamento → Boleto → Sicredi** e salve. A oferta deve permitir boleto. Para desativar, primeiro mude o seletor de boleto para outro provedor disponível.
- Para Pix Automático, habilite **Pix** e **Permitir contribuição mensal recorrente** na oferta. O primeiro vencimento previsto fica sete dias à frente. Se cair nos dias 29 a 31, passa ao dia 1º do mês seguinte. Esse critério evita datas inexistentes nos meses curtos. O prazo da oferta deve comportar a primeira cobrança. O doador autoriza o valor no aplicativo do banco.
- O cron só cria uma cobrança de cada competência entre dois e sete dias antes do vencimento, depois de confirmar a autorização. A aprovação tardia não gera parcelas retroativas. O sistema evita reenvio após resposta incerta. Consulte as pendências em **Provedores → Sicredi** e confira o identificador no banco antes de repetir qualquer operação.
- O doador pode consultar ou cancelar a autorização em **Minha conta**. O administrador acompanha em **Financeiro → Recorrentes**. Confirme no banco o resultado do cancelamento e eventuais débitos já agendados, especialmente perto do vencimento.

### Agendamento no cPanel

Em **Trabalhos Cron**, configure uma execução a cada cinco minutos. Confirme o caminho do PHP 8.3 na hospedagem. Se o cPanel separar os campos de horário, coloque `*/5` em minuto, `*` nos demais e copie apenas a parte a partir de `/usr/local/bin` para o comando.

```sh
*/5 * * * * /usr/local/bin/ea-php83 /home1/ieclbp28/checkout/cron/sicredi.php
```

A rotina consulta liquidações de boletos de ontem e hoje, processa até 60 autorizações e 60 cobranças Pix por execução e concilia os cinco últimos dias do extrato. A tela **Financeiro → Conta Sicredi** mostra a última execução quando o monitoramento do checkout estiver instalado. O agendamento precisa ser criado no servidor.

Para recuperar um dia específico de boletos e extrato após uma interrupção, ajuste a data e execute no terminal da instalação correspondente.

```sh
/usr/local/bin/ea-php83 /home1/ieclbp28/checkout/cron/sicredi.php --data=2026-12-28
```

A baixa depende da confirmação do provedor. A conciliação exige um crédito individual, um identificador inequívoco, um pagamento já marcado como pago, a mesma referência, valor líquido esperado e data de crédito entre o dia do pagamento e dez dias depois. Não há correspondência só por nome, data ou valor. Um registro manual existente é preservado. Divergências, tarifas diferentes, estornos, lote agregado ou falta de referência exigem conferência manual.

## Conferência antes de usar dinheiro real

- Testar token, permissões, certificado, expiração, renovação e recusa com credenciais incorretas no ambiente autorizado pelo Sicredi.
- Gerar um boleto de teste, conferir beneficiário, valor, prazo, PDF, linha e QR. Validar separadamente as liquidações por Pix e por código de barras em títulos de teste diferentes.
- Confirmar autorização Pix, cancelamento, rejeição, datas, cobrança de uma competência e consulta de recebimento. Conferir o comprovante e o aviso de transparência.
- Comparar saldo e extrato com o banco. Validar paginação, zeros iniciais, créditos, débitos, tarifas e retornos ambíguos. Executar duas vezes o mesmo período e confirmar a ausência de duplicidade.
- Conferir Asaas, PagBank, valores mínimos, termos, menus e permissões. Confirmar a execução do cron e o recebimento das notificações.

Os testes locais utilizaram PHP 8.2 e 8.3 em ambiente WebAssembly, SQLite com adaptação das consultas de teste e respostas bancárias simuladas. Não validam a rede da hospedagem, o SQL em MySQL ou MariaDB real, a entrega de e-mails, o agendamento do cPanel, autenticação real nem os produtos efetivamente contratados.

## Reversão

Antes de desligar a integração, volte o boleto ao provedor anterior e desative novas adesões. Desativar o módulo não cancela autorizações já dadas no banco. Confira no Sicredi as operações em aberto, inclusive as agendadas. Mantenha as credenciais e o monitoramento enquanto houver recebimentos a verificar. Preserve os registros financeiros. Restaure os arquivos do backup somente após tratar as pendências.

## Documentação de referência

- [Catálogo e segurança das APIs Sicredi](https://developers.sicredi.com.br/public/docs/general-information)
- [Portal do Desenvolvedor](https://developer.sicredi.com.br/pt)
- [Guia técnico da API Pix Sicredi](https://www.sicredi.com.br/media/produtos/filer_public/2026/01/13/guia_tecnico_integracoes_apipix.pdf)
- [API Pix do Banco Central](https://bacen.github.io/pix-api/)
- [Emissão de boleto híbrido](https://developers.sicredi.com.br/public/reference/cadastrarboleto)
- [Consulta de liquidações por dia](https://developers.sicredi.com.br/public/reference/consultarliquidadospordia)
- [E-commerce Sicredi](https://www.sicredi.com.br/site/maquina-de-cartoes/e-commerce/)

