SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS relatorio_gas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE relatorio_gas;

CREATE TABLE manutencoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    data_registro DATETIME NOT NULL,
    unidade VARCHAR(60) NOT NULL,
    tecnico VARCHAR(100),
    relatorio_final TEXT,
    nivel_gas_antes VARCHAR(20),
    nivel_gas_depois VARCHAR(20),
    horimetro_atual DECIMAL(10,1),
    INDEX (data_registro)
);

CREATE TABLE manutencoes_checklists (
    id INT AUTO_INCREMENT PRIMARY KEY,
    manutencao_id INT NOT NULL,
    item VARCHAR(100) NOT NULL,
    FOREIGN KEY (manutencao_id) REFERENCES manutencoes(id)
);

CREATE TABLE notas_fiscais_gas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    manutencao_id INT NULL,
    numero_nf VARCHAR(30) NOT NULL,
    fornecedor VARCHAR(100),
    data_emissao DATE NOT NULL,
    quantidade_kg DECIMAL(10,2),
    valor_total DECIMAL(10,2),
    inicio_vigencia DATETIME NULL,
    preco_kg DECIMAL(10,4) NOT NULL
);
