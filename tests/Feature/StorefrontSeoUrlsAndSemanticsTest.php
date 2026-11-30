<?php

use App\Models\Catalogo;
use App\Models\ProductImage;
use App\Models\Products;
use App\Models\User;

function seoTestDomain(): string
{
    return (string) env('APP_DOMAIN', 'saas.test');
}

function assertSingleH1Text(string $html, string $expectedText): void
{
    preg_match_all('/<h1\b[^>]*>(.*?)<\/h1>/is', $html, $matches);
    expect($matches[0])->toHaveCount(1);
    expect(trim(strip_tags($matches[1][0])))->toBe($expectedText);
}

test('storefront product cards link to friendly /produtos/{id}-{slug} URLs for direct and ERP tenants', function () {
    $directUser = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-seo-direct',
        'nome_loja' => 'Boutique Aurora',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $productWithSlug = Products::create([
        'user_id' => $directUser->id,
        'nome' => 'Vestido Midi Floral',
        'slug' => 'vestido-midi-floral',
        'preco_base' => 189.90,
        'description' => 'Vestido leve de viscose.',
        'status' => true,
    ]);

    $productWithBlankPunctuationSlug = Products::create([
        'user_id' => $directUser->id,
        'nome' => 'Saia Linho Off White',
        'slug' => '---',
        'preco_base' => 159.90,
        'description' => 'Saia de linho.',
        'status' => true,
    ]);

    $productWithoutSlugChars = Products::create([
        'user_id' => $directUser->id,
        'nome' => '!!!',
        'slug' => null,
        'preco_base' => 50.00,
        'description' => 'Item especial.',
        'status' => true,
    ]);

    $erpUser = User::factory()->create([
        'tipo_cliente' => 'erp',
        'slug' => 'loja-seo-erp',
        'nome_loja' => 'Distribuidora Alfa',
        'status' => 'active',
    ]);

    $erpProductWithoutSlug = Products::create([
        'user_id' => $erpUser->id,
        'nome' => 'Colar Ponto de Luz Prata 925',
        'slug' => null,
        'sku' => 'COL-925',
        'preco_base' => 129.00,
        'description' => 'Prata legítima.',
        'status' => true,
    ]);

    $domain = seoTestDomain();

    $directResponse = $this->get("http://{$directUser->slug}.{$domain}/produtos");
    $directResponse->assertOk();
    $directResponse->assertSee("http://{$directUser->slug}.{$domain}/produtos/{$productWithSlug->id}-vestido-midi-floral", false);
    $directResponse->assertSee("http://{$directUser->slug}.{$domain}/produtos/{$productWithBlankPunctuationSlug->id}-saia-linho-off-white", false);
    $directResponse->assertSee("http://{$directUser->slug}.{$domain}/produtos/{$productWithoutSlugChars->id}\"", false);

    $erpResponse = $this->get("http://{$erpUser->slug}.{$domain}/produtos");
    $erpResponse->assertOk();
    $erpResponse->assertSee("http://{$erpUser->slug}.{$domain}/produtos/{$erpProductWithoutSlug->id}-colar-ponto-de-luz-prata-925", false);
});

test('product show accepts friendly slug URL, keeps legacy /produtos/{id} returning 200, redirects mismatched slug with 301, and returns 404 on invalid ID', function () {
    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-seo-rotas',
        'nome_loja' => 'Atelier Solar',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $product = Products::create([
        'user_id' => $user->id,
        'nome' => 'Anel Solitário Ouro',
        'slug' => 'anel-solitario-ouro',
        'preco_base' => 249.90,
        'description' => 'Anel banhado a ouro 18k.',
        'status' => true,
    ]);

    $catalogo = Catalogo::create([
        'user_id' => $user->id,
        'nome' => 'Promoção de Verão',
        'hash' => 'verao1234567',
        'desconto_index' => 10,
        'sob_consulta' => false,
        'mostrar_nome' => true,
    ]);

    $domain = seoTestDomain();
    $subdomainUrl = "http://{$user->slug}.{$domain}";
    $variantUrl = "http://{$domain}/{$catalogo->hash}";

    // Subdomínio: URL amigável com slug correto -> 200
    $this->get("{$subdomainUrl}/produtos/{$product->id}-anel-solitario-ouro")
        ->assertOk()
        ->assertSee('Anel Solitário Ouro');

    // Subdomínio: URL legada /produtos/{id} -> 200 (retrocompatibilidade)
    $this->get("{$subdomainUrl}/produtos/{$product->id}")
        ->assertOk()
        ->assertSee('Anel Solitário Ouro');

    // Subdomínio: slug divergente -> 301 para URL canônica
    $this->get("{$subdomainUrl}/produtos/{$product->id}-slug-antigo")
        ->assertStatus(301)
        ->assertRedirect("{$subdomainUrl}/produtos/{$product->id}-anel-solitario-ouro");

    // Variante por hash: slug correto -> 200, legado /{id} -> 200 e slug divergente -> 301 dentro da variante
    $this->get("{$variantUrl}/produtos/{$product->id}-anel-solitario-ouro")
        ->assertOk()
        ->assertSee('Anel Solitário Ouro');

    $this->get("{$variantUrl}/produtos/{$product->id}")
        ->assertOk()
        ->assertSee('Anel Solitário Ouro');

    $this->get("{$variantUrl}/produtos/{$product->id}-slug-errado")
        ->assertStatus(301)
        ->assertRedirect("{$variantUrl}/produtos/{$product->id}-anel-solitario-ouro");

    // Identificadores inválidos, zeros à esquerda ou quebra de linha -> 404
    $this->get("{$subdomainUrl}/produtos/nao-e-numero")->assertNotFound();
    $this->get("{$subdomainUrl}/produtos/abc-anel-solitario-ouro")->assertNotFound();
    $this->get("{$subdomainUrl}/produtos/{$product->id}-")->assertNotFound();
    $this->get("{$subdomainUrl}/produtos/0{$product->id}-anel-solitario-ouro")->assertNotFound();
    $this->get("{$subdomainUrl}/produtos/{$product->id}-anel-solitario-ouro%0A")->assertNotFound();
});

test('subdomain root redirects permanently with 301 to /produtos', function () {
    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-root-301',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $domain = seoTestDomain();

    $this->get("http://{$user->slug}.{$domain}/")
        ->assertStatus(301)
        ->assertRedirect("http://{$user->slug}.{$domain}/produtos");
});

test('storefront renders a single semantic h1 on index and product detail while keeping header store name clickable and dashboard nofollow', function () {
    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-seo-semantica',
        'nome_loja' => 'Casa Verbena',
        'whatsapp' => '63999998888',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $product = Products::create([
        'user_id' => $user->id,
        'nome' => 'Brinco Argola Dourada',
        'slug' => 'brinco-argola-dourada',
        'preco_base' => 89.90,
        'description' => 'Argola leve hipoalergênica.',
        'status' => true,
    ]);

    $domain = seoTestDomain();
    $baseUrl = "http://{$user->slug}.{$domain}";

    // 1. Vitrine: único <h1> com o nome da loja, cabeçalho linkado para vitrine e Dashboard com rel="nofollow"
    $indexResponse = $this->get("{$baseUrl}/produtos");
    $indexResponse->assertOk();
    $indexHtml = $indexResponse->getContent();

    assertSingleH1Text($indexHtml, 'Casa Verbena');
    expect($indexHtml)->toMatch('/<a\b[^>]*href="' . preg_quote("{$baseUrl}/produtos", '/') . '"[^>]*>.*?Casa Verbena.*?<\/a>/is');
    expect($indexHtml)->toMatch('/<a\b[^>]*href="' . preg_quote("{$baseUrl}/dashboard", '/') . '"[^>]*rel="nofollow"[^>]*>/is');

    // 2. Detalhe do produto: único <h1> com o nome do produto (cabeçalho sem <h1>) e botão Voltar como link real para vitrine
    $showResponse = $this->get("{$baseUrl}/produtos/{$product->id}-brinco-argola-dourada");
    $showResponse->assertOk();
    $showHtml = $showResponse->getContent();

    assertSingleH1Text($showHtml, 'Brinco Argola Dourada');
    expect($showHtml)->toMatch('/<a\b[^>]*href="' . preg_quote("{$baseUrl}/produtos", '/') . '"[^>]*>.*?Voltar.*?<\/a>/is');
    expect($showHtml)->not->toContain('onclick="history.back()"');

    // 3. Carrinho e pedido finalizado: nome da loja no cabeçalho não usa <h1>
    $cartResponse = $this->get("{$baseUrl}/cart/index");
    $cartResponse->assertOk();
    expect($cartResponse->getContent())->not->toMatch('/<h1\b[^>]*>\s*Casa Verbena\s*<\/h1>/is');

    $orderResponse = $this->withSession([
        'cart' => [
            'item_1' => [
                'id' => $product->id,
                'name' => $product->nome,
                'value' => 89.90,
                'quantity' => 1,
            ],
        ],
    ])->post("{$baseUrl}/pedido-finalizar", [
        'cliente_nome' => 'Maria Clara',
        'cliente_phone' => '(63) 98888-7777',
    ]);
    $orderResponse->assertOk();
    expect($orderResponse->getContent())->not->toMatch('/<h1\b[^>]*>\s*Casa Verbena\s*<\/h1>/is');
});

test('product card images and gallery thumbnails render descriptive alt attributes', function () {
    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-seo-imagens',
        'nome_loja' => 'Luz Semijoias',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $product = Products::create([
        'user_id' => $user->id,
        'nome' => 'Pulseira Veneziana Prata',
        'slug' => 'pulseira-veneziana-prata',
        'preco_base' => 119.90,
        'description' => 'Pulseira delicada.',
        'path' => 'path/pulseira-1.jpg',
        'status' => true,
    ]);

    ProductImage::create(['product_id' => $product->id, 'path' => 'path/pulseira-1.jpg', 'ordem' => 0]);
    ProductImage::create(['product_id' => $product->id, 'path' => 'path/pulseira-2.jpg', 'ordem' => 1]);

    $domain = seoTestDomain();
    $baseUrl = "http://{$user->slug}.{$domain}";

    // Card na vitrine tem alt preenchido com o nome do produto
    $indexResponse = $this->get("{$baseUrl}/produtos");
    $indexResponse->assertOk();
    $indexResponse->assertSee('alt="Pulseira Veneziana Prata"', false);
    $indexResponse->assertDontSee('alt=""', false);

    // Miniaturas na galeria do detalhe do produto têm alt descritivo
    $showResponse = $this->get("{$baseUrl}/produtos/{$product->id}-pulseira-veneziana-prata");
    $showResponse->assertOk();
    $showResponse->assertSee('alt="Pulseira Veneziana Prata - foto 1"', false);
    $showResponse->assertSee('alt="Pulseira Veneziana Prata - foto 2"', false);
    $showResponse->assertDontSee('alt=""', false);
});

test('storefront pages load lucide script and Inter font only once without duplicates while preserving Instrument Serif', function () {
    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-seo-assets',
        'nome_loja' => 'Estúdio Minimal',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $product = Products::create([
        'user_id' => $user->id,
        'nome' => 'Camisa Linho',
        'slug' => 'camisa-linho',
        'preco_base' => 179.90,
        'description' => 'Camisa leve.',
        'status' => true,
    ]);

    $domain = seoTestDomain();
    $baseUrl = "http://{$user->slug}.{$domain}";

    foreach (["{$baseUrl}/produtos", "{$baseUrl}/produtos/{$product->id}-camisa-linho"] as $url) {
        $response = $this->get($url);
        $response->assertOk();

        $html = $response->getContent();
        expect(substr_count($html, 'unpkg.com/lucide@latest'))->toBe(1);
        expect(substr_count($html, 'family=Inter'))->toBe(1);
        expect(substr_count($html, 'family=Instrument+Serif'))->toBe(1);
    }
});
