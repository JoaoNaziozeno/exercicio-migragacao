-- ############################################################
-- 
-- Autor: Samuel Pires
-- Contato: samuel.adiplix@gmail.com / (63) 99214-0309
-- Data Criação: 13/11/2025
-- Data Atualização: 13/11/2025
-- Explicação: Estrutura cirada com a finalidade de realizar estudos
-- em migração de base de dados. O script desenvolvido deve ser
-- capaz de conectar, tratar e inserir em um banco de dados destino.
--
-- DUMP DE ESTRUTURA + DADOS EXEMPLO
-- Pessoas, e-mails, telefones, endereços
-- ############################################################

-- ############################################################
-- CRIAÇÃO DO BANCO
-- ############################################################
DROP DATABASE IF EXISTS sistema_proprio;
CREATE DATABASE sistema_proprio
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE sistema_proprio;

-- ############################################################
-- TABELAS
-- ############################################################

-- Tabela principal: pessoa
DROP TABLE IF EXISTS pessoa;
CREATE TABLE pessoa (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome            VARCHAR(150)   NOT NULL,
  cpf_cnpj        CHAR(14)       NOT NULL,
  data_nascimento DATE           NOT NULL,
  created_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela: pessoa_email
DROP TABLE IF EXISTS pessoa_email;
CREATE TABLE pessoa_email (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email     VARCHAR(255) NOT NULL,
  id_pessoa INT UNSIGNED NOT NULL,
  created_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_pessoa_email_pessoa
    FOREIGN KEY (id_pessoa) REFERENCES pessoa(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela: pessoa_telefone
DROP TABLE IF EXISTS pessoa_telefone;
CREATE TABLE pessoa_telefone (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  telefone  VARCHAR(20)  NOT NULL,
  id_pessoa INT UNSIGNED NOT NULL,
  created_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_pessoa_telefone_pessoa
    FOREIGN KEY (id_pessoa) REFERENCES pessoa(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabela: pessoa_endereco
DROP TABLE IF EXISTS pessoa_endereco;
CREATE TABLE pessoa_endereco (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  descricao   VARCHAR(150) NOT NULL,
  logradouro  VARCHAR(150) NOT NULL,
  numero      VARCHAR(10)  NOT NULL,
  complemento VARCHAR(50)  NULL,
  bairro      VARCHAR(100) NOT NULL,
  cep         CHAR(8)      NOT NULL,
  cidade      VARCHAR(100) NOT NULL,
  estado      CHAR(2)      NOT NULL,
  id_pessoa   INT UNSIGNED NOT NULL,
  created_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_pessoa_endereco_pessoa
    FOREIGN KEY (id_pessoa) REFERENCES pessoa(id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ############################################################
-- PROCEDURE PARA POPULAR OS DADOS
-- 10 pessoas
-- 13 e-mails (11 “normais” + 2 extras aleatórios)
-- 15 telefones (12 “normais” + 3 extras aleatórios)
-- 18 endereços (14 “normais” + 4 extras aleatórios)
-- Todos SEMPRE com um id_pessoa válido
-- ############################################################

DROP PROCEDURE IF EXISTS popular_dados_pessoas;
DELIMITER $$

CREATE PROCEDURE popular_dados_pessoas()
BEGIN
  DECLARE i INT DEFAULT 1;
  DECLARE v_id_pessoa INT;
  DECLARE v_nome VARCHAR(200);

  -- 1) Inserir 10 pessoas com nome aleatório
  WHILE i <= 10 DO

    -- Gerando nome completo aleatório
    SET v_nome = CONCAT(
      -- primeiro nome
      ELT(FLOOR(1 + RAND() * 25),
        'Ana','Mariana','Paula','Fernanda','Letícia','Julia','Barbara',
        'Camila','Bruna','Alice','Rafaela','Larissa','Patrícia','Carolina',
        'Márcia','Gabriela','Renata','Luana','Aline','Natália','Amanda',
        'Cláudia','Vanessa','Viviane','Eliane'
      ),
      ' ',
      -- sobrenome 1
      ELT(FLOOR(1 + RAND() * 20),
        'Silva','Souza','Pereira','Oliveira','Lima','Ferreira','Gomes','Martins',
        'Barros','Almeida','Cardoso','Moura','Dias','Campos','Teixeira',
        'Figueiredo','Araujo','Macedo','Cavalcante','Monteiro'
      ),
      ' ',
      -- sobrenome 2
      ELT(FLOOR(1 + RAND() * 15),
        'Santos','Rodrigues','Mendes','Costa','Correia','Franco',
        'Peixoto','Antunes','Nogueira','Meireles','Vieira','Bastos',
        'Cruz','Mesquita','Ramos'
      )
    );

    INSERT INTO pessoa (nome, cpf_cnpj, data_nascimento)
    VALUES (
      v_nome,
      LPAD(FLOOR(RAND() * 100000000000000), 14, '0'),
      DATE_SUB(
        CURDATE(),
        INTERVAL FLOOR(RAND() * (365 * 40)) + (365 * 18) DAY
      )
    );

    SET i = i + 1;
  END WHILE;


  /********************
   * 2) E-MAILS (13)
   ********************/
  SET i = 1;
  WHILE i <= 13 DO
    SELECT id INTO v_id_pessoa
    FROM pessoa
    ORDER BY RAND()
    LIMIT 1;

    INSERT INTO pessoa_email (email, id_pessoa)
    VALUES (
      CONCAT('email', v_id_pessoa, '_', i, '@exemplo.com'),
      v_id_pessoa
    );

    SET i = i + 1;
  END WHILE;

  /********************
   * 3) TELEFONES (15)
   ********************/
  SET i = 1;
  WHILE i <= 15 DO
    SELECT id INTO v_id_pessoa
    FROM pessoa
    ORDER BY RAND()
    LIMIT 1;

    INSERT INTO pessoa_telefone (telefone, id_pessoa)
    VALUES (
      CONCAT('+55', LPAD(FLOOR(RAND() * 100000000000), 11, '0')),
      v_id_pessoa
    );

    SET i = i + 1;
  END WHILE;

  /********************
   * 4) ENDEREÇOS (18)
   ********************/
  SET i = 1;
  WHILE i <= 18 DO
    SELECT id INTO v_id_pessoa
    FROM pessoa
    ORDER BY RAND()
    LIMIT 1;

    INSERT INTO pessoa_endereco (
      descricao, logradouro, numero, complemento, bairro, cep, cidade, estado, id_pessoa
    ) VALUES (
      CONCAT('Endereço ', i),
      CONCAT('Rua ', FLOOR(RAND() * 200) + 1),
      CAST(FLOOR(RAND() * 9999) + 1 AS CHAR),
      CONCAT('Ap ', FLOOR(RAND() * 200) + 1),
      CONCAT('Bairro ', FLOOR(RAND() * 50) + 1),
      LPAD(FLOOR(RAND() * 100000000), 8, '0'),
      ELT(FLOOR(1 + RAND() * 6),
        'São Paulo','Rio de Janeiro','Belo Horizonte','Curitiba','Salvador','Recife'
      ),
      ELT(FLOOR(1 + RAND() * 6),
        'SP','RJ','MG','PR','BA','PE'
      ),
      v_id_pessoa
    );

    SET i = i + 1;
  END WHILE;

END$$

DELIMITER ;


-- ############################################################
-- EXECUTA A PROCEDURE PARA POPULAR OS DADOS
-- ############################################################
CALL popular_dados_pessoas();

-- Restaura verificação de FKs
SET FOREIGN_KEY_CHECKS = 1;

-- FIM DO DUMP