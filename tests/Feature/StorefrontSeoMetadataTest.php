<?php

use App\Models\Catalogo;
use App\Models\Grupo;
use App\Models\ProductImage;
use App\Models\Products;
use App\Models\User;

function metaTestDomain(): string
{
    return (string) env('APP_DOMAIN', 'saas.test');
}

function extractMetaContent(string $html, string $attrName, string $attrValue): ?string
{
    $pattern = '/<meta\b[^>]*' . preg_quote($attrName, '/') . '="' . preg_quote($attrValue, '/') . '"[^>]*content="([^"]*)"[^>]*>/i';
    if (preg_match($pattern, $html, $matches)) {
        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    $reversePattern = '/<meta\b[^>]*content="([^"]*)"[^>]*' . preg_quote($attrName, '/') . '="' . preg_quote($attrValue, '/') . '"[^>]*>/i';
    if (preg_match($reversePattern, $html, $matches)) {
        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    return null;
}

function extractCanonicalHref(string $html): ?string
{
    if (preg_match('/<link\b[^>]*rel="canonical"[^>]*href="([^"]*)"[^>]*>/i', $html, $matches)) {
        return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    return null;
}

test('storefront index emits meta description, canonical, robots, open graph and twitter cards with logo and fallback', function () {
    $domain = metaTestDomain();

    $storeWithLogo = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-meta-logo',
        'nome_loja' => 'Deloris Moda Feminina',
        'logo_path' => 'https://cdn.example.com/deloris-logo.png',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $baseUrl = "http://{$storeWithLogo->slug}.{$domain}";
    $response = $this->get("{$baseUrl}/produtos?utm_source=instagram&utm_campaign=bio");
    $response->assertOk();
    $html = $response->getContent();

    expect(extractMetaContent($html, 'name', 'robots'))->toBe('index, follow');
    expect(extractCanonicalHref($html))->toBe("{$baseUrl}/produtos");

    $description = extractMetaContent($html, 'name', 'description');
    expect($description)->not->toBeNull();
    expect($description)->toContain('Deloris Moda Feminina');
    expect(mb_strlen($description))->toBeLessThanOrEqual(160);

    expect(extractMetaContent($html, 'property', 'og:type'))->toBe('website');
    expect(extractMetaContent($html, 'property', 'og:title'))->toBe('Deloris Moda Feminina - Catálogo Online');
    expect(extractMetaContent($html, 'property', 'og:description'))->toBe($description);
    expect(extractMetaContent($html, 'property', 'og:url'))->toBe("{$baseUrl}/produtos");
    expect(extractMetaContent($html, 'property', 'og:site_name'))->toBe('Deloris Moda Feminina');
    expect(extractMetaContent($html, 'property', 'og:locale'))->toBe('pt_BR');
    expect(extractMetaContent($html, 'property', 'og:image'))->toBe('https://cdn.example.com/deloris-logo.png');
    expect(extractMetaContent($html, 'name', 'twitter:card'))->toBe('summary_large_image');
    expect(extractMetaContent($html, 'name', 'twitter:image'))->toBe('https://cdn.example.com/deloris-logo.png');

    // Loja sem logo usa imagem padrão absoluta como fallback
    $storeWithoutLogo = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-meta-sem-logo',
        'nome_loja' => 'Solare Semijoias',
        'logo_path' => null,
        'plano_expira_em' => now()->addDays(30),
    ]);

    $fallbackHtml = $this->get("http://{$storeWithoutLogo->slug}.{$domain}/produtos")->assertOk()->getContent();
    $fallbackOgImage = extractMetaContent($fallbackHtml, 'property', 'og:image');
    expect($fallbackOgImage)->toMatch('/^https?:\/\//');
});

test('storefront group filter, pagination and internal search emit proper title, canonical and robots directives', function () {
    $domain = metaTestDomain();

    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-meta-filtros',
        'nome_loja' => 'Jui Concept',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $grupo = Grupo::create([
        'user_id' => $user->id,
        'nome' => 'Brincos em Prata',
    ]);

    for ($i = 1; $i <= 26; $i++) {
        $product = Products::create([
            'user_id' => $user->id,
            'nome' => "Brinco Modelo {$i}",
            'slug' => "brinco-modelo-{$i}",
            'preco_base' => 79.90,
            'description' => 'Brinco folheado.',
            'status' => true,
        ]);
        $product->grupos()->attach($grupo->id);
    }

    $baseUrl = "http://{$user->slug}.{$domain}";

    // 1. Filtro por grupo
    $groupHtml = $this->get("{$baseUrl}/produtos?grupo={$grupo->id}")->assertOk()->getContent();
    expect($groupHtml)->toContain('<title>Brincos em Prata - Jui Concept</title>');
    expect(extractMetaContent($groupHtml, 'name', 'description'))->toContain('Brincos em Prata');
    expect(extractMetaContent($groupHtml, 'property', 'og:title'))->toBe('Brincos em Prata - Jui Concept');
    expect(extractMetaContent($groupHtml, 'name', 'robots'))->toBe('index, follow');
    expect(extractCanonicalHref($groupHtml))->toBe("{$baseUrl}/produtos?grupo={$grupo->id}");

    // 2. Paginação (page > 1) auto-referenciada na canonical
    $page2Html = $this->get("{$baseUrl}/produtos?page=2")->assertOk()->getContent();
    expect(extractMetaContent($page2Html, 'name', 'robots'))->toBe('index, follow');
    expect(extractCanonicalHref($page2Html))->toBe("{$baseUrl}/produtos?page=2");

    // 3. Busca interna (?search=...) -> noindex, follow + canonical limpa
    $searchHtml = $this->get("{$baseUrl}/produtos?search=Brinco")->assertOk()->getContent();
    expect(extractMetaContent($searchHtml, 'name', 'robots'))->toBe('noindex, follow');
    expect(extractCanonicalHref($searchHtml))->toBe("{$baseUrl}/produtos");
});

test('product detail emits product meta tags, truncated description, fallback description, absolute og:image and canonical slug URL even on legacy /produtos/{id}', function () {
    $domain = metaTestDomain();

    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-meta-produto',
        'nome_loja' => 'Raquel Joias',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $longDescription = "Colar artesanal banhado a ouro 18k &amp; prata\n\ncom zircônias cravejadas à mão, fecho reforçado, acabamento antialérgico e garantia de 1 ano para uso diário em qualquer ocasião especial e elegante.";

    $product = Products::create([
        'user_id' => $user->id,
        'nome' => 'Colar Riviera Dourado',
        'slug' => 'colar-riviera-dourado',
        'preco_base' => 329.90,
        'description' => $longDescription,
        'path' => null,
        'status' => true,
    ]);

    ProductImage::create([
        'product_id' => $product->id,
        'path' => 'path/colar-riviera.jpg',
        'ordem' => 0,
    ]);

    $productEmptyDesc = Products::create([
        'user_id' => $user->id,
        'nome' => 'Anel Meia Aliança',
        'slug' => 'anel-meia-alianca',
        'preco_base' => 149.90,
        'description' => '',
        'status' => true,
    ]);

    $baseUrl = "http://{$user->slug}.{$domain}";
    $canonicalUrl = "{$baseUrl}/produtos/{$product->id}-colar-riviera-dourado";

    // Acesso via URL canônica e via URL legada /produtos/{id}
    foreach ([$canonicalUrl, "{$baseUrl}/produtos/{$product->id}"] as $url) {
        $html = $this->get($url)->assertOk()->getContent();

        expect($html)->toContain('<title>Colar Riviera Dourado - Raquel Joias</title>');
        expect(extractMetaContent($html, 'name', 'robots'))->toBe('index, follow');
        expect(extractCanonicalHref($html))->toBe($canonicalUrl);

        $desc = extractMetaContent($html, 'name', 'description');
        expect($desc)->not->toBeNull();
        expect($desc)->not->toContain("\n");
        expect($desc)->not->toContain('&amp;');
        expect(mb_strlen($desc))->toBeLessThanOrEqual(160);
        expect($desc)->toContain('Colar artesanal banhado a ouro 18k & prata');

        $blocks = extractJsonLdBlocks($html);
        $productJsonLd = collect($blocks)->firstWhere('@type', 'Product');
        expect($productJsonLd['description'])->toContain('ocasião especial e elegante.');

        expect(extractMetaContent($html, 'property', 'og:type'))->toBe('product');
        expect(extractMetaContent($html, 'property', 'og:title'))->toBe('Colar Riviera Dourado - Raquel Joias');
        expect(extractMetaContent($html, 'property', 'og:url'))->toBe($canonicalUrl);
        expect(extractMetaContent($html, 'property', 'og:image'))->toMatch('/^https?:\/\/.*storage\/path\/colar-riviera\.jpg$/');
        expect(extractMetaContent($html, 'name', 'twitter:card'))->toBe('summary_large_image');
    }

    // Produto com descrição vazia recebe fallback inteligente
    $emptyDescHtml = $this->get("{$baseUrl}/produtos/{$productEmptyDesc->id}-anel-meia-alianca")->assertOk()->getContent();
    $fallbackDesc = extractMetaContent($emptyDescHtml, 'name', 'description');
    expect($fallbackDesc)->toContain('Anel Meia Aliança');
    expect($fallbackDesc)->toContain('Raquel Joias');
    expect(mb_strlen($fallbackDesc))->toBeLessThanOrEqual(160);
});

test('variant hash catalogs emit noindex and canonical pointing to official subdomain, and sob_consulta never leaks prices in metadata', function () {
    $domain = metaTestDomain();

    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-meta-variante',
        'nome_loja' => 'Orient Jóias',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $product = Products::create([
        'user_id' => $user->id,
        'nome' => 'Aliança Ouro 18k',
        'slug' => 'alianca-ouro-18k',
        'preco_base' => 1850.00,
        'description' => 'Aliança em ouro maciço por R$ 1.850,00 com acabamento polido.',
        'status' => true,
    ]);

    $catalogo = Catalogo::create([
        'user_id' => $user->id,
        'nome' => 'Catálogo VIP Sob Consulta',
        'hash' => 'vipsob123456',
        'desconto_index' => 0,
        'sob_consulta' => true,
        'mostrar_nome' => true,
    ]);

    $subdomainUrl = "http://{$user->slug}.{$domain}";
    $variantUrl = "http://{$domain}/{$catalogo->hash}";

    // Vitrine variante -> noindex + canonical do subdomínio
    $variantIndexHtml = $this->get("{$variantUrl}/produtos")->assertOk()->getContent();
    expect(extractMetaContent($variantIndexHtml, 'name', 'robots'))->toBe('noindex, follow');
    expect(extractCanonicalHref($variantIndexHtml))->toBe("{$subdomainUrl}/produtos");

    // Produto variante sob_consulta -> noindex + canonical do subdomínio + sem vazamento de preço
    $variantShowHtml = $this->get("{$variantUrl}/produtos/{$product->id}-alianca-ouro-18k")->assertOk()->getContent();
    expect(extractMetaContent($variantShowHtml, 'name', 'robots'))->toBe('noindex, follow');
    expect(extractCanonicalHref($variantShowHtml))->toBe("{$subdomainUrl}/produtos/{$product->id}-alianca-ouro-18k");

    $metaDesc = extractMetaContent($variantShowHtml, 'name', 'description');
    $ogDesc = extractMetaContent($variantShowHtml, 'property', 'og:description');
    $variantBlocks = extractJsonLdBlocks($variantShowHtml);
    $variantProductSchema = collect($variantBlocks)->firstWhere('@type', 'Product');

    expect($metaDesc)->not->toContain('1.850')->not->toContain('1850')->not->toContain('R$');
    expect($ogDesc)->not->toContain('1.850')->not->toContain('1850')->not->toContain('R$');
    expect($variantProductSchema['description'])->not->toContain('1.850')->not->toContain('R$');
    expect($variantProductSchema['offers'])->not->toHaveKey('price');
});

test('operational pages (cart, order finished and unavailable store) emit noindex nofollow', function () {
    $domain = metaTestDomain();

    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-meta-operacional',
        'nome_loja' => 'Loja Operacional',
        'whatsapp' => '63999990000',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $product = Products::create([
        'user_id' => $user->id,
        'nome' => 'Camiseta Básica',
        'slug' => 'camiseta-basica',
        'preco_base' => 59.90,
        'description' => 'Algodão penteado.',
        'status' => true,
    ]);

    $baseUrl = "http://{$user->slug}.{$domain}";

    // Carrinho
    $cartHtml = $this->get("{$baseUrl}/cart/index")->assertOk()->getContent();
    expect(extractMetaContent($cartHtml, 'name', 'robots'))->toBe('noindex, nofollow');

    // Pedido finalizado
    $orderHtml = $this->withSession([
        'cart' => [
            'item_1' => [
                'id' => $product->id,
                'name' => $product->nome,
                'value' => 59.90,
                'quantity' => 1,
            ],
        ],
    ])->post("{$baseUrl}/pedido-finalizar", [
        'cliente_nome' => 'João',
        'cliente_phone' => '(63) 98888-1111',
    ])->assertOk()->getContent();
    expect(extractMetaContent($orderHtml, 'name', 'robots'))->toBe('noindex, nofollow');

    // Loja indisponível
    $unavailableHtml = $this->get("http://{$domain}/loja-indisponivel")->assertOk()->getContent();
    expect(extractMetaContent($unavailableHtml, 'name', 'robots'))->toBe('noindex, nofollow');
});

function extractJsonLdBlocks(string $html): array
{
    preg_match_all('/<script\s+type="application\/ld\+json"[^>]*>(.*?)<\/script>/is', $html, $matches);

    return array_map(
        fn (string $json) => json_decode(trim($json), true, 512, JSON_THROW_ON_ERROR),
        $matches[1] ?? []
    );
}

test('storefront emits valid Store JSON-LD with name, canonical URL, absolute logo and telephone when present', function () {
    $domain = metaTestDomain();

    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-jsonld-store',
        'nome_loja' => 'Bella Moda Palmas',
        'logo_path' => 'logos/bella.png',
        'whatsapp' => '63984621472',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $baseUrl = "http://{$user->slug}.{$domain}";
    $html = $this->get("{$baseUrl}/produtos")->assertOk()->getContent();
    $blocks = extractJsonLdBlocks($html);

    $storeSchema = collect($blocks)->firstWhere('@type', 'Store');
    expect($storeSchema)->not->toBeNull();
    expect($storeSchema['@context'])->toBe('https://schema.org');
    expect($storeSchema['name'])->toBe('Bella Moda Palmas');
    expect($storeSchema['url'])->toBe("{$baseUrl}/produtos");
    expect($storeSchema['image'])->toMatch('/^https?:\/\/.*storage\/logos\/bella\.png$/');
    expect($storeSchema['telephone'])->toContain('63984621472');

    // Loja sem logo e sem whatsapp omite image e telephone do JSON-LD Store
    $minimalUser = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-jsonld-minimal',
        'nome_loja' => 'Loja Simples',
        'logo_path' => null,
        'whatsapp' => null,
        'plano_expira_em' => now()->addDays(30),
    ]);

    $minimalBlocks = extractJsonLdBlocks($this->get("http://{$minimalUser->slug}.{$domain}/produtos")->assertOk()->getContent());
    $minimalStore = collect($minimalBlocks)->firstWhere('@type', 'Store');
    expect($minimalStore)->not->toBeNull();
    expect($minimalStore)->not->toHaveKey('image');
    expect($minimalStore)->not->toHaveKey('telephone');
});

test('product detail emits valid Product + Offer and BreadcrumbList JSON-LD for direct, ERP out-of-stock, promotional discount and sob_consulta', function () {
    $domain = metaTestDomain();

    // 1. Cliente direct com grupo e galeria de imagens
    $directUser = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-jsonld-direct',
        'nome_loja' => 'Eslaine Belle Store',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $grupo = Grupo::create([
        'user_id' => $directUser->id,
        'nome' => 'Vestidos Plus Size',
    ]);

    $directProduct = Products::create([
        'user_id' => $directUser->id,
        'nome' => 'Vestido Longo Crepe',
        'slug' => 'vestido-longo-crepe',
        'preco_base' => 249.90,
        'description' => 'Vestido fluido em crepe premium.',
        'path' => 'path/vestido-1.jpg',
        'status' => true,
    ]);
    $directProduct->grupos()->attach($grupo->id);
    ProductImage::create(['product_id' => $directProduct->id, 'path' => 'path/vestido-1.jpg', 'ordem' => 0]);
    ProductImage::create(['product_id' => $directProduct->id, 'path' => 'path/vestido-2.jpg', 'ordem' => 1]);

    $directBaseUrl = "http://{$directUser->slug}.{$domain}";
    $directCanonical = "{$directBaseUrl}/produtos/{$directProduct->id}-vestido-longo-crepe";

    $directHtml = $this->get($directCanonical)->assertOk()->getContent();
    $directBlocks = extractJsonLdBlocks($directHtml);

    $productSchema = collect($directBlocks)->firstWhere('@type', 'Product');
    expect($productSchema)->not->toBeNull();
    expect($productSchema['@context'])->toBe('https://schema.org');
    expect($productSchema['name'])->toBe('Vestido Longo Crepe');
    expect($productSchema['description'])->toBe('Vestido fluido em crepe premium.');
    expect($productSchema['brand'])->toBe(['@type' => 'Brand', 'name' => 'Eslaine Belle Store']);
    expect($productSchema['image'])->toHaveCount(2);
    expect($productSchema['image'][0])->toMatch('/^https?:\/\/.*storage\/path\/vestido-1\.jpg$/');
    expect($productSchema['image'][1])->toMatch('/^https?:\/\/.*storage\/path\/vestido-2\.jpg$/');
    expect($productSchema['offers']['@type'])->toBe('Offer');
    expect($productSchema['offers']['url'])->toBe($directCanonical);
    expect($productSchema['offers']['priceCurrency'])->toBe('BRL');
    expect($productSchema['offers']['price'])->toBe('249.90');
    expect($productSchema['offers']['availability'])->toBe('https://schema.org/InStock');

    $breadcrumbSchema = collect($directBlocks)->firstWhere('@type', 'BreadcrumbList');
    expect($breadcrumbSchema)->not->toBeNull();
    expect($breadcrumbSchema['itemListElement'])->toHaveCount(3);
    expect($breadcrumbSchema['itemListElement'][0])->toBe([
        '@type' => 'ListItem',
        'position' => 1,
        'name' => 'Eslaine Belle Store',
        'item' => "{$directBaseUrl}/produtos",
    ]);
    expect($breadcrumbSchema['itemListElement'][1])->toBe([
        '@type' => 'ListItem',
        'position' => 2,
        'name' => 'Vestidos Plus Size',
        'item' => "{$directBaseUrl}/produtos?grupo={$grupo->id}",
    ]);
    expect($breadcrumbSchema['itemListElement'][2])->toBe([
        '@type' => 'ListItem',
        'position' => 3,
        'name' => 'Vestido Longo Crepe',
        'item' => $directCanonical,
    ]);

    // 2. Variante promocional com desconto (20%) e variante sob_consulta (sem preço)
    $promoCatalogo = Catalogo::create([
        'user_id' => $directUser->id,
        'nome' => 'Liquida 20%',
        'hash' => 'liquida20123',
        'desconto_index' => 20,
        'sob_consulta' => false,
        'mostrar_nome' => true,
    ]);

    $promoBlocks = extractJsonLdBlocks(
        $this->get("http://{$domain}/{$promoCatalogo->hash}/produtos/{$directProduct->id}-vestido-longo-crepe")->assertOk()->getContent()
    );
    $promoProductSchema = collect($promoBlocks)->firstWhere('@type', 'Product');
    expect($promoProductSchema['offers']['price'])->toBe('199.92');

    $sobConsultaCatalogo = Catalogo::create([
        'user_id' => $directUser->id,
        'nome' => 'Catálogo Sob Consulta',
        'hash' => 'consulta1234',
        'desconto_index' => 0,
        'sob_consulta' => true,
        'mostrar_nome' => true,
    ]);

    $sobConsultaBlocks = extractJsonLdBlocks(
        $this->get("http://{$domain}/{$sobConsultaCatalogo->hash}/produtos/{$directProduct->id}-vestido-longo-crepe")->assertOk()->getContent()
    );
    $sobConsultaProductSchema = collect($sobConsultaBlocks)->firstWhere('@type', 'Product');
    expect($sobConsultaProductSchema['offers'])->not->toHaveKey('price');

    // 3. Cliente ERP com SKU e estoque zerado -> OutOfStock e sem grupo no breadcrumb (2 itens)
    $erpUser = User::factory()->create([
        'tipo_cliente' => 'erp',
        'slug' => 'loja-jsonld-erp',
        'nome_loja' => 'ERP Atacado',
        'status' => 'active',
    ]);

    $erpProduct = Products::create([
        'user_id' => $erpUser->id,
        'nome' => 'Terno Slim Marinho',
        'slug' => null,
        'sku' => 'TRN-500',
        'estoque' => 0,
        'preco_base' => 599.00,
        'description' => 'Corte italiano.',
        'status' => true,
    ]);

    $erpBaseUrl = "http://{$erpUser->slug}.{$domain}";
    $erpBlocks = extractJsonLdBlocks(
        $this->get("{$erpBaseUrl}/produtos/{$erpProduct->id}-terno-slim-marinho")->assertOk()->getContent()
    );

    $erpProductSchema = collect($erpBlocks)->firstWhere('@type', 'Product');
    expect($erpProductSchema['sku'])->toBe('TRN-500');
    expect($erpProductSchema['offers']['price'])->toBe('599.00');
    expect($erpProductSchema['offers']['availability'])->toBe('https://schema.org/OutOfStock');

    $erpBreadcrumb = collect($erpBlocks)->firstWhere('@type', 'BreadcrumbList');
    expect($erpBreadcrumb['itemListElement'])->toHaveCount(2);
    expect($erpBreadcrumb['itemListElement'][1]['position'])->toBe(2);
});
