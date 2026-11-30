<?php

use App\Models\CrmContact;
use App\Models\ProspectingCampaign;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function createSuperAdminForE2E(): User
{
    return User::factory()->create([
        'email' => config('app.super_admin_email', 'davisoaresgigante@gmail.com'),
        'tipo_cliente' => 'direct',
    ]);
}

function buildE2eMapsDataset(): array
{
    $places = [
        // 3 discards: reviews < 3, rating < 3.0, and landline-only ("Sem contato")
        [
            'title' => 'Descarte Poucas Avaliações',
            'phone' => '(63) 99100-9901',
            'address' => 'Centro, Palmas - TO',
            'website' => '',
            'rating' => 5.0,
            'reviews' => 2,
            'url' => 'https://maps.google.com/?cid=5001',
            'place_id' => 'pid_disc_1',
        ],
        [
            'title' => 'Descarte Nota Baixa',
            'phone' => '(63) 99100-9902',
            'address' => 'Centro, Palmas - TO',
            'website' => '',
            'rating' => 2.5,
            'reviews' => 20,
            'url' => 'https://maps.google.com/?cid=5002',
            'place_id' => 'pid_disc_2',
        ],
        [
            'title' => 'Descarte Sem Celular',
            'phone' => '(63) 3214-9903',
            'address' => 'Plano Diretor Sul, Palmas - TO',
            'website' => '',
            'rating' => 4.6,
            'reviews' => 15,
            'url' => 'https://maps.google.com/?cid=5003',
            'place_id' => 'pid_disc_3',
        ],
        // 1 duplicate of pre-existing CRM contact
        [
            'title' => 'Empresa Já No CRM',
            'phone' => '(63) 99000-1111',
            'address' => 'Centro, Palmas - TO',
            'website' => '',
            'rating' => 4.8,
            'reviews' => 30,
            'url' => 'https://maps.google.com/?cid=5004',
            'place_id' => 'pid_dup_1',
        ],
    ];

    // 25 new valid businesses across website priorities (15 Não, 6 Só Instagram, 4 Sim)
    for ($i = 1; $i <= 25; $i++) {
        $website = match (true) {
            $i <= 15 => '',
            $i <= 21 => "https://instagram.com/lojapalmas{$i}",
            default => "https://lojapalmas{$i}.com.br",
        };

        $places[] = [
            'title' => "Empresa Palmas {$i}",
            'phone' => sprintf('(63) 99800-%04d', $i),
            'address' => "Quadra 10{$i} Sul, Plano Diretor Sul, Palmas - TO",
            'website' => $website,
            'rating' => 4.7,
            'reviews' => 10 + $i,
            'url' => "https://maps.google.com/?cid=60{$i}",
            'place_id' => "pid_valid_{$i}",
        ];
    }

    return $places;
}

test('E2E journey 1: pilot of 5 pauses with projection and report, approval completes 25 valid new contacts with dedup, discard audit, CLI table and campaign-scoped CSV', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForE2E();

    // Pre-existing CRM contact (must NOT be counted toward 25 and must NOT leak into this campaign's CSV)
    CrmContact::create([
        'company_name' => 'Empresa Já No CRM',
        'primary_phone' => '(63) 99000-1111',
        'niche' => 'Roupas/Moda',
    ]);

    $places = buildE2eMapsDataset();

    Http::fake(function ($request) use ($places) {
        $url = $request->url();

        if (str_starts_with($url, 'https://brasilapi.com.br/')) {
            return Http::response([], 404);
        }

        if ($url === 'https://treg.to/call/treg.google.serp.maps') {
            return Http::response(
                ['output' => ['places' => $places]],
                200,
                ['X-Treg-Cost-Micro' => '2000']
            );
        }

        if ($url === 'https://treg.to/call/treg.google.maps.reviews') {
            $placeId = (string) ($request['place_id'] ?? '');
            if ($placeId === 'pid_valid_1') {
                return Http::response([
                    'output' => [
                        'reviews' => [
                            [
                                'rating' => 5,
                                'author_name' => 'Patrícia Mendes',
                                'text' => 'Amei a variedade de vestidos e atendimento!',
                                'date' => now()->subDays(3)->toIso8601String(),
                                'owner_response' => 'Muito obrigada! Att, Ana Clara',
                            ],
                        ],
                    ],
                ], 200, ['X-Treg-Cost-Micro' => '200']);
            }

            return Http::response(['output' => ['reviews' => []]], 200, ['X-Treg-Cost-Micro' => '100']);
        }

        if ($url === 'https://treg.to/call/treg.web.search') {
            $q = (string) ($request['q'] ?? '');
            if (str_contains($q, '"Empresa Palmas 1"')) {
                return Http::response([
                    'output' => [
                        'results' => [
                            ['snippet' => 'Sócio-Administrador: ANA CLARA. CNPJ: 11.222.333/0001-81.'],
                        ],
                    ],
                ], 200, ['X-Treg-Cost-Micro' => '500']);
            }
            if (str_contains($q, '"Empresa Palmas 2"')) {
                return Http::response([
                    'output' => [
                        'results' => [
                            ['snippet' => 'Sócio-Administrador: MARCOS VINICIUS.'],
                        ],
                    ],
                ], 200, ['X-Treg-Cost-Micro' => '500']);
            }

            return Http::response(['output' => ['results' => []]], 200, ['X-Treg-Cost-Micro' => '200']);
        }

        return Http::response(['output' => []], 200, ['X-Treg-Cost-Micro' => '100']);
    });

    // 1. Start campaign -> runs pilot of 5
    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Jornada Completa Palmas 25',
        'niches' => 'Roupas/Moda',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 25,
        'pilot_count' => 5,
        'budget_cap_usd' => 0.80,
    ])->assertRedirect();

    $campaign = ProspectingCampaign::where('name', 'Jornada Completa Palmas 25')->first();
    expect($campaign)->not->toBeNull();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_AWAITING_APPROVAL);
    expect($campaign->valid_created_count)->toBe(5);
    expect($campaign->discarded_count)->toBe(4); // 1 reviews<3, 1 rating<3.0, 1 no_contact, 1 duplicate

    // 2. Pilot report page displays projection, both actions (Approve / Finish), owners breakdown, table & discards audit
    $pilotView = $this->actingAs($superAdmin)->get(route('superadmin.crm.campaigns.show', $campaign));
    $pilotView->assertOk()
        ->assertSee('Aprovar e Continuar até 25')
        ->assertSee('Encerrar com o Lote Piloto')
        ->assertSee('Donos Encontrados')
        ->assertSee('Ana Clara')
        ->assertSee('Alta')
        ->assertSee('Marcos Vinicius')
        ->assertSee('Média')
        ->assertSee('Patrícia')
        ->assertSee('variedade de vestidos e atendimento')
        ->assertSee('Descarte Sem Celular')
        ->assertSee('Sem contato')
        ->assertSee('Empresa Já No CRM')
        ->assertSee('Duplicada no CRM');

    // 3. Approve continuation -> reaches all 25 new valid contacts (26 total in CRM including pre-existing)
    $this->actingAs($superAdmin)
        ->post(route('superadmin.crm.campaigns.approve', $campaign))
        ->assertRedirect(route('superadmin.crm.campaigns.show', $campaign));

    $campaign->refresh();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_COMPLETED);
    expect($campaign->valid_created_count)->toBe(25);
    expect(CrmContact::where('campaign_id', $campaign->id)->count())->toBe(25);
    expect(CrmContact::count())->toBe(26);
    expect($campaign->spent_micro)->toBeLessThanOrEqual(800000);

    // 4. Final report page displays full 25 contacts, owners summary (2 total: 1 Alta, 1 Média), discards & exact cost
    $finalView = $this->actingAs($superAdmin)->get(route('superadmin.crm.campaigns.show', $campaign));
    $finalView->assertOk()
        ->assertSee('Empresa Palmas 1')
        ->assertSee('Empresa Palmas 25')
        ->assertSee('Donos Encontrados')
        ->assertSeeText('Alta: 1')
        ->assertSeeText('Média: 1')
        ->assertDontSee('Aprovar e Continuar até 25');

    // 5. CLI inspection outputs consolidated table, owners count, discard breakdown and total cost
    $this->artisan('crm:prospect', ['--campaign' => $campaign->id])
        ->expectsOutputToContain('Ana Clara')
        ->expectsOutputToContain('Marcos Vinicius')
        ->expectsOutputToContain('Empresa Palmas 25')
        ->expectsOutputToContain('Donos encontrados: 2 (Alta: 1 | Média: 1)')
        ->expectsOutputToContain('Sem contato: 1')
        ->expectsOutputToContain('Duplicada no CRM: 1')
        ->assertSuccessful();

    // 6. Campaign-scoped CSV exports ONLY the 25 contacts of this campaign (excludes pre-existing contact)
    $csvResponse = $this->actingAs($superAdmin)->get(route('superadmin.crm.export', ['campaign_id' => $campaign->id]));
    $csvResponse->assertOk();
    $rawCsv = ltrim($csvResponse->streamedContent(), "\xEF\xBB\xBF");
    $lines = array_values(array_filter(explode("\n", trim($rawCsv)), fn ($l) => $l !== ''));
    expect($lines)->toHaveCount(26); // 1 header + 25 campaign contacts
    expect($rawCsv)->toContain('Empresa Palmas 1');
    expect($rawCsv)->toContain('Empresa Palmas 25');
    expect($rawCsv)->not->toContain('Empresa Já No CRM');
});

test('E2E journey 2: hard budget stop before US$ 0.80 displays clear warning banner, preserves saved contacts and renders complete report on web and CLI', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForE2E();

    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::response([
            'output' => [
                'places' => [
                    // Discarded BEFORE budget cap hit so discards audit is also populated on budget_stopped
                    [
                        'title' => 'Joalheria Poucas Avaliações',
                        'phone' => '(63) 99700-1000',
                        'address' => 'Centro, Palmas - TO',
                        'website' => '',
                        'rating' => 5.0,
                        'reviews' => 2,
                    ],
                    [
                        'title' => 'Joalheria Salva Antes do Teto',
                        'phone' => '(63) 99700-1001',
                        'address' => 'Centro, Palmas - TO',
                        'website' => '',
                        'rating' => 4.9,
                        'reviews' => 45,
                        'place_id' => 'pid_budget_1',
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '796000']),
        'https://treg.to/call/*' => Http::response(['output' => []], 200, ['X-Treg-Cost-Micro' => '5000']),
    ]);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Jornada Teto Orçamento',
        'niches' => 'Joalheria',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 25,
        'pilot_count' => 5,
        'budget_cap_usd' => 0.80,
    ]);

    $campaign = ProspectingCampaign::where('name', 'Jornada Teto Orçamento')->first();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_BUDGET_STOPPED);
    expect($campaign->spent_micro)->toBe(796000);
    expect($campaign->spent_micro)->toBeLessThanOrEqual(800000);
    expect($campaign->valid_created_count)->toBe(1);
    expect($campaign->discarded_count)->toBe(1);

    // Web report clearly states budget stop reason and shows BOTH preserved contacts and discards
    $this->actingAs($superAdmin)
        ->get(route('superadmin.crm.campaigns.show', $campaign))
        ->assertOk()
        ->assertSee('Interrompida pelo teto de orçamento')
        ->assertSee('Joalheria Salva Antes do Teto')
        ->assertSee('+55 63 99700-1001')
        ->assertSee('Joalheria Poucas Avaliações')
        ->assertSee('Avaliações fora da faixa (3 a 300)');

    // CLI report displays budget stop notice, saved contact and discard breakdown
    $this->artisan('crm:prospect', ['--campaign' => $campaign->id])
        ->expectsOutputToContain('Joalheria Salva Antes do Teto')
        ->expectsOutputToContain('Avaliações fora da faixa (3 a 300): 1')
        ->expectsOutputToContain('budget_stopped')
        ->assertSuccessful();
});

test('super admin can finish a paused pilot campaign via web or CLI and rejects conflicting CLI flags or finishing completed campaigns', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForE2E();

    $places = [];
    for ($i = 1; $i <= 6; $i++) {
        $places[] = [
            'title' => "Calçados Piloto {$i}",
            'phone' => sprintf('(63) 99600-%04d', $i),
            'address' => 'Palmas - TO',
            'website' => '',
            'rating' => 4.5,
            'reviews' => 15,
        ];
    }

    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::response(
            ['output' => ['places' => $places]],
            200,
            ['X-Treg-Cost-Micro' => '2000']
        ),
        'https://treg.to/call/*' => Http::response(['output' => []], 200, ['X-Treg-Cost-Micro' => '0']),
    ]);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Piloto Encerrado Cedo',
        'niches' => 'Calçados',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 25,
        'pilot_count' => 5,
        'budget_cap_usd' => 0.80,
    ]);

    $campaign = ProspectingCampaign::where('name', 'Piloto Encerrado Cedo')->first();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_AWAITING_APPROVAL);
    expect($campaign->valid_created_count)->toBe(5);

    // Mutually exclusive CLI flags fail cleanly
    $this->artisan('crm:prospect', [
        '--campaign' => $campaign->id,
        '--approve' => true,
        '--finish' => true,
    ])->assertFailed();

    // Finish via CLI works
    $this->artisan('crm:prospect', [
        '--campaign' => $campaign->id,
        '--finish' => true,
    ])->assertSuccessful();

    $campaign->refresh();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_COMPLETED);
    expect($campaign->valid_created_count)->toBe(5);
    expect($campaign->finished_at)->not->toBeNull();

    // Finishing an already completed campaign via web redirects with error flash
    $this->actingAs($superAdmin)
        ->post(route('superadmin.crm.campaigns.finish', $campaign))
        ->assertRedirect(route('superadmin.crm.campaigns.show', $campaign))
        ->assertSessionHas('error');
});
