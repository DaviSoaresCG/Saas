<?php

use App\Models\CrmContact;
use App\Models\User;
use Illuminate\Database\QueryException;

function createSuperAdminForCrm(): User
{
    return User::factory()->create([
        'email' => config('app.super_admin_email', 'davisoaresgigante@gmail.com'),
        'tipo_cliente' => 'direct',
    ]);
}

test('only super admin can access the CRM area; direct, erp and guests are blocked', function () {
    $superAdmin = createSuperAdminForCrm();

    $directUser = User::factory()->create([
        'email' => 'lojista-direto@example.com',
        'tipo_cliente' => 'direct',
    ]);

    $erpUser = User::factory()->create([
        'email' => 'lojista-erp@example.com',
        'tipo_cliente' => 'erp',
    ]);

    // Guest is redirected to login
    $this->get('/superadmin/crm')->assertRedirect(route('login'));
    $this->get('/superadmin/crm/export')->assertRedirect(route('login'));

    // Direct and ERP users get 403 Forbidden
    $this->actingAs($directUser)->get('/superadmin/crm')->assertForbidden();
    $this->actingAs($directUser)->post('/superadmin/crm', [])->assertForbidden();
    $this->actingAs($erpUser)->get('/superadmin/crm')->assertForbidden();
    $this->actingAs($erpUser)->get('/superadmin/crm/export')->assertForbidden();

    // Super Admin can access CRM index and create form
    $this->actingAs($superAdmin)
        ->get('/superadmin/crm')
        ->assertOk()
        ->assertSee('CRM de Prospecção');

    $this->actingAs($superAdmin)
        ->get('/superadmin/crm/create')
        ->assertOk();
});

test('super admin can create CRM contacts with standardized Brazilian mobile, owner confidence rules, URL safety and defaults', function () {
    $superAdmin = createSuperAdminForCrm();

    // 1. Contact with confirmed owner (Alta) -> contact_name becomes owner_name
    $responseWithOwner = $this->actingAs($superAdmin)->post(route('superadmin.crm.store'), [
        'company_name' => 'Boutique Ágape Palmas',
        'primary_phone' => '(63) 99988-7766',
        'secondary_phone' => '(63) 3215-4000',
        'address' => 'Quadra 104 Sul, Plano Diretor Sul, Palmas - TO',
        'website' => '',
        'niche' => 'Roupas/Moda',
        'owner_name' => 'Mariana Costa',
        'owner_confidence' => 'Alta',
        'owner_source' => 'CNPJ + Instagram',
        'instagram_handle' => 'boutiqueagape',
        'instagram_active_30d' => '1',
        'cnpj' => '12.345.678/0001-90',
        'google_rating' => 4.8,
        'google_reviews_count' => 87,
        'has_website' => 'Só Instagram',
        'google_maps_url' => 'https://maps.google.com/?cid=12345',
        'review_customer_name' => 'Juliana',
        'review_praised_service' => 'atendimento personalizado e vestidos de festa',
        'notes' => 'Ligar no período da manhã',
    ]);

    $contactWithOwner = CrmContact::where('company_name', 'Boutique Ágape Palmas')->first();
    expect($contactWithOwner)->not->toBeNull();
    $responseWithOwner->assertRedirect(route('superadmin.crm.show', $contactWithOwner));

    expect($contactWithOwner->contact_name)->toBe('Mariana Costa');
    expect($contactWithOwner->company_name)->toBe('Boutique Ágape Palmas');
    expect($contactWithOwner->primary_phone)->toBe('+55 63 99988-7766');
    expect($contactWithOwner->primary_phone_digits)->toBe('5563999887766');
    expect($contactWithOwner->source)->toBe('Google Maps');
    expect($contactWithOwner->tag)->toBe('lista-maps');
    expect($contactWithOwner->instagram_handle)->toBe('@boutiqueagape');
    expect($contactWithOwner->instagram_active_30d)->toBeTrue();
    expect($contactWithOwner->website)->toBeNull();
    expect($contactWithOwner->status)->toBe('novo');

    // 2. Contact without owner -> contact_name falls back to company_name and owner fields stay null
    $responseWithoutOwner = $this->actingAs($superAdmin)->post(route('superadmin.crm.store'), [
        'company_name' => 'Locadora Cerrado Equipamentos',
        'primary_phone' => '5563984112233',
        'address' => 'Avenida JK, Centro, Palmas - TO',
        'niche' => 'Locação de equipamentos',
        'has_website' => 'Não',
        'google_rating' => 4.5,
        'google_reviews_count' => 24,
    ]);

    $contactWithoutOwner = CrmContact::where('company_name', 'Locadora Cerrado Equipamentos')->first();
    expect($contactWithoutOwner)->not->toBeNull();
    $responseWithoutOwner->assertRedirect(route('superadmin.crm.show', $contactWithoutOwner));
    expect($contactWithoutOwner->contact_name)->toBe('Locadora Cerrado Equipamentos');
    expect($contactWithoutOwner->owner_name)->toBeNull();
    expect($contactWithoutOwner->owner_confidence)->toBeNull();
    expect($contactWithoutOwner->owner_source)->toBeNull();
    expect($contactWithoutOwner->primary_phone)->toBe('+55 63 98411-2233');

    // 3. Landline, nonexistent ANATEL DDD, punctuation-only name, unpaired owner/confidence and javascript: URLs are rejected
    $this->actingAs($superAdmin)->post(route('superadmin.crm.store'), [
        'company_name' => 'Loja Só Fixo',
        'primary_phone' => '(63) 3215-1234',
    ])->assertSessionHasErrors(['primary_phone']);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.store'), [
        'company_name' => 'Loja DDD Inexistente',
        'primary_phone' => '(23) 99988-7766',
    ])->assertSessionHasErrors(['primary_phone']);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.store'), [
        'company_name' => '!!! ---',
        'primary_phone' => '(63) 99900-1122',
    ])->assertSessionHasErrors(['company_name']);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.store'), [
        'company_name' => 'Loja Sem Confiança',
        'primary_phone' => '(63) 99900-1133',
        'owner_name' => 'João Silva',
        'owner_confidence' => '',
    ])->assertSessionHasErrors(['owner_confidence']);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.store'), [
        'company_name' => 'Loja XSS',
        'primary_phone' => '(63) 99900-1144',
        'google_maps_url' => 'javascript:alert(1)',
        'website' => 'javascript:alert(2)',
    ])->assertSessionHasErrors(['google_maps_url', 'website']);
});

test('CRM prevents duplicate contacts by normalized phone or normalized company name including cross-record collisions and DB constraints', function () {
    $superAdmin = createSuperAdminForCrm();

    CrmContact::create([
        'company_name' => 'Joalheria Ébano & Ouro!',
        'primary_phone' => '(63) 99123-4567',
        'niche' => 'Joalheria',
    ]);

    CrmContact::create([
        'company_name' => 'Moda Solar Palmas',
        'primary_phone' => '(63) 99777-8899',
        'niche' => 'Roupas/Moda',
    ]);

    // 1. Same phone in different formatting must fail validation
    $this->actingAs($superAdmin)->post(route('superadmin.crm.store'), [
        'company_name' => 'Outra Loja Diferente',
        'primary_phone' => '+55 63 99123-4567',
    ])->assertSessionHasErrors(['primary_phone']);

    // 2. Same company name ignoring accents, punctuation and case must fail validation
    $this->actingAs($superAdmin)->post(route('superadmin.crm.store'), [
        'company_name' => 'joalheria ebano ouro',
        'primary_phone' => '63998887766',
    ])->assertSessionHasErrors(['company_name']);

    // 3. Phone collides with record A while name collides with record B -> BOTH errors reported
    $this->actingAs($superAdmin)->post(route('superadmin.crm.store'), [
        'company_name' => 'moda solar palmas',
        'primary_phone' => '5563991234567',
    ])->assertSessionHasErrors(['primary_phone', 'company_name']);

    // 4. Database unique constraint also blocks direct duplicate inserts
    expect(fn () => CrmContact::create([
        'company_name' => 'Outra Empresa Qualquer',
        'primary_phone' => '63991234567',
    ]))->toThrow(QueryException::class);

    expect(CrmContact::count())->toBe(2);
});

test('super admin can view and edit a CRM contact while preserving deduplication against other records', function () {
    $superAdmin = createSuperAdminForCrm();

    $contactA = CrmContact::create([
        'company_name' => 'Calçados Tocantins',
        'primary_phone' => '63992001122',
        'niche' => 'Calçados',
        'has_website' => 'Não',
    ]);

    CrmContact::create([
        'company_name' => 'Studio Glow Cosméticos',
        'primary_phone' => '63993004455',
        'niche' => 'Cosméticos/Maquiagem',
        'has_website' => 'Só Instagram',
    ]);

    // Show & Edit views render cleanly
    $this->actingAs($superAdmin)
        ->get(route('superadmin.crm.show', $contactA))
        ->assertOk()
        ->assertSee('Calçados Tocantins')
        ->assertSee('+55 63 99200-1122');

    $this->actingAs($superAdmin)
        ->get(route('superadmin.crm.edit', $contactA))
        ->assertOk()
        ->assertSee('Calçados Tocantins');

    // Updating own record with same phone/name succeeds and updates owner, status and notes
    $this->actingAs($superAdmin)
        ->put(route('superadmin.crm.update', $contactA), [
            'company_name' => 'Calçados Tocantins',
            'primary_phone' => '(63) 99200-1122',
            'owner_name' => 'Carlos Eduardo',
            'owner_confidence' => 'Média',
            'owner_source' => 'Instagram',
            'status' => 'contatado',
            'notes' => 'Pediu retorno na quinta-feira',
            'has_website' => 'Não',
        ])
        ->assertRedirect(route('superadmin.crm.show', $contactA));

    $contactA->refresh();
    expect($contactA->contact_name)->toBe('Carlos Eduardo');
    expect($contactA->owner_name)->toBe('Carlos Eduardo');
    expect($contactA->owner_confidence)->toBe('Média');
    expect($contactA->status)->toBe('contatado');
    expect($contactA->notes)->toBe('Pediu retorno na quinta-feira');

    // Updating contactA to collide with contactB's phone or name fails validation
    $this->actingAs($superAdmin)
        ->put(route('superadmin.crm.update', $contactA), [
            'company_name' => 'studio glow cosmeticos',
            'primary_phone' => '+55 63 99300-4455',
        ])
        ->assertSessionHasErrors(['company_name', 'primary_phone']);
});

test('super admin can paginate, search, filter and export sanitized filtered CRM contacts as CSV', function () {
    $superAdmin = createSuperAdminForCrm();

    CrmContact::create([
        'company_name' => 'Moda Áurea Palmas',
        'primary_phone' => '63991112233',
        'secondary_phone' => '(63) 3214-0001',
        'niche' => 'Roupas/Moda',
        'tag' => 'lista-maps',
        'owner_name' => 'Fernanda Lima',
        'owner_confidence' => 'Alta',
        'owner_source' => 'CNPJ + Instagram',
        'instagram_handle' => '@modaaureapalmas',
        'instagram_active_30d' => true,
        'cnpj' => '11.222.333/0001-44',
        'google_rating' => 4.9,
        'google_reviews_count' => 62,
        'has_website' => 'Não',
        'review_customer_name' => 'Camila',
        'review_praised_service' => 'qualidade dos tecidos',
        'status' => 'novo',
        'notes' => '=CMD|calc',
    ]);

    CrmContact::create([
        'company_name' => 'Ouro Fino Joias',
        'primary_phone' => '63994445566',
        'niche' => 'Joalheria',
        'tag' => 'vip-manual',
        'has_website' => 'Sim',
        'website' => 'https://ourofino.com.br',
        'status' => 'interessado',
    ]);

    // Filter by niche + has_website + owner_confidence + tag + status
    $this->actingAs($superAdmin)->get(route('superadmin.crm.index', [
        'niche' => 'Roupas/Moda',
        'has_website' => 'Não',
        'owner_confidence' => 'Alta',
        'tag' => 'lista-maps',
        'status' => 'novo',
    ]))->assertOk()
        ->assertSee('Moda Áurea Palmas')
        ->assertDontSee('Ouro Fino Joias');

    // Filter contacts without owner (owner_confidence=none)
    $this->actingAs($superAdmin)->get(route('superadmin.crm.index', [
        'owner_confidence' => 'none',
    ]))->assertOk()
        ->assertSee('Ouro Fino Joias')
        ->assertDontSee('Moda Áurea Palmas');

    // Search accent-insensitively, by unformatted phone digits, by unformatted CNPJ digits and by Instagram
    foreach (['moda aurea', '63991112233', '11222333000144', '@modaaureapalmas'] as $term) {
        $this->actingAs($superAdmin)
            ->get(route('superadmin.crm.index', ['search' => $term]))
            ->assertOk()
            ->assertSee('Moda Áurea Palmas')
            ->assertDontSee('Ouro Fino Joias');
    }

    // Export CSV respects active filters, neutralizes formula injection and includes all 23 standardized columns
    $exportResponse = $this->actingAs($superAdmin)->get(route('superadmin.crm.export', [
        'niche' => 'Roupas/Moda',
    ]));

    $exportResponse->assertOk();
    expect($exportResponse->headers->get('content-type'))->toContain('text/csv');

    $rawCsv = ltrim($exportResponse->streamedContent(), "\xEF\xBB\xBF");
    $lines = array_values(array_filter(explode("\n", trim($rawCsv)), fn ($line) => $line !== ''));
    expect($lines)->toHaveCount(2);

    $headers = str_getcsv($lines[0], ';');
    $row = str_getcsv($lines[1], ';');

    expect($headers)->toHaveCount(23);
    expect($row)->toHaveCount(23);
    expect($headers)->toBe([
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
    ]);

    $mapped = array_combine($headers, $row);
    expect($mapped['Nome do Contato'])->toBe('Fernanda Lima');
    expect($mapped['Nome da Empresa'])->toBe('Moda Áurea Palmas');
    expect($mapped['Telefone Principal'])->toBe("'+55 63 99111-2233");
    expect($mapped['Instagram'])->toBe("'@modaaureapalmas");
    expect($mapped['Instagram Ativo 30d'])->toBe('Sim');
    expect($mapped['Confiança do Dono'])->toBe('Alta');
    expect($mapped['Cliente da Avaliação'])->toBe('Camila');
    expect($mapped['Serviço Elogiado'])->toBe('qualidade dos tecidos');
    expect($mapped['Observações'])->toBe("'=CMD|calc");

    // Pagination works with > 15 records
    for ($i = 1; $i <= 16; $i++) {
        CrmContact::create([
            'company_name' => "Empresa Paginada {$i}",
            'primary_phone' => '6399500' . str_pad((string) $i, 4, '0', STR_PAD_LEFT),
        ]);
    }

    $page1 = $this->actingAs($superAdmin)->get(route('superadmin.crm.index'));
    $page1->assertOk()->assertSee('Empresa Paginada 16')->assertDontSee('Moda Áurea Palmas');

    $page2 = $this->actingAs($superAdmin)->get(route('superadmin.crm.index', ['page' => 2]));
    $page2->assertOk()->assertSee('Moda Áurea Palmas');
});
