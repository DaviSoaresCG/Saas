<?php

use App\Models\Products;
use App\Models\User;

test('active tenant subdomain serves valid sitemap.xml with storefront and only its own active products in canonical slug format', function () {
    $domain = appTestDomain();

    $tenantA = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-sitemap-a',
        'nome_loja' => 'Loja Sitemap A',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $tenantB = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-sitemap-b',
        'nome_loja' => 'Loja Sitemap B',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $activeProductA = Products::create([
        'user_id' => $tenantA->id,
        'nome' => 'Vestido Linho Bege',
        'slug' => 'vestido-linho-bege',
        'preco_base' => 199.90,
        'description' => 'Vestido leve.',
        'status' => true,
    ]);

    $activeNoSlugA = Products::create([
        'user_id' => $tenantA->id,
        'nome' => 'Colar Prata 925',
        'slug' => null,
        'preco_base' => 89.90,
        'description' => 'Colar delicado.',
        'status' => true,
    ]);

    $inactiveProductA = Products::create([
        'user_id' => $tenantA->id,
        'nome' => 'Produto Inativo A',
        'slug' => 'produto-inativo-a',
        'preco_base' => 50.00,
        'description' => 'Inativo.',
        'status' => false,
    ]);

    $activeProductB = Products::create([
        'user_id' => $tenantB->id,
        'nome' => 'Produto Tenant B',
        'slug' => 'produto-tenant-b',
        'preco_base' => 120.00,
        'description' => 'Outro tenant.',
        'status' => true,
    ]);

    $baseUrlA = "http://{$tenantA->slug}.{$domain}";
    $response = $this->get("{$baseUrlA}/sitemap.xml");

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/xml; charset=UTF-8');

    $xml = simplexml_load_string($response->getContent());
    expect($xml)->not->toBeFalse();
    expect($xml->getName())->toBe('urlset');

    $urls = [];
    foreach ($xml->url as $urlNode) {
        $loc = (string) $urlNode->loc;
        $lastmod = (string) $urlNode->lastmod;
        expect($lastmod)->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/');
        $urls[] = $loc;
    }

    expect($urls)->toContain("{$baseUrlA}/produtos");
    expect($urls)->toContain("{$baseUrlA}/produtos/{$activeProductA->id}-vestido-linho-bege");
    expect($urls)->toContain("{$baseUrlA}/produtos/{$activeNoSlugA->id}-colar-prata-925");
    expect($urls)->toHaveCount(3);

    expect($response->getContent())->not->toContain("produto-inativo-a");
    expect($response->getContent())->not->toContain("produto-tenant-b");
    expect($response->getContent())->not->toContain((string) $inactiveProductA->id . '-produto-inativo-a');
    expect($response->getContent())->not->toContain((string) $activeProductB->id . '-produto-tenant-b');
});

test('sitemap.xml returns 404 for nonexistent, expired, inactive or suspended subdomains', function () {
    $domain = appTestDomain();

    $expiredStore = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-sitemap-expirada',
        'plano_expira_em' => now()->subDays(5),
    ]);

    $suspendedStore = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-sitemap-suspensa',
        'status' => 'suspended',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $inactiveErpStore = User::factory()->create([
        'tipo_cliente' => 'erp',
        'slug' => 'loja-sitemap-erp-inativa',
        'status' => 'inactive',
    ]);

    $this->get("http://subdominio-inexistente.{$domain}/sitemap.xml")->assertNotFound();
    $this->get("http://{$expiredStore->slug}.{$domain}/sitemap.xml")->assertNotFound();
    $this->get("http://{$suspendedStore->slug}.{$domain}/sitemap.xml")->assertNotFound();
    $this->get("http://{$inactiveErpStore->slug}.{$domain}/sitemap.xml")->assertNotFound();
});

test('static public/robots.txt is removed so dynamic routes handle robots.txt', function () {
    expect(file_exists(public_path('robots.txt')))->toBeFalse();
});

test('active tenant subdomain serves dynamic robots.txt with private disallows and tenant sitemap URL', function () {
    $domain = appTestDomain();

    $user = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-robots-ativa',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $baseUrl = "http://{$user->slug}.{$domain}";
    $response = $this->get("{$baseUrl}/robots.txt");

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('text/plain; charset=UTF-8');

    $body = $response->getContent();
    expect($body)->toContain('User-agent: *');
    expect($body)->toContain('Allow: /');
    expect($body)->toContain('Disallow: /dashboard');
    expect($body)->toContain('Disallow: /profile');
    expect($body)->toContain('Disallow: /cart');
    expect($body)->toContain('Disallow: /pedido-finalizar');
    expect($body)->toContain('Disallow: /login');
    expect($body)->toContain('Disallow: /register');
    expect($body)->toContain('Disallow: /password');
    expect($body)->toContain('Disallow: /*?search=');
    expect($body)->toContain("Sitemap: {$baseUrl}/sitemap.xml");

    // Preserva esquema HTTPS na diretiva Sitemap quando a requisição chega por HTTPS
    $httpsResponse = $this->get("https://{$user->slug}.{$domain}/robots.txt");
    $httpsResponse->assertOk();
    expect($httpsResponse->getContent())->toContain("Sitemap: https://{$user->slug}.{$domain}/sitemap.xml");
});

test('inactive, suspended, expired or nonexistent subdomain serves robots.txt blocking all crawlers without sitemap', function () {
    $domain = appTestDomain();

    $suspended = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-robots-suspensa',
        'status' => 'suspended',
        'plano_expira_em' => now()->addDays(30),
    ]);

    $expired = User::factory()->create([
        'tipo_cliente' => 'direct',
        'slug' => 'loja-robots-expirada',
        'plano_expira_em' => now()->subDays(2),
    ]);

    foreach (["http://inexistente-robots.{$domain}/robots.txt", "http://{$suspended->slug}.{$domain}/robots.txt", "http://{$expired->slug}.{$domain}/robots.txt"] as $url) {
        $response = $this->get($url);
        $response->assertOk();
        expect($response->headers->get('Content-Type'))->toContain('text/plain');

        $body = $response->getContent();
        expect($body)->toContain('User-agent: *');
        expect($body)->toContain('Disallow: /');
        expect($body)->not->toContain('Sitemap:');
    }
});

test('main domain serves dynamic robots.txt allowing landing and plans while blocking internal routes', function () {
    $domain = appTestDomain();

    $response = $this->get("http://{$domain}/robots.txt");

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/plain');

    $body = $response->getContent();
    expect($body)->toContain('User-agent: *');
    expect($body)->toContain('Allow: /');
    expect($body)->toContain('Allow: /plans');
    expect($body)->toContain('Disallow: /superadmin');
    expect($body)->toContain('Disallow: /pagamento');
    expect($body)->toContain('Disallow: /assinatura');
    expect($body)->toContain('Disallow: /counpons');
    expect($body)->toContain('Disallow: /loja-indisponivel');
    expect($body)->toContain('Disallow: /login');
});
