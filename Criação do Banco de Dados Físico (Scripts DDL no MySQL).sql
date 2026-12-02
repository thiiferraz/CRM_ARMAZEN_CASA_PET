-- ============================================================
-- PROJETO: CRM & GESTÃO - ARMAZÉM CASA & PET
-- Autor: Thiago Ferraz de Jesus — COLTEC / UFMG
-- SGBD: MySQL 8.0+
-- ============================================================

DROP DATABASE IF EXISTS crm_armazem_casa_pet;

CREATE DATABASE crm_armazem_casa_pet
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_0900_ai_ci;

CREATE USER IF NOT EXISTS 'crm_app'@'localhost' IDENTIFIED BY 'crm123';
GRANT ALL PRIVILEGES ON crm_armazem_casa_pet.* TO 'crm_app'@'localhost';
FLUSH PRIVILEGES;

USE crm_armazem_casa_pet;

-- ============================================================
-- MÓDULO A — ATORES, ACESSOS (RBAC) E CLIENTES DO CRM
-- ============================================================

-- 1. Níveis de Acesso (RBAC da equipe interna)
CREATE TABLE nivel_acessos (
    id_nivel    INT UNSIGNED    AUTO_INCREMENT,
    nome_nivel  VARCHAR(50)     NOT NULL,
    descricao   VARCHAR(255)    NOT NULL,
    CONSTRAINT pk_nivel_acessos PRIMARY KEY (id_nivel),
    CONSTRAINT uq_nivel_nome    UNIQUE (nome_nivel)
) ENGINE = InnoDB;

-- 2. Usuários / Operadores do Sistema (Mapeia para Administrador.php)
CREATE TABLE usuarios (
    id_usuario  INT UNSIGNED    AUTO_INCREMENT,
    id_nivel    INT UNSIGNED    NOT NULL,
    nome        VARCHAR(100)    NOT NULL,
    email       VARCHAR(120)    NOT NULL,
    senha       VARCHAR(255)    NOT NULL,   -- Armazena hash (password_hash no PHP)
    telefone    VARCHAR(20)     NOT NULL,
    ativo       BOOLEAN         NOT NULL DEFAULT TRUE,
    CONSTRAINT pk_usuarios       PRIMARY KEY (id_usuario),
    CONSTRAINT uq_usuarios_email UNIQUE (email),
    CONSTRAINT fk_usuarios_nivel FOREIGN KEY (id_nivel)
        REFERENCES nivel_acessos (id_nivel)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE = InnoDB;

-- 3. Perfil Fiscal dos Compradores (PF / PJ)
CREATE TABLE perfil (
    id_perfil   INT UNSIGNED    AUTO_INCREMENT,
    tipo        VARCHAR(2)      NOT NULL,
    descricao   VARCHAR(100)    NOT NULL,
    CONSTRAINT pk_perfil      PRIMARY KEY (id_perfil),
    CONSTRAINT ck_perfil_tipo CHECK (tipo IN ('PF', 'PJ'))
) ENGINE = InnoDB;

-- 4. Clientes / Tutores (Mapeia para Cliente.php)
CREATE TABLE clientes (
    id_cliente      INT UNSIGNED    AUTO_INCREMENT,
    id_perfil       INT UNSIGNED    NOT NULL,
    nome            VARCHAR(100)    NOT NULL,
    cpf_cnpj        VARCHAR(18)     NOT NULL,
    email           VARCHAR(120)    NOT NULL,
    telefone        VARCHAR(20)     NOT NULL,
    endereco        VARCHAR(200),
    data_cadastro   DATE            NOT NULL DEFAULT (CURRENT_DATE),
    CONSTRAINT pk_clientes          PRIMARY KEY (id_cliente),
    CONSTRAINT uq_clientes_cpf_cnpj UNIQUE (cpf_cnpj),
    CONSTRAINT uq_clientes_email    UNIQUE (email),
    CONSTRAINT fk_clientes_perfil   FOREIGN KEY (id_perfil)
        REFERENCES perfil (id_perfil)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE = InnoDB;

-- ============================================================
-- MÓDULO B — PETS, FIDELIDADE E PREFERÊNCIAS DE MARKETING
-- ============================================================

-- 5. Pets (Ficha animal vinculada ao tutor)
CREATE TABLE pets (
    id_pet              INT UNSIGNED    AUTO_INCREMENT,
    id_cliente          INT UNSIGNED    NOT NULL,
    nome                VARCHAR(50)     NOT NULL,
    especie             VARCHAR(30)     NOT NULL,   -- 'Cão', 'Gato', 'Ave'
    raca                VARCHAR(50),
    porte               VARCHAR(20),                -- 'Pequeno', 'Médio', 'Grande'
    data_nascimento     DATE,
    saude_observacao    TEXT,
    CONSTRAINT pk_pets          PRIMARY KEY (id_pet),
    CONSTRAINT fk_pets_cliente  FOREIGN KEY (id_cliente)
        REFERENCES clientes (id_cliente)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE = InnoDB;

-- 6. Carteira de Pontos de Fidelidade (1:1 com clientes)
CREATE TABLE pontos_fidelidade (
    id_fidelidade   INT UNSIGNED    AUTO_INCREMENT,
    id_cliente      INT UNSIGNED    NOT NULL,
    saldo_pontos    INT             NOT NULL DEFAULT 0,
    atualizado_em   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                    ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT pk_fidelidade         PRIMARY KEY (id_fidelidade),
    CONSTRAINT uq_fidelidade_cliente UNIQUE (id_cliente),
    CONSTRAINT ck_fidelidade_saldo   CHECK (saldo_pontos >= 0),
    CONSTRAINT fk_fidelidade_cliente FOREIGN KEY (id_cliente)
        REFERENCES clientes (id_cliente)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE = InnoDB;

-- ============================================================
-- MÓDULO C — CATÁLOGO, DEPARTAMENTOS E ARMAZENAGEM
-- ============================================================

-- 7. Categorias e Departamentos (Alimenta o gráfico do Dashboard)
CREATE TABLE categorias (
    id_categoria    INT UNSIGNED    AUTO_INCREMENT,
    nome_categoria  VARCHAR(100)    NOT NULL,
    departamento    VARCHAR(20)     NOT NULL,
    descricao       TEXT,
    CONSTRAINT pk_categorias      PRIMARY KEY (id_categoria),
    CONSTRAINT uq_categoria_nome  UNIQUE (nome_categoria),
    CONSTRAINT ck_categoria_depto CHECK (departamento IN ('Animais', 'Casa', 'Comida'))
) ENGINE = InnoDB;

-- 8. Preferências do Cliente por Categoria (Associativa N:M)
CREATE TABLE preferes (
    id_cliente      INT UNSIGNED    NOT NULL,
    id_categoria    INT UNSIGNED    NOT NULL,
    CONSTRAINT pk_preferes           PRIMARY KEY (id_cliente, id_categoria),
    CONSTRAINT fk_preferes_cliente   FOREIGN KEY (id_cliente)
        REFERENCES clientes (id_cliente)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_preferes_categoria FOREIGN KEY (id_categoria)
        REFERENCES categorias (id_categoria)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE = InnoDB;

-- 9. Produtos (Catálogo com ciclo de recompra e soft delete)
CREATE TABLE produtos (
    id_produto          INT UNSIGNED    AUTO_INCREMENT,
    id_categoria        INT UNSIGNED    NOT NULL,
    nome_produto        VARCHAR(150)    NOT NULL,
    preco_base          DECIMAL(10,2)   NOT NULL,
    ciclo_recompra_dias INT UNSIGNED    NULL,       -- Ex: 30 dias para ração 15kg; NULL para itens eventuais
    ativo               BOOLEAN         NOT NULL DEFAULT TRUE,
    CONSTRAINT pk_produtos          PRIMARY KEY (id_produto),
    CONSTRAINT ck_produtos_preco    CHECK (preco_base >= 0),
    CONSTRAINT ck_produtos_ciclo    CHECK (ciclo_recompra_dias IS NULL OR ciclo_recompra_dias > 0),
    CONSTRAINT fk_produtos_cat      FOREIGN KEY (id_categoria)
        REFERENCES categorias (id_categoria)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE = InnoDB;

-- 10. Estoques (Saldo físico + localização + ponto de reposição)
CREATE TABLE estoques (
    id_estoque      INT UNSIGNED    AUTO_INCREMENT,
    id_produto      INT UNSIGNED    NOT NULL,
    quantidade      INT             NOT NULL DEFAULT 0,
    estoque_minimo  INT             NOT NULL DEFAULT 5,
    localizacao     VARCHAR(100)    NOT NULL DEFAULT 'Depósito Principal',
    CONSTRAINT pk_estoques         PRIMARY KEY (id_estoque),
    CONSTRAINT uq_estoques_produto UNIQUE (id_produto),
    CONSTRAINT ck_estoque_qtd      CHECK (quantidade >= 0),
    CONSTRAINT ck_estoque_min      CHECK (estoque_minimo >= 0),
    CONSTRAINT fk_estoques_produto FOREIGN KEY (id_produto)
        REFERENCES produtos (id_produto)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE = InnoDB;

-- ============================================================
-- MÓDULO D — VENDAS, INTERAÇÕES, ITENS E LOGÍSTICA
-- ============================================================

-- 11. Vendas e Interações (id_pet é OPCIONAL para compras de mercearia/casa)
CREATE TABLE vendas (
    id_venda            INT UNSIGNED    AUTO_INCREMENT,
    id_cliente          INT UNSIGNED    NOT NULL,
    id_usuario          INT UNSIGNED    NOT NULL,
    id_pet              INT UNSIGNED    NULL,
    data_hora           DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    tipo_registro       VARCHAR(30)     NOT NULL DEFAULT 'Venda Balcão',
    forma_pagamento     VARCHAR(30)     NOT NULL DEFAULT 'PIX',
    status_pagamento    VARCHAR(20)     NOT NULL DEFAULT 'Pago',
    valor_total         DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    observacao          TEXT,
    CONSTRAINT pk_vendas          PRIMARY KEY (id_venda),
    CONSTRAINT ck_vendas_tipo     CHECK (tipo_registro IN ('Venda Balcão', 'Venda Online', 'Atendimento/Contato')),
    CONSTRAINT ck_vendas_status   CHECK (status_pagamento IN ('Pago', 'Pendente', 'Cancelado')),
    CONSTRAINT ck_vendas_total    CHECK (valor_total >= 0),
    CONSTRAINT fk_vendas_cliente  FOREIGN KEY (id_cliente)
        REFERENCES clientes (id_cliente)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_vendas_usuario  FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_vendas_pet      FOREIGN KEY (id_pet)
        REFERENCES pets (id_pet)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE = InnoDB;

-- 12. Itens da Venda (Associativa N:M com histórico de preço)
CREATE TABLE itens_venda (
    id_venda        INT UNSIGNED    NOT NULL,
    id_produto      INT UNSIGNED    NOT NULL,
    quantidade      INT UNSIGNED    NOT NULL DEFAULT 1,
    preco_unitario  DECIMAL(10,2)   NOT NULL,
    CONSTRAINT pk_itens_venda      PRIMARY KEY (id_venda, id_produto),
    CONSTRAINT ck_itens_qtd        CHECK (quantidade > 0),
    CONSTRAINT ck_itens_preco      CHECK (preco_unitario >= 0),
    CONSTRAINT fk_itens_venda      FOREIGN KEY (id_venda)
        REFERENCES vendas (id_venda)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_itens_produto    FOREIGN KEY (id_produto)
        REFERENCES produtos (id_produto)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE = InnoDB;

-- 13. Entregas / Logística (Opcional 1:1 com vendas para delivery)
CREATE TABLE entregas (
    id_entrega          INT UNSIGNED    AUTO_INCREMENT,
    id_venda            INT UNSIGNED    NOT NULL,
    status_logistico    VARCHAR(30)     NOT NULL DEFAULT 'Preparando',
    data_previsao       DATE            NOT NULL,
    cep                 VARCHAR(10)     NOT NULL,
    logradouro          VARCHAR(150)    NOT NULL,
    numero              VARCHAR(20)     NOT NULL,
    bairro              VARCHAR(100)    NOT NULL,
    cidade              VARCHAR(100)    NOT NULL,
    estado              CHAR(2)         NOT NULL,
    CONSTRAINT pk_entregas        PRIMARY KEY (id_entrega),
    CONSTRAINT uq_entregas_venda  UNIQUE (id_venda),
    CONSTRAINT ck_entregas_status CHECK (status_logistico IN ('Preparando', 'Em Rota', 'Entregue', 'Cancelada')),
    CONSTRAINT fk_entregas_venda  FOREIGN KEY (id_venda)
        REFERENCES vendas (id_venda)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE = InnoDB;

-- ============================================================
-- CAMADA DE AUTOMAÇÃO — 4 TRIGGERS (TOTAL, ESTOQUE E PONTOS)
-- ============================================================

DELIMITER //

-- TRIGGER 1: Após inserir item na venda -> baixa estoque e recalcula total
CREATE TRIGGER trg_itens_after_insert
AFTER INSERT ON itens_venda
FOR EACH ROW
BEGIN
    UPDATE estoques
    SET quantidade = quantidade - NEW.quantidade
    WHERE id_produto = NEW.id_produto;

    UPDATE vendas
    SET valor_total = (
        SELECT COALESCE(SUM(quantidade * preco_unitario), 0.00)
        FROM itens_venda
        WHERE id_venda = NEW.id_venda
    )
    WHERE id_venda = NEW.id_venda;
END;
//

-- TRIGGER 2: Após alterar item da venda -> estorna qtd antiga, baixa nova e recalcula total
CREATE TRIGGER trg_itens_after_update
AFTER UPDATE ON itens_venda
FOR EACH ROW
BEGIN
    UPDATE estoques
    SET quantidade = quantidade + OLD.quantidade
    WHERE id_produto = OLD.id_produto;

    UPDATE estoques
    SET quantidade = quantidade - NEW.quantidade
    WHERE id_produto = NEW.id_produto;

    UPDATE vendas
    SET valor_total = (
        SELECT COALESCE(SUM(quantidade * preco_unitario), 0.00)
        FROM itens_venda
        WHERE id_venda = NEW.id_venda
    )
    WHERE id_venda = NEW.id_venda;
END;
//

-- TRIGGER 3: Após remover item da venda -> devolve estoque e recalcula total
CREATE TRIGGER trg_itens_after_delete
AFTER DELETE ON itens_venda
FOR EACH ROW
BEGIN
    UPDATE estoques
    SET quantidade = quantidade + OLD.quantidade
    WHERE id_produto = OLD.id_produto;

    UPDATE vendas
    SET valor_total = (
        SELECT COALESCE(SUM(quantidade * preco_unitario), 0.00)
        FROM itens_venda
        WHERE id_venda = OLD.id_venda
    )
    WHERE id_venda = OLD.id_venda;
END;
//

-- TRIGGER 4: Sincroniza pontos_fidelidade (1 ponto por R$ 1,00 em vendas Pagas)
-- Funciona automaticamente na inserção/edição de itens e na mudança Pendente -> Pago
CREATE TRIGGER trg_vendas_after_update_pontos
AFTER UPDATE ON vendas
FOR EACH ROW
BEGIN
    DECLARE v_pontos_antigos INT;
    DECLARE v_pontos_novos   INT;
    DECLARE v_delta          INT;

    SET v_pontos_antigos = IF(OLD.status_pagamento = 'Pago', FLOOR(OLD.valor_total), 0);
    SET v_pontos_novos   = IF(NEW.status_pagamento = 'Pago', FLOOR(NEW.valor_total), 0);
    SET v_delta          = v_pontos_novos - v_pontos_antigos;

    IF v_delta <> 0 THEN
        INSERT INTO pontos_fidelidade (id_cliente, saldo_pontos)
        VALUES (NEW.id_cliente, GREATEST(0, v_delta))
        ON DUPLICATE KEY UPDATE
            saldo_pontos = GREATEST(0, saldo_pontos + v_delta);
    END IF;
END;
//

DELIMITER ;

-- ============================================================
-- CAMADA ANALÍTICA — 3 VIEWS PARA O DASHBOARD (FIGMA)
-- ============================================================

-- VIEW 1: Tabela "Vendas Recentes" do Dashboard
CREATE OR REPLACE VIEW vw_relatorio_vendas_crm AS
SELECT
    v.id_venda,
    c.nome                              AS cliente,
    COALESCE(p.nome, '—')               AS pet,
    u.nome                              AS operador,
    v.data_hora,
    v.tipo_registro,
    v.forma_pagamento,
    v.status_pagamento,
    v.valor_total,
    COALESCE(e.status_logistico, 'Balcão') AS logistica
FROM vendas v
JOIN clientes c       ON v.id_cliente = c.id_cliente
JOIN usuarios u       ON v.id_usuario = u.id_usuario
LEFT JOIN pets p      ON v.id_pet     = p.id_pet
LEFT JOIN entregas e  ON v.id_venda   = e.id_venda
ORDER BY v.data_hora DESC;

-- VIEW 2: Monitoramento de Estoque e Reposição
CREATE OR REPLACE VIEW vw_estoque_atual AS
SELECT
    pr.id_produto,
    pr.nome_produto,
    cat.nome_categoria,
    cat.departamento,
    pr.preco_base,
    es.quantidade                       AS saldo_atual,
    es.estoque_minimo,
    es.localizacao,
    pr.ativo,
    CASE
        WHEN es.quantidade = 0                 THEN 'SEM ESTOQUE'
        WHEN es.quantidade <= es.estoque_minimo THEN 'ESTOQUE BAIXO'
        ELSE                                        'OK'
    END                                 AS status_estoque
FROM produtos pr
JOIN categorias cat ON pr.id_categoria = cat.id_categoria
JOIN estoques es    ON pr.id_produto   = es.id_produto
ORDER BY es.quantidade ASC;

-- VIEW 3: Painel "Alertas Urgentes" de Recompra (CRM Ativo)
CREATE OR REPLACE VIEW vw_alertas_recompra AS
SELECT
    c.id_cliente,
    c.nome                              AS cliente,
    c.telefone,
    COALESCE(p.nome, 'Geral')           AS pet,
    pr.nome_produto                     AS produto,
    DATE(MAX(v.data_hora))              AS ultima_compra,
    pr.ciclo_recompra_dias,
    DATE_ADD(DATE(MAX(v.data_hora)), INTERVAL pr.ciclo_recompra_dias DAY) AS data_prevista_termino,
    DATEDIFF(
        DATE_ADD(DATE(MAX(v.data_hora)), INTERVAL pr.ciclo_recompra_dias DAY),
        CURDATE()
    )                                   AS dias_restantes,
    CASE
        WHEN DATEDIFF(DATE_ADD(DATE(MAX(v.data_hora)), INTERVAL pr.ciclo_recompra_dias DAY), CURDATE()) < 0
            THEN 'ATRASADO'
        WHEN DATEDIFF(DATE_ADD(DATE(MAX(v.data_hora)), INTERVAL pr.ciclo_recompra_dias DAY), CURDATE()) <= 5
            THEN 'URGENTE'
        ELSE 'NO PRAZO'
    END                                 AS status_alerta
FROM vendas v
JOIN clientes c       ON v.id_cliente  = c.id_cliente
LEFT JOIN pets p      ON v.id_pet      = p.id_pet
JOIN itens_venda iv   ON v.id_venda    = iv.id_venda
JOIN produtos pr      ON iv.id_produto = pr.id_produto
WHERE pr.ciclo_recompra_dias IS NOT NULL
  AND v.status_pagamento <> 'Cancelado'
GROUP BY
    c.id_cliente, c.nome, c.telefone,
    p.id_pet, p.nome,
    pr.id_produto, pr.nome_produto, pr.ciclo_recompra_dias
ORDER BY dias_restantes ASC;

-- ============================================================
-- POVOAMENTO INICIAL DE TESTES (DADOS REAIS DO EMPÓRIO)
-- ============================================================

INSERT INTO nivel_acessos (nome_nivel, descricao) VALUES
('Administrador', 'Acesso total ao CRM, cadastros, relatórios e configurações'),
('Operador Balcão', 'Registro de vendas, consultas de estoque e atendimento');

INSERT INTO usuarios (id_nivel, nome, email, senha, telefone) VALUES
(1, 'Thiago Ferraz', 'thiago@armazemcasapet.com.br', '$2y$10$ExemploHashSeguroAdmin000000000000000000000000000', '(31) 99999-8888'),
(2, 'João Afonso',   'joao@armazemcasapet.com.br',   '$2y$10$ExemploHashSeguroBalcao00000000000000000000000000', '(31) 98888-7777');

INSERT INTO perfil (tipo, descricao) VALUES
('PF', 'Pessoa Física - Cliente Final / Tutor'),
('PJ', 'Pessoa Jurídica - Parceiro / Fornecedor');

INSERT INTO clientes (id_perfil, nome, cpf_cnpj, email, telefone, endereco) VALUES
(1, 'Fernanda Lima',    '111.222.333-44', 'fernanda@email.com', '(31) 99111-2222', 'Contagem - MG'),
(1, 'Carlos Ferreira',  '222.333.444-55', 'carlos@email.com',   '(31) 99222-3333', 'Belo Horizonte - MG'),
(1, 'Tatiane Barbosa',  '333.444.555-66', 'tatiane@email.com',  '(31) 99333-4444', 'Contagem - MG');

INSERT INTO pets (id_cliente, nome, especie, raca, porte, data_nascimento, saude_observacao) VALUES
(1, 'Thor', 'Cão',  'Golden Retriever', 'Grande',  '2022-05-10', 'Consome 1 saco de Quatree Supreme 15kg a cada 30 dias.'),
(2, 'Zeus', 'Cão',  'Pastor Alemão',    'Grande',  '2021-09-20', 'Consome Ração Granulada 15kg a cada 30 dias.');

INSERT INTO categorias (nome_categoria, departamento, descricao) VALUES
('Rações & Acessórios',    'Animais', 'Rações secas, petiscos, coleiras e higiene pet'),
('Quitanda & Roça',        'Comida',  'Queijos artesanais, mel silvestre e biscoitos caseiros'),
('Rotisseria',             'Comida',  'Assados e pratos prontos de fim de semana'),
('Utilidades & Decoração', 'Casa',    'Itens artesanais e decoração para o lar');

INSERT INTO preferes (id_cliente, id_categoria) VALUES
(1, 1), (1, 2),
(2, 1),
(3, 2), (3, 4);

INSERT INTO produtos (id_categoria, nome_produto, preco_base, ciclo_recompra_dias, ativo) VALUES
(1, 'Ração Quatree Supreme Cães Adultos 15kg', 289.90, 30,   TRUE),
(1, 'Ração Granulada Cães 15kg',               195.00, 30,   TRUE),
(2, 'Queijo Canastra Artesanal 400g',           64.00, NULL, TRUE),
(3, 'Frango Assado Especial de Domingo',        55.00, NULL, TRUE),
(4, 'Cesto Organizador de Palha',               78.00, NULL, TRUE);

INSERT INTO estoques (id_produto, quantidade, estoque_minimo, localizacao) VALUES
(1, 15, 5, 'Corredor A - Prateleira 1'),
(2,  4, 5, 'Corredor A - Prateleira 2'),  -- Já nasce com ESTOQUE BAIXO para teste
(3, 18, 4, 'Balcão Refrigerado 1'),
(4, 10, 3, 'Estufa Rotisseria'),
(5,  8, 2, 'Prateleira Casa & Decor');

-- Venda 1 (Há 28 dias, com Pet -> gera alerta "Acaba em 2 dias"!)
INSERT INTO vendas (id_cliente, id_usuario, id_pet, data_hora, tipo_registro, forma_pagamento, status_pagamento, observacao) VALUES
(1, 1, 1, DATE_SUB(NOW(), INTERVAL 28 DAY), 'Venda Balcão', 'PIX', 'Pago', 'Compra mensal do Thor + queijo');

-- Venda 2 (Há 27 dias, com Pet e Delivery -> gera alerta "Acaba em 3 dias"!)
INSERT INTO vendas (id_cliente, id_usuario, id_pet, data_hora, tipo_registro, forma_pagamento, status_pagamento, observacao) VALUES
(2, 2, 2, DATE_SUB(NOW(), INTERVAL 27 DAY), 'Venda Online', 'Cartão de Crédito', 'Pago', 'Pedido via WhatsApp com entrega');

-- Venda 3 (Hoje, SEM PET -> prova o desacoplamento para produtos de Casa/Comida!)
INSERT INTO vendas (id_cliente, id_usuario, id_pet, data_hora, tipo_registro, forma_pagamento, status_pagamento, observacao) VALUES
(3, 1, NULL, NOW(), 'Venda Balcão', 'Dinheiro', 'Pendente', 'Cliente sem pet levando queijo e decoração');

-- Itens vendidos (disparam as Triggers de estoque, valor_total e pontos_fidelidade)
INSERT INTO itens_venda (id_venda, id_produto, quantidade, preco_unitario) VALUES
(1, 1, 1, 289.90),  -- Ração Quatree -> Estoque 15 -> 14
(1, 3, 1,  64.00),  -- Queijo Canastra -> Estoque 18 -> 17
(2, 2, 1, 195.00),  -- Ração Granulada -> Estoque 4 -> 3
(3, 3, 1,  64.00),  -- Queijo Canastra -> Estoque 17 -> 16
(3, 5, 1,  78.00);  -- Cesto de Palha -> Estoque 8 -> 7

-- Registro de entrega para a Venda 2
INSERT INTO entregas (id_venda, status_logistico, data_previsao, cep, logradouro, numero, bairro, cidade, estado) VALUES
(2, 'Entregue', DATE_SUB(CURDATE(), INTERVAL 26 DAY), '30140-071', 'Av. Afonso Pena', '1500', 'Centro', 'Belo Horizonte', 'MG');

-- ============================================================
-- CREDENCIAL DE LOGIN PARA TESTES LOCAIS
-- ============================================================

USE crm_armazem_casa_pet;

INSERT INTO usuarios (id_usuario, id_nivel, nome, email, senha, telefone, ativo)
VALUES (1, 1, 'Thiago Ferraz', 'thiago@armazemcasapet.com.br', '123', '(31) 99999-8888', 1)
ON DUPLICATE KEY UPDATE
    email = 'thiago@armazemcasapet.com.br',
    senha = '123',
    ativo = 1;

-- ============================================================
-- CONFERÊNCIA AUTOMÁTICA (VALIDE OS RESULTADOS NO WORKBENCH)
-- ============================================================

SELECT id_usuario, nome, email, ativo FROM usuarios;
SELECT * FROM vw_relatorio_vendas_crm;
SELECT * FROM vw_estoque_atual;
SELECT * FROM vw_alertas_recompra;
SELECT c.nome, pf.saldo_pontos FROM pontos_fidelidade pf JOIN clientes c ON c.id_cliente = pf.id_cliente;