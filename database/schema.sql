


CREATE TABLE IF NOT EXISTS clientes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome VARCHAR(150) NOT NULL,
  cpf_cnpj VARCHAR(20) NULL,
  telefone VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  cep CHAR(8) NULL,
  logradouro VARCHAR(180) NULL,
  numero VARCHAR(30) NULL,
  complemento VARCHAR(80) NULL,
  bairro VARCHAR(120) NULL,
  cidade VARCHAR(120) NULL,
  uf CHAR(2) NULL,
  visita_agendada_em DATETIME NULL,
  endereco VARCHAR(255) NULL,
  observacoes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_clientes_nome (nome),
  KEY idx_clientes_cpf_cnpj (cpf_cnpj),
  KEY idx_clientes_cep (cep),
  KEY idx_clientes_cidade (cidade)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS colaboradores (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  perfil_id INT UNSIGNED NULL,
  nome VARCHAR(150) NOT NULL,
  telefone VARCHAR(30) NULL,
  email VARCHAR(150) NULL,
  cargo VARCHAR(120) NULL,
  foto_path VARCHAR(255) NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_colaboradores_perfil (perfil_id),
  KEY idx_colaboradores_nome (nome),
  KEY idx_colaboradores_ativo (ativo)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS servico_categorias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome VARCHAR(120) NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_servico_categorias_nome (nome),
  KEY idx_servico_categorias_ativo (ativo)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS servicos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  categoria_id INT UNSIGNED NULL,
  nome VARCHAR(150) NOT NULL,
  descricao TEXT NULL,
  tipo_cobranca ENUM('diaria','empreita','a_combinar') NOT NULL DEFAULT 'diaria',
  valor_custo DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  margem_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  preco DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  duracao_min INT UNSIGNED NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_servicos_categoria (categoria_id),
  KEY idx_servicos_nome (nome),
  KEY idx_servicos_ativo (ativo)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS medidas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome VARCHAR(120) NOT NULL,
  sigla VARCHAR(10) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_medidas_sigla (sigla),
  KEY idx_medidas_nome (nome)
) ENGINE=InnoDB;

INSERT INTO medidas (nome, sigla) VALUES
('Unidade', 'un'),
('Metro', 'm'),
('Metro²', 'm2'),
('Metro³', 'm3')
ON DUPLICATE KEY UPDATE nome = VALUES(nome);

CREATE TABLE IF NOT EXISTS materiais (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome VARCHAR(160) NOT NULL,
  unidade_medida VARCHAR(10) NOT NULL DEFAULT 'un',
  descricao TEXT NULL,
  valor_custo DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  valor_venda DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_materiais_nome (nome),
  KEY idx_materiais_unidade (unidade_medida)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS agendamentos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cliente_id INT UNSIGNED NOT NULL,
  colaborador_id INT UNSIGNED NULL,
  servico_id INT UNSIGNED NULL,
  data_inicio DATETIME NULL,
  data_fim DATETIME NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'agendado',
  observacoes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_agendamentos_data (data_inicio),
  KEY idx_agendamentos_status (status),
  CONSTRAINT fk_ag_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_ag_colab FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_ag_servico FOREIGN KEY (servico_id) REFERENCES servicos(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS status_agendamento (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo VARCHAR(40) NOT NULL,
  nome VARCHAR(80) NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_status_ag_codigo (codigo),
  KEY idx_status_ag_ativo (ativo)
) ENGINE=InnoDB;

INSERT INTO status_agendamento (codigo, nome) VALUES
('agendado', 'Agendado'),
('confirmado', 'Confirmado'),
('concluido', 'Concluído'),
('cancelado', 'Cancelado')
ON DUPLICATE KEY UPDATE nome = VALUES(nome);

CREATE TABLE IF NOT EXISTS agendamento_materiais (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  agendamento_id INT UNSIGNED NOT NULL,
  material_id INT UNSIGNED NOT NULL,
  quantidade DECIMAL(10,3) NOT NULL DEFAULT 1.000,
  unidade_medida VARCHAR(10) NOT NULL DEFAULT 'un',
  colaborador_id INT UNSIGNED NULL,
  tempo_min INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_agm_agendamento (agendamento_id),
  KEY idx_agm_material (material_id),
  KEY idx_agm_colab (colaborador_id),
  CONSTRAINT fk_agm_agendamento FOREIGN KEY (agendamento_id) REFERENCES agendamentos(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_agm_material FOREIGN KEY (material_id) REFERENCES materiais(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_agm_colab FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ordens_servico (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  agendamento_id INT UNSIGNED NULL,
  cliente_id INT UNSIGNED NOT NULL,
  colaborador_id INT UNSIGNED NULL,
  servico_id INT UNSIGNED NULL,
  titulo VARCHAR(180) NOT NULL,
  descricao TEXT NULL,
  valor DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  visita_agendada_em DATETIME NULL,
  visita_colaborador_id INT UNSIGNED NULL,
  status ENUM('aguardando_visita','aberta','em_andamento','concluida','cancelada') NOT NULL DEFAULT 'aguardando_visita',
  data_abertura DATE NOT NULL,
  data_fechamento DATE NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_os_agendamento (agendamento_id),
  KEY idx_os_status (status),
  KEY idx_os_abertura (data_abertura),
  CONSTRAINT fk_os_agendamento FOREIGN KEY (agendamento_id) REFERENCES agendamentos(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_os_cliente FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_os_colab FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_os_servico FOREIGN KEY (servico_id) REFERENCES servicos(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_os_visita_colab FOREIGN KEY (visita_colaborador_id) REFERENCES colaboradores(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sms_outbox (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  destino VARCHAR(30) NOT NULL,
  mensagem VARCHAR(320) NOT NULL,
  status ENUM('pendente','enviado','erro') NOT NULL DEFAULT 'pendente',
  erro TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_sms_status (status),
  KEY idx_sms_created (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS os_servicos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  os_id INT UNSIGNED NOT NULL,
  servico_id INT UNSIGNED NOT NULL,
  colaborador_id INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_os_servicos_os (os_id),
  KEY idx_os_servicos_servico (servico_id),
  KEY idx_os_servicos_colab (colaborador_id),
  CONSTRAINT fk_os_servicos_os FOREIGN KEY (os_id) REFERENCES ordens_servico(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_os_servicos_servico FOREIGN KEY (servico_id) REFERENCES servicos(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_os_servicos_colab FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS os_materiais (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  os_id INT UNSIGNED NOT NULL,
  material_id INT UNSIGNED NOT NULL,
  quantidade DECIMAL(10,3) NOT NULL DEFAULT 1.000,
  unidade_medida VARCHAR(10) NOT NULL DEFAULT 'un',
  descricao VARCHAR(255) NULL,
  valor_custo DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  valor_venda DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_os_materiais_os (os_id),
  KEY idx_os_materiais_material (material_id),
  CONSTRAINT fk_os_materiais_os FOREIGN KEY (os_id) REFERENCES ordens_servico(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_os_materiais_material FOREIGN KEY (material_id) REFERENCES materiais(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS colaborador_servicos (
  colaborador_id INT UNSIGNED NOT NULL,
  servico_id INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (colaborador_id, servico_id),
  KEY idx_colab_serv_servico (servico_id),
  CONSTRAINT fk_colab_serv_colab FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_colab_serv_servico FOREIGN KEY (servico_id) REFERENCES servicos(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS colaborador_notas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  colaborador_id INT UNSIGNED NOT NULL,
  texto TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_colab_notas_colab (colaborador_id),
  KEY idx_colab_notas_created (created_at),
  CONSTRAINT fk_colab_notas_colab FOREIGN KEY (colaborador_id) REFERENCES colaboradores(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS configuracoes (
  id TINYINT UNSIGNED NOT NULL,
  empresa_nome VARCHAR(180) NOT NULL DEFAULT 'Minha Empresa',
  empresa_telefone VARCHAR(30) NULL,
  empresa_email VARCHAR(150) NULL,
  empresa_endereco VARCHAR(255) NULL,
  empresa_sobre TEXT NULL,
  logo_arquivo VARCHAR(255) NULL,
  tema ENUM('claro','escuro') NOT NULL DEFAULT 'claro',
  cor_primaria CHAR(7) NOT NULL DEFAULT '#0d6efd',
  integracoes_api_key VARCHAR(80) NULL,
  evolution_base_url VARCHAR(255) NULL,
  evolution_instance VARCHAR(120) NULL,
  evolution_api_key VARCHAR(255) NULL,
  typebot_webhook_url VARCHAR(255) NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB;

SET @cfg_has_table := (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'configuracoes');

SET @cfg_has_col := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'configuracoes' AND column_name = 'integracoes_api_key');
SET @sql := IF(@cfg_has_table > 0 AND @cfg_has_col = 0, 'ALTER TABLE configuracoes ADD COLUMN integracoes_api_key VARCHAR(80) NULL AFTER cor_primaria', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @cfg_has_col := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'configuracoes' AND column_name = 'evolution_base_url');
SET @sql := IF(@cfg_has_table > 0 AND @cfg_has_col = 0, 'ALTER TABLE configuracoes ADD COLUMN evolution_base_url VARCHAR(255) NULL AFTER integracoes_api_key', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @cfg_has_col := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'configuracoes' AND column_name = 'evolution_instance');
SET @sql := IF(@cfg_has_table > 0 AND @cfg_has_col = 0, 'ALTER TABLE configuracoes ADD COLUMN evolution_instance VARCHAR(120) NULL AFTER evolution_base_url', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @cfg_has_col := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'configuracoes' AND column_name = 'evolution_api_key');
SET @sql := IF(@cfg_has_table > 0 AND @cfg_has_col = 0, 'ALTER TABLE configuracoes ADD COLUMN evolution_api_key VARCHAR(255) NULL AFTER evolution_instance', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @cfg_has_col := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'configuracoes' AND column_name = 'typebot_webhook_url');
SET @sql := IF(@cfg_has_table > 0 AND @cfg_has_col = 0, 'ALTER TABLE configuracoes ADD COLUMN typebot_webhook_url VARCHAR(255) NULL AFTER evolution_api_key', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS area_atuacao_cidades (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cidade VARCHAR(120) NOT NULL,
  uf CHAR(2) NOT NULL DEFAULT '',
  cep CHAR(8) NOT NULL DEFAULT '',
  cep_prefix CHAR(5) NOT NULL DEFAULT '',
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_area_atuacao_cidade_uf_cep_prefix (cidade, uf, cep, cep_prefix),
  KEY idx_area_atuacao_cep (cep),
  KEY idx_area_atuacao_cep_prefix (cep_prefix),
  KEY idx_area_atuacao_ativo (ativo)
) ENGINE=InnoDB;

SET @aa_has_table := (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'area_atuacao_cidades');
SET @aa_has_cep := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'area_atuacao_cidades' AND column_name = 'cep');
SET @sql := IF(@aa_has_table > 0 AND @aa_has_cep = 0, 'ALTER TABLE area_atuacao_cidades ADD COLUMN cep CHAR(8) NOT NULL DEFAULT \'\' AFTER uf', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @aa_has_prefix := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'area_atuacao_cidades' AND column_name = 'cep_prefix');
SET @sql := IF(@aa_has_table > 0 AND @aa_has_prefix = 0, 'ALTER TABLE area_atuacao_cidades ADD COLUMN cep_prefix CHAR(5) NOT NULL DEFAULT \'\' AFTER cep', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @aa_has_old_uq := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'area_atuacao_cidades' AND index_name = 'uq_area_atuacao_cidade_uf');
SET @sql := IF(@aa_has_table > 0 AND @aa_has_old_uq > 0, 'ALTER TABLE area_atuacao_cidades DROP INDEX uq_area_atuacao_cidade_uf', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @aa_has_uq_cep := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'area_atuacao_cidades' AND index_name = 'uq_area_atuacao_cidade_uf_cep');
SET @sql := IF(@aa_has_table > 0 AND @aa_has_uq_cep > 0, 'ALTER TABLE area_atuacao_cidades DROP INDEX uq_area_atuacao_cidade_uf_cep', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @aa_has_new_uq := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'area_atuacao_cidades' AND index_name = 'uq_area_atuacao_cidade_uf_cep_prefix');
SET @sql := IF(@aa_has_table > 0 AND @aa_has_new_uq = 0, 'ALTER TABLE area_atuacao_cidades ADD UNIQUE KEY uq_area_atuacao_cidade_uf_cep_prefix (cidade, uf, cep, cep_prefix)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @aa_has_idx_cep := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'area_atuacao_cidades' AND index_name = 'idx_area_atuacao_cep');
SET @sql := IF(@aa_has_table > 0 AND @aa_has_idx_cep = 0, 'CREATE INDEX idx_area_atuacao_cep ON area_atuacao_cidades (cep)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @aa_has_idx_prefix := (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'area_atuacao_cidades' AND index_name = 'idx_area_atuacao_cep_prefix');
SET @sql := IF(@aa_has_table > 0 AND @aa_has_idx_prefix = 0, 'CREATE INDEX idx_area_atuacao_cep_prefix ON area_atuacao_cidades (cep_prefix)', 'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome VARCHAR(150) NOT NULL,
  email VARCHAR(150) NOT NULL,
  senha_hash VARCHAR(255) NOT NULL,
  perfil_id INT UNSIGNED NULL,
  colaborador_id INT UNSIGNED NULL,
  cliente_id INT UNSIGNED NULL,
  role ENUM('admin','atendente','cliente') NOT NULL DEFAULT 'atendente',
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_email (email),
  KEY idx_usuarios_perfil (perfil_id),
  KEY idx_usuarios_colab (colaborador_id),
  KEY idx_usuarios_cliente (cliente_id),
  KEY idx_usuarios_role (role),
  KEY idx_usuarios_ativo (ativo)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS chat_mensagens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  from_user_id INT UNSIGNED NOT NULL,
  to_user_id INT UNSIGNED NOT NULL,
  texto TEXT NOT NULL,
  read_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_chat_from (from_user_id),
  KEY idx_chat_to (to_user_id),
  KEY idx_chat_created (created_at),
  KEY idx_chat_to_read (to_user_id, read_at, created_at),
  CONSTRAINT fk_chat_from_user FOREIGN KEY (from_user_id) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_chat_to_user FOREIGN KEY (to_user_id) REFERENCES usuarios(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS perfis (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo VARCHAR(40) NOT NULL,
  nome VARCHAR(80) NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_perfis_codigo (codigo),
  KEY idx_perfis_ativo (ativo)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS perfil_permissoes (
  perfil_id INT UNSIGNED NOT NULL,
  pagina VARCHAR(40) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (perfil_id, pagina),
  CONSTRAINT fk_pp_perfil FOREIGN KEY (perfil_id) REFERENCES perfis(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

INSERT INTO perfis (codigo, nome) VALUES
('admin', 'Administrador'),
('atendente', 'Atendente'),
('cliente', 'Cliente'),
('colaborador', 'Colaborador'),
('visitante', 'Visitante')
ON DUPLICATE KEY UPDATE nome = VALUES(nome);

INSERT INTO configuracoes (id) VALUES (1)
ON DUPLICATE KEY UPDATE id = id;

SET @db := DATABASE();

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=@db AND table_name='materiais') = 1,
  'ALTER TABLE materiais MODIFY COLUMN unidade_medida VARCHAR(10) NOT NULL DEFAULT ''un''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=@db AND table_name='os_materiais') = 1,
  'ALTER TABLE os_materiais MODIFY COLUMN unidade_medida VARCHAR(10) NOT NULL DEFAULT ''un''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=@db AND table_name='agendamentos') = 1,
  'ALTER TABLE agendamentos MODIFY COLUMN status VARCHAR(40) NOT NULL DEFAULT ''agendado'', MODIFY COLUMN data_inicio DATETIME NULL, MODIFY COLUMN servico_id INT UNSIGNED NULL',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='colaboradores' AND column_name='perfil_id') = 0,
  'ALTER TABLE colaboradores ADD COLUMN perfil_id INT UNSIGNED NULL AFTER id',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=@db AND table_name='colaboradores' AND index_name='idx_colaboradores_perfil') = 0,
  'CREATE INDEX idx_colaboradores_perfil ON colaboradores (perfil_id)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='colaboradores' AND column_name='foto_path') = 0,
  'ALTER TABLE colaboradores ADD COLUMN foto_path VARCHAR(255) NULL AFTER cargo',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='servicos' AND column_name='categoria_id') = 0,
  'ALTER TABLE servicos ADD COLUMN categoria_id INT UNSIGNED NULL AFTER id',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=@db AND table_name='servicos' AND index_name='idx_servicos_categoria') = 0,
  'CREATE INDEX idx_servicos_categoria ON servicos (categoria_id)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='servicos' AND column_name='tipo_cobranca') = 0,
  'ALTER TABLE servicos ADD COLUMN tipo_cobranca ENUM(''diaria'',''empreita'',''a_combinar'') NOT NULL DEFAULT ''diaria'' AFTER descricao',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='servicos' AND column_name='tipo_cobranca' AND column_type LIKE '%''a_combinar''%') = 0,
  'ALTER TABLE servicos MODIFY COLUMN tipo_cobranca ENUM(''diaria'',''empreita'',''a_combinar'') NOT NULL DEFAULT ''diaria''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='servicos' AND column_name='valor_custo') = 0,
  'ALTER TABLE servicos ADD COLUMN valor_custo DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER tipo_cobranca',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='servicos' AND column_name='margem_percent') = 0,
  'ALTER TABLE servicos ADD COLUMN margem_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00 AFTER valor_custo',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='usuarios' AND column_name='perfil_id') = 0,
  'ALTER TABLE usuarios ADD COLUMN perfil_id INT UNSIGNED NULL AFTER senha_hash',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='usuarios' AND column_name='colaborador_id') = 0,
  'ALTER TABLE usuarios ADD COLUMN colaborador_id INT UNSIGNED NULL AFTER perfil_id',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='usuarios' AND column_name='cliente_id') = 0,
  'ALTER TABLE usuarios ADD COLUMN cliente_id INT UNSIGNED NULL AFTER colaborador_id',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=@db AND table_name='usuarios' AND index_name='idx_usuarios_cliente') = 0,
  'CREATE INDEX idx_usuarios_cliente ON usuarios (cliente_id)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='usuarios' AND column_name='role' AND column_type LIKE '%''cliente''%') = 0,
  'ALTER TABLE usuarios MODIFY COLUMN role ENUM(''admin'',''atendente'',''cliente'') NOT NULL DEFAULT ''atendente''',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE usuarios u
JOIN perfis p ON p.codigo = u.role
SET u.perfil_id = p.id
WHERE u.perfil_id IS NULL;

INSERT IGNORE INTO perfil_permissoes (perfil_id, pagina)
SELECT p.id, x.pagina
FROM perfis p
JOIN (
  SELECT 'dashboard' AS pagina UNION ALL
  SELECT 'ordens' UNION ALL
  SELECT 'agendamentos' UNION ALL
  SELECT 'visitas' UNION ALL
  SELECT 'clientes' UNION ALL
  SELECT 'colaboradores' UNION ALL
  SELECT 'servicos' UNION ALL
  SELECT 'materiais' UNION ALL
  SELECT 'medidas' UNION ALL
  SELECT 'usuarios' UNION ALL
  SELECT 'configuracoes'
) x
WHERE p.codigo = 'admin';

INSERT IGNORE INTO perfil_permissoes (perfil_id, pagina)
SELECT p.id, x.pagina
FROM perfis p
JOIN (
  SELECT 'dashboard' AS pagina UNION ALL
  SELECT 'ordens' UNION ALL
  SELECT 'agendamentos' UNION ALL
  SELECT 'visitas' UNION ALL
  SELECT 'clientes'
) x
WHERE p.codigo = 'atendente';

INSERT IGNORE INTO perfil_permissoes (perfil_id, pagina)
SELECT p.id, x.pagina
FROM perfis p
JOIN (
  SELECT 'dashboard' AS pagina UNION ALL
  SELECT 'visitas'
) x
WHERE p.codigo = 'visitante';

INSERT IGNORE INTO perfil_permissoes (perfil_id, pagina)
SELECT p.id, x.pagina
FROM perfis p
JOIN (
  SELECT 'painel_cliente' AS pagina
) x
WHERE p.codigo = 'cliente';

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='clientes' AND column_name='cpf_cnpj') = 0,
  'ALTER TABLE clientes ADD COLUMN cpf_cnpj VARCHAR(20) NULL AFTER nome',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='ordens_servico' AND column_name='visita_agendada_em') = 0,
  'ALTER TABLE ordens_servico ADD COLUMN visita_agendada_em DATETIME NULL AFTER valor',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='ordens_servico' AND column_name='visita_colaborador_id') = 0,
  'ALTER TABLE ordens_servico ADD COLUMN visita_colaborador_id INT UNSIGNED NULL AFTER visita_agendada_em',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='ordens_servico' AND column_name='agendamento_id') = 0,
  'ALTER TABLE ordens_servico ADD COLUMN agendamento_id INT UNSIGNED NULL AFTER id',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE ordens_servico
  MODIFY COLUMN status ENUM('aguardando_visita','aberta','em_andamento','concluida','cancelada') NOT NULL DEFAULT 'aguardando_visita';
SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='clientes' AND column_name='cep') = 0,
  'ALTER TABLE clientes ADD COLUMN cep CHAR(8) NULL AFTER email',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='clientes' AND column_name='logradouro') = 0,
  'ALTER TABLE clientes ADD COLUMN logradouro VARCHAR(180) NULL AFTER cep',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='clientes' AND column_name='numero') = 0,
  'ALTER TABLE clientes ADD COLUMN numero VARCHAR(30) NULL AFTER logradouro',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='clientes' AND column_name='complemento') = 0,
  'ALTER TABLE clientes ADD COLUMN complemento VARCHAR(80) NULL AFTER numero',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='clientes' AND column_name='bairro') = 0,
  'ALTER TABLE clientes ADD COLUMN bairro VARCHAR(120) NULL AFTER complemento',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='clientes' AND column_name='cidade') = 0,
  'ALTER TABLE clientes ADD COLUMN cidade VARCHAR(120) NULL AFTER bairro',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='clientes' AND column_name='uf') = 0,
  'ALTER TABLE clientes ADD COLUMN uf CHAR(2) NULL AFTER cidade',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=@db AND table_name='clientes' AND column_name='visita_agendada_em') = 0,
  'ALTER TABLE clientes ADD COLUMN visita_agendada_em DATETIME NULL AFTER uf',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
