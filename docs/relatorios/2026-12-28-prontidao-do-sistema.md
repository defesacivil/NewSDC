# Prontidão do NewSDC para uso

**Data:** 28/12/2026
**Base:** branch `dev`, commit `47390a53`, ambiente Docker de desenvolvimento

## Conclusão

O sistema está construído, mas ainda não está pronto para liberar. Dos 24 módulos, 9 podem ir para homologação com usuários agora, 4 dependem de correções pequenas já identificadas, 8 abrem mas não têm dados que comprovem o uso e 3 dependem de serviço externo.

O que falta é principalmente estabilizar e implantar, não construir telas:

1. **Capacitações e PAE dão erro 500 no ambiente dev**, porque o banco ficou para trás do código. A correção foi testada em cópia e funciona.
2. **O deploy publica a `main`, que está 2.188 commits atrás da `dev`** (último commit em 25/05/2026).
3. **A API do TDAP mostra o estado inteiro a quem não tem lotação.** É uma falha de segurança e precisa ser corrigida antes de liberar.

## Progresso por etapa

| Etapa | Situação | Evidência |
|---|---|---|
| Construção das telas e regras | Quase completa | 891 rotas; faltam o disparo de alertas e o feed de atividades |
| Testes automáticos | 890 de 899 passam (99%) | 9 falhas, detalhadas abaixo |
| Cobertura de testes | Parcial | A maioria dos módulos não tem pasta de testes própria |
| Banco de dados | Travado no dev | 6 migrations pendentes; instalação do zero funciona |
| Carga de dados reais | Parcial | 8 módulos sem dados de uso no dev |
| Implantação | Não verificada | Sem acesso à VM; `main` desatualizada e pipeline com defeito |

## Situação por módulo

"Abre" quer dizer que as telas principais respondem sem erro no servidor, com os dados do dev e perfil de super-administrador. Não quer dizer que cada botão foi testado.

### Prontos para homologação com usuários (9)

| Módulo | Dados no dev | Observação |
|---|---|---|
| RAT | 11 ocorrências, 46.058 do legado | 45 testes passam; `/rat/bo` aponta para página que não existe, mas não há link para ela |
| Decretações | 575 processos | 29 testes passam |
| PMDA | 76 planos | 7 de 8 testes passam; a falha é data vencida no próprio teste |
| Cisternas | 8.099 beneficiários | Sem pasta de testes própria |
| Órgãos (COMPDEC) | 933 órgãos | Sem pasta de testes própria |
| Prefeituras (CEDEC) | 854 municípios | Sem pasta de testes própria |
| Plano de Contingência | 619 planos | `/plancon/stats` aponta para página que não existe |
| Plantão | 9 plantões | Sem pasta de testes própria |
| Notas Técnicas | 22 notas | Sem pasta de testes própria |

### Dependem de correção conhecida (4)

| Módulo | O que impede |
|---|---|
| Capacitações | Lista, área do aluno, biblioteca, indicadores e cadastro dão erro 500 no dev. Os 244 testes passam com o banco atualizado |
| PAE | A tela inicial dá erro 500 no dev. Os 24 testes passam com o banco atualizado |
| TDAP | Falha de segurança na API e filtro de datas do histórico quebrado |
| Ajuda Humanitária | O botão de exportar beneficiários dá erro 500; não há beneficiários carregados e só existe 1 pedido |

### Abrem, mas sem dados que comprovem o uso (8)

Demandas, Inventário de TI, Acessos, Estoque, Ranking, Resgate, Suporte e Camadas de Risco. As tabelas principais estão vazias no dev ou, no caso do Ranking, têm participantes mas nenhum ponto lançado. É preciso carregar dados ou fazer um piloto. Acessos também depende da configuração do Active Directory (`DIRETORIO_*`).

### Dependem de serviço externo (3)

| Módulo | Situação |
|---|---|
| Alertas | Cadastra, mas **não dispara**: SMS e DCA aguardam a documentação das APIs |
| Meteorologia | CEMADEN voltou a coletar hoje. INMET falha: o `MEDALHAO_INMET_TOKEN` não está configurado |
| Sismos | Coleta funcionando hoje, depois de várias falhas de conexão |

## O que falta

### Prioridade 1: impede liberar

| # | Problema | Correção |
|---|---|---|
| 1 | **Banco atrás do código.** As migrations-base do PAE e das Capacitações foram editadas depois de aplicadas, e os bancos existentes não receberam as tabelas novas. A migration falha a cada início do container, que só mostra um aviso e sobe mesmo assim. | Reaplicar as duas migrations-base e rodar as pendentes. Na cópia de teste, todas as telas voltaram e as 161 inscrições e os 46 certificados foram mantidos. |
| 2 | **Produção pode ter o mesmo problema.** O reparo do PAE apaga e recria `pae_checklist_respostas`. No dev ela está vazia; em produção pode haver respostas. | Conferir o banco de produção e fazer backup antes. Daqui em diante, criar migration nova em vez de editar uma já aplicada. |
| 3 | **Vazamento na API do TDAP.** Usuário sem lotação, mas com permissão de exportar (perfil Gestor, por exemplo), recebe as 3.771 viagens do estado. A correção de 05/11 se perdeu em um merge. | Em `TdapExportBiService`, trocar o teste do filtro por `!== null`. |
| 4 | **`main` parada desde 25/05.** O Jenkins publica a `main` por padrão. | Integrar `dev` em `main` com homologação, ou confirmar que o Jenkins usa outra branch. |
| 5 | **Etapa PHPStan sem PHPStan.** A etapa bloqueia o deploy, mas o pacote não está no `composer.json` nem no `composer.lock`. | Adicionar o pacote ou retirar a etapa. |

### Prioridade 2: corrigir antes de abrir o módulo

| # | Problema | Onde |
|---|---|---|
| 6 | Filtro de datas do histórico do TDAP dá erro 500 | `HistoricoService.php:73` e `HistoricoController.php:149` (faltam as barras em `Illuminate\Support\Carbon`) |
| 7 | API do TDAP ignora `apos_id` e devolve sempre a primeira página | `TdapExportBiService.php:27` |
| 8 | Exportar beneficiários da Ajuda Humanitária dá erro 500 | Falta o método `export` em `BeneficiarioController` |
| 9 | INMET sem token | Variável `MEDALHAO_INMET_TOKEN` |
| 10 | Frontend servido no dev é de 25/11; falta a dependência `pptx-renderer` no `node_modules` | Rodar `just npm-install` e `just npm-build` |
| 11 | `package-lock.json` diverge do `package.json`, e `npm ci` falha | Atualizar o arquivo; o deploy usa o `bun.lock` |

### Prioridade 3: melhorar a segurança do processo

- Os testes ficam desligados por padrão no Jenkins (`RUN_TESTS=false`).
- Faltam testes de Cisternas, Plantão, Demandas, Inventário, Acessos, Ajuda Humanitária e Notas Técnicas.
- O feed de atividades do painel sempre volta vazio, porque não foi implementado.
- Acesso pela internet: em agosto, a liberação de firewall da Prodemge estava pendente. É preciso confirmar.
- As caixas de seleção dos planos em `docs/` não são atualizadas e não servem para medir progresso.

## Falhas nos testes

| Testes | Causa |
|---|---|
| 5 do TDAP (API de BI) | Recebem 403 porque o usuário de teste não tem uma permissão exigida depois. **Isso esconde os problemas 3 e 7** |
| 2 do INMET | Não encontram os municípios; o banco de teste está sem essa carga |
| 1 do PMDA | O teste usa um cronograma que venceu em 31/10/2026 |
| 1 de arquitetura | DTOs de Alertas e Notas Técnicas fora do catálogo |

## Caminho sugerido

1. **Destravar:** itens 1, 3, 6, 7, 8 e 10. São correções localizadas.
2. **Preparar a produção:** itens 2, 4 e 5, com backup e ensaio em homologação.
3. **Piloto:** liberar os 9 módulos prontos para um grupo pequeno, com os guias em `Doc/Guias por módulo`.
4. **Segunda leva:** PAE, Capacitações, TDAP e Ajuda Humanitária.
5. **Terceira leva:** módulos sem dados, conforme a carga; Alertas quando as APIs chegarem.

O sistema pode ser considerado utilizável ao fim do passo 3.

## Como foi verificado

- Suíte completa em bancos temporários, já apagados. Nenhum dado do dev e nenhum código foi alterado.
- 124 endereços abertos sem erro na cópia corrigida, com 14 redirecionamentos.
- Instalação do banco principal do zero: todas as migrations passaram.
- Build do frontend com Bun, a mesma ferramenta do deploy, em cópia limpa: passou. O erro de build no dev é só dependência desatualizada nesta máquina (item 10).

**Não verificado:** servidor de produção, uso das telas no navegador, perfis diferentes de super-administrador, carga com muitos usuários, issues do GitHub (sem login no `gh`) e regras de negócio com as áreas.
