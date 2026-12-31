-- Garante UTF-8 na importação mesmo se o cliente MySQL/MariaDB
-- estiver com charset padrão latin1 (senão os acentos dos
-- exemplos entram duplicados: "Pão" vira "PÃ£o").
SET NAMES utf8mb4;

-- Fluxo de caixa — banco MySQL/MariaDB
-- Importe com: mysql -u root -p fluxo_caixa < database.sql
-- Pode importar de novo sem duplicar os exemplos.

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(80) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS categorias (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(60) NOT NULL,
    tipo ENUM('entrada','saida') NOT NULL,
    UNIQUE KEY uq_categoria (nome, tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Conta a pagar ou a receber: tem vencimento e só vira dinheiro
-- no caixa quando é baixada (paga/recebida).
CREATE TABLE IF NOT EXISTS contas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('pagar','receber') NOT NULL,
    descricao VARCHAR(160) NOT NULL,
    categoria_id INT UNSIGNED NULL,
    valor DECIMAL(10,2) NOT NULL,
    vencimento DATE NOT NULL,
    status ENUM('aberta','baixada','cancelada') NOT NULL DEFAULT 'aberta',
    baixada_em DATE NULL,
    forma_pagamento VARCHAR(30) NULL,
    valor_baixa DECIMAL(10,2) NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ck_conta_valor CHECK (valor > 0),
    CONSTRAINT ck_conta_baixa CHECK (valor_baixa IS NULL OR valor_baixa > 0),
    CONSTRAINT fk_conta_categoria FOREIGN KEY (categoria_id)
        REFERENCES categorias (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Lançamento é o dinheiro que já entrou ou saiu do caixa.
-- Quando vem da baixa de uma conta, conta_id aponta para ela.
CREATE TABLE IF NOT EXISTS lancamentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo ENUM('entrada','saida') NOT NULL,
    categoria_id INT UNSIGNED NULL,
    descricao VARCHAR(160) NOT NULL,
    valor DECIMAL(10,2) NOT NULL,
    data DATE NOT NULL,
    forma_pagamento VARCHAR(30) NULL,
    conta_id INT UNSIGNED NULL,
    criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT ck_lanc_valor CHECK (valor > 0),
    CONSTRAINT fk_lanc_categoria FOREIGN KEY (categoria_id)
        REFERENCES categorias (id) ON DELETE SET NULL,
    CONSTRAINT fk_lanc_conta FOREIGN KEY (conta_id)
        REFERENCES contas (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Usuário de teste: dono@exemplo.com / caixa123 (troque em uso real)
INSERT IGNORE INTO usuarios (id, nome, email, senha) VALUES
(1, 'Dono do comércio', 'dono@exemplo.com',
 '$2y$10$xSwwaOOjvBRnOZ/uTHMxgey8SSJ6J0qOraKmEvQHMKMlpSbmUV8.W');

INSERT IGNORE INTO categorias (id, nome, tipo) VALUES
(1, 'Vendas', 'entrada'),
(2, 'Serviços', 'entrada'),
(3, 'Outras entradas', 'entrada'),
(4, 'Fornecedor', 'saida'),
(5, 'Aluguel', 'saida'),
(6, 'Água, luz e internet', 'saida'),
(7, 'Funcionários', 'saida'),
(8, 'Impostos e taxas', 'saida'),
(9, 'Outras saídas', 'saida');

-- Movimento de exemplo do mês atual, para o painel já mostrar alguma coisa.
INSERT IGNORE INTO lancamentos
(id, tipo, categoria_id, descricao, valor, data, forma_pagamento) VALUES
(1, 'entrada', 1, 'Vendas do balcão (semana passada)', 2840.00, CURDATE() - INTERVAL 6 DAY, 'dinheiro'),
(2, 'entrada', 1, 'Vendas no Pix', 1175.50, CURDATE() - INTERVAL 3 DAY, 'pix'),
(3, 'saida', 4, 'Compra de mercadoria — distribuidora', 1930.00, CURDATE() - INTERVAL 5 DAY, 'boleto'),
(4, 'saida', 6, 'Conta de energia', 286.40, CURDATE() - INTERVAL 2 DAY, 'pix'),
(5, 'entrada', 2, 'Entregas cobradas à parte', 145.00, CURDATE() - INTERVAL 1 DAY, 'dinheiro'),
(6, 'saida', 9, 'Material de limpeza e sacolas', 92.75, CURDATE(), 'dinheiro');

-- Contas: uma vencida, uma vencendo na semana, uma mais para frente
-- e uma a receber de cliente que comprou no boleto.
INSERT IGNORE INTO contas
(id, tipo, descricao, categoria_id, valor, vencimento, status) VALUES
(1, 'pagar', 'Aluguel do ponto', 5, 1200.00, CURDATE() - INTERVAL 2 DAY, 'aberta'),
(2, 'pagar', 'Boleto do fornecedor de bebidas', 4, 764.30, CURDATE() + INTERVAL 3 DAY, 'aberta'),
(3, 'pagar', 'Internet da loja', 6, 99.90, CURDATE() + INTERVAL 12 DAY, 'aberta'),
(4, 'receber', 'Restaurante Sabor da Terra — compra do mês', 1, 890.00, CURDATE() + INTERVAL 5 DAY, 'aberta'),
(5, 'receber', 'Padaria Pão Dourado — encomenda', 1, 340.00, CURDATE() - INTERVAL 4 DAY, 'aberta');
