# 04 — Relatório final da campanha, auditoria de descartes e testes E2E completos

**What to build:** Ao pausar no lote piloto de 5 empresas, interromper pelo teto de orçamento de US\$ 0,80 ou finalizar o cadastro das 25 empresas novas e válidas, o Super Admin visualiza — tanto na tela da campanha no Painel Super Admin quanto na saída do comando Artisan — o relatório gerencial consolidado pronto para uso comercial. O relatório exibe a tabela completa de ligação (empresa, dono, confiança, telefone, telefone 2, nota, avaliações, tem site e cliente da avaliação), quantos donos foram encontrados (com recorte por confiança Alta e Média), quantas empresas foram descartadas e agrupadas por motivo (fora da faixa de avaliações, nota abaixo de 3,0, duplicada no CRM e `"Sem contato"`), o gasto total exato em US\$ (e a projeção para 25 quando pausado no piloto), além de atalhos diretos para abrir o contato no CRM ou exportar a lista da campanha em CSV. Uma suíte de testes ponta a ponta cobre o ciclo inteiro do piloto à conclusão de 25 empresas e o cenário de parada segura por teto de orçamento.

**Blocked by:** 03 — Enriquecimento multi-fonte de dono, telefones, Instagram, CNPJ e avaliação 5 estrelas

**Status:** ready-for-agent

- [ ] A visualização da campanha no Painel Super Admin e a saída do comando Artisan exibem a tabela consolidada com as colunas exigidas: empresa, dono, confiança, telefone, telefone 2, nota, avaliações, tem site e cliente da avaliação (com serviço elogiado acessível).
- [ ] O resumo gerencial apresenta exatamente quantos donos foram encontrados (total, confiança Alta e confiança Média), quantas empresas válidas foram cadastradas, quantas foram descartadas com o detalhamento por motivo e o gasto total exato em US\$.
- [ ] Quando a campanha está pausada em `awaiting_approval` após o piloto de 5 empresas, o relatório exibe o custo real das 5, a projeção de custo para completar 25 e ações claras para aprovar a continuação ou encerrar ali.
- [ ] Quando a campanha é interrompida em `budget_stopped` para não ultrapassar US\$ 0,80, o relatório indica claramente o motivo da parada e apresenta integralmente todos os contatos já cadastrados e descartes registrados até aquele momento.
- [ ] O Super Admin consegue exportar em CSV os contatos filtrados especificamente por aquela campanha.
- [ ] Testes E2E em Pest com `Http::fake()` validam duas jornadas completas: (1) piloto de 5 empresas $\rightarrow$ pausa com projeção $\rightarrow$ aprovação $\rightarrow$ conclusão de 25 empresas novas válidas com deduplicação e relatório fiel; e (2) interrupção automática antes de estourar US\$ 0,80 preservando contatos e relatório completo.
