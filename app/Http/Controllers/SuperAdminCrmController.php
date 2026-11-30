<?php

namespace App\Http\Controllers;

use App\Models\CrmContact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuperAdminCrmController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->only(CrmContact::FILTER_KEYS);

        $contacts = CrmContact::query()
            ->filter($filters)
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total' => CrmContact::count(),
            'with_owner' => CrmContact::whereNotNull('owner_name')->count(),
            'without_website' => CrmContact::where('has_website', 'Não')->count(),
            'only_instagram' => CrmContact::where('has_website', 'Só Instagram')->count(),
        ];

        $availableTags = CrmContact::query()->whereNotNull('tag')->where('tag', '!=', '')->distinct()->orderBy('tag')->pluck('tag');
        $availableNiches = CrmContact::query()->whereNotNull('niche')->where('niche', '!=', '')->distinct()->orderBy('niche')->pluck('niche');

        return view('superadmin.crm.index', compact('contacts', 'filters', 'stats', 'availableTags', 'availableNiches'));
    }

    public function create(): View
    {
        return view('superadmin.crm.create', [
            'contact' => new CrmContact([
                'source' => 'Google Maps',
                'tag' => 'lista-maps',
                'has_website' => 'Não',
                'status' => 'novo',
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateContact($request);

        $contact = CrmContact::create($validated);

        return redirect()
            ->route('superadmin.crm.show', $contact)
            ->with('success', "Contato '{$contact->company_name}' cadastrado no CRM com sucesso.");
    }

    public function show(CrmContact $contact): View
    {
        return view('superadmin.crm.show', compact('contact'));
    }

    public function edit(CrmContact $contact): View
    {
        return view('superadmin.crm.edit', compact('contact'));
    }

    public function update(Request $request, CrmContact $contact): RedirectResponse
    {
        $validated = $this->validateContact($request, $contact->id);

        $contact->update($validated);

        return redirect()
            ->route('superadmin.crm.show', $contact)
            ->with('success', "Contato '{$contact->company_name}' atualizado com sucesso.");
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->only(CrmContact::FILTER_KEYS);
        $filename = 'crm-prospeccao-' . now()->format('Y-m-d-His') . '.csv';

        return response()->streamDownload(function () use ($filters) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for Excel compatibility
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Nome do Contato',
                'Nome da Empresa',
                'Telefone Principal',
                'Telefone 2',
                'Dono',
                'Confiança do Dono',
                'Fonte do Dono',
                'Instagram',
                'Instagram Ativo 30d',
                'CNPJ',
                'Nota Google',
                'Número de Avaliações',
                'Tem Site?',
                'Site',
                'Endereço',
                'Link Google Maps',
                'Cliente da Avaliação',
                'Serviço Elogiado',
                'Nicho',
                'Fonte do Contato',
                'Tag',
                'Status',
                'Observações',
            ], ';');

            CrmContact::query()
                ->filter($filters)
                ->orderByDesc('id')
                ->cursor()
                ->each(function (CrmContact $contact) use ($handle) {
                    $instagramActive = match ($contact->instagram_active_30d) {
                        true => 'Sim',
                        false => 'Não',
                        default => '',
                    };

                    fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], [
                        $contact->contact_name,
                        $contact->company_name,
                        $contact->primary_phone,
                        $contact->secondary_phone ?? '',
                        $contact->owner_name ?? '',
                        $contact->owner_confidence ?? '',
                        $contact->owner_source ?? '',
                        $contact->instagram_handle ?? '',
                        $instagramActive,
                        $contact->cnpj ?? '',
                        $contact->google_rating !== null ? number_format($contact->google_rating, 1, ',', '') : '',
                        $contact->google_reviews_count ?? '',
                        $contact->has_website,
                        $contact->website ?? '',
                        $contact->address ?? '',
                        $contact->google_maps_url ?? '',
                        $contact->review_customer_name ?? '',
                        $contact->review_praised_service ?? '',
                        $contact->niche ?? '',
                        $contact->source,
                        $contact->tag,
                        $contact->status,
                        $contact->notes ?? '',
                    ]), ';');
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateContact(Request $request, ?int $ignoreId = null): array
    {
        $validated = $request->validate([
            'company_name' => [
                'required',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (CrmContact::normalizeCompanyName((string) $value) === '') {
                        $fail('O nome da empresa deve conter letras ou números.');
                    }
                },
            ],
            'primary_phone' => [
                'required',
                'string',
                'max:32',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if (CrmContact::normalizeBrazilianMobileDigits((string) $value) === null) {
                        $fail('Informe um celular brasileiro válido (DDD + 9 dígitos começando com 9).');
                    }
                },
            ],
            'secondary_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'website' => ['nullable', 'url:http,https', 'max:500'],
            'source' => ['nullable', 'string', 'max:100'],
            'tag' => ['nullable', 'string', 'max:100'],
            'niche' => ['nullable', 'string', 'max:120'],
            'owner_name' => ['nullable', 'required_with:owner_confidence', 'string', 'max:255'],
            'owner_confidence' => ['nullable', 'required_with:owner_name', Rule::in(CrmContact::CONFIDENCES)],
            'owner_source' => ['nullable', 'string', 'max:255'],
            'instagram_handle' => ['nullable', 'string', 'max:120'],
            'instagram_active_30d' => ['nullable', 'boolean'],
            'cnpj' => ['nullable', 'string', 'max:24'],
            'google_rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'google_reviews_count' => ['nullable', 'integer', 'min:0'],
            'has_website' => ['nullable', Rule::in(CrmContact::WEBSITE_FLAGS)],
            'google_maps_url' => ['nullable', 'url:http,https', 'max:1000'],
            'review_customer_name' => ['nullable', 'string', 'max:120'],
            'review_praised_service' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(CrmContact::STATUSES)],
            'notes' => ['nullable', 'string'],
        ], [
            'company_name.required' => 'O nome da empresa é obrigatório.',
            'primary_phone.required' => 'O telefone principal é obrigatório.',
            'owner_name.required_with' => 'Informe o nome do dono ao selecionar uma confiança.',
            'owner_confidence.required_with' => 'Informe a confiança (Alta ou Média) ao preencher o nome do dono.',
            'website.url' => 'Informe uma URL válida iniciando com http:// ou https://.',
            'google_maps_url.url' => 'Informe uma URL do Google Maps válida iniciando com http:// ou https://.',
        ]);

        // Duplicate validation by normalized phone and/or normalized company name (even across distinct records)
        $duplicates = CrmContact::findDuplicates(
            $validated['primary_phone'],
            $validated['company_name'],
            $ignoreId
        );

        $errors = [];
        if ($duplicates['phone'] !== null) {
            $errors['primary_phone'] = "Já existe um contato no CRM com este telefone ({$duplicates['phone']->company_name}).";
        }
        if ($duplicates['company_name'] !== null) {
            $errors['company_name'] = "Já existe um contato no CRM com o nome '{$duplicates['company_name']->company_name}'.";
        }

        if (!empty($errors)) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        // Handle nullable boolean select/input for instagram_active_30d
        if (!$request->filled('instagram_active_30d')) {
            $validated['instagram_active_30d'] = null;
        } else {
            $validated['instagram_active_30d'] = $request->boolean('instagram_active_30d');
        }

        return $validated;
    }
}
