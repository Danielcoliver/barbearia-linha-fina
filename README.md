# Barbearia Linha Fina

Projeto da Atividade Prática Bimestral de Desenvolvimento Web, Ciência da Computação, CEUB. Grupo 4, turma A de terça-feira, professor Valdemir S Silva.

**Integrantes** — Jonathan Cardoso, Juan Arruda, Pedro Henrique Almeida e Daniel Cardozo.

**Apresentação** — 1º/12/2026, às 09h20, conforme o cronograma. A data de postagem precisa ser confirmada no Moodle. O enunciado informa 30/11/2025 às 23h59.

## Abrir o projeto

- **Protótipo:** abra [a página inicial](prototipo/index.html) para o percurso do cliente e [o login simulado](prototipo/login.html) para o percurso da equipe. Ambos funcionam sem servidor.
- **Documentação:** consulte [o relatório](documentacao/Relatorio-Grupo-4.docx), [o briefing](documentacao/Briefing-Grupo-4.docx) e [as figuras](documentacao/figuras/).
- **Aplicação no Windows:** execute `iniciar-demo.cmd` depois de preparar o PHP. Na primeira execução, o terminal exibe a senha local da recepção. Com o servidor iniciado, abra <http://127.0.0.1:8080/>. Encerre com Ctrl+C.
- **Recepção:** abra <http://127.0.0.1:8080/recepcao/> diretamente e entre com a senha local da equipe.

### Preparar o PHP

O projeto usa **PHP 8.4 com PDO SQLite**. Se `php -v` funciona e `php -m` lista `pdo_sqlite`, o Windows já está pronto. Com PHP instalado no PATH, também é possível executar os comandos diretamente, a partir da raiz:

```text
php scripts/init.php
php -d display_errors=0 -S 127.0.0.1:8080 -t public
```

Para usar PHP portátil no Windows x64, baixe o ZIP NTS de PHP 8.4 e confira o SHA-256 publicado no mesmo diretório de releases. Extraia de modo que o executável fique em `runtime/php/php.exe`. O iniciador carrega `pdo_sqlite` da pasta `ext`. Caso o Windows informe falta de DLL do Visual C++, consulte os pré-requisitos da distribuição. [Distribuição oficial do PHP para Windows](https://www.php.net/downloads.php?os=windows) · [Releases e SHA-256](https://downloads.php.net/~windows/releases/).

O inicializador preserva reservas e senha ao ser executado novamente. Para gerar outra senha e invalidar sessões existentes, execute `php scripts/init.php --reset-password` ou, com PHP portátil, `.\iniciar-demo.cmd --reset-password`. O arquivo `storage/agenda.sqlite` deve permanecer local, fora de `public/`. Use nomes e telefones fictícios durante a apresentação.

### Repetir a demonstração

1. Selecione **Corte** e **Barba** nos cartões da página inicial. O catálogo indica **R$ 75,00 e 60 min**. Clique em **Continuar agendamento** e mostre os serviços selecionados no resumo.
2. Escolha uma terça a sábado no futuro e selecione 09h. Mostre a data exibida acima dos horários e a barra de avanço no celular. Avance para o contato e use **Alex Demo**, telefone **(61) 90000-0000**. Confira os dados e confirme. Mostre o endereço individual do comprovante e verifique que 09h30 deixou de aparecer para um segundo atendimento na mesma data.
3. Abra **/recepcao/** com a senha exibida na inicialização. Em **Próximos atendimentos**, filtre pelo dia escolhido, abra a reserva de Alex e remarque para 10h. Confira o novo horário e o filtro ao voltar.
4. Abra novamente a reserva, expanda **Cancelar agendamento** e confirme. Abra **Histórico** para ver o estado **Cancelado** e confira que 10h voltou à seleção pública.

Para demonstrar a busca de vagas no protótipo, escolha **01/12**, que já vem simulado como indisponível. Na revisão, os botões **Alterar serviços**, **Alterar horário** e **Editar contato** voltam ao trecho escolhido. Mostre no comprovante a orientação de atendimento com o código da reserva.

O atendimento aparece como presencial por padrão. Se a barbearia tiver um telefone oficial, defina `LINHA_FINA_CONTACT_PHONE` no ambiente do PHP no formato internacional `+55DDDNUMERO` e reinicie o servidor. O site passará a oferecer o botão de ligação na página inicial e no comprovante.

### Onde explicar o código

| Parte | Arquivo e evidência para mostrar |
| --- | --- |
| HTML e CSS | `app/pages.php` renderiza o catálogo e a tabela. `app/booking-view.php` contém as etapas. `public/assets/style.css` adapta a interface às telas. |
| JavaScript | `public/assets/app.js`: `change` e `submit` são eventos. `selectedItems` cria objetos. `map`, `reduce` e `replaceChildren` montam e atualizam o resumo. `show` muda a etapa e `updateTimes` consulta a disponibilidade ao escolher uma data. |
| PHP | `public/index.php` valida a requisição e autentica a recepção na entrada dedicada. `app/agenda.php` concentra cálculos, regras e transações. |
| Banco e CRUD | `database/schema.sql` cria as tabelas. `INSERT` registra reserva e intervalos, `SELECT` consulta a agenda, `UPDATE` altera a reserva e `DELETE` libera os intervalos ao cancelar. O histórico fica com status Cancelado. |

**Apresentação em quatro partes** — Jonathan apresenta briefing e requisitos. Juan apresenta diagramas e protótipo. Pedro demonstra formulário e JavaScript. Daniel demonstra PHP, SQLite e CRUD. Essa divisão é a proposta de ensaio.

### Verificação e escopo

- Rode `php tests/agenda.php` para verificar as regras com um SQLite descartável em memória. Com PHP portátil, execute a partir do PowerShell: `& .\runtime\php\php.exe -n -d extension_dir=runtime/php/ext -d extension=pdo_sqlite tests/agenda.php`.
- Se alterar as vistas ou o CSS, rode `php scripts/prototype.php` para atualizar a cópia HTML. Para uso normal, o protótipo já vem pronto.
- O servidor embutido é usado em loopback para a demonstração acadêmica. O navegador precisa de JavaScript para exibir horários e habilitar o envio da reserva. O site não depende de internet durante a demonstração. [Manual do servidor de desenvolvimento PHP](https://www.php.net/manual/pt_BR/features.commandline.webserver.php)
- A bibliografia básica está no plano de ensino citado pelo professor. O plano de ensino não veio com os materiais do projeto e deve ser conferido antes da entrega acadêmica.

### Fotografias

Arquivos WebP em `public/assets/photos`, gerados com a ferramenta integrada ImageGen. Os quatro pedidos usaram fotografia editorial realista de barbearia com fundo carvão, luz âmbar e sem texto ou marcas.

- `barbearia.webp` — Barbeiro de avental trabalhando à direita do enquadramento, com cadeira de couro, madeira e espaço à esquerda para o título.
- `corte.webp` — Perfil traseiro aproximado de um corte degradê, com máquina elétrica junto à têmpora.
- `barba.webp` — Cliente reclinado de perfil, com o barbeiro usando uma escova de madeira para alinhar a barba.
- `acabamento.webp` — Enquadramento da nuca com aparador de precisão e capa escura.
