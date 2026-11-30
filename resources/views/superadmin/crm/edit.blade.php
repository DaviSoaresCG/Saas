<x-super-admin-layout title="Editar Contato - CRM">
    <div class="space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-extrabold text-white">Editar Contato: {{ $contact->company_name }}</h1>
                <p class="text-sm text-slate-400 mt-1">Atualize dados de prospecção, status da ligação e observações.</p>
            </div>
            <a href="{{ route('superadmin.crm.show', $contact) }}"
               class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-300 bg-slate-800 hover:bg-slate-700 border border-slate-700">
                Voltar à Ficha
            </a>
        </div>

        <form method="POST" action="{{ route('superadmin.crm.update', $contact) }}" class="p-6 rounded-2xl border border-slate-800 bg-slate-900/60 space-y-6">
            @csrf
            @method('PUT')
            @include('superadmin.crm._form')

            <div class="flex justify-end gap-3 pt-4 border-t border-slate-800">
                <a href="{{ route('superadmin.crm.show', $contact) }}"
                   class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-300 border border-slate-700 hover:bg-slate-800">
                    Cancelar
                </a>
                <button type="submit"
                        class="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-purple-600 hover:bg-purple-500 shadow-lg shadow-purple-600/25 cursor-pointer">
                    Salvar Alterações
                </button>
            </div>
        </form>
    </div>
</x-super-admin-layout>
