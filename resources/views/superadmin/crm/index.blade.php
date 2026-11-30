<x-super-admin-layout title="CRM de Prospecção">
    <div class="space-y-8">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                        <i data-lucide="target" class="h-3 w-3"></i>
                        Prospecção Ativa
                    </span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                    CRM de Prospecção
                </h1>
                <p class="text-sm text-slate-400 mt-1">
                    Gerencie empresas prospectadas, dados dos decisores, telefones padronizados e ganchos de ligação.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('superadmin.crm.campaigns.index') }}"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500 shadow-lg shadow-emerald-600/25 transition-all">
                    <i data-lucide="radar" class="h-4 w-4"></i>
                    Campanhas Maps
                </a>
                <a href="{{ route('superadmin.crm.export', array_filter($filters, fn ($v) => $v !== null && $v !== '')) }}"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-slate-200 bg-slate-800 hover:bg-slate-700 border border-slate-700 transition-all">
                    <i data-lucide="download" class="h-4 w-4 text-emerald-400"></i>
                    Exportar CSV
                </a>
                <a href="{{ route('superadmin.crm.create') }}"
                   class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold text-white bg-purple-600 hover:bg-purple-500 shadow-lg shadow-purple-600/25 transition-all">
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    Novo Contato
                </a>
            </div>
        </div>

        <!-- Stats -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Total no CRM</p>
                <p class="text-3xl font-black text-white mt-1.5 tabular-nums">{{ $stats['total'] }}</p>
            </div>
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Donos Identificados</p>
                <p class="text-3xl font-black text-emerald-400 mt-1.5 tabular-nums">{{ $stats['with_owner'] }}</p>
            </div>
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Sem Site</p>
                <p class="text-3xl font-black text-amber-400 mt-1.5 tabular-nums">{{ $stats['without_website'] }}</p>
            </div>
            <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/60">
                <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Só Instagram</p>
                <p class="text-3xl font-black text-purple-400 mt-1.5 tabular-nums">{{ $stats['only_instagram'] }}</p>
            </div>
        </div>

        <!-- Filters -->
        <div class="p-5 rounded-2xl border border-slate-800 bg-slate-900/40 backdrop-blur-md">
            <form method="GET" action="{{ route('superadmin.crm.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="lg:col-span-4">
                    <label for="search" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Buscar
                    </label>
                    <input type="text" name="search" id="search" value="{{ $filters['search'] ?? '' }}"
                           placeholder="Empresa, dono, telefone, CNPJ ou @instagram..."
                           class="w-full px-3.5 py-2 text-xs rounded-xl bg-slate-950/80 border border-slate-700 text-white placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-purple-500">
                </div>

                <div class="lg:col-span-2">
                    <label for="niche" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Nicho
                    </label>
                    <select name="niche" id="niche"
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                        <option value="">Todos</option>
                        @foreach($availableNiches as $niche)
                            <option value="{{ $niche }}" @selected(($filters['niche'] ?? '') === $niche)>{{ $niche }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label for="owner_confidence" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Confiança Dono
                    </label>
                    <select name="owner_confidence" id="owner_confidence"
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                        <option value="">Todas</option>
                        @foreach(\App\Models\CrmContact::CONFIDENCES as $confidence)
                            <option value="{{ $confidence }}" @selected(($filters['owner_confidence'] ?? '') === $confidence)>{{ $confidence }}</option>
                        @endforeach
                        <option value="none" @selected(($filters['owner_confidence'] ?? '') === 'none')>Sem dono</option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label for="has_website" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Tem site?
                    </label>
                    <select name="has_website" id="has_website"
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                        <option value="">Todos</option>
                        @foreach(\App\Models\CrmContact::WEBSITE_FLAGS as $flag)
                            <option value="{{ $flag }}" @selected(($filters['has_website'] ?? '') === $flag)>{{ $flag }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label for="status" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Status
                    </label>
                    <select name="status" id="status"
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                        <option value="">Todos</option>
                        @foreach(\App\Models\CrmContact::STATUSES as $status)
                            <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label for="tag" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
                        Tag
                    </label>
                    <select name="tag" id="tag"
                            class="w-full px-3 py-2 text-xs rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
                        <option value="">Todas</option>
                        @foreach($availableTags as $tag)
                            <option value="{{ $tag }}" @selected(($filters['tag'] ?? '') === $tag)>{{ $tag }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-10 flex items-center justify-end gap-2">
                    <a href="{{ route('superadmin.crm.index') }}"
                       class="px-3.5 py-2 rounded-xl text-xs font-semibold text-slate-400 hover:text-white border border-slate-700 hover:bg-slate-800 transition-colors">
                        Limpar
                    </a>
                    <button type="submit"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold text-white bg-purple-600 hover:bg-purple-500 transition-colors cursor-pointer">
                        <i data-lucide="filter" class="h-3.5 w-3.5"></i>
                        Filtrar
                    </button>
                </div>
            </form>
        </div>

        <!-- Table -->
        <div class="rounded-2xl border border-slate-800 bg-slate-900/60 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-950/80 text-slate-400 uppercase tracking-wider border-b border-slate-800">
                        <tr>
                            <th class="px-4 py-3.5">Empresa / Contato</th>
                            <th class="px-4 py-3.5">Dono / Confiança</th>
                            <th class="px-4 py-3.5">Telefones</th>
                            <th class="px-4 py-3.5">Google</th>
                            <th class="px-4 py-3.5">Site</th>
                            <th class="px-4 py-3.5">Cliente 5★</th>
                            <th class="px-4 py-3.5">Status</th>
                            <th class="px-4 py-3.5 text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        @forelse($contacts as $contact)
                            <tr class="hover:bg-slate-800/40 transition-colors">
                                <td class="px-4 py-3.5">
                                    <a href="{{ route('superadmin.crm.show', $contact) }}" class="font-bold text-white hover:text-purple-400 transition-colors">
                                        {{ $contact->company_name }}
                                    </a>
                                    <div class="text-[11px] text-slate-400 mt-0.5">
                                        Contato: {{ $contact->contact_name }}
                                        @if($contact->niche)
                                            <span class="text-slate-600">•</span> {{ $contact->niche }}
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3.5">
                                    @if($contact->owner_name)
                                        <div class="font-semibold text-slate-200">{{ $contact->owner_name }}</div>
                                        <span class="inline-flex items-center px-2 py-0.5 mt-1 rounded-full text-[10px] font-bold {{ $contact->owner_confidence === 'Alta' ? 'bg-emerald-500/15 text-emerald-300 border border-emerald-500/30' : 'bg-amber-500/15 text-amber-300 border border-amber-500/30' }}">
                                            {{ $contact->owner_confidence }}
                                        </span>
                                    @else
                                        <span class="text-slate-500">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-mono text-emerald-300">{{ $contact->primary_phone }}</div>
                                    @if($contact->secondary_phone)
                                        <div class="font-mono text-[11px] text-slate-400 mt-0.5">{{ $contact->secondary_phone }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    @if($contact->google_rating !== null)
                                        <span class="font-bold text-amber-400">★ {{ number_format($contact->google_rating, 1, ',', '') }}</span>
                                        <span class="text-slate-400">({{ $contact->google_reviews_count ?? 0 }})</span>
                                    @else
                                        <span class="text-slate-500">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold {{ $contact->has_website === 'Não' ? 'bg-rose-500/15 text-rose-300' : ($contact->has_website === 'Só Instagram' ? 'bg-purple-500/15 text-purple-300' : 'bg-slate-700 text-slate-300') }}">
                                        {{ $contact->has_website }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5">
                                    @if($contact->review_customer_name)
                                        <div class="font-medium text-slate-200">{{ $contact->review_customer_name }}</div>
                                        @if($contact->review_praised_service)
                                            <div class="text-[11px] text-slate-400 truncate max-w-[160px]">{{ $contact->review_praised_service }}</div>
                                        @endif
                                    @else
                                        <span class="text-slate-500">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-800 text-slate-300 border border-slate-700">
                                        {{ ucfirst($contact->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route('superadmin.crm.show', $contact) }}"
                                           class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 font-semibold transition-colors">
                                            Ver
                                        </a>
                                        <a href="{{ route('superadmin.crm.edit', $contact) }}"
                                           class="px-2.5 py-1 rounded-lg bg-purple-600/20 hover:bg-purple-600/40 text-purple-300 font-semibold transition-colors">
                                            Editar
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-12 text-center text-slate-400">
                                    Nenhum contato encontrado no CRM com os filtros atuais.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($contacts->hasPages())
                <div class="px-4 py-3 border-t border-slate-800">
                    {{ $contacts->links() }}
                </div>
            @endif
        </div>
    </div>
</x-super-admin-layout>
