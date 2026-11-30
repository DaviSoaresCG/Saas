<x-super-admin-layout title="Relatório da Campanha #{{ $campaign->id }} - CRM">
    <div class="space-y-8">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2 mb-1">
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ $campaign->status === \App\Models\ProspectingCampaign::STATUS_BUDGET_STOPPED ? 'bg-amber-500/15 text-amber-300 border border-amber-500/30' : ($campaign->status === \App\Models\ProspectingCampaign::STATUS_FAILED ? 'bg-rose-500/15 text-rose-300 border border-rose-500/30' : 'bg-purple-500/15 text-purple-300 border border-purple-500/30') }}">
                        {{ $campaign->status }}
                    </span>
                    <span class="text-xs text-slate-400">{{ $campaign->region }}</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-white">{{ $campaign->name }}</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('superadmin.crm.export', ['campaign_id' => $campaign->id]) }}"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-slate-200 bg-slate-800 hover:bg-slate-700 border border-slate-700">
                    <i data-lucide="download" class="h-4 w-4 text-emerald-400"></i>
                    Exportar CSV da Campanha
                </a>
                <a href="{{ route('superadmin.crm.campaigns.index') }}"
                   class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-300 bg-slate-800 hover:bg-slate-700 border border-slate-700">
                    Voltar
                </a>
            </div>
        </div>

        <!-- Gate de Aprovação do Lote Piloto -->
        @if($campaign->status === \App\Models\ProspectingCampaign::STATUS_AWAITING_APPROVAL)
            <div class="p-6 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="space-y-1">
                    <p class="text-sm font-extrabold text-emerald-200">
                        Lote piloto concluído ({{ $campaign->valid_created_count }} empresas válidas) — aguardando sua aprovação
                    </p>
                    <p class="text-xs text-emerald-100/80">
                        Gasto real até agora: <strong class="font-mono">US$ {{ number_format($report['costs']['spent_usd'], 4, ',', '.') }}</strong>
                        • Projeção para completar {{ $campaign->target_count }} empresas:
                        <strong class="font-mono">US$ {{ number_format($report['costs']['projected_usd'], 4, ',', '.') }}</strong>
                        (teto rígido: US$ {{ number_format($report['costs']['cap_usd'], 2, ',', '.') }}).
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <form method="POST" action="{{ route('superadmin.crm.campaigns.approve', $campaign) }}" x-data="{ submitting: false }" @submit="submitting = true">
                        @csrf
                        <button type="submit" :disabled="submitting"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 disabled:opacity-60 shadow-lg shadow-emerald-600/25 cursor-pointer">
                            <i data-lucide="check" class="h-4 w-4"></i>
                            Aprovar e Continuar até {{ $campaign->target_count }}
                        </button>
                    </form>
                    <form method="POST" action="{{ route('superadmin.crm.campaigns.finish', $campaign) }}"
                          onsubmit="return confirm('Encerrar esta campanha mantendo apenas os contatos já cadastrados?');">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-200 bg-slate-800 hover:bg-slate-700 border border-slate-700 cursor-pointer">
                            Encerrar com o Lote Piloto
                        </button>
                    </form>
                </div>
            </div>
        @endif

        <!-- Banner de Interrupção por Teto de Orçamento -->
        @if($campaign->status === \App\Models\ProspectingCampaign::STATUS_BUDGET_STOPPED)
            <div class="p-5 rounded-2xl border border-amber-500/40 bg-amber-500/10 text-amber-100 space-y-1">
                <p class="text-sm font-extrabold text-amber-200 flex items-center gap-2">
                    <i data-lucide="shield-alert" class="h-4 w-4 text-amber-400"></i>
                    Interrompida pelo teto de orçamento (US$ {{ number_format($report['costs']['cap_usd'], 2, ',', '.') }})
                </p>
                <p class="text-xs text-amber-100/80">
                    A campanha foi parada automaticamente antes de ultrapassar o limite configurado (gasto real: US$ {{ number_format($report['costs']['spent_usd'], 4, ',', '.') }}).
                    Todos os {{ $campaign->valid_created_count }} contatos válidos e {{ $report['discards']['total'] }} descartes registrados até a parada foram preservados abaixo.
                </p>
            </div>
        @endif

        @if($campaign->last_error)
            <div class="p-4 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-200 text-xs">
                <strong class="font-bold text-rose-100">Último erro da integração Treg:</strong> {{ $campaign->last_error }}
            </div>
        @endif

        <!-- Resumo Gerencial (KPIs) -->
        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs uppercase tracking-wider text-slate-400">Empresas Válidas</p>
                <p class="text-3xl font-black text-emerald-400 mt-1.5">{{ $campaign->valid_created_count }} / {{ $campaign->target_count }}</p>
            </div>
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs uppercase tracking-wider text-slate-400">Donos Encontrados</p>
                <p class="text-3xl font-black text-white mt-1.5">{{ $report['owners']['total'] }}</p>
                <p class="text-[11px] text-slate-400 mt-1">
                    Alta: <strong class="text-emerald-300">{{ $report['owners']['alta'] }}</strong> •
                    Média: <strong class="text-amber-300">{{ $report['owners']['media'] }}</strong>
                </p>
            </div>
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs uppercase tracking-wider text-slate-400">Descartadas</p>
                <p class="text-3xl font-black text-slate-200 mt-1.5">{{ $report['discards']['total'] }}</p>
            </div>
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs uppercase tracking-wider text-slate-400">Gasto Total</p>
                <p class="text-2xl font-black text-amber-400 mt-1.5 font-mono">
                    US$ {{ number_format($report['costs']['spent_usd'], 4, ',', '.') }}
                </p>
                <p class="text-[11px] text-slate-400 mt-1">Teto: US$ {{ number_format($report['costs']['cap_usd'], 2, ',', '.') }}</p>
            </div>
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs uppercase tracking-wider text-slate-400">Projeção p/ {{ $campaign->target_count }}</p>
                <p class="text-2xl font-black text-purple-400 mt-1.5 font-mono">
                    US$ {{ number_format($report['costs']['projected_usd'], 4, ',', '.') }}
                </p>
            </div>
        </div>

        <!-- Tabela Consolidada para Ligação (9 colunas exigidas) -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
                <h2 class="text-sm font-bold text-white">Lista Pronta para Ligação ({{ count($report['table_rows']) }})</h2>
                <a href="{{ route('superadmin.crm.index', ['campaign_id' => $campaign->id]) }}"
                   class="text-xs font-semibold text-purple-400 hover:underline">
                    Abrir no CRM completo
                </a>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-950/80 text-slate-400 uppercase tracking-wider border-b border-slate-800">
                        <tr>
                            <th class="px-4 py-3">Empresa</th>
                            <th class="px-4 py-3">Dono</th>
                            <th class="px-4 py-3">Confiança</th>
                            <th class="px-4 py-3">Telefone</th>
                            <th class="px-4 py-3">Telefone 2</th>
                            <th class="px-4 py-3">Nota</th>
                            <th class="px-4 py-3">Avaliações</th>
                            <th class="px-4 py-3">Tem Site?</th>
                            <th class="px-4 py-3">Cliente da Avaliação</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @forelse($report['table_rows'] as $row)
                            <tr class="hover:bg-slate-800/40">
                                <td class="px-4 py-3 font-bold text-white">
                                    <a href="{{ route('superadmin.crm.show', $row['contact_id']) }}" class="hover:text-purple-400">
                                        {{ $row['empresa'] }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-slate-200">{{ $row['dono'] }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    @if($row['confianca'] === 'Alta')
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">Alta</span>
                                    @elseif($row['confianca'] === 'Média')
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">Média</span>
                                    @else
                                        <span class="text-slate-500">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-mono text-emerald-300 whitespace-nowrap">{{ $row['telefone'] }}</td>
                                <td class="px-4 py-3 font-mono text-slate-400 whitespace-nowrap">{{ $row['telefone_2'] }}</td>
                                <td class="px-4 py-3 font-bold text-amber-400 whitespace-nowrap">{{ $row['nota'] }}</td>
                                <td class="px-4 py-3 text-slate-300 whitespace-nowrap">{{ $row['avaliacoes'] }}</td>
                                <td class="px-4 py-3 whitespace-nowrap">{{ $row['tem_site'] }}</td>
                                <td class="px-4 py-3">
                                    @if($row['cliente_nome'] || $row['servico_elogiado'])
                                        @if($row['cliente_nome'])
                                            <div class="font-semibold text-slate-200">{{ $row['cliente_nome'] }}</div>
                                        @endif
                                        @if($row['servico_elogiado'])
                                            <div class="text-[11px] text-slate-400">{{ $row['servico_elogiado'] }}</div>
                                        @endif
                                    @else
                                        <span class="text-slate-500">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-4 py-8 text-center text-slate-400">Nenhum contato cadastrado nesta campanha.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Auditoria de Descartes por Motivo -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800 space-y-3">
                <h2 class="text-sm font-bold text-white">Auditoria de Descartes ({{ $report['discards']['total'] }})</h2>
                @if(!empty($report['discards']['by_reason']))
                    <div class="flex flex-wrap gap-2">
                        @foreach($report['discards']['by_reason'] as $reason => $count)
                            <span class="px-3 py-1 rounded-full text-xs font-semibold bg-slate-800 text-slate-200 border border-slate-700">
                                {{ $reason }}: <strong class="text-white">{{ $count }}</strong>
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>

            @if($report['discards']['items']->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-950/80 text-slate-400 uppercase tracking-wider border-b border-slate-800">
                            <tr>
                                <th class="px-4 py-3">Empresa</th>
                                <th class="px-4 py-3">Nicho</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Motivo do Descarte</th>
                                <th class="px-4 py-3">Link Google Maps</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800/80">
                            @foreach($report['discards']['items'] as $discard)
                                <tr class="hover:bg-slate-800/40">
                                    <td class="px-4 py-3 font-semibold text-slate-200">{{ $discard->company_name }}</td>
                                    <td class="px-4 py-3 text-slate-400">{{ $discard->niche ?: '—' }}</td>
                                    <td class="px-4 py-3">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-slate-300 border border-slate-700">
                                            {{ $discard->status }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-amber-300">{{ $discard->discard_reason ?: '—' }}</td>
                                    <td class="px-4 py-3">
                                        @if($discard->google_maps_url && preg_match('/^https?:\/\//i', $discard->google_maps_url))
                                            <a href="{{ $discard->google_maps_url }}" target="_blank" rel="noopener noreferrer" class="text-purple-400 hover:underline">
                                                Abrir Maps
                                            </a>
                                        @else
                                            <span class="text-slate-500">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-super-admin-layout>
