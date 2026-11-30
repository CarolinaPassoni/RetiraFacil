-- ============================================================================
-- RETIRAFÁCIL SAAS - BANCO DE DADOS MYSQL (HOSTGATOR / PHPMYADMIN)
-- ============================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `rf_admin` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(120) NOT NULL,
  `email` VARCHAR(180) NOT NULL UNIQUE,
  `senha_hash` VARCHAR(255) NOT NULL,
  `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rf_empresas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(180) NOT NULL,
  `responsavel` VARCHAR(150) DEFAULT NULL,
  `whatsapp` VARCHAR(40) DEFAULT NULL,
  `documento_endereco` VARCHAR(255) DEFAULT NULL,
  `logo_url` LONGTEXT DEFAULT NULL,
  `email_login` VARCHAR(180) NOT NULL UNIQUE,
  `senha_hash` VARCHAR(255) NOT NULL,
  `senha_visivel` VARCHAR(100) DEFAULT NULL,
  `ativo` TINYINT(1) DEFAULT 1,
  `valor_pago` DECIMAL(10,2) DEFAULT 15.00,
  `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `rf_comprovantes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `empresa_id` INT NOT NULL,
  `codigo` VARCHAR(20) NOT NULL,
  `tipo` ENUM('ENTREGA', 'RETIRADA') NOT NULL DEFAULT 'ENTREGA',
  `cliente_nome` VARCHAR(180) NOT NULL,
  `cliente_contato` VARCHAR(120) DEFAULT NULL,
  `item_nome` VARCHAR(255) NOT NULL,
  `valor_status` VARCHAR(120) DEFAULT NULL,
  `observacoes` TEXT DEFAULT NULL,
  `assinatura_base64` LONGTEXT DEFAULT NULL,
  `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_emp_comp` (`empresa_id`, `id`),
  CONSTRAINT `fk_comp_emp` FOREIGN KEY (`empresa_id`) REFERENCES `rf_empresas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
