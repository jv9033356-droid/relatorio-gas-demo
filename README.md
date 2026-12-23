# Relatório de Consumo de Gás

Sistema de relatório gerencial do consumo de gás (GLP) de empilhadeiras, com painel, gráficos e versão para impressão ou PDF.

> Versão de demonstração: empresa, unidades, técnicos, notas fiscais e valores são fictícios.

![Painel](docs/painel.png)

## O que faz

- Estima os KG abastecidos pelo nível do cilindro antes e depois
- Calcula o custo com o preço da nota fiscal vigente em cada abastecimento
- Mostra horas trabalhadas e consumo por hora (KG/h) de cada empilhadeira
- Filtra por mês, unidade e uma ou várias empilhadeiras
- Gera um documento A4 pronto para imprimir ou salvar em PDF
- Monta a mensagem de envio por e-mail ou WhatsApp

![Documento para PDF](docs/pdf.png)

## Tecnologias

PHP 8, MySQL/MariaDB (PDO), HTML, CSS e JavaScript, sem frameworks.

## Como rodar

1. Crie o banco e carregue os dados fictícios:

   ```bash
   mysql -u root -p < banco/estrutura.sql
   mysql -u root -p < banco/dados_ficticios.sql
   ```

2. Copie `.env.example` para `.env` e preencha com seu usuário e senha do banco.

3. Inicie o servidor:

   ```bash
   php -S localhost:8000
   ```

4. Abra <http://localhost:8000/relatorio_gas_teste.php?mes=2026-12>.

Os dados de exemplo vão de julho a dezembro de 2026.

## Limitações

- Os KG são estimativas pelo indicador do cilindro (20 KG), sem pesagem.
- Não há tela de login. Não exponha na internet sem adicionar autenticação.
