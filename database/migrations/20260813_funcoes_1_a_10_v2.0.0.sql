-- ============================================================
-- CHECKOUT IECLB PAROBÉ
-- v2.0.0 - Funções 1 a 10
-- ============================================================
-- 1. Área do contribuinte
-- 2. Oferta recorrente mensal (Asaas/cartão)
-- 3. Parcelamento no cartão
-- 4. Estorno/reembolso pelo Admin
-- 5. Dashboard financeiro ampliado
-- 6. Conciliação financeira
-- 7. Meta de arrecadação
-- 8. Oferta anônima
-- 9. Origem da contribuição
-- 10. QR Code automático
-- ============================================================

SET NAMES utf8mb4;

-- -----------------------------
-- Oferta
-- -----------------------------
SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE ofertas
         ADD COLUMN meta_arrecadacao DECIMAL(12,2) NULL
         AFTER valor_minimo",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas'
      AND COLUMN_NAME='meta_arrecadacao'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE ofertas
         ADD COLUMN meta_publica TINYINT(1)
         NOT NULL DEFAULT 0
         AFTER meta_arrecadacao",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas'
      AND COLUMN_NAME='meta_publica'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE ofertas
         ADD COLUMN permitir_anonimo TINYINT(1)
         NOT NULL DEFAULT 0
         AFTER permitir_valor_livre",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas'
      AND COLUMN_NAME='permitir_anonimo'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE ofertas
         ADD COLUMN recorrencia_ativa TINYINT(1)
         NOT NULL DEFAULT 0
         AFTER permitir_anonimo",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas'
      AND COLUMN_NAME='recorrencia_ativa'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE ofertas
         ADD COLUMN parcelas_maximas TINYINT UNSIGNED
         NOT NULL DEFAULT 1
         AFTER recorrencia_ativa",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='ofertas'
      AND COLUMN_NAME='parcelas_maximas'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------
-- Palpite: parcelamento
-- -----------------------------
SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE palpites_eventos
         ADD COLUMN parcelas_maximas TINYINT UNSIGNED
         NOT NULL DEFAULT 1
         AFTER cartao_ativo",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='palpites_eventos'
      AND COLUMN_NAME='parcelas_maximas'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------
-- Área do contribuinte
-- -----------------------------
CREATE TABLE IF NOT EXISTS doador_acessos (
    idAcesso BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idDoador BIGINT UNSIGNED NOT NULL,
    email VARCHAR(180) NOT NULL,
    codigo_hash VARCHAR(255) NOT NULL,
    expiraEm DATETIME NOT NULL,
    tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    usadoEm DATETIME NULL,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(idAcesso),
    KEY idx_doador_acesso_email(email,expiraEm),
    KEY idx_doador_acesso_doador(idDoador),
    CONSTRAINT fk_doador_acesso_doador
      FOREIGN KEY(idDoador)
      REFERENCES doadores(idDoador)
      ON DELETE CASCADE
      ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- -----------------------------
-- Recorrências de ofertas
-- -----------------------------
CREATE TABLE IF NOT EXISTS ofertas_recorrencias (
    idRecorrencia BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idOferta INT UNSIGNED NOT NULL,
    idDoador BIGINT UNSIGNED NOT NULL,
    tokenPublico CHAR(48) NOT NULL,
    provedor VARCHAR(30) NOT NULL DEFAULT 'Asaas',
    provedorSubscriptionId VARCHAR(160) NULL,
    valor DECIMAL(10,2) NOT NULL,
    ciclo VARCHAR(30) NOT NULL DEFAULT 'MONTHLY',
    status VARCHAR(30) NOT NULL DEFAULT 'Ativa',
    proximoVencimento DATE NULL,
    canceladoEm DATETIME NULL,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY(idRecorrencia),
    UNIQUE KEY uq_recorrencia_token(tokenPublico),
    UNIQUE KEY uq_recorrencia_provider(provedor,provedorSubscriptionId),
    KEY idx_recorrencia_doador(idDoador,status),
    KEY idx_recorrencia_oferta(idOferta,status),
    CONSTRAINT fk_recorrencia_oferta
      FOREIGN KEY(idOferta)
      REFERENCES ofertas(idOferta)
      ON DELETE RESTRICT
      ON UPDATE CASCADE,
    CONSTRAINT fk_recorrencia_doador
      FOREIGN KEY(idDoador)
      REFERENCES doadores(idDoador)
      ON DELETE RESTRICT
      ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- -----------------------------
-- Pagamentos
-- -----------------------------
SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE pagamentos
         ADD COLUMN idRecorrencia BIGINT UNSIGNED NULL
         AFTER idPalpite",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='pagamentos'
      AND COLUMN_NAME='idRecorrencia'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE pagamentos
         ADD COLUMN parcelas TINYINT UNSIGNED
         NOT NULL DEFAULT 1
         AFTER valor",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='pagamentos'
      AND COLUMN_NAME='parcelas'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE pagamentos
         ADD COLUMN anonimo TINYINT(1)
         NOT NULL DEFAULT 0
         AFTER parcelas",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='pagamentos'
      AND COLUMN_NAME='anonimo'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE pagamentos
         ADD COLUMN origem VARCHAR(80) NULL
         AFTER anonimo",
        "SELECT 1"
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='pagamentos'
      AND COLUMN_NAME='origem'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE pagamentos
         ADD KEY idx_pag_recorrencia(idRecorrencia)",
        "SELECT 1"
    )
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='pagamentos'
      AND INDEX_NAME='idx_pag_recorrencia'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE pagamentos
         ADD KEY idx_pag_origem(origem,status,dataPagamento)",
        "SELECT 1"
    )
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA=DATABASE()
      AND TABLE_NAME='pagamentos'
      AND INDEX_NAME='idx_pag_origem'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql = (
    SELECT IF(
        COUNT(*) = 0,
        "ALTER TABLE pagamentos
         ADD CONSTRAINT fk_pag_recorrencia
         FOREIGN KEY(idRecorrencia)
         REFERENCES ofertas_recorrencias(idRecorrencia)
         ON DELETE SET NULL
         ON UPDATE CASCADE",
        "SELECT 1"
    )
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA=DATABASE()
      AND TABLE_NAME='pagamentos'
      AND CONSTRAINT_NAME='fk_pag_recorrencia'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------
-- Estornos
-- -----------------------------
CREATE TABLE IF NOT EXISTS pagamentos_estornos (
    idEstorno BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idPagamento BIGINT UNSIGNED NOT NULL,
    idAdministrador INT UNSIGNED NULL,
    provedor VARCHAR(30) NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    motivo VARCHAR(500) NOT NULL,
    status VARCHAR(40) NOT NULL DEFAULT 'Solicitado',
    provedorRefundId VARCHAR(180) NULL,
    linkReembolso VARCHAR(600) NULL,
    resposta LONGTEXT NULL,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY(idEstorno),
    KEY idx_estorno_pagamento(idPagamento,criadoEm),
    KEY idx_estorno_status(status),
    CONSTRAINT fk_estorno_pagamento
      FOREIGN KEY(idPagamento)
      REFERENCES pagamentos(idPagamento)
      ON DELETE RESTRICT
      ON UPDATE CASCADE,
    CONSTRAINT fk_estorno_admin
      FOREIGN KEY(idAdministrador)
      REFERENCES administradores(idAdministrador)
      ON DELETE SET NULL
      ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- -----------------------------
-- Conciliação financeira
-- -----------------------------
CREATE TABLE IF NOT EXISTS conciliacoes_financeiras (
    idConciliacao BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idPagamento BIGINT UNSIGNED NOT NULL,
    idAdministrador INT UNSIGNED NULL,
    valorEsperado DECIMAL(10,2) NULL,
    valorCreditado DECIMAL(10,2) NULL,
    diferenca DECIMAL(10,2) NULL,
    status ENUM('Pendente','Conferido','Divergente')
        NOT NULL DEFAULT 'Pendente',
    observacao VARCHAR(600) NULL,
    conferidoEm DATETIME NULL,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY(idConciliacao),
    UNIQUE KEY uq_conciliacao_pagamento(idPagamento),
    KEY idx_conciliacao_status(status,conferidoEm),
    CONSTRAINT fk_conciliacao_pagamento
      FOREIGN KEY(idPagamento)
      REFERENCES pagamentos(idPagamento)
      ON DELETE CASCADE
      ON UPDATE CASCADE,
    CONSTRAINT fk_conciliacao_admin
      FOREIGN KEY(idAdministrador)
      REFERENCES administradores(idAdministrador)
      ON DELETE SET NULL
      ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
