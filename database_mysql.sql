CREATE DATABASE IF NOT EXISTS pcp_usinagem
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE pcp_usinagem;

CREATE TABLE IF NOT EXISTS maquinas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo VARCHAR(50) NULL,
  nome VARCHAR(120) NOT NULL,
  tipo VARCHAR(120) NULL,
  horas_semana DECIMAL(10,2) NOT NULL DEFAULT 48,
  ativa TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_maquinas_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS operacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo VARCHAR(50) NULL,
  nome VARCHAR(120) NOT NULL,
  categoria VARCHAR(120) NULL,
  tempo_padrao DECIMAL(10,2) NOT NULL DEFAULT 0,
  ativa TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_operacoes_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS programacoes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  data_usinagem DATE NOT NULL,
  semana_inicio DATE NOT NULL,
  maquina_id INT UNSIGNED NULL,
  operacao_id INT UNSIGNED NULL,
  turno VARCHAR(40) NOT NULL,
  operador VARCHAR(120) NULL,
  op VARCHAR(80) NULL,
  pedido VARCHAR(80) NULL,
  cliente VARCHAR(160) NULL,
  codigo_peca VARCHAR(100) NULL,
  descricao_peca VARCHAR(255) NULL,
  material VARCHAR(160) NULL,
  qtd_planejada DECIMAL(12,2) NOT NULL DEFAULT 0,
  qtd_produzida DECIMAL(12,2) NOT NULL DEFAULT 0,
  tempo_previsto DECIMAL(10,2) NOT NULL DEFAULT 0,
  tempo_real DECIMAL(10,2) NOT NULL DEFAULT 0,
  prioridade ENUM('Alta','Média','Baixa') NOT NULL DEFAULT 'Média',
  status ENUM('Planejado','Liberado','Em andamento','Concluído','Atrasado','Pausado') NOT NULL DEFAULT 'Planejado',
  observacao TEXT NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_programacoes_semana (semana_inicio),
  KEY idx_programacoes_data (data_usinagem),
  KEY idx_programacoes_maquina (maquina_id),
  KEY idx_programacoes_operacao (operacao_id),
  KEY idx_programacoes_status (status),
  KEY idx_programacoes_prioridade (prioridade),
  CONSTRAINT fk_programacoes_maquinas
    FOREIGN KEY (maquina_id) REFERENCES maquinas(id)
    ON DELETE SET NULL,
  CONSTRAINT fk_programacoes_operacoes
    FOREIGN KEY (operacao_id) REFERENCES operacoes(id)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO maquinas (codigo, nome, tipo, horas_semana) VALUES
('CNC-01', 'Torno CNC 01', 'Torno CNC', 48),
('CNC-02', 'Torno CNC 02', 'Torno CNC', 48),
('CU-01', 'Centro de Usinagem 01', 'Centro de Usinagem', 48),
('CU-02', 'Centro de Usinagem 02', 'Centro de Usinagem', 48),
('FRE-01', 'Fresa', 'Fresa', 44),
('FUR-01', 'Furadeira', 'Furadeira', 44),
('SER-01', 'Serra/Corte', 'Corte', 44),
('RET-01', 'Retífica', 'Retífica', 44)
ON DUPLICATE KEY UPDATE
  codigo = VALUES(codigo),
  tipo = VALUES(tipo),
  horas_semana = VALUES(horas_semana),
  ativa = 1;

INSERT INTO operacoes (codigo, nome, categoria, tempo_padrao) VALUES
('OPR-001', 'Corte', 'Preparação', 0),
('OPR-002', 'Desbaste', 'Usinagem', 0),
('OPR-003', 'Furação', 'Usinagem', 0),
('OPR-004', 'Rosca', 'Usinagem', 0),
('OPR-005', 'Acabamento', 'Usinagem', 0),
('OPR-006', 'Inspeção', 'Qualidade', 0),
('OPR-007', 'Retrabalho', 'Qualidade', 0),
('OPR-008', 'Separação', 'Expedição', 0)
ON DUPLICATE KEY UPDATE
  codigo = VALUES(codigo),
  categoria = VALUES(categoria),
  tempo_padrao = VALUES(tempo_padrao),
  ativa = 1;
