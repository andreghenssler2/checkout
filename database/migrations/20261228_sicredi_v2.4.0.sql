-- Checkout 2.4.0-rc1. Executar no banco do checkout. Sem troca de provedor.
CREATE TABLE IF NOT EXISTS sicredi_modulos (
 servico VARCHAR(16) NOT NULL PRIMARY KEY,
 configuracao CHAR(64) NOT NULL DEFAULT '',
 ativo TINYINT(1) NOT NULL DEFAULT 0,
 autenticadoEm DATETIME NULL,
 tokens TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO sicredi_modulos (servico) VALUES ('boleto'),('automatico'),('saldo'),('extrato');

CREATE TABLE IF NOT EXISTS sicredi_operacoes (
 tipo VARCHAR(12) NOT NULL,
 chave VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 idLocal BIGINT UNSIGNED NOT NULL,
 conta CHAR(64) NOT NULL,
 remoto VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 txid VARCHAR(35) CHARACTER SET ascii COLLATE ascii_bin NULL,
 e2e VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NULL,
 etapa VARCHAR(24) NOT NULL,
 vencimento DATE NULL,
 fimAutorizado DATE NULL,
 anonimo TINYINT(1) NOT NULL DEFAULT 0,
 codigoPix TEXT NULL,
 aviso VARCHAR(128) NULL,
 consultadoEm DATETIME NULL,
 criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (tipo,chave),
 UNIQUE KEY uq_sic_operacao_local(tipo,idLocal),
 UNIQUE KEY uq_sic_operacao_remota(tipo,conta,remoto),
 UNIQUE KEY uq_sic_e2e(e2e),
 KEY idx_sic_fila(tipo,etapa,consultadoEm)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS sicredi_creditos (
 movimento CHAR(64) NOT NULL PRIMARY KEY,
 idPagamento BIGINT UNSIGNED NOT NULL UNIQUE,
 registradoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
