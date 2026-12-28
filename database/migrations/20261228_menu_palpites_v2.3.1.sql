-- Checkout IECLB Parobé v2.3.1
-- Migração opcional se a conta do PHP não tiver permissão para alterar a tabela.
-- Executar novamente preserva a escolha já salva.
SET @menu_palpites_sql = (
    SELECT IF(
        COUNT(*) = 0,
        'ALTER TABLE configuracoes_site ADD COLUMN exibir_palpites_menu TINYINT(1) NOT NULL DEFAULT 0',
        'SELECT 1'
    )
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'configuracoes_site'
      AND COLUMN_NAME = 'exibir_palpites_menu'
);
PREPARE stmt_menu_palpites FROM @menu_palpites_sql;
EXECUTE stmt_menu_palpites;
DEALLOCATE PREPARE stmt_menu_palpites;
