<?php

use App\Models\CrmContact;
use App\Models\ProspectingCampaign;
use App\Models\ProspectingCandidate;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function createSuperAdminForEnrichment(): User
{
    return User::factory()->create([
        'email' => config('app.super_admin_email', 'davisoaresgigante@gmail.com'),
        'tipo_cliente' => 'direct',
    ]);
}

test('enrichment rescues landline-only Google Maps business via Instagram/CNPJ mobile fallback, prioritizes owner mobile, cross-checks Alta confidence owner, captures Instagram 30d activity, CNPJ and 5-star review', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForEnrichment();

    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::response([
            'output' => [
                'places' => [
                    [
                        'title' => 'Atelier Lumière Joias',
                        'phone' => '(63) 3215-4000', // Landline only in Google Maps!
                        'address' => 'Quadra 104 Sul, Plano Diretor Sul, Palmas - TO',
                        'website' => 'https://instagram.com/atelierlumiere',
                        'rating' => 4.9,
                        'reviews' => 54,
                        'url' => 'https://maps.google.com/?cid=9901',
                        'place_id' => 'ChIJ_lumiere_01',
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '2000']),

        'https://treg.to/call/treg.google.maps.reviews' => Http::response([
            'output' => [
                'reviews' => [
                    [
                        'rating' => 4,
                        'author_name' => 'Pedro Souza',
                        'text' => 'Bom atendimento.',
                        'date' => now()->subDays(2)->toIso8601String(),
                    ],
                    [
                        'rating' => 5,
                        'author_name' => 'Camila Ferreira',
                        'text' => 'Amei o acabamento das alianças sob medida e o atendimento impecável!',
                        'date' => now()->subDays(5)->toIso8601String(),
                        'owner_response' => 'Muito obrigada Camila! Volte sempre. Att, Mariana Costa',
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '150']),

        'https://treg.to/call/treg.web.search' => Http::response([
            'output' => [
                'results' => [
                    [
                        'title' => 'CNPJ 11.222.333/0001-81 - Atelier Lumiere Joias LTDA',
                        'snippet' => 'CNPJ: 11.222.333/0001-81. Sócio-Administrador: MARIANA COSTA. Telefone: (63) 99111-2233.',
                        'url' => 'https://consulta.exemplo.br/cnpj/11222333000181',
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '1000']),

        'https://treg.to/call/treg.instagram.user.profile' => Http::response([
            'output' => [
                'username' => 'atelierlumiere',
                'biography' => "Joias autorais em Palmas ✨\nPor Mariana Costa\nWhatsApp: https://wa.me/5563998887766",
                'external_url' => 'https://wa.me/5563998887766',
            ],
        ], 200, ['X-Treg-Cost-Micro' => '1000']),

        'https://treg.to/call/treg.instagram.user.posts' => Http::response([
            'output' => [
                'posts' => [
                    [
                        'caption' => 'Novas alianças saindo hoje!',
                        'timestamp' => now()->subDays(7)->toIso8601String(),
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '900']),

        'https://brasilapi.com.br/api/cnpj/v1/*' => Http::response([], 404),
    ]);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Enriquecimento Completo',
        'niches' => 'Joalheria',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 1,
        'pilot_count' => 1,
        'budget_cap_usd' => 0.80,
    ])->assertRedirect();

    $campaign = ProspectingCampaign::first();
    expect($campaign->status)->toBe(ProspectingCampaign::STATUS_COMPLETED);
    expect($campaign->valid_created_count)->toBe(1);
    // Total micro cost: 2000 (maps) + 150 (reviews) + 1000 (search) + 1000 (ig profile) + 900 (ig posts) = 5050
    expect($campaign->spent_micro)->toBe(5050);

    $contact = CrmContact::where('company_name', 'Atelier Lumière Joias')->first();
    expect($contact)->not->toBeNull();

    // Owner confirmed across 3 independent sources -> Alta confidence & contact_name = owner_name
    expect($contact->owner_name)->toBe('Mariana Costa');
    expect($contact->owner_confidence)->toBe('Alta');
    expect($contact->owner_source)->toContain('CNPJ');
    expect($contact->owner_source)->toContain('Instagram');
    expect($contact->contact_name)->toBe('Mariana Costa');

    // Phones: Instagram WhatsApp mobile as primary, CNPJ mobile as secondary
    expect($contact->primary_phone)->toBe('+55 63 99888-7766');
    expect($contact->secondary_phone)->toBe('+55 63 99111-2233');

    // Instagram & 30d activity & CNPJ
    expect($contact->instagram_handle)->toBe('@atelierlumiere');
    expect($contact->instagram_active_30d)->toBeTrue();
    expect($contact->cnpj)->toBe('11.222.333/0001-81');

    // 5-star review icebreaker
    expect($contact->review_customer_name)->toBe('Camila');
    expect($contact->review_praised_service)->toContain('acabamento das alianças sob medida');

    // Candidate recorded its enrichment cost
    $candidateRecord = ProspectingCandidate::where('contact_id', $contact->id)->first();
    expect($candidateRecord->cost_micro)->toBe(3050);
});

test('enrichment sets Media confidence for single-source owner and leaves blank without guessing when no owner is found', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForEnrichment();

    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::response([
            'output' => [
                'places' => [
                    [
                        'title' => 'Calçados Vereda',
                        'phone' => '(63) 99200-1111',
                        'address' => 'Avenida Teotônio Segurado, Palmas - TO',
                        'website' => '',
                        'rating' => 4.6,
                        'reviews' => 28,
                        'url' => 'https://maps.google.com/?cid=9902',
                        'place_id' => 'ChIJ_vereda_02',
                    ],
                    [
                        'title' => 'Locadora Alpha Palmas',
                        'phone' => '(63) 99200-2222',
                        'address' => 'Quadra 202 Norte, Palmas - TO',
                        'website' => 'https://locadoraalpha.com.br',
                        'rating' => 4.4,
                        'reviews' => 19,
                        'url' => 'https://maps.google.com/?cid=9903',
                        'place_id' => 'ChIJ_alpha_03',
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '1500']),

        'https://treg.to/call/treg.google.maps.reviews' => Http::sequence()
            ->push(['output' => ['reviews' => []]], 200, ['X-Treg-Cost-Micro' => '150'])
            ->push(['output' => ['reviews' => []]], 200, ['X-Treg-Cost-Micro' => '150']),

        'https://treg.to/call/treg.web.search' => Http::sequence()
            // Company 1: only CNPJ confirms owner -> Média
            ->push([
                'output' => [
                    'results' => [
                        [
                            'title' => 'Calçados Vereda',
                            'snippet' => 'Sócio-Administrador: Roberto Alves. Instagram: https://instagram.com/calcadosvereda',
                        ],
                    ],
                ],
            ], 200, ['X-Treg-Cost-Micro' => '1000'])
            // Company 2: no owner anywhere
            ->push([
                'output' => ['results' => []],
            ], 200, ['X-Treg-Cost-Micro' => '1000']),

        'https://treg.to/call/treg.instagram.user.profile' => Http::response([
            'output' => [
                'username' => 'calcadosvereda',
                'biography' => 'Os melhores calçados de Palmas!',
            ],
        ], 200, ['X-Treg-Cost-Micro' => '1000']),

        'https://treg.to/call/treg.instagram.user.posts' => Http::response([
            'output' => [
                'posts' => [
                    [
                        'caption' => 'Promoção antiga de inverno',
                        'timestamp' => now()->subDays(90)->toIso8601String(),
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '900']),

        'https://treg.to/call/treg.web.extract' => Http::response([
            'output' => [
                'content' => 'Locadora Alpha Palmas — aluguel de betoneiras e andaimes. Telefone fixo: (63) 3214-9090.',
            ],
        ], 200, ['X-Treg-Cost-Micro' => '500']),
    ]);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Confiança Média e Sem Dono',
        'niches' => 'Calçados',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 2,
        'pilot_count' => 2,
        'budget_cap_usd' => 0.80,
    ])->assertRedirect();

    // Company 1: Média confidence, inactive Instagram (> 30 days)
    $vereda = CrmContact::where('company_name', 'Calçados Vereda')->first();
    expect($vereda)->not->toBeNull();
    expect($vereda->owner_name)->toBe('Roberto Alves');
    expect($vereda->owner_confidence)->toBe('Média');
    expect($vereda->owner_source)->toBe('CNPJ');
    expect($vereda->contact_name)->toBe('Roberto Alves');
    expect($vereda->instagram_handle)->toBe('@calcadosvereda');
    expect($vereda->instagram_active_30d)->toBeFalse();

    // Company 2: No owner found -> never guessed, contact_name falls back to company_name, landline kept as secondary_phone
    $alpha = CrmContact::where('company_name', 'Locadora Alpha Palmas')->first();
    expect($alpha)->not->toBeNull();
    expect($alpha->owner_name)->toBeNull();
    expect($alpha->owner_confidence)->toBeNull();
    expect($alpha->owner_source)->toBeNull();
    expect($alpha->contact_name)->toBe('Locadora Alpha Palmas');
    expect($alpha->primary_phone)->toBe('+55 63 99200-2222');
    expect($alpha->secondary_phone)->toBe('(63) 3214-9090');
});

test('enrichment respects hard budget cap before firing extra Treg calls and marks Sem contato only when all sources lack a mobile', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForEnrichment();

    // Case 1: Landline in Maps AND no mobile in site/CNPJ -> marked "Sem contato"
    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::response([
            'output' => [
                'places' => [
                    [
                        'title' => 'Empresa Sem Celular Real',
                        'phone' => '(63) 3215-0000',
                        'website' => 'https://semcelular.com.br',
                        'rating' => 4.2,
                        'reviews' => 15,
                        'place_id' => 'ChIJ_nocell',
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '1000']),
        'https://treg.to/call/*' => Http::response(['output' => []], 200, ['X-Treg-Cost-Micro' => '500']),
    ]);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Teste Sem Contato Pós-Enriquecimento',
        'niches' => 'Joalheria',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 1,
        'pilot_count' => 1,
        'budget_cap_usd' => 0.80,
    ]);

    $campaign = ProspectingCampaign::where('name', 'Teste Sem Contato Pós-Enriquecimento')->first();
    expect($campaign->valid_created_count)->toBe(0);
    expect(ProspectingCandidate::where('campaign_id', $campaign->id)->where('status', 'no_contact')->where('discard_reason', 'Sem contato')->count())->toBe(1);
});

test('enrichment stops immediately in budget_stopped when remaining budget cannot afford extra Treg calls while preserving already valid contacts', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForEnrichment();

    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::response([
            'output' => [
                'places' => [
                    [
                        'title' => 'Boutique Teto Orçamento',
                        'phone' => '(63) 99555-6677',
                        'website' => 'https://instagram.com/boutiqueteto',
                        'rating' => 4.8,
                        'reviews' => 40,
                        'place_id' => 'ChIJ_budget',
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '798000']), // Only $0.002 remaining -> enrichment calls ($0.005 cap) MUST NOT fire!
        'https://treg.to/call/*' => Http::response(['output' => []], 200, ['X-Treg-Cost-Micro' => '5000']),
    ]);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Teste Orçamento Enriquecimento',
        'niches' => 'Roupas/Moda',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 5,
        'pilot_count' => 5,
        'budget_cap_usd' => 0.80,
    ]);

    $budgetCampaign = ProspectingCampaign::where('name', 'Teste Orçamento Enriquecimento')->first();
    expect($budgetCampaign->status)->toBe(ProspectingCampaign::STATUS_BUDGET_STOPPED);
    expect($budgetCampaign->spent_micro)->toBe(798000);
    expect($budgetCampaign->spent_micro)->toBeLessThanOrEqual(800000);
    // Still saved the valid lead whose phone was already in Google Maps!
    expect($budgetCampaign->valid_created_count)->toBe(1);
    // Only the initial Maps call ran — no enrichment call fired past budget
    Http::assertSentCount(1);
});

test('enrichment extracts mobile and owner from official website and Instagram posts, picks newest 5-star review, ignores false positives and deduplicates enriched mobile against CRM', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');

    $superAdmin = createSuperAdminForEnrichment();

    // Existing CRM contact whose phone will be discovered via fallback for Company 2
    CrmContact::create([
        'company_name' => 'Loja Pré-Existente',
        'primary_phone' => '(63) 99666-5544',
    ]);

    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::response([
            'output' => [
                'places' => [
                    [
                        'title' => 'Perfumaria Essência',
                        'phone' => '(63) 3214-2020', // Landline only
                        'website' => 'https://perfumariaessencia.com.br',
                        'rating' => 4.9,
                        'reviews' => 42,
                        'place_id' => 'ChIJ_essencia',
                    ],
                    [
                        'title' => 'Loja Nome Novo Telefone Duplicado',
                        'phone' => '(63) 3214-3030', // Landline only -> site has already-registered mobile
                        'website' => 'https://lojanova.com.br',
                        'rating' => 4.7,
                        'reviews' => 18,
                        'place_id' => 'ChIJ_dupmobile',
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '1500']),

        'https://treg.to/call/treg.google.maps.reviews' => Http::sequence()
            ->push([
                'output' => [
                    'reviews' => [
                        [
                            'rating' => 5,
                            'author_name' => 'Lucas Antigo',
                            'text' => 'Excelente embalagem!',
                            'date' => now()->subDays(40)->toIso8601String(),
                            // Must NOT capture customer "Lucas" as owner!
                            'owner_response' => 'Muito obrigado, Lucas!',
                        ],
                        [
                            'rating' => 5,
                            'author_name' => 'Beatriz Recente',
                            'text' => 'Amei a consultoria de fragrâncias importadas!',
                            'date' => now()->subDays(2)->toIso8601String(),
                        ],
                    ],
                ],
            ], 200, ['X-Treg-Cost-Micro' => '150'])
            ->push(['output' => ['reviews' => []]], 200, ['X-Treg-Cost-Micro' => '150']),

        'https://treg.to/call/treg.web.extract' => Http::sequence()
            ->push([
                'output' => [
                    // Includes unformatted CNPJ that must NOT be parsed as phone, plus real mobile, founder & Instagram
                    'content' => 'Perfumaria Essência — CNPJ 11222333000181. Enviamos por Correios Sedex. Fundada por José da Silva. WhatsApp: (63) 99777-1234. https://instagram.com/p/abc123 e https://instagram.com/perfumariaessencia',
                ],
            ], 200, ['X-Treg-Cost-Micro' => '300'])
            ->push([
                'output' => [
                    'content' => 'Fale conosco no WhatsApp: (63) 99666-5544',
                ],
            ], 200, ['X-Treg-Cost-Micro' => '300']),

        'https://treg.to/call/treg.web.search' => Http::response(['output' => ['results' => []]], 200, ['X-Treg-Cost-Micro' => '500']),

        'https://treg.to/call/treg.instagram.user.profile' => Http::response([
            'output' => [
                'username' => 'perfumariaessencia',
                'biography' => 'Perfumes em Palmas',
            ],
        ], 200, ['X-Treg-Cost-Micro' => '800']),

        'https://treg.to/call/treg.instagram.user.posts' => Http::response([
            'output' => [
                'posts' => [
                    [
                        // Owner introduced in post caption without accent -> must still match "José da Silva" for Alta!
                        'caption' => 'Oi pessoal, aqui é o Jose da Silva, proprietário da Perfumaria Essência!',
                        'timestamp' => now()->subDays(10)->getTimestamp() * 1000, // Millisecond timestamp!
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '800']),

        'https://brasilapi.com.br/api/cnpj/v1/*' => Http::response([], 404),
    ]);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Teste Site, Posts, Review Mais Recente e Dedup Pós-Enriquecimento',
        'niches' => 'Cosméticos/Maquiagem',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 2,
        'pilot_count' => 2,
        'budget_cap_usd' => 0.80,
    ]);

    $campaign = ProspectingCampaign::where('name', 'Teste Site, Posts, Review Mais Recente e Dedup Pós-Enriquecimento')->first();
    expect($campaign->valid_created_count)->toBe(1);

    // Company 1: rescued via website mobile, Alta confidence via Site + Instagram post, newest 5-star review picked
    $essencia = CrmContact::where('company_name', 'Perfumaria Essência')->first();
    expect($essencia)->not->toBeNull();
    expect($essencia->primary_phone)->toBe('+55 63 99777-1234');
    expect($essencia->secondary_phone)->toBe('(63) 3214-2020');
    expect($essencia->owner_name)->toBe('José da Silva');
    expect($essencia->owner_confidence)->toBe('Alta');
    expect($essencia->owner_source)->toBe('Instagram + Site');
    expect($essencia->instagram_handle)->toBe('@perfumariaessencia');
    expect($essencia->instagram_active_30d)->toBeTrue();
    expect($essencia->cnpj)->toBe('11.222.333/0001-81');
    expect($essencia->review_customer_name)->toBe('Beatriz');
    expect($essencia->review_praised_service)->toContain('consultoria de fragrâncias importadas');

    // Company 2: enriched mobile collided with existing CRM contact -> marked duplicate and NOT created
    expect(CrmContact::where('company_name', 'Loja Nome Novo Telefone Duplicado')->exists())->toBeFalse();
    expect(ProspectingCandidate::where('campaign_id', $campaign->id)
        ->where('company_name', 'Loja Nome Novo Telefone Duplicado')
        ->where('status', 'duplicate')
        ->exists())->toBeTrue();
});

test('free BrasilAPI CNPJ lookup extracts QSA Socio-Administrador, MEI owner and 10-digit Receita Federal mobile at zero Treg cost', function () {
    config()->set('services.treg.token', 'test-treg-token');
    config()->set('services.treg.base_url', 'https://treg.to');
    config()->set('services.brasilapi.base_url', 'https://brasilapi.com.br');

    $superAdmin = createSuperAdminForEnrichment();

    Http::fake([
        'https://treg.to/call/treg.google.serp.maps' => Http::response([
            'output' => [
                'places' => [
                    [
                        'title' => 'Deloris Moda Feminina',
                        'phone' => '(63) 99109-4311',
                        'address' => 'Plano Diretor Sul, Palmas - TO',
                        'website' => 'https://instagram.com/delorismodafeminina',
                        'rating' => 5.0,
                        'reviews' => 41,
                        'place_id' => 'pid_deloris',
                    ],
                    [
                        'title' => 'Ateliê MEI Palmas',
                        'phone' => '(63) 3214-7000', // Landline only -> rescued by MEI CNPJ 10-digit mobile!
                        'address' => 'Centro, Palmas - TO',
                        'website' => '',
                        'rating' => 4.8,
                        'reviews' => 14,
                        'place_id' => 'pid_mei',
                    ],
                ],
            ],
        ], 200, ['X-Treg-Cost-Micro' => '1500']),

        'https://treg.to/call/treg.web.search' => function ($request) {
            $q = (string) ($request['q'] ?? '');
            if (str_contains($q, 'Deloris')) {
                return Http::response([
                    'output' => [
                        'results' => [
                            ['snippet' => 'CNPJ 45.530.954/0001-44 - Deloris Moda Feminina'],
                        ],
                    ],
                ], 200, ['X-Treg-Cost-Micro' => '500']);
            }

            return Http::response([
                'output' => [
                    'results' => [
                        ['snippet' => 'CNPJ 55.910.456/0001-80 - Ateliê MEI Palmas'],
                    ],
                ],
            ], 200, ['X-Treg-Cost-Micro' => '500']);
        },

        'https://brasilapi.com.br/api/cnpj/v1/45530954000144' => Http::response([
            'razao_social' => 'BARBOSA & CARMELLE LTDA',
            'natureza_juridica' => 'Sociedade Empresária Limitada',
            'ddd_telefone_1' => '6384681913', // 10-digit Receita mobile -> +55 63 98468-1913
            'qsa' => [
                [
                    'nome_socio' => 'LORENA CARMELLE CERQUEIRA MEDEIROS VIANA',
                    'qualificacao_socio' => 'Sócio-Administrador',
                    'identificador_de_socio' => 2,
                ],
            ],
        ], 200),

        'https://brasilapi.com.br/api/cnpj/v1/55910456000180' => Http::response([
            'razao_social' => '55.910.456 PAULA REGINA OLIVEIRA',
            'natureza_juridica' => 'Empresário (Individual)',
            'ddd_telefone_1' => '6384018785', // 10-digit Receita mobile -> +55 63 98401-8785
            'qsa' => [],
        ], 200),

        'https://treg.to/call/*' => Http::response(['output' => []], 200, ['X-Treg-Cost-Micro' => '0']),
    ]);

    $this->actingAs($superAdmin)->post(route('superadmin.crm.campaigns.store'), [
        'name' => 'Teste BrasilAPI QSA',
        'niches' => 'Roupas/Moda',
        'region' => 'Palmas e entorno, Tocantins',
        'target_count' => 2,
        'pilot_count' => 2,
        'budget_cap_usd' => 0.80,
    ]);

    $campaign = ProspectingCampaign::where('name', 'Teste BrasilAPI QSA')->first();
    // BrasilAPI added US$ 0.00 -> total cost is only 1500 + 500 + 500 = 2500 micro
    expect($campaign->spent_micro)->toBe(2500);
    expect($campaign->valid_created_count)->toBe(2);

    $deloris = CrmContact::where('company_name', 'Deloris Moda Feminina')->first();
    expect($deloris->owner_name)->toBe('Lorena Carmelle Cerqueira Medeiros Viana');
    expect($deloris->owner_confidence)->toBe('Média');
    expect($deloris->owner_source)->toBe('CNPJ');
    expect($deloris->contact_name)->toBe('Lorena Carmelle Cerqueira Medeiros Viana');
    expect($deloris->primary_phone)->toBe('+55 63 98468-1913');
    expect($deloris->secondary_phone)->toBe('+55 63 99109-4311');

    $mei = CrmContact::where('company_name', 'Ateliê MEI Palmas')->first();
    expect($mei->owner_name)->toBe('Paula Regina Oliveira');
    expect($mei->owner_confidence)->toBe('Média');
    expect($mei->owner_source)->toBe('CNPJ');
    expect($mei->primary_phone)->toBe('+55 63 98401-8785');
    expect($mei->secondary_phone)->toBe('(63) 3214-7000');
});
