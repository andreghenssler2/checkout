-- ============================================================
-- CHECKOUT IECLB PAROBÉ
-- v2.1.2 - Recuperação de senha administrativa
-- ============================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS admin_recuperacao_senha (
    idRecuperacao BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    idAdministrador INT UNSIGNED NOT NULL,
    tokenHash CHAR(64) NOT NULL,
    expiraEm DATETIME NOT NULL,
    usadoEm DATETIME NULL,
    solicitadoIp VARCHAR(45) NULL,
    criadoEm DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(idRecuperacao),
    UNIQUE KEY uq_admin_recuperacao_token(tokenHash),
    KEY idx_admin_recuperacao_admin(
        idAdministrador,
        usadoEm,
        expiraEm
    ),
    KEY idx_admin_recuperacao_expira(expiraEm),
    CONSTRAINT fk_admin_recuperacao_admin
      FOREIGN KEY(idAdministrador)
      REFERENCES administradores(idAdministrador)
      ON DELETE CASCADE
      ON UPDATE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;
