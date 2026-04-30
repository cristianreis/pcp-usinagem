# Sistema PCP de Usinagem - PHP

Versão PHP com banco de dados. Por padrão usa SQLite local, mas também está pronta para MySQL.

## Como executar

1. Instale PHP com a extensão `pdo_sqlite` habilitada.
2. Abra o terminal nesta pasta:

   `C:\Users\crist\Documents\Codex\2026-04-29\analise-e-implemente-todas-funcionalidades-que\pcp-usinagem-php`

3. Execute:

   `php -S localhost:8000`

4. Abra no navegador:

   `http://localhost:8000`

## Banco de dados

O sistema cria automaticamente o arquivo:

`data\pcp_usinagem.sqlite`

## Usar com MySQL

1. Instale e inicie MySQL ou MariaDB.
2. Crie o banco executando o arquivo:

   `database_mysql.sql`

   Exemplo:

   `mysql -u root -p < database_mysql.sql`

3. Copie o arquivo:

   `config.mysql.example.php`

   para:

   `config.php`

4. Ajuste usuário e senha no `config.php`, se necessário:

   ```php
   define('DB_USER', 'root');
   define('DB_PASS', '');
   ```

5. Abra o sistema normalmente. Quando `config.php` existir com `DB_DRIVER = mysql`, o sistema usa o banco `pcp_usinagem` no MySQL.

### Estrutura MySQL criada

- Banco: `pcp_usinagem`
- Tabelas:
  - `maquinas`
  - `operacoes`
  - `programacoes`
- Relacionamentos:
  - `programacoes.maquina_id` -> `maquinas.id`
  - `programacoes.operacao_id` -> `operacoes.id`

## Funções incluídas

- Cadastro de máquinas.
- Cadastro de operações.
- Cadastro e edição de programações de usinagem.
- Filtros por semana, máquina, status, prioridade e busca.
- Registro rápido de produção e tempo real.
- Ações rápidas de status: iniciar, pausar e concluir.
- Marcação de atrasadas.
- Exportação para Excel.
- Backup JSON.
