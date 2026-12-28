-- Checkout IECLB Parobé v2.2.6
-- Migração opcional para instalações em que o usuário do PHP não pode usar ALTER.
-- NULL mantém o comportamento anterior até o administrador salvar o primeiro mínimo.
SET @sql_minimo_ofertas = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE configuracoes_site ADD COLUMN valor_minimo_ofertas DECIMAL(10,2) NULL DEFAULT NULL',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'configuracoes_site'
      AND COLUMN_NAME = 'valor_minimo_ofertas'
);
PREPARE stmt_minimo_ofertas FROM @sql_minimo_ofertas;
EXECUTE stmt_minimo_ofertas;
DEALLOCATE PREPARE stmt_minimo_ofertas;
