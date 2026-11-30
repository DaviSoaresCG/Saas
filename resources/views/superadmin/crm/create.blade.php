<x-super-admin-layout title="Novo Contato - CRM">
    <div class="space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-extrabold text-white">Novo Contato no CRM</h1>
                <p class="text-sm text-slate-400 mt-1">Cadastre uma empresa manualmente com validação de celular e deduplicação automática.</p>
            </div>
            <a href="{{ route('superadmin.crm.index') }}"
               class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-300 bg-slate-800 hover:bg-slate-700 border border-slate-700">
                Voltar ao CRM
            </a>
        </div>

        <form method="POST" action="{{ route('superadmin.crm.store') }}" class="p-6 rounded-2xl border border-slate-800 bg-slate-900/60 space-y-6">
            @csrf
            @include('superadmin.crm._form')

            <div class="flex justify-end gap-3 pt-4 border-t border-slate-800">
                <a href="{{ route('superadmin.crm.index') }}"
                   class="px-4 py-2.5 rounded-xl text-xs font-semibold text-slate-300 border border-slate-700 hover:bg-slate-800">
                    Cancelar
                </a>
                <button type="submit"
                        class="px-5 py-2.5 rounded-xl text-xs font-bold text-white bg-purple-600 hover:bg-purple-500 shadow-lg shadow-purple-600/25 cursor-pointer">
                    Salvar Contato
                </button>
            </div>
        </form>
    </div>
</x-super-admin-layout>
