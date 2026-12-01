-- Aplicar uma unica vez no banco existente, depois de gerar um backup.
-- Nenhum registro existente recebe um proprietario: user_id permanece NULL
-- ate que haja uma atribuicao verificada e autorizada pelo operador.

ALTER TABLE funcionarios
  ADD COLUMN user_id INT NULL AFTER id,
  DROP INDEX matricula,
  ADD UNIQUE KEY uq_funcionarios_user_matricula (user_id, matricula),
  ADD KEY idx_funcionarios_user_name (user_id, nome),
  ADD KEY idx_funcionarios_user_status (user_id, status),
  ADD CONSTRAINT fk_funcionarios_usuario
    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE SET NULL;

ALTER TABLE epis
  ADD COLUMN user_id INT NULL AFTER id,
  ADD KEY idx_epis_user_nome (user_id, nome),
  ADD KEY idx_epis_user_validade (user_id, validade_ca),
  ADD CONSTRAINT fk_epis_usuario
    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE SET NULL;

ALTER TABLE fornecedores
  ADD COLUMN user_id INT NULL AFTER id,
  ADD KEY idx_fornecedores_user_nome (user_id, nome),
  ADD CONSTRAINT fk_fornecedores_usuario
    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE SET NULL;

ALTER TABLE pedidos
  ADD COLUMN user_id INT NULL AFTER id,
  DROP INDEX numero,
  ADD UNIQUE KEY uq_pedidos_user_numero (user_id, numero),
  ADD KEY idx_pedidos_user_status (user_id, status),
  ADD CONSTRAINT fk_pedidos_usuario
    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE SET NULL;

ALTER TABLE documentos
  ADD COLUMN user_id INT NULL AFTER id,
  ADD KEY idx_documentos_user_id (user_id, id),
  ADD CONSTRAINT fk_documentos_usuario
    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE SET NULL;

ALTER TABLE suppliers
  ADD COLUMN user_id INT NULL AFTER id,
  ADD KEY idx_suppliers_user_name (user_id, name),
  ADD CONSTRAINT fk_suppliers_usuario
    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE SET NULL;

ALTER TABLE products
  ADD COLUMN user_id INT NULL AFTER id,
  ADD KEY idx_products_user_name (user_id, name),
  ADD CONSTRAINT fk_products_usuario
    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE SET NULL;

ALTER TABLE supplier_prices
  ADD COLUMN user_id INT NULL AFTER id,
  ADD KEY idx_supplier_prices_user_supplier (user_id, supplier_id),
  ADD KEY idx_supplier_prices_user_product (user_id, product_id),
  ADD CONSTRAINT fk_supplier_prices_usuario
    FOREIGN KEY (user_id) REFERENCES usuarios(id) ON DELETE SET NULL;

-- Revisao: os dados historicos ficam preservados, mas invisiveis as contas
-- enquanto nao houver uma atribuicao de propriedade comprovada.
SELECT 'funcionarios' AS tabela, COUNT(*) AS sem_proprietario FROM funcionarios WHERE user_id IS NULL
UNION ALL
SELECT 'epis', COUNT(*) FROM epis WHERE user_id IS NULL
UNION ALL
SELECT 'fornecedores', COUNT(*) FROM fornecedores WHERE user_id IS NULL
UNION ALL
SELECT 'pedidos', COUNT(*) FROM pedidos WHERE user_id IS NULL
UNION ALL
SELECT 'documentos', COUNT(*) FROM documentos WHERE user_id IS NULL
UNION ALL
SELECT 'suppliers', COUNT(*) FROM suppliers WHERE user_id IS NULL
UNION ALL
SELECT 'products', COUNT(*) FROM products WHERE user_id IS NULL
UNION ALL
SELECT 'supplier_prices', COUNT(*) FROM supplier_prices WHERE user_id IS NULL;
