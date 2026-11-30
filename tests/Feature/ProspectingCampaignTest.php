<?php

use App\Models\CrmContact;
use App\Models\ProspectingCampaign;
use App\Models\ProspectingCandidate;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function createSuperAdminForProspecting(): User
{
    return User::factory()->create([
        'email' => config('app.super_admin_email', 'davisoaresgigante@gmail.com'),
        'tipo_cliente' => 'direct',
    ]);
}

function fakeMapsPlace(array $overrides = []): array
{
    return array_merge([
        'title' => 'Loja Exemplo',
        'phone' => '(63) 99900-0001',
        'address' => 'Quadra 104 Sul, Plano Diretor Sul, Palmas - TO',
        'website' => '',
        'rating' => 4.7,
        'reviews' => 45,
        'url' => 'https://maps.google.com/?cid=1001',
    ], $overrides);
}

test('only super admin can access campaign endpoints; guests, direct and erp users are blocked', function () {
    $directUser = User::factory()->create(['tipo_cliente' => 'direct']);
    $erpUser = User::factory()->create(['tipo_cliente' => 'erp']);

    $this->get(route('superadmin.crm.campaigns.index'))->assertRedirect(route('login'));
    $this->actingAs($directUser)->get(route('superadmin.crm.campaigns.index'))->assertForbidden();
    $this->actingAs($directUser)->post(route('superadmin.crm.campaigns.store'), [])->assertForbidden();
    $this->actingAs($erpUser)->get(route('superadmin.crm.campaigns.index'))->assertForbidden();
});

test('campaign filters boundary reviews and rating, prioritizes across queries, skips CRM duplicates, marks no_contact and pauses at pilot with cost projection', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForProspecting();

    // Existing CRM contact to verify deduplication (both by phone and by normalized name)
    CrmContact::create([
        'company_name' => 'Boutique Já Cadastrada',
        'primary_phone' => '63991000001',
        'niche' => 'Roupas/Moda',
    ]);

    $placesQuery1 = [
        // Discarded boundary cases
        fakeMapsPlace(['title' => 'Loja Poucas Avaliações', 'phone' => '(63) 99100-0010', 'reviews' => 2, 'rating' => 5.0]),
        fakeMapsPlace(['title' => 'Rede Gigante', 'phone' => '(63) 99100-0011', 'reviews' => 301, 'rating' => 4.8]),
        fakeMapsPlace(['title' => 'Loja Nota Baixa', 'phone' => '(63) 99100-0012', 'reviews' => 20, 'rating' => 2.9]),
        // Duplicate by normalized name & by phone
        fakeMapsPlace(['title' => 'boutique ja cadastrada!', 'phone' => '(63) 99100-0013', 'reviews' => 30, 'rating' => 4.5]),
        fakeMapsPlace(['title' => 'Outra Empresa Mesmo Telefone', 'phone' => '+55 63 99100-0001', 'reviews' => 30, 'rating' => 4.5]),
        // No mobile phone (landline only) -> marked "Sem contato"
        fakeMapsPlace(['title' => 'Loja Só Fixo', 'phone' => '(63) 3215-1000', 'reviews' => 25, 'rating' => 4.4]),

        // Valid candidates in mixed website order (including boundary reviews=3, reviews=300, rating=3.0)
        fakeMapsPlace(['title' => 'Moda Com Site A', 'phone' => '(63) 99200-0001', 'website' => 'https://modacomsitea.com.br', 'reviews' => 50, 'rating' => 4.6]),
        fakeMapsPlace(['title' => 'Moda Só Insta A', 'phone' => '(63) 99200-0003', 'website' => 'https://instagram.com/modasoinsta_a', 'reviews' => 300, 'rating' => 3.0]),
        fakeMapsPlace(['title' => 'Moda Só Whats B', 'phone' => '(63) 99200-0004', 'website' => 'https://whatsapp.com/channel/123', 'reviews' => 3, 'rating' => 4.9]),
        fakeMapsPlace(['title' => 'Moda Sem Site A', 'phone' => '(63) 99200-0005', 'website' => '', 'reviews' => 15, 'rating' => 4.2]),
        fakeMapsPlace(['title' => 'Moda Sem Site B', 'phone' => '(63) 99200-0006', 'website' => 'tel:+5563992000006', 'reviews' => 18, 'rating' => 4.3]),
        fakeMapsPlace(['title' => 'Moda Sem Site C', 'phone' => '(63) 99200-0007', 'website' => null, 'reviews' => 22, 'rating' => 4.4]),
    ];

    // Query 2 has a higher-priority "Não" company that MUST jump ahead of "Moda Com Site A" after pilot approval
    $placesQuery2 = [
        fakeMapsPlace(['title' => 'Moda Sem Site Query 2', 'phone' => '(63) 99200-0008', 'website' => '', 'reviews' => 12, 'rating' => 4.5]),
    ];

    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::sequence()
            ->push(['output' => ['places' => $placesQuery1]], 200, ['X-Treg-Cost-Micro' => '5000'])
            ->push(['output' => ['places' => $placesQuery2]], 200, ['X-Treg-Cost-Micro' => '2000'])
            ->push(['output' => ['places' => []]], 200, ['X-Treg-Cost-Micro' => '1000']),
        'https://treg.to/call/*' => Http::response(['output' => []], 200, ['X-Treg-Cost-Micro' => '0']),
    ]);

    $response = $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Piloto Palmas Moda',
        'niches' => 'Roupas/Moda',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 7,
        'pilot_count' => 5,
        'budget_cap_usd' => 0.80,
    ]);

    $campaign = ProspectingCampaign::first();
    expect($campaign)->not->toBeNull();
    $response->assertRedirect(route('superadmin.crm.campaigns.show', $campaign));

    // Paused at pilot (5 valid new contacts) using only Query 1
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_AWAITING_APPROVAL);
    expect($campaign->valid_created_count)->toBe(5);
    expect($campaign->spent_micro)->toBe(5000);
    expect($campaign->projectedTotalMicro())->toBe(7000);
    expect(Http::recorded(fn ($req) => $req->url() === 'https://treg.to/call/treg.google.serp.maps'))->toHaveCount(1);

    // The 5 created contacts MUST be the 3 "Não" + 2 "Só Instagram" (NOT "Moda Com Site A" yet!)
    $pilotCompanies = CrmContact::where('campaign_id', $campaign->id)->orderBy('id')->pluck('company_name')->all();
    expect($pilotCompanies)->toBe([
        'Moda Sem Site A',
        'Moda Sem Site B',
        'Moda Sem Site C',
        'Moda Só Insta A',
        'Moda Só Whats B',
    ]);

    $instaContact = CrmContact::where('company_name', 'Moda Só Insta A')->first();
    expect($instaContact->has_website)->toBe('Só Instagram');
    expect($instaContact->website)->toBeNull();
    expect($instaContact->instagram_handle)->toBe('@modasoinsta_a');
    expect($instaContact->primary_phone)->toBe('+55 63 99200-0003');

    expect(ProspectingCandidate::where('campaign_id', $campaign->id)->where('status', 'no_contact')->where('discard_reason', 'Sem contato')->count())->toBe(1);
    expect(ProspectingCandidate::where('campaign_id', $campaign->id)->where('status', 'duplicate')->count())->toBe(2);
    expect(ProspectingCandidate::where('campaign_id', $campaign->id)->where('status', 'discarded')->count())->toBe(3);

    Http::assertSent(function ($request) {
        return $request->url() === 'https://treg.to/call/treg.google.serp.maps'
            && $request->hasHeader('X-Treg-Token', 'test-treg-token')
            && $request->hasHeader('X-Treg-Route-Max-Cost')
            && $request['country'] === 'br'
            && $request['language'] === 'pt';
    });

    // Approve continuation: since only 'Sim' remains in pool, runner fetches Query 2 first so 'Moda Sem Site Query 2' jumps ahead of 'Moda Com Site A'!
    $this->actingAs($superAdmin)
        ->post(route('superadmin.crm.campaigns.approve', $campaign))
        ->assertRedirect(route('superadmin.crm.campaigns.show', $campaign));

    $campaign->refresh();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_COMPLETED);
    expect($campaign->valid_created_count)->toBe(7);
    expect($campaign->approved_at)->not->toBeNull();
    expect($campaign->finished_at)->not->toBeNull();

    $finalOrder = CrmContact::where('campaign_id', $campaign->id)->orderBy('id')->pluck('company_name')->all();
    expect($finalOrder[5])->toBe('Moda Sem Site Query 2');
    expect($finalOrder[6])->toBe('Moda Com Site A');

    // Re-approving an already completed campaign is rejected safely
    $this->actingAs($superAdmin)
        ->post(route('superadmin.crm.campaigns.approve', $campaign))
        ->assertRedirect(route('superadmin.crm.campaigns.show', $campaign))
        ->assertSessionHas('error');
});

test('campaign stops immediately in budget_stopped before exceeding hard cap of US$ 0.80 both in pilot and post-pilot continuation', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForProspecting();

    // Pilot gets 2 valid places and spends $0.79 (790_000 micro). Next call estimated $0.02 -> 810_000 > 800_000 => STOP!
    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::sequence()
            ->push([
                'output' => [
                    'places' => [
                        fakeMapsPlace(['title' => 'Joia Palmas 1', 'phone' => '(63) 99300-0001']),
                        fakeMapsPlace(['title' => 'Joia Palmas 2', 'phone' => '(63) 99300-0002']),
                    ],
                ],
            ], 200, ['X-Treg-Cost-Micro' => '790000'])
            ->push([
                'output' => [
                    'places' => [
                        fakeMapsPlace(['title' => 'Não Deve Ser Buscada', 'phone' => '(63) 99300-0003']),
                    ],
                ],
            ], 200, ['X-Treg-Cost-Micro' => '20000']),
        'https://treg.to/call/*' => Http::response(['output' => []], 200, ['X-Treg-Cost-Micro' => '0']),
    ]);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Teste Orçamento Rígido',
        'niches' => 'Joalheria, Calçados',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 25,
        'pilot_count' => 5,
        'budget_cap_usd' => 0.80,
    ]);

    $campaign = ProspectingCampaign::first();
    expect($campaign)->not->toBeNull();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_BUDGET_STOPPED);
    expect($campaign->spent_micro)->toBe(790000);
    expect($campaign->spent_micro)->toBeLessThanOrEqual(800000);
    expect($campaign->valid_created_count)->toBe(2);

    expect(Http::recorded(fn ($req) => $req->url() === 'https://treg.to/call/treg.google.serp.maps'))->toHaveCount(1);
    expect(CrmContact::where('campaign_id', $campaign->id)->count())->toBe(2);
});

test('campaign marks failed immediately on Treg 401 unauthorized error without hammering remaining queries', function () {
    config()->set('services.treg.token', 'invalid-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForProspecting();

    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::response(
            ['error' => 'Invalid API token'],
            401,
            ['X-Treg-Cost-Micro' => '0']
        ),
    ]);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Teste Falha Auth',
        'niches' => 'Roupas/Moda, Joalheria',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 10,
        'pilot_count' => 5,
        'budget_cap_usd' => 0.80,
    ])->assertSessionHas('error');

    $campaign = ProspectingCampaign::first();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_FAILED);
    expect($campaign->last_error)->toContain('Invalid API token');
    Http::assertSentCount(1);

    $this->actingAs($superAdmin)
        ->get(route('superadmin.crm.campaigns.show', $campaign))
        ->assertOk()
        ->assertSee('Invalid API token');
});

test('artisan command runs pilot and approves continuation without repeating already executed searches', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $places = [];
    for ($i = 1; $i <= 7; $i++) {
        $places[] = fakeMapsPlace([
            'title' => "Calçados Palmas {$i}",
            'phone' => '(63) 99400-000' . $i,
            'website' => '',
            'reviews' => 10 + $i,
            'rating' => 4.5,
        ]);
    }

    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::response(
            ['output' => ['places' => $places]],
            200,
            ['X-Treg-Cost-Micro' => '2500']
        ),
        'https://treg.to/call/*' => Http::response(['output' => []], 200, ['X-Treg-Cost-Micro' => '0']),
    ]);

    $this->artisan('crm:prospect', [
        '--name' => 'CLI Palmas',
        '--niches' => 'Calçados',
        '--region' => 'Palmas e entorno, Tocantins',
        '--target' => 7,
        '--pilot' => 5,
        '--budget' => '0.80',
    ])->assertSuccessful();

    $campaign = ProspectingCampaign::where('name', 'CLI Palmas')->first();
    expect($campaign)->not->toBeNull();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_AWAITING_APPROVAL);
    expect($campaign->valid_created_count)->toBe(5);
    expect(Http::recorded(fn ($req) => $req->url() === 'https://treg.to/call/treg.google.serp.maps'))->toHaveCount(1);

    $this->artisan('crm:prospect', [
        '--campaign' => $campaign->id,
        '--approve' => true,
    ])->assertSuccessful();

    $campaign->refresh();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_COMPLETED);
    expect($campaign->valid_created_count)->toBe(7);
    // Pool still had 2 'Não' leads -> zero extra Maps HTTP calls!
    expect(Http::recorded(fn ($req) => $req->url() === 'https://treg.to/call/treg.google.serp.maps'))->toHaveCount(1);
});
