# Spec — CRM de Prospecção Ativa via Google Maps e Enriquecimento com Treg

**Labels:** `ready-for-agent`

---

## Problem Statement

O operador da plataforma ZapCatálogo (Super Admin) precisa prospectar ativamente lojistas locais em Palmas e entorno (Tocantins) nos nichos de Roupas/Moda, Joalheria, Calçados, Cosméticos/Maquiagem e Locação de equipamentos — priorizando negócios que ainda não possuem site próprio ou dependem apenas de Instagram/WhatsApp, onde um catálogo digital gera valor imediato.

Hoje não existe um CRM interno na plataforma nem um fluxo automatizado que busque empresas no Google Maps, filtre negócios com potencial real de compra, localize o celular válido e o nome do dono com comprovação de fonte, colete um gancho personalizado de ligação (cliente 5 estrelas + serviço elogiado) e cadastre tudo sem duplicidades nem estouro de orçamento nas chamadas pagas da Treg. Fazer isso manualmente consome horas por lote de leads e gera baixa taxa de conexão nas ligações frias.

---

## Solution

Construir um **Módulo de CRM de Prospecção** integrado ao **Painel Super Admin** do ZapCatálogo, acoplado a um **Pipeline de Prospecção via Treg** que executa a coleta, filtragem, priorização, enriquecimento multi-fonte, deduplicação e cadastro de contatos com governança estrita de custos.

O fluxo opera em duas etapas com trava de segurança financeira: primeiro processa um **lote piloto de 5 empresas válidas**, apresenta o custo real acumulado (lido diretamente da Treg) junto com a projeção para completar 25 empresas, e aguarda a confirmação explícita do Super Admin antes de continuar para as 20 restantes — respeitando sempre um teto rígido (hard cap) configurável (padrão US\$ 0,80) que interrompe a execução antes de excedê-lo e preserva tudo o que já foi coletado. Ao final de cada rodada, o sistema exibe o relatório gerencial completo com tabela de leads, contagem de donos encontrados, motivos de descarte e gasto exato.

---

## User Stories

1. Como Super Admin, quero acessar uma área dedicada de CRM de Prospecção no Painel Super Admin, para que eu possa gerenciar todos os leads captados sem misturá-los aos lojistas já cadastrados como tenants da plataforma.
2. Como Super Admin, quero garantir que apenas usuários com permissão de Super Admin consigam acessar o CRM e disparar prospecções, para que nenhum lojista comum veja leads comerciais nem consuma saldo da conta Treg.
3. Como Super Admin, quero iniciar uma campanha de prospecção informando nichos (com termos relacionados), região (como Palmas e entorno, Tocantins), meta de empresas válidas (padrão 25), tamanho do lote piloto (padrão 5) e teto máximo de gasto em dólar (padrão US\$ 0,80), para que a busca seja totalmente controlada e reutilizável para futuras regiões.
4. Como Super Admin, quero que a busca inicial no Google Maps via Treg utilize automaticamente múltiplos termos relacionados aos nichos selecionados (Roupas/Moda, Joalheria, Calçados, Cosméticos/Maquiagem e Locação de equipamentos) na região de Palmas e entorno, para que haja volume suficiente de candidatas qualificadas.
5. Como Super Admin, quero que apenas empresas com número de avaliações entre 3 e 300 (inclusive) no Google Maps sejam aceitas, para que eu evite tanto negócios inativos quanto grandes redes difíceis de abordar.
6. Como Super Admin, quero que apenas empresas com nota igual ou superior a 3,0 no Google Maps sejam aceitas, para que eu foque em negócios saudáveis e com boa reputação local.
7. Como Super Admin, quero que empresas sem site próprio no Google Maps sejam priorizadas na fila de enriquecimento e cadastro, seguidas por empresas cujo link de site aponta apenas para Instagram ou WhatsApp, e só depois empresas com site próprio, para que meu orçamento da Treg e minhas ligações foquem nos leads com maior dor de catálogo digital.
8. Como Super Admin, quero que o sistema classifique automaticamente o campo "Tem site?" como "Não", "Só Instagram" (incluindo links de WhatsApp/agregadores usados no lugar de site) ou "Sim", para que eu saiba imediatamente qual argumento comercial usar na ligação.
9. Como Super Admin, quero que o sistema valide se a empresa possui pelo menos um celular brasileiro válido (DDD + 9 dígitos começando com 9), para que eu possa ligar ou chamar no WhatsApp sem perder tempo com números inválidos.
10. Como Super Admin, quero que, quando o Google Maps exibir apenas telefone fixo ou nenhum telefone, o sistema procure automaticamente um celular ou WhatsApp no Instagram da empresa, no site oficial e no cadastro do CNPJ, para que eu não perca bons leads por falta de número no Maps.
11. Como Super Admin, quero que empresas em que nenhum celular brasileiro seja encontrado após consultar todas as fontes sejam marcadas explicitamente como "Sem contato" e não consumam a cota de 25 empresas válidas, para que minha lista de ligação tenha 100% de contatos acionáveis e eu mantenha registro auditável do motivo do descarte.
12. Como Super Admin, quero que telefones principais sejam padronizados no formato `+55 DDD 9XXXX-XXXX`, para que eu possa discar ou abrir conversas no WhatsApp com um clique sem corrigir formatação.
13. Como Super Admin, quero que o sistema junte todos os telefones publicados pela empresa ou pelo dono (Google, Instagram, link do WhatsApp na bio, site e CNPJ), colocando no Telefone principal o celular com maior probabilidade de cair direto no dono e um número secundário no campo Telefone 2, para maximizar a chance de falar com o decisor na primeira tentativa.
14. Como Super Admin, quero que o sistema investigue quem é o dono ou sócio-administrador cruzando cadastro do CNPJ, bio/posts do Instagram, respostas do proprietário às avaliações do Google Maps e site da empresa, para que eu comece a ligação chamando o decisor pelo nome.
15. Como Super Admin, quero que a confiança do nome do dono seja classificada automaticamente como "Alta" quando duas ou mais fontes independentes concordarem no mesmo nome, e como "Média" quando apenas uma fonte apresentar o nome, para que eu saiba o grau de certeza antes de abordar o contato.
16. Como Super Admin, quero que o sistema nunca chute ou invente o nome de um dono quando nenhuma fonte o confirmar, deixando os campos de dono em branco e preenchendo o nome do contato com o nome da empresa, para que eu nunca passe constrangimento em ligações comerciais com dados falsos.
17. Como Super Admin, quero registrar a origem exata de onde o nome do dono foi extraído (por exemplo, "CNPJ + Instagram" ou "Resposta Google Maps"), para que eu possa auditar ou conferir a informação rapidamente.
18. Como Super Admin, quero que o sistema capture o `@` do Instagram da empresa e identifique se ela publicou nos últimos 30 dias, para que eu saiba se o negócio está comercialmente ativo nas redes sociais.
19. Como Super Admin, quero que o sistema salve o CNPJ formatado da empresa sempre que localizado, para facilitar validação cadastral e futuras integrações.
20. Como Super Admin, quero que o sistema leia as avaliações 5 estrelas mais recentes no Google Maps e extraia o primeiro nome do cliente avaliador junto com o serviço ou produto elogiado (ex.: atendimento, variedade, entrega rápida), para que eu use um quebra-gelo genuíno e personalizado na abertura da ligação.
21. Como Super Admin, quero que empresas já existentes no CRM — verificadas por correspondência de telefone normalizado ou nome da empresa normalizado — sejam ignoradas na contagem de novas válidas e não criem registros duplicados, para que eu nunca ligue duas vezes para a mesma empresa por engano e a meta de 25 seja sempre de leads inéditos.
22. Como Super Admin, quero que cada contato salvo no CRM receba automaticamente todos os campos padronizados (nome do contato, nome da empresa, telefone principal, endereço com bairro, site, fonte "Google Maps", tag "lista-maps", dono, confiança do dono, fonte do dono, telefone 2, Instagram e atividade 30 dias, CNPJ, nota Google, número de avaliações, tem site?, link do Google Maps, cliente da avaliação e serviço elogiado), para que toda a ficha de ligação fique centralizada em um único lugar.
23. Como Super Admin, quero que a campanha pause automaticamente ao completar as 5 primeiras empresas novas e válidas, exibindo o custo real gasto até o momento e a projeção estimada para atingir 25 empresas, para que eu decida com segurança se aprovo a continuação.
24. Como Super Admin, quero poder aprovar explicitamente a continuação de uma campanha pausada após o piloto de 5 empresas (ou encerrá-la com o que já foi captado), para manter controle total sobre o investimento.
25. Como Super Admin, quero que o sistema monitore em tempo real o custo real acumulado de cada chamada à Treg e pare imediatamente antes que qualquer nova chamada possa ultrapassar o teto de US\$ 0,80, exibindo tudo o que já foi cadastrado e descartado até o ponto de parada, para garantir que meu saldo nunca seja excedido.
26. Como Super Admin, quero visualizar ao final da campanha uma tabela resumo contendo empresa, dono, confiança, telefone, telefone 2, nota, avaliações, tem site e cliente da avaliação, para que eu possa começar a ligar imediatamente.
27. Como Super Admin, quero visualizar no resumo final quantos donos foram encontrados (com detalhamento de confiança Alta e Média), quantas empresas foram descartadas e agrupadas por motivo (avaliações fora da faixa, nota baixa, duplicada no CRM, "Sem contato") e o gasto total exato em dólar, para avaliar o retorno da prospecção.
28. Como Super Admin, quero poder listar, buscar, filtrar (por tag, nicho, confiança do dono, "Tem site?" e campanha) e editar manualmente contatos cadastrados no CRM, para que eu acompanhe o andamento das ligações e atualize observações após falar com cada empresa.
29. Como Super Admin, quero poder exportar a lista filtrada de contatos do CRM em formato CSV, para usar em planilhas ou ferramentas externas de discagem quando desejar.

---

## Implementation Decisions

### Arquitetura de Módulos e Domínio

- **Módulo CRM no Painel Super Admin:** O CRM de prospecção vive sob o domínio administrativo global (Super Admin), fora do escopo multi-tenant dos lojistas (`BelongsToTenant` não se aplica a contatos de prospecção comercial do dono da plataforma).
- **Separação em quatro componentes coesos:**
  1. **Gateway Único da Treg (`TregGateway`):** Único módulo que conversa via HTTP com a API da Treg (`https://treg.to/call/*`) usando o token configurado no ambiente/configuração da aplicação. Centraliza o envio de cabeçalhos de controle de custo (`X-Treg-Route-Max-Cost`), leitura do custo real retornado (`X-Treg-Cost-Micro`), tratamento de erros 4xx/429/5xx e contabilização em microdólares (`int`, onde `1_000_000 = US$ 1,00`) para evitar imprecisões de ponto flutuante.
  2. **Motor de Qualificação e Enriquecimento (`ProspectEnricher` / `ProspectFilter`):** Módulo puro responsável por:
     - Validar faixa de avaliações (`3 <= reviews <= 300`) e nota (`rating >= 3.0`).
     - Classificar presença web (`Não`, `Só Instagram`, `Sim`) analisando o campo de website do Google Maps (URLs vazias $\rightarrow$ `Não`; domínios de Instagram, WhatsApp `wa.me`/`api.whatsapp.com`, Linktree e equivalentes de bio $\rightarrow$ `Só Instagram`; demais domínios próprios $\rightarrow$ `Sim`).
     - Ordenar a fila de candidatas por prioridade (`Não` $\rightarrow$ `Só Instagram` $\rightarrow$ `Sim`) antes de investir chamadas pagas de enriquecimento.
     - Extrair e normalizar telefones brasileiros, distinguindo celular válido (DDD válido + 9 dígitos iniciando com `9`, normalizado para `+55 DDD 9XXXX-XXXX` para exibição e dígitos canônicos para deduplicação) de telefone fixo.
     - Priorizar para o Telefone principal o celular com maior probabilidade de contato direto com o dono (celular encontrado na bio/WhatsApp do Instagram ou no cadastro do CNPJ quando distinto do fixo/recepção do Google, com fallback para celular do Google), alocando o segundo número relevante em Telefone 2.
     - Cruzar nomes de possíveis sócios/donos normalizados (removendo acentos, pontuação e diferenças de caixa; comparando primeiro nome + sobrenome ou nome completo) entre as 4 fontes independentes (CNPJ, Instagram bio/posts, resposta do proprietário nas avaliações do Google e site), atribuindo `Alta` para $\ge 2$ fontes concordantes, `Média` para exatamente 1 fonte e `null` quando nenhuma evidência confiável existir — sem jamais inferir ou adivinhar nomes.
     - Selecionar a avaliação 5 estrelas mais recente com texto relevante para extrair o primeiro nome do avaliador e um resumo curto do serviço/produto elogiado.
  3. **Orquestrador de Campanha (`ProspectingCampaignRunner`):** Gerencia o ciclo de vida da execução com máquina de estados explícita (`running_pilot` $\rightarrow$ `awaiting_approval` $\rightarrow$ `running_full` $\rightarrow$ `completed` | `budget_stopped` | `failed`):
     - Executa buscas no Google Maps por nicho/termos relacionados na região configurada.
     - Deduplica candidatas antes de enriquecer (contra empresas já descartadas na mesma campanha e contra todos os contatos já existentes no CRM por telefone canônico ou nome da empresa normalizado).
     - Antes de cada chamada paga à Treg, verifica se `spent_micro + estimated_call_micro <= budget_cap_micro`. Caso a próxima chamada possa ultrapassar o teto (padrão `800_000` microdólares = US\$ 0,80), transiciona imediatamente para `budget_stopped`, persiste o estado e retorna tudo o que já foi cadastrado.
     - Ao atingir a marca do lote piloto (5 empresas novas e válidas cadastradas), transiciona para `awaiting_approval`, calcula o custo médio real por empresa válida e a projeção para 25 empresas, e aguarda aprovação explícita do Super Admin para retomar de onde parou sem perder o pool de candidatas já descobertas nem refazer buscas pagas já efetuadas.
  4. **CRM Super Admin (Controller + Views + Comando Artisan):**
     - Interface web no Painel Super Admin para criar/aprovar/acompanhar campanhas de prospecção, visualizar o relatório final (tabela completa, contadores de donos, descartes por motivo e custo real), navegar/filtrar/editar contatos do CRM e exportar CSV.
     - Comando Artisan equivalente para disparar, inspecionar e aprovar a continuação de campanhas diretamente pelo terminal, reutilizando exatamente o mesmo orquestrador.

### Mudanças de Schema

- **Tabela de Contatos do CRM (`crm_contacts`):**
  - Identificação principal: `id`, `contact_name` (nome do dono se confiança Alta/Média; senão nome da empresa), `company_name`, `company_name_normalized` (indexado para deduplicação), `primary_phone` (formato `+55 DDD 9XXXX-XXXX`), `primary_phone_digits` (indexado para deduplicação), `secondary_phone` (nullable), `address`, `website` (nullable), `source` (padrão `Google Maps`), `tag` (padrão `lista-maps`), `niche` (nullable).
  - Enriquecimento: `owner_name` (nullable), `owner_confidence` (`Alta` | `Média` | null), `owner_source` (nullable), `instagram_handle` (nullable), `instagram_active_30d` (boolean nullable), `cnpj` (nullable), `google_rating` (decimal 2,1 nullable), `google_reviews_count` (integer nullable), `has_website` (`Sim` | `Não` | `Só Instagram`), `google_maps_url` (nullable), `review_customer_name` (nullable), `review_praised_service` (nullable).
  - Gestão operacional: `campaign_id` (FK nullable para rastrear de qual rodada veio), `status` (`novo` | `contatado` | `interessado` | `descartado`), `notes` (text nullable), `timestamps`.
- **Tabela de Campanhas de Prospecção (`prospecting_campaigns`):**
  - Configuração: `id`, `name`, `niches` (JSON), `region`, `target_count` (padrão 25), `pilot_count` (padrão 5), `budget_cap_micro` (integer, padrão `800000`).
  - Estado & Métricas: `status` (`running_pilot` | `awaiting_approval` | `running_full` | `completed` | `budget_stopped` | `failed`), `spent_micro` (integer default 0), `valid_created_count` (integer default 0), `discarded_count` (integer default 0), `discard_reasons_summary` (JSON), `candidate_pool` (JSON com candidatas restantes priorizadas para retomada pós-piloto sem re-buscar no Maps), `approved_at` (timestamp nullable), `finished_at` (timestamp nullable), `timestamps`.
- **Tabela de Registro de Candidatas / Descartes (`prospecting_candidates`):**
  - Registra cada empresa avaliada na campanha (`campaign_id`, `company_name`, `google_maps_url`, `status`: `created` | `discarded` | `duplicate` | `no_contact`, `discard_reason`, `contact_id` nullable, `cost_micro`, `timestamps`) para auditoria exata do relatório final e marcação explícita de `"Sem contato"`.

### Estratégia de Ferramentas Treg & Economia de Custo

- **Descoberta (Google Maps):** usar `treg.google.serp.maps` com `country: "br"` e `language: "pt"`, com cabeçalho de teto de custo por chamada (`X-Treg-Route-Max-Cost: 0.02`) para priorizar provedores econômicos (`crawl4ai` ~US\$ 0,00023 / `anyapi` ~US\$ 0,00175 / `dataforseo` ~US\$ 0,002) e evitar saltos caros desnecessários.
- **Avaliações Google Maps:** usar `treg.google.maps.reviews` (a partir de ~US\$ 0,00014 por local) somente para empresas que passaram nos filtros de nota, faixa de avaliações e deduplicação — obtendo em uma única chamada tanto as avaliações 5 estrelas recentes (cliente + serviço elogiado) quanto eventuais respostas do proprietário (possível fonte do nome do dono).
- **Instagram:** quando o `@` for descoberto no Maps, no site ou em busca leve, consultar `treg.instagram.user.profile` (~US\$ 0,00084) para bio/link WhatsApp/dono e `treg.instagram.user.posts` (~US\$ 0,0009) para verificar postagens nos últimos 30 dias e menções de dono.
- **Site & CNPJ:** usar `treg.web.extract` para ler site próprio (quando houver) e busca orgânica/registro público (`treg.web.search` ou consulta pública gratuita de CNPJ quando o número for identificado) antes de recorrer a provedores pagos de registro empresarial, preservando o orçamento dentro dos US\$ 0,80.

---

## Testing Decisions

- **O que define um bom teste nesta feature:** Os testes devem validar exclusivamente o **comportamento externo observável** (entrada via endpoints do Super Admin, comando Artisan ou interface pública do orquestrador $\rightarrow$ efeitos no banco real do CRM, transições de status da campanha, contadores de custo e conteúdo do relatório final), sem acoplar testes a métodos privados ou detalhes internos de parsing.
- **Seam único de teste:** Todas as chamadas externas à Treg são interceptadas na borda HTTP via `Http::fake()` (testando inclusive a leitura real do cabeçalho `X-Treg-Cost-Micro`, tratamento de falhas e aplicação dos cabeçalhos de teto de custo). Todo o restante — filtros, normalização de telefone, deduplicação no CRM, cálculo de confiança do dono, máquina de estados do piloto, parada por orçamento, persistência Eloquent e renderização das telas do Super Admin — roda sem mocks contra o banco de testes real.
- **Módulos e comportamentos cobertos por testes de feature (Pest):**
  - **Controle de Acesso:** Super Admin acessa o CRM e campanhas; usuários comuns (`direct` e `erp`) e visitantes recebem `403`/`302`.
  - **Filtros & Priorização:** Rejeição de empresas com `< 3` ou `> 300` avaliações e nota `< 3,0`; priorização estrita de `Não` (sem site) $\rightarrow$ `Só Instagram` $\rightarrow$ `Sim`; fallback de busca de celular no Instagram/site/CNPJ quando Google só tem fixo; marcação `"Sem contato"` quando nenhum celular brasileiro é encontrado sem contabilizar na meta de 25.
  - **Enriquecimento & Confiança do Dono:** Classificação `Alta` quando 2+ fontes confirmam o mesmo nome (mesmo com acentuação/caixa diferente), `Média` com 1 fonte, campos vazios e `contact_name = company_name` quando nenhuma fonte confirma; extração de cliente 5 estrelas + serviço elogiado; verificação de postagem no Instagram nos últimos 30 dias; formatação `+55 DDD 9XXXX-XXXX` e separação Telefone principal vs Telefone 2.
  - **Deduplicação:** Empresas já cadastradas no CRM com mesmo telefone canônico ou mesmo nome normalizado são ignoradas sem criar duplicatas e sem contar na meta de 5 ou 25.
  - **Governança de Orçamento & Gate do Piloto:** Pausa obrigatória ao completar 5 empresas válidas com cálculo correto de custo gasto e projeção para 25; retomada após aprovação completando até 25 sem repetir buscas pagas; interrupção imediata em `budget_stopped` quando a próxima chamada excederia US\$ 0,80 preservando os contatos já salvos.
  - **Relatório & Exportação:** Presença de todas as colunas exigidas na tabela final, contagem correta de donos encontrados, contagem e motivos de descartes, gasto total exato e download CSV válido.
- **Prior art na codebase:** Seguir o padrão consolidado de Feature Tests em Pest já utilizado nas suítes de Super Admin (validação de permissões e telas administrativas) e de fluxos ponta a ponta da plataforma (banco real, factories de usuário e asserções HTTP/Eloquent).

---

## Out of Scope

- Integração bidirecional com CRMs externos de terceiros (HubSpot, Pipedrive, Kommo, RD Station) neste primeiro momento — embora o modelo de contato permita adicionar um adaptador de exportação/sincronização posteriormente.
- Envio automatizado de mensagens em massa no WhatsApp ou disparo automático de ligações/e-mails frios a partir do CRM.
- Criação automática de contas de lojista (tenants) no ZapCatálogo a partir de um contato do CRM sem ação explícita de conversão.
- Consulta de dados pessoais privados fora de fontes públicas/publicadas pela própria empresa ou sócios (respeitando estritamente dados empresariais públicos e contatos divulgados pelo negócio).

---

## Further Notes

- **Uso imediato vs. implementação da feature:** Esta spec cobre a construção definitiva do módulo CRM + pipeline de prospecção no ZapCatálogo para execuções recorrentes e auditáveis. Caso você também queira rodar **já agora** um lote piloto manual/assistido de 5 empresas via CLI da Treg para testar a qualidade dos dados reais em Palmas-TO antes de codar o módulo, isso pode ser feito separadamente respeitando os mesmos filtros e o teto de US\$ 0,80.
- **Próximo passo natural:** Caso queira quebrar esta spec em tickets incrementais prontos para implementação (`/to-tickets`), ela se divide naturalmente em: (1) Schema do CRM + Painel CRUD no Super Admin, (2) Gateway Treg + Filtros/Normalizadores, (3) Orquestrador com Piloto/Orçamento/Enriquecimento, e (4) Relatório Final + Exportação CSV + Testes E2E.
