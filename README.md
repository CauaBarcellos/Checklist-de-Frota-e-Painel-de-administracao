#  Sistema de Checklist de Frota

Sistema web para controle de checklist veicular (saída e chegada), com painel administrativo completo, cálculo automático de conformidade e ranking de motoristas.

![PHP](https://img.shields.io/badge/PHP-8.0%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-Database-4479A1?logo=mysql&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-green)

---

##  Sobre o projeto

Sistema desenvolvido para digitalizar o processo de checklist de frota, substituindo o preenchimento em papel. Motoristas registram o checklist de saída e chegada pelo celular ou computador, e gestores acompanham tudo em tempo real pelo painel administrativo.

##  Funcionalidades

**Para motoristas:**
- Checklist de saída e chegada, item por item, organizado por seção
- Classificação de cada item por prioridade (crítico / moderado / baixo)
- Cálculo automático do status geral (Conforme / Atenção / Não Conforme), ponderado por prioridade — um item de baixa prioridade não derruba o resultado geral sozinho
- Interface adaptada para celular (cartões com botões grandes) e para desktop (tabela tradicional)
- Registro de notas fiscais, pallets e ocorrências com o cliente

**Para administradores:**
-  **Dashboard** com indicadores gerais da frota (checklists finalizados, veículos em atenção, conformidade média)
-  **Situação da frota** — status mais recente de cada veículo, com edição/exclusão de placas
-  **Comparativo** entre veículos lado a lado
-  **Ranking de motoristas** por volume de checklists no mês
-  **Documentos e revisões** dos veículos, com alerta de vencimento
-  **Log de auditoria** de todas as ações do sistema
-  Edição completa de checklists já finalizados

##  Tecnologias

- PHP 8+ (PDO para acesso ao banco)
- MySQL / MariaDB
- HTML, CSS e JavaScript puro (sem frameworks pesados)

##  Instalação

### Pré-requisitos
- PHP 8.0 ou superior
- MySQL/MariaDB
- Servidor Apache ou LiteSpeed (hospedagem compartilhada comum já atende)

### Passo a passo

1. Clone o repositório:
   ```bash
   git clone https://github.com/seu-usuario/frota-checklist.git
   ```

2. Copie o arquivo de configuração de exemplo:
   ```bash
   cp config.example.php config.php
   ```

3. Edite `config.php` com as credenciais do seu banco de dados:
   ```php
   $DB_HOST = 'localhost';
   $DB_NAME = 'seu_banco';
   $DB_USER = 'seu_usuario';
   $DB_PASS = 'sua_senha';
   define('SENHA_AUDITORIA', 'sua_senha_forte_aqui');
   ```

4. Crie o banco de dados e as tabelas necessárias (schema não incluso neste repositório).

5. Acesse `index.php` — ele redireciona automaticamente para a tela de login do checklist.

>  **Nunca commite o `config.php`** com credenciais reais. Ele já está listado no `.gitignore`.

##  Estrutura do projeto

```
frota-checklist/
├── checklist.php              # Formulário de preenchimento (saída/chegada)
├── salvar_checklist.php       # Processa e salva o checklist no banco
├── prioridade_itens.php       # Define a prioridade de cada item avaliado
├── config.example.php         # Modelo de configuração (copie para config.php)
├── admin/                     # Painel administrativo
│   ├── dashboard.php
│   ├── situacao_frota.php
│   ├── comparativo.php
│   ├── ranking_motoristas.php
│   ├── checklist_editar.php
│   └── ...
├── css/                       # Estilos compartilhados + melhorias mobile
└── includes/                  # Funções auxiliares de autenticação
```

##  Segurança

- Senhas e credenciais nunca ficam hardcoded no código versionado
- Autenticação de sessão separada para motoristas e administradores
- Todas as ações administrativas ficam registradas em log de auditoria
- Consultas ao banco usam PDO com prepared statements (proteção contra SQL injection)

##  Licença

Este projeto está sob a licença MIT — sinta-se livre para usar e adaptar.
