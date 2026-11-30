<x-super-admin-layout title="Ficha do Contato - CRM">
    <div class="space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2 mb-1">
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-purple-500/15 text-purple-300 border border-purple-500/30">
                        {{ $contact->tag }}
                    </span>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-slate-800 text-slate-300 border border-slate-700">
                        {{ ucfirst($contact->status) }}
                    </span>
                    @if($contact->niche)
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-500/15 text-blue-300">
                            {{ $contact->niche }}
                        </span>
                    @endif
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-white">{{ $contact->company_name }}</h1>
                <p class="text-sm text-slate-400 mt-1">Nome do contato: <strong class="text-slate-200">{{ $contact->contact_name }}</strong></p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="https://wa.me/{{ $contact->primary_phone_digits }}" target="_blank" rel="noopener noreferrer"
                   class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-500">
                    <i data-lucide="phone" class="h-4 w-4"></i>
                    Chamar no WhatsApp
                </a>
                <a href="{{ route('superadmin.crm.edit', $contact) }}"
                   class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold text-white bg-purple-600 hover:bg-purple-500">
                    <i data-lucide="pencil" class="h-4 w-4"></i>
                    Editar
                </a>
                <a href="{{ route('superadmin.crm.index') }}"
                   class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-300 bg-slate-800 hover:bg-slate-700 border border-slate-700">
                    Voltar
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-6">
                <div class="p-6 rounded-2xl border border-slate-800 bg-slate-900/60 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div>
                        <p class="text-xs uppercase tracking-wider text-slate-400">Telefone Principal</p>
                        <p class="font-mono font-bold text-emerald-300 mt-1">{{ $contact->primary_phone }}</p>
                    </div>
                    <div>
                        <p class="text-xs uppercase tracking-wider text-slate-400">Telefone 2</p>
                        <p class="font-mono text-slate-200 mt-1">{{ $contact->secondary_phone ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs uppercase tracking-wider text-slate-400">Dono</p>
                        <p class="font-semibold text-white mt-1">{{ $contact->owner_name ?: 'Não identificado' }}</p>
                    </div>
                    <div>
                        <p class="text-xs uppercase tracking-wider text-slate-400">Confiança / Fonte do Dono</p>
                        <p class="text-slate-200 mt-1">
                            @if($contact->owner_confidence)
                                <span class="font-bold">{{ $contact->owner_confidence }}</span>
                                @if($contact->owner_source) — {{ $contact->owner_source }} @endif
                            @else
                                —
                            @endif
                        </p>
                    </div>
                    <div>
                        <p class="text-xs uppercase tracking-wider text-slate-400">Instagram</p>
                        <p class="text-slate-200 mt-1">
                            {{ $contact->instagram_handle ?: '—' }}
                            @if($contact->instagram_active_30d !== null)
                                <span class="text-xs text-slate-400">({{ $contact->instagram_active_30d ? 'Ativo 30d' : 'Inativo 30d' }})</span>
                            @endif
                        </p>
                    </div>
                    <div>
                        <p class="text-xs uppercase tracking-wider text-slate-400">CNPJ</p>
                        <p class="font-mono text-slate-200 mt-1">{{ $contact->cnpj ?: '—' }}</p>
                    </div>
                    <div class="sm:col-span-2">
                        <p class="text-xs uppercase tracking-wider text-slate-400">Endereço com Bairro</p>
                        <p class="text-slate-200 mt-1">{{ $contact->address ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs uppercase tracking-wider text-slate-400">Tem site?</p>
                        <p class="text-slate-200 mt-1">{{ $contact->has_website }}</p>
                    </div>
                    <div>
                        <p class="text-xs uppercase tracking-wider text-slate-400">Site</p>
                        <p class="text-slate-200 mt-1 break-all">{{ $contact->website ?: '—' }}</p>
                    </div>
                </div>

                <div class="p-6 rounded-2xl border border-slate-800 bg-slate-900/60">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-slate-300 mb-2">Observações</h2>
                    <p class="text-sm text-slate-300 whitespace-pre-line">{{ $contact->notes ?: 'Sem observações registradas.' }}</p>
                </div>
            </div>

            <div class="space-y-6">
                <div class="p-6 rounded-2xl border border-slate-800 bg-slate-900/60 space-y-3 text-sm">
                    <h2 class="text-sm font-bold uppercase tracking-wider text-amber-400">Google Maps & Gancho 5★</h2>
                    <div>
                        <p class="text-xs text-slate-400">Nota / Avaliações</p>
                        <p class="font-bold text-white mt-0.5">
                            @if($contact->google_rating !== null)
                                ★ {{ number_format($contact->google_rating, 1, ',', '') }} ({{ $contact->google_reviews_count ?? 0 }} avaliações)
                            @else
                                —
                            @endif
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-400">Cliente da avaliação 5★</p>
                        <p class="font-semibold text-white mt-0.5">{{ $contact->review_customer_name ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-400">Serviço elogiado</p>
                        <p class="text-slate-200 mt-0.5">{{ $contact->review_praised_service ?: '—' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-400">Fonte do contato</p>
                        <p class="text-slate-200 mt-0.5">{{ $contact->source }}</p>
                    </div>
                    @if($contact->google_maps_url && preg_match('/^https?:\/\//i', $contact->google_maps_url))
                        <a href="{{ $contact->google_maps_url }}" target="_blank" rel="noopener noreferrer"
                           class="inline-flex items-center gap-1.5 text-xs font-bold text-purple-400 hover:underline pt-1">
                            Abrir no Google Maps
                            <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-super-admin-layout>
