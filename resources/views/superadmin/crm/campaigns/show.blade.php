<x-super-admin-layout title="Campanha #{{ $campaign->id }} - CRM">
    <div class="space-y-8">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30">
                        {{ $campaign->status }}
                    </span>
                    <span class="text-xs text-slate-400">{{ $campaign->region }}</span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-white">{{ $campaign->name }}</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($campaign->status === \App\Models\ProspectingCampaign::STATUS_AWAITING_APPROVAL)
                    <form method="POST" action="{{ route('superadmin.crm.campaigns.approve', $campaign) }}">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 shadow-lg shadow-emerald-600/25 cursor-pointer">
                            <i data-lucide="check" class="h-4 w-4"></i>
                            Aprovar e Continuar até {{ $campaign->target_count }}
                        </button>
                    </form>
                @endif
                <a href="{{ route('superadmin.crm.export', ['campaign_id' => $campaign->id]) }}"
                   class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-200 bg-slate-800 hover:bg-slate-700 border border-slate-700">
                    Exportar CSV da Campanha
                </a>
                <a href="{{ route('superadmin.crm.campaigns.index') }}"
                   class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-300 bg-slate-800 hover:bg-slate-700 border border-slate-700">
                    Voltar
                </a>
            </div>
        </div>

        <!-- KPIs da Campanha -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs uppercase tracking-wider text-slate-400">Empresas Válidas</p>
                <p class="text-3xl font-black text-emerald-400 mt-1.5">{{ $campaign->valid_created_count }} / {{ $campaign->target_count }}</p>
            </div>
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs uppercase tracking-wider text-slate-400">Descartadas / Duplicadas</p>
                <p class="text-3xl font-black text-slate-200 mt-1.5">{{ $campaign->discarded_count }}</p>
            </div>
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs uppercase tracking-wider text-slate-400">Gasto Real / Teto</p>
                <p class="text-2xl font-black text-amber-400 mt-1.5 font-mono">
                    US$ {{ number_format($campaign->spentUsd(), 4, ',', '.') }}
                </p>
                <p class="text-[11px] text-slate-400 mt-1">Teto: US$ {{ number_format($campaign->budgetCapUsd(), 2, ',', '.') }}</p>
            </div>
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs uppercase tracking-wider text-slate-400">Projeção p/ {{ $campaign->target_count }}</p>
                <p class="text-2xl font-black text-purple-400 mt-1.5 font-mono">
                    US$ {{ number_format($campaign->projectedTotalUsd(), 4, ',', '.') }}
                </p>
            </div>
        </div>

        @if($campaign->last_error)
            <div class="p-4 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-200 text-xs">
                <strong class="font-bold text-rose-100">Último erro da integração Treg:</strong> {{ $campaign->last_error }}
            </div>
        @endif

        @if(!empty($campaign->discard_reasons_summary))
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <h2 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Descartes por Motivo</h2>
                <div class="flex flex-wrap gap-2">
                    @foreach($campaign->discard_reasons_summary as $reason => $count)
                        <span class="px-3 py-1 rounded-full text-xs font-semibold bg-slate-800 text-slate-200 border border-slate-700">
                            {{ $reason }}: <strong class="text-white">{{ $count }}</strong>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Contatos Cadastrados -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-800">
                <h2 class="text-sm font-bold text-white">Contatos Cadastrados nesta Campanha ({{ $contacts->count() }})</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-950/80 text-slate-400 uppercase tracking-wider border-b border-slate-800">
                        <tr>
                            <th class="px-4 py-3">Empresa</th>
                            <th class="px-4 py-3">Dono / Confiança</th>
                            <th class="px-4 py-3">Telefone</th>
                            <th class="px-4 py-3">Telefone 2</th>
                            <th class="px-4 py-3">Nota / Avaliações</th>
                            <th class="px-4 py-3">Tem Site?</th>
                            <th class="px-4 py-3">Cliente 5★</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @forelse($contacts as $contact)
                            <tr class="hover:bg-slate-800/40">
                                <td class="px-4 py-3 font-bold text-white">
                                    <a href="{{ route('superadmin.crm.show', $contact) }}" class="hover:text-purple-400">
                                        {{ $contact->company_name }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-slate-300">
                                    {{ $contact->owner_name ? "{$contact->owner_name} ({$contact->owner_confidence})" : '—' }}
                                </td>
                                <td class="px-4 py-3 font-mono text-emerald-300">{{ $contact->primary_phone }}</td>
                                <td class="px-4 py-3 font-mono text-slate-400">{{ $contact->secondary_phone ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    {{ $contact->google_rating !== null ? number_format($contact->google_rating, 1, ',', '') : '—' }}
                                    ({{ $contact->google_reviews_count ?? 0 }})
                                </td>
                                <td class="px-4 py-3">{{ $contact->has_website }}</td>
                                <td class="px-4 py-3">{{ $contact->review_customer_name ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-400">Nenhum contato cadastrado ainda.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-super-admin-layout>
