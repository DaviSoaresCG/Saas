# 01 — Base do CRM de Prospecção no Painel Super Admin

**What to build:** O Super Admin acessa uma área dedicada de CRM de Prospecção dentro do Painel Super Admin para visualizar, cadastrar, buscar, filtrar, editar e exportar contatos de empresas prospectadas. Cada contato armazena todos os campos padronizados de prospecção (nome do contato, nome da empresa, telefone principal no formato `+55 DDD 9XXXX-XXXX`, telefone 2, endereço com bairro, site, fonte do contato com padrão `Google Maps`, tag com padrão `lista-maps`, nicho, dono, confiança do dono, fonte do dono, Instagram e atividade nos últimos 30 dias, CNPJ, nota Google, número de avaliações, classificação `Tem site?` entre `Sim`, `Não` ou `Só Instagram`, link do Google Maps, cliente da avaliação, serviço elogiado, status de atendimento e observações). O CRM impede duplicidades por telefone principal normalizado ou nome da empresa normalizado, é totalmente isolado do escopo multi-tenant dos lojistas e permanece inacessível para contas comuns (`direct` e `erp`).

**Blocked by:** Nenhum — pode começar imediatamente.

**Status:** completed

- [x] Apenas usuários com permissão de Super Admin conseguem acessar o CRM; lojistas (`direct` ou `erp`) e visitantes recebem bloqueio (`403` ou redirecionamento para login).
- [x] A tabela e o modelo de contatos do CRM armazenam todos os campos obrigatórios e complementares definidos na spec, incluindo colunas normalizadas e indexadas para deduplicação por telefone e por nome da empresa.
- [x] O Super Admin consegue listar contatos paginados, buscar por nome/empresa/telefone/CNPJ/Instagram e filtrar por tag, nicho, confiança do dono, classificação `Tem site?` e status comercial.
- [x] O Super Admin consegue visualizar detalhes e editar manualmente qualquer contato do CRM (incluindo status de ligação e observações), preservando a padronização de telefone e validação de duplicidade.
- [x] A verificação de duplicidade reconhece como duplicata qualquer empresa com o mesmo telefone principal normalizado ou mesmo nome da empresa normalizado (ignorando acentos, pontuação e caixa).
- [x] O Super Admin consegue exportar a lista filtrada de contatos do CRM em formato CSV válido contendo todas as colunas padronizadas.
- [x] Testes de feature em Pest contra o banco real cobrem controle de acesso, criação/edição, filtros, deduplicação por telefone e por nome, e exportação CSV.
