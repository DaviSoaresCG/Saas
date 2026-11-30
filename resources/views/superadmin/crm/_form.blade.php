@if ($errors->any())
    <div class="mb-4 p-4 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-200 text-xs space-y-1">
        <p class="font-bold text-rose-100">Corrija os campos abaixo antes de salvar:</p>
        <ul class="list-disc list-inside space-y-0.5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="grid grid-cols-1 md:grid-cols-2 gap-5">
    <div>
        <label for="company_name" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Nome da Empresa *
        </label>
        <input type="text" name="company_name" id="company_name" required
               value="{{ old('company_name', $contact->company_name) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('company_name') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="primary_phone" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Telefone Principal (+55 DDD 9XXXX-XXXX) *
        </label>
        <input type="text" name="primary_phone" id="primary_phone" required
               placeholder="+55 63 99999-8888"
               value="{{ old('primary_phone', $contact->primary_phone) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('primary_phone') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="secondary_phone" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Telefone 2
        </label>
        <input type="text" name="secondary_phone" id="secondary_phone"
               value="{{ old('secondary_phone', $contact->secondary_phone) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('secondary_phone') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="niche" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Nicho
        </label>
        <input type="text" name="niche" id="niche"
               placeholder="Ex.: Roupas/Moda, Joalheria, Calçados..."
               value="{{ old('niche', $contact->niche) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('niche') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="owner_name" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Dono
        </label>
        <input type="text" name="owner_name" id="owner_name"
               value="{{ old('owner_name', $contact->owner_name) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('owner_name') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="owner_confidence" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Confiança do Dono
        </label>
        <select name="owner_confidence" id="owner_confidence"
                class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
            <option value="">Não identificado</option>
            @foreach(\App\Models\CrmContact::CONFIDENCES as $confidence)
                <option value="{{ $confidence }}" @selected(old('owner_confidence', $contact->owner_confidence) === $confidence)>{{ $confidence }}</option>
            @endforeach
        </select>
        @error('owner_confidence') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="owner_source" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Fonte do Dono
        </label>
        <input type="text" name="owner_source" id="owner_source"
               placeholder="Ex.: CNPJ + Instagram"
               value="{{ old('owner_source', $contact->owner_source) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('owner_source') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="cnpj" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            CNPJ
        </label>
        <input type="text" name="cnpj" id="cnpj"
               value="{{ old('cnpj', $contact->cnpj) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('cnpj') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="instagram_handle" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Instagram
        </label>
        <input type="text" name="instagram_handle" id="instagram_handle"
               placeholder="@empresa"
               value="{{ old('instagram_handle', $contact->instagram_handle) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('instagram_handle') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="instagram_active_30d" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Postou no Instagram nos últimos 30 dias?
        </label>
        @php
            $igActive = old('instagram_active_30d', $contact->instagram_active_30d === null ? '' : ($contact->instagram_active_30d ? '1' : '0'));
        @endphp
        <select name="instagram_active_30d" id="instagram_active_30d"
                class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
            <option value="" @selected($igActive === '')>Não verificado</option>
            <option value="1" @selected((string) $igActive === '1')>Sim</option>
            <option value="0" @selected((string) $igActive === '0')>Não</option>
        </select>
        @error('instagram_active_30d') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="has_website" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Tem site?
        </label>
        <select name="has_website" id="has_website"
                class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
            @foreach(\App\Models\CrmContact::WEBSITE_FLAGS as $flag)
                <option value="{{ $flag }}" @selected(old('has_website', $contact->has_website) === $flag)>{{ $flag }}</option>
            @endforeach
        </select>
        @error('has_website') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="website" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Site
        </label>
        <input type="text" name="website" id="website"
               placeholder="https://..."
               value="{{ old('website', $contact->website) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('website') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div class="md:col-span-2">
        <label for="address" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Endereço com Bairro
        </label>
        <input type="text" name="address" id="address"
               value="{{ old('address', $contact->address) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('address') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="google_rating" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Nota Google
        </label>
        <input type="number" step="0.1" min="0" max="5" name="google_rating" id="google_rating"
               value="{{ old('google_rating', $contact->google_rating) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('google_rating') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="google_reviews_count" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Número de Avaliações
        </label>
        <input type="number" min="0" name="google_reviews_count" id="google_reviews_count"
               value="{{ old('google_reviews_count', $contact->google_reviews_count) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('google_reviews_count') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div class="md:col-span-2">
        <label for="google_maps_url" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Link do Google Maps
        </label>
        <input type="text" name="google_maps_url" id="google_maps_url"
               placeholder="https://maps.google.com/..."
               value="{{ old('google_maps_url', $contact->google_maps_url) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('google_maps_url') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="review_customer_name" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Cliente da Avaliação (5★)
        </label>
        <input type="text" name="review_customer_name" id="review_customer_name"
               value="{{ old('review_customer_name', $contact->review_customer_name) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('review_customer_name') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="review_praised_service" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Serviço Elogiado
        </label>
        <input type="text" name="review_praised_service" id="review_praised_service"
               value="{{ old('review_praised_service', $contact->review_praised_service) }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('review_praised_service') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="source" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Fonte do Contato
        </label>
        <input type="text" name="source" id="source"
               value="{{ old('source', $contact->source ?: 'Google Maps') }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('source') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="tag" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Tag
        </label>
        <input type="text" name="tag" id="tag"
               value="{{ old('tag', $contact->tag ?: 'lista-maps') }}"
               class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
        @error('tag') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="status" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Status Comercial
        </label>
        <select name="status" id="status"
                class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">
            @foreach(\App\Models\CrmContact::STATUSES as $status)
                <option value="{{ $status }}" @selected(old('status', $contact->status ?: 'novo') === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
        @error('status') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>

    <div class="md:col-span-2">
        <label for="notes" class="block text-xs font-semibold uppercase tracking-wider text-slate-400 mb-1.5">
            Observações
        </label>
        <textarea name="notes" id="notes" rows="3"
                  class="w-full px-3.5 py-2.5 text-sm rounded-xl bg-slate-950/80 border border-slate-700 text-white focus:outline-none focus:ring-2 focus:ring-purple-500">{{ old('notes', $contact->notes) }}</textarea>
        @error('notes') <p class="mt-1 text-xs text-rose-400">{{ $message }}</p> @enderror
    </div>
</div>
