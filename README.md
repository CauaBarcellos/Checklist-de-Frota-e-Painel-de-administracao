# Sistema de Checklist de Frota

Sistema web em PHP/MySQL para controle de checklist veicular (saída e chegada), com painel administrativo, ranking de motoristas, controle de documentos e revisões de veículos, e log de auditoria.

## Requisitos

- PHP 8.0+
- MySQL/MariaDB
- Servidor Apache/LiteSpeed com suporte a `.htaccess` (hospedagem compartilhada comum já atende)

## Instalação

1. Clone o repositório no seu servidor.
2. Copie `config.example.php` para `config.php` e preencha com as credenciais reais do seu banco de dados:
   ```php
   $DB_HOST = 'localhost';
   $DB_NAME = 'seu_banco';
   $DB_USER = 'seu_usuario';
   $DB_PASS = 'sua_senha';
   define('SENHA_AUDITORIA', 'sua_senha_forte');
   ```
3. Crie o banco de dados e importe a estrutura de tabelas (schema não incluso neste repositório — gere a partir do seu ambiente).
4. Garanta que `config.php` **não** seja versionado (já está no `.gitignore`).
5. Acesse `index.php` — ele redireciona automaticamente para a tela de login do checklist.

## Estrutura

- `checklist.php`, `salvar_checklist.php` — formulário de preenchimento (saída/chegada) usado pelos motoristas
- `admin/` — painel administrativo (dashboard, situação da frota, comparativo entre veículos, ranking de motoristas, documentos, revisões, log de auditoria)
- `css/` — estilos compartilhados, incluindo melhorias de usabilidade mobile
- `prioridade_itens.php` — define a prioridade (crítico/moderado/baixo) de cada item do checklist, usada no cálculo do status geral

## Segurança

- Nunca commite `config.php` com credenciais reais — use `config.example.php` como modelo.
- Troque a senha padrão de auditoria (`SENHA_AUDITORIA`) antes de colocar em produção.
