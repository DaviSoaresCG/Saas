<?php

namespace App\Http\Controllers;

use App\Models\Products;
use App\Models\User;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function sitemap(string $slug): Response
    {
        $tenant = $this->findActiveTenant($slug);

        if ($tenant === null) {
            abort(404);
        }

        $products = Products::withoutGlobalScopes()
            ->where('user_id', $tenant->id)
            ->where('status', true)
            ->orderByDesc('updated_at')
            ->get(['id', 'nome', 'slug', 'updated_at']);

        $storeLastMod = ($products->first()?->updated_at ?? $tenant->updated_at ?? now())->toAtomString();
        $storeUrl = route('products.index', ['slug' => $tenant->slug]);

        $entries = [
            [
                'loc' => $storeUrl,
                'lastmod' => $storeLastMod,
                'changefreq' => 'daily',
                'priority' => '1.0',
            ],
        ];

        foreach ($products as $product) {
            $entries[] = [
                'loc' => route('products.show', [
                    'slug' => $tenant->slug,
                    'product' => $product->seoRouteParam(),
                ]),
                'lastmod' => ($product->updated_at ?? $tenant->updated_at ?? now())->toAtomString(),
                'changefreq' => 'weekly',
                'priority' => '0.8',
            ];
        }

        $xml = $this->renderSitemapXml($entries);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    public function robotsTenant(string $slug): Response
    {
        $tenant = $this->findActiveTenant($slug);

        if ($tenant === null) {
            return $this->plainTextResponse([
                'User-agent: *',
                'Disallow: /',
            ]);
        }

        $sitemapUrl = route('tenant.sitemap', ['slug' => $tenant->slug]);

        return $this->plainTextResponse([
            'User-agent: *',
            'Allow: /',
            'Disallow: /dashboard',
            'Disallow: /profile',
            'Disallow: /cart',
            'Disallow: /pedido-finalizar',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /password',
            'Disallow: /*?search=',
            '',
            "Sitemap: {$sitemapUrl}",
        ]);
    }

    public function robotsMain(): Response
    {
        return $this->plainTextResponse([
            'User-agent: *',
            'Allow: /',
            'Allow: /plans',
            'Disallow: /superadmin',
            'Disallow: /pagamento',
            'Disallow: /assinatura',
            'Disallow: /counpons',
            'Disallow: /loja-indisponivel',
            'Disallow: /login',
        ]);
    }

    /**
     * @param  list<string>  $lines
     */
    private function plainTextResponse(array $lines): Response
    {
        return response(implode("\n", $lines) . "\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    private function findActiveTenant(string $slug): ?User
    {
        $tenant = User::where('slug', $slug)->first();

        if (!$tenant || !$tenant->isLojaAtiva()) {
            return null;
        }

        return $tenant;
    }

    /**
     * @param  list<array{loc: string, lastmod: string, changefreq: string, priority: string}>  $entries
     */
    private function renderSitemapXml(array $entries): string
    {
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($entries as $entry) {
            $loc = htmlspecialchars($entry['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $lastmod = htmlspecialchars($entry['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8');

            $lines[] = '    <url>';
            $lines[] = "        <loc>{$loc}</loc>";
            $lines[] = "        <lastmod>{$lastmod}</lastmod>";
            $lines[] = "        <changefreq>{$entry['changefreq']}</changefreq>";
            $lines[] = "        <priority>{$entry['priority']}</priority>";
            $lines[] = '    </url>';
        }

        $lines[] = '</urlset>';

        return implode("\n", $lines) . "\n";
    }
}
