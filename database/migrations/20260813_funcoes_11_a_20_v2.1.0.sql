-- ============================================================
-- CHECKOUT IECLB PAROBÉ
-- v2.1.0 - Funções 11 a 20
-- ============================================================

SET NAMES utf8mb4;

-- 11/12 - Modelos e lembretes de e-mail
SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE configuracoes_email
         ADD COLUMN lembrete_pendente_ativo TINYINT(1) NOT NULL DEFAULT 1
         AFTER rastrear_abertura",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='configuracoes_email'
      AND COLUMN_NAME='lembrete_pendente_ativo'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE configuracoes_email
         ADD COLUMN lembrete_pendente_horas SMALLINT UNSIGNED NOT NULL DEFAULT 12
         AFTER lembrete_pendente_ativo",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='configuracoes_email'
      AND COLUMN_NAME='lembrete_pendente_horas'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE configuracoes_email
         ADD COLUMN lembrete_boleto_ativo TINYINT(1) NOT NULL DEFAULT 1
         AFTER lembrete_pendente_horas",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='configuracoes_email'
      AND COLUMN_NAME='lembrete_boleto_ativo'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE configuracoes_email
         ADD COLUMN lembrete_boleto_horas SMALLINT UNSIGNED NOT NULL DEFAULT 24
         AFTER lembrete_boleto_ativo",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='configuracoes_email'
      AND COLUMN_NAME='lembrete_boleto_horas'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS email_modelos (
    idModelo INT UNSIGNED NOT NULL AUTO_INCREMENT,
    chave VARCHAR(60) NOT NULL,
    nome VARCHAR(120) NOT NULL,
    assunto VARCHAR(220) NOT NULL,
    corpoHtml LONGTEXT NOT NULL,
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY(idModelo),
    UNIQUE KEY uq_email_modelo_chave(chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13 - Carrinho e rateio do pagamento
CREATE TABLE IF NOT EXISTS pagamentos_rateios (
    idRateio BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idPagamento BIGINT UNSIGNED NOT NULL,
    idOferta INT UNSIGNED NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    anonimo TINYINT(1) NOT NULL DEFAULT 0,
    origem VARCHAR(80) NULL,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(idRateio),
    UNIQUE KEY uq_pag_rateio_oferta(idPagamento,idOferta),
    KEY idx_rateio_oferta(idOferta),
    CONSTRAINT fk_rateio_pagamento FOREIGN KEY(idPagamento)
      REFERENCES pagamentos(idPagamento)
      ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_rateio_oferta FOREIGN KEY(idOferta)
      REFERENCES ofertas(idOferta)
      ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15 - LGPD / privacidade
SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE configuracoes_site
         ADD COLUMN politica_privacidade LONGTEXT NULL
         AFTER transparencia_tipo",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='configuracoes_site'
      AND COLUMN_NAME='politica_privacidade'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE configuracoes_site
         ADD COLUMN politica_versao VARCHAR(30) NOT NULL DEFAULT '1.0'
         AFTER politica_privacidade",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='configuracoes_site'
      AND COLUMN_NAME='politica_versao'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE configuracoes_site
         ADD COLUMN exigir_aceite_privacidade TINYINT(1) NOT NULL DEFAULT 1
         AFTER politica_versao",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='configuracoes_site'
      AND COLUMN_NAME='exigir_aceite_privacidade'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE pagamentos
         ADD COLUMN lgpd_aceite_em DATETIME NULL
         AFTER origem",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='pagamentos'
      AND COLUMN_NAME='lgpd_aceite_em'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE pagamentos
         ADD COLUMN lgpd_versao VARCHAR(30) NULL
         AFTER lgpd_aceite_em",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='pagamentos'
      AND COLUMN_NAME='lgpd_versao'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;


SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE ofertas_recorrencias
         ADD COLUMN lgpd_aceite_em DATETIME NULL
         AFTER proximoVencimento",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas_recorrencias'
      AND COLUMN_NAME='lgpd_aceite_em'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE ofertas_recorrencias
         ADD COLUMN lgpd_versao VARCHAR(30) NULL
         AFTER lgpd_aceite_em",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas_recorrencias'
      AND COLUMN_NAME='lgpd_versao'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 16/18 - Segurança e perfis administrativos
SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE administradores
         ADD COLUMN perfil VARCHAR(30) NOT NULL DEFAULT 'Administrador'
         AFTER senha",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='administradores'
      AND COLUMN_NAME='perfil'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE administradores
         ADD COLUMN dois_fatores_ativo TINYINT(1) NOT NULL DEFAULT 0
         AFTER perfil",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='administradores'
      AND COLUMN_NAME='dois_fatores_ativo'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE administradores
         ADD COLUMN falhas_login TINYINT UNSIGNED NOT NULL DEFAULT 0
         AFTER ativo",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='administradores'
      AND COLUMN_NAME='falhas_login'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE administradores
         ADD COLUMN bloqueado_ate DATETIME NULL
         AFTER falhas_login",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='administradores'
      AND COLUMN_NAME='bloqueado_ate'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS configuracoes_seguranca (
    idConfiguracao TINYINT UNSIGNED NOT NULL DEFAULT 1,
    max_falhas_login TINYINT UNSIGNED NOT NULL DEFAULT 5,
    bloqueio_minutos SMALLINT UNSIGNED NOT NULL DEFAULT 15,
    sessao_horas SMALLINT UNSIGNED NOT NULL DEFAULT 12,
    dois_fatores_obrigatorio_admin TINYINT(1) NOT NULL DEFAULT 0,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY(idConfiguracao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO configuracoes_seguranca (
    idConfiguracao,max_falhas_login,bloqueio_minutos,
    sessao_horas,dois_fatores_obrigatorio_admin
) VALUES (1,5,15,12,0);

CREATE TABLE IF NOT EXISTS admin_sessoes (
    idSessao BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAdministrador INT UNSIGNED NOT NULL,
    token CHAR(64) NOT NULL,
    ip VARCHAR(45) NULL,
    user_agent VARCHAR(300) NULL,
    ultimoUsoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expiraEm DATETIME NOT NULL,
    encerradaEm DATETIME NULL,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(idSessao),
    UNIQUE KEY uq_admin_sessao_token(token),
    KEY idx_admin_sessoes_admin(idAdministrador,encerradaEm,expiraEm),
    CONSTRAINT fk_admin_sessao_admin FOREIGN KEY(idAdministrador)
      REFERENCES administradores(idAdministrador)
      ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_login_historico (
    idLogin BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAdministrador INT UNSIGNED NULL,
    email VARCHAR(180) NOT NULL,
    sucesso TINYINT(1) NOT NULL DEFAULT 0,
    motivo VARCHAR(120) NULL,
    ip VARCHAR(45) NULL,
    user_agent VARCHAR(300) NULL,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(idLogin),
    KEY idx_admin_login_admin(idAdministrador,criadoEm),
    KEY idx_admin_login_email(email,criadoEm),
    CONSTRAINT fk_admin_login_admin FOREIGN KEY(idAdministrador)
      REFERENCES administradores(idAdministrador)
      ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17 - Auditoria
CREATE TABLE IF NOT EXISTS admin_auditoria (
    idLog BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAdministrador INT UNSIGNED NULL,
    acao VARCHAR(80) NOT NULL,
    entidade VARCHAR(80) NULL,
    idEntidade VARCHAR(80) NULL,
    descricao VARCHAR(600) NULL,
    dados LONGTEXT NULL,
    ip VARCHAR(45) NULL,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(idLog),
    KEY idx_auditoria_admin(idAdministrador,criadoEm),
    KEY idx_auditoria_entidade(entidade,idEntidade,criadoEm),
    KEY idx_auditoria_acao(acao,criadoEm),
    CONSTRAINT fk_auditoria_admin FOREIGN KEY(idAdministrador)
      REFERENCES administradores(idAdministrador)
      ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19 - WhatsApp pós-pagamento
SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE configuracoes_site
         ADD COLUMN whatsapp_ativo TINYINT(1) NOT NULL DEFAULT 0
         AFTER exigir_aceite_privacidade",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='configuracoes_site'
      AND COLUMN_NAME='whatsapp_ativo'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE configuracoes_site
         ADD COLUMN whatsapp_numero VARCHAR(25) NULL
         AFTER whatsapp_ativo",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='configuracoes_site'
      AND COLUMN_NAME='whatsapp_numero'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE configuracoes_site
         ADD COLUMN whatsapp_mensagem VARCHAR(600) NULL
         AFTER whatsapp_numero",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='configuracoes_site'
      AND COLUMN_NAME='whatsapp_mensagem'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 20 - Prestação de contas pública por Oferta
SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE ofertas
         ADD COLUMN prestacao_publica TINYINT(1) NOT NULL DEFAULT 0
         AFTER meta_publica",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas'
      AND COLUMN_NAME='prestacao_publica'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE ofertas
         ADD COLUMN prestacao_titulo VARCHAR(180) NULL
         AFTER prestacao_publica",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas'
      AND COLUMN_NAME='prestacao_titulo'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE ofertas
         ADD COLUMN prestacao_texto LONGTEXT NULL
         AFTER prestacao_titulo",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas'
      AND COLUMN_NAME='prestacao_texto'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE ofertas
         ADD COLUMN prestacao_valor DECIMAL(12,2) NULL
         AFTER prestacao_texto",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas'
      AND COLUMN_NAME='prestacao_valor'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*)=0,
        "ALTER TABLE ofertas
         ADD COLUMN prestacao_publicada_em DATETIME NULL
         AFTER prestacao_valor",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas'
      AND COLUMN_NAME='prestacao_publicada_em'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
