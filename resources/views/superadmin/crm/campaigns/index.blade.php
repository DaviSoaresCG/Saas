<x-super-admin-layout title="Campanhas de Prospecção - CRM">
    <div class="space-y-8">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-white">Campanhas Google Maps (Treg)</h1>
                <p class="text-sm text-slate-400 mt-1">
                    Inicie campanhas com lote piloto de 5 empresas, projeção de custo e teto rígido de orçamento.
                </p>
            </div>
            <a href="{{ route('superadmin.crm.index') }}"
               class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-300 bg-slate-800 hover:bg-slate-700 border border-slate-700">
                Voltar ao CRM
            </a>
        </div>

        <!-- Nova Campanha -->
        <form method="POST" action="{{ route('superadmin.crm.campaigns.store') }}"
              class="p-6 rounded-2xl border border-slate-800 bg-slate-900/60 space-y-5">
            @csrf
            <h2 class="text-sm font-bold uppercase tracking-wider text-emerald-400">Nova Campanha (Executa Piloto Primeiro)</h2>

            @if ($errors->any())
                <div class="p-4 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-200 text-xs">
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-6 gap-4">
                <div class="lg:col-span-3">
                    <label for="name" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Nome da Campanha *</label>
                    <input type="text" name="name" id="name" required value="{{ old('name', 'Palmas TO - ' . now()->format('d/m')) }}"
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white">
                </div>
                <div class="lg:col-span-3">
                    <label for="region" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Região *</label>
                    <input type="text" name="region" id="region" required value="{{ old('region', $defaultRegion) }}"
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white">
                </div>
                <div class="lg:col-span-6">
                    <label for="niches" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Nichos (separados por vírgula)</label>
                    <input type="text" name="niches" id="niches" value="{{ old('niches', $defaultNiches) }}"
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white">
                </div>
                <div class="lg:col-span-2">
                    <label for="pilot_count" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Lote Piloto</label>
                    <input type="number" name="pilot_count" id="pilot_count" min="1" max="50" required value="{{ old('pilot_count', 5) }}"
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white">
                </div>
                <div class="lg:col-span-2">
                    <label for="target_count" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Meta Total Válidas</label>
                    <input type="number" name="target_count" id="target_count" min="1" max="100" required value="{{ old('target_count', 25) }}"
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white">
                </div>
                <div class="lg:col-span-2">
                    <label for="budget_cap_usd" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Teto Máximo (US$)</label>
                    <input type="number" step="0.05" min="0.05" max="10" name="budget_cap_usd" id="budget_cap_usd" required value="{{ old('budget_cap_usd', '0.80') }}"
                           class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white">
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 shadow-lg shadow-emerald-600/25 cursor-pointer">
                    <i data-lucide="play" class="h-4 w-4"></i>
                    Rodar Lote Piloto
                </button>
            </div>
        </form>

        <!-- Lista de Campanhas -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-950/80 text-slate-400 uppercase tracking-wider border-b border-slate-800">
                        <tr>
                            <th class="px-4 py-3.5">Campanha</th>
                            <th class="px-4 py-3.5">Região</th>
                            <th class="px-4 py-3.5">Status</th>
                            <th class="px-4 py-3.5">Válidas / Meta</th>
                            <th class="px-4 py-3.5">Descartadas</th>
                            <th class="px-4 py-3.5">Gasto / Teto</th>
                            <th class="px-4 py-3.5 text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @forelse($campaigns as $campaign)
                            <tr class="hover:bg-slate-800/40">
                                <td class="px-4 py-3.5 font-bold text-white">
                                    <a href="{{ route('superadmin.crm.campaigns.show', $campaign) }}" class="hover:text-purple-400">
                                        {{ $campaign->name }}
                                    </a>
                                </td>
                                <td class="px-4 py-3.5 text-slate-300">{{ $campaign->region }}</td>
                                <td class="px-4 py-3.5">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-slate-200 border border-slate-700">
                                        {{ $campaign->status }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 font-mono text-emerald-300">{{ $campaign->valid_created_count }} / {{ $campaign->target_count }}</td>
                                <td class="px-4 py-3.5 font-mono text-slate-400">{{ $campaign->discarded_count }}</td>
                                <td class="px-4 py-3.5 font-mono text-amber-300">
                                    US$ {{ number_format($campaign->spentUsd(), 4, ',', '.') }} / US$ {{ number_format($campaign->budgetCapUsd(), 2, ',', '.') }}
                                </td>
                                <td class="px-4 py-3.5 text-right">
                                    <a href="{{ route('superadmin.crm.campaigns.show', $campaign) }}"
                                       class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white font-semibold">
                                        Abrir
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-10 text-center text-slate-400">
                                    Nenhuma campanha executada ainda.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($campaigns->hasPages())
                <div class="px-4 py-3 border-t border-slate-800">
                    {{ $campaigns->links() }}
                </div>
            @endif
        </div>
    </div>
</x-super-admin-layout>
