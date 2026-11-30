<?php

namespace App\Services\Seo;

use App\Models\Grupo;
use App\Models\Products;
use App\Models\User;

readonly class StoreSeoMetadata
{
    /**
     * @param  array<int, array<string, mixed>>  $jsonLd
     */
    public function __construct(
        public string $title,
        public string $robots,
        public ?string $description = null,
        public ?string $canonicalUrl = null,
        public ?string $ogType = null,
        public ?string $ogImage = null,
        public ?string $ogUrl = null,
        public ?string $ogSiteName = null,
        public string $ogLocale = 'pt_BR',
        public ?string $twitterCard = null,
        public array $jsonLd = [],
    ) {}

    public static function forStorefront(
        User $tenant,
        ?Grupo $grupo = null,
        string $search = '',
        int $page = 1,
        bool $isVariant = false,
        ?string $catalogoName = null,
        bool $mostrarNome = true,
        ?string $variantHash = null,
    ): self {
        $storeName = self::storeName($tenant);
        $search = trim($search);
        $hasVisibleCatalogName = $isVariant && !empty($catalogoName) && $mostrarNome;

        if ($grupo) {
            $title = $hasVisibleCatalogName
                ? "{$grupo->nome} | {$catalogoName} - {$storeName}"
                : "{$grupo->nome} - {$storeName}";
            $rawDescription = "Confira {$grupo->nome} no catálogo online de {$storeName}. Veja os itens disponíveis e peça direto pelo WhatsApp.";
        } else {
            $title = $hasVisibleCatalogName
                ? "{$catalogoName} - {$storeName}"
                : "{$storeName} - Catálogo Online";
            $rawDescription = "Confira o catálogo online de {$storeName}. Veja os produtos disponíveis e faça seu pedido direto pelo WhatsApp.";
        }

        $description = self::truncate(self::cleanText($rawDescription));

        $subdomainBase = route('products.index', ['slug' => $tenant->slug]);
        $query = [];
        if ($search === '') {
            if ($grupo) {
                $query['grupo'] = $grupo->id;
            }
            if ($page > 1) {
                $query['page'] = $page;
            }
        }

        $canonicalUrl = empty($query)
            ? $subdomainBase
            : $subdomainBase . '?' . http_build_query($query);

        $robots = ($isVariant || $search !== '') ? 'noindex, follow' : 'index, follow';
        $ogUrl = ($isVariant && !empty($variantHash))
            ? route('variant.products.index', ['hash' => $variantHash]) . (empty($query) ? '' : '?' . http_build_query($query))
            : $canonicalUrl;

        $ogImage = self::resolveAbsoluteImage($tenant->logo_url) ?? asset('img/noimage-original.png');

        return new self(
            title: $title,
            robots: $robots,
            description: $description,
            canonicalUrl: $canonicalUrl,
            ogType: 'website',
            ogImage: $ogImage,
            ogUrl: $ogUrl,
            ogSiteName: $storeName,
            twitterCard: 'summary_large_image',
            jsonLd: [
                self::buildStoreJsonLd($tenant, $storeName, $subdomainBase),
            ],
        );
    }

    public static function forProduct(
        User $tenant,
        Products $product,
        bool $isVariant = false,
        bool $sobConsulta = false,
        ?string $variantHash = null,
    ): self {
        $storeName = self::storeName($tenant);
        $productName = (string) ($product->name ?: 'Produto');
        $title = "{$productName} - {$storeName}";

        $cleanProductDescription = self::cleanText((string) ($product->description ?? ''));
        if ($sobConsulta && $cleanProductDescription !== '') {
            $cleanProductDescription = self::stripMonetaryValues($cleanProductDescription);
        }

        if ($cleanProductDescription !== '') {
            $fullDescription = $cleanProductDescription;
            $metaDescription = self::truncate($cleanProductDescription);
        } elseif ($sobConsulta) {
            $fullDescription = "Confira {$productName} na loja {$storeName}. Preço sob consulta — consulte disponibilidade e peça direto pelo WhatsApp.";
            $metaDescription = self::truncate($fullDescription);
        } else {
            $fullDescription = "Confira {$productName} na loja {$storeName}. Veja detalhes e faça seu pedido direto pelo WhatsApp.";
            $metaDescription = self::truncate($fullDescription);
        }

        $routeParam = $product->seoRouteParam();
        $canonicalStoreUrl = route('products.index', ['slug' => $tenant->slug]);
        $canonicalUrl = route('products.show', [
            'slug' => $tenant->slug,
            'product' => $routeParam,
        ]);

        $robots = $isVariant ? 'noindex, follow' : 'index, follow';
        $ogUrl = ($isVariant && !empty($variantHash))
            ? route('variant.products.show', ['hash' => $variantHash, 'product' => $routeParam])
            : $canonicalUrl;

        $productImages = self::resolveProductImages($product);
        $ogImage = $productImages[0];

        return new self(
            title: $title,
            robots: $robots,
            description: $metaDescription,
            canonicalUrl: $canonicalUrl,
            ogType: 'product',
            ogImage: $ogImage,
            ogUrl: $ogUrl,
            ogSiteName: $storeName,
            twitterCard: 'summary_large_image',
            jsonLd: [
                self::buildProductJsonLd($tenant, $product, $storeName, $fullDescription, $productImages, $canonicalUrl, $sobConsulta),
                self::buildBreadcrumbJsonLd($product, $storeName, $canonicalStoreUrl, $canonicalUrl),
            ],
        );
    }

    public static function forOperational(string $title): self
    {
        return new self(
            title: $title,
            robots: 'noindex, nofollow',
        );
    }

    private static function storeName(User $tenant): string
    {
        return $tenant->store_name ?: 'Loja';
    }

    private static function cleanText(string $text): string
    {
        $stripped = strip_tags($text);
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace('/\s+/u', ' ', $decoded) ?? $decoded;

        return trim($collapsed);
    }

    private static function stripMonetaryValues(string $text): string
    {
        $sanitized = preg_replace('/(?:por\s+|apenas\s+|a\s+partir\s+de\s+)?R\$\s*\d{1,3}(?:\.\d{3})*(?:,\d{1,2})?(?:\s*reais)?/iu', '', $text) ?? $text;
        $sanitized = preg_replace('/\b\d{1,3}(?:\.\d{3})*,\d{2}\b/u', '', $sanitized) ?? $sanitized;
        $sanitized = preg_replace('/\s+([,.;:!?])/u', '$1', $sanitized) ?? $sanitized;
        $sanitized = preg_replace('/\s+/u', ' ', $sanitized) ?? $sanitized;

        return trim($sanitized, " \t\n\r\0\x0B,-;:");
    }

    private static function truncate(string $text, int $maxLength = 160): string
    {
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        $cut = mb_substr($text, 0, $maxLength - 3);
        if (preg_match('/\s/u', $cut)) {
            $cut = preg_replace('/\s+\S*$/u', '', $cut) ?? $cut;
        }

        $cut = rtrim($cut, " ,;:-.");

        return $cut . '...';
    }

    private static function resolveAbsoluteImage(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return asset('storage/' . ltrim($path, '/'));
    }

    /**
     * @return list<string>
     */
    private static function resolveProductImages(Products $product): array
    {
        $images = $product->productImages
            ->map(fn ($img) => self::resolveAbsoluteImage($img->path))
            ->filter()
            ->values()
            ->all();

        if (!empty($images)) {
            return $images;
        }

        return [self::resolveAbsoluteImage($product->path) ?? asset('img/noimage-original.png')];
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildStoreJsonLd(User $tenant, string $storeName, string $canonicalStoreUrl): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Store',
            'name' => $storeName,
            'url' => $canonicalStoreUrl,
        ];

        $logoUrl = self::resolveAbsoluteImage($tenant->logo_url);
        if ($logoUrl !== null) {
            $schema['image'] = $logoUrl;
        }

        $phoneDigits = preg_replace('/\D+/', '', (string) ($tenant->whatsapp ?? '')) ?? '';
        if ($phoneDigits !== '') {
            $schema['telephone'] = str_starts_with($phoneDigits, '55') && strlen($phoneDigits) >= 12
                ? '+' . $phoneDigits
                : '+55' . $phoneDigits;
        }

        return $schema;
    }

    /**
     * @param  list<string>  $images
     * @return array<string, mixed>
     */
    private static function buildProductJsonLd(
        User $tenant,
        Products $product,
        string $storeName,
        string $description,
        array $images,
        string $canonicalProductUrl,
        bool $sobConsulta,
    ): array {
        $offer = [
            '@type' => 'Offer',
            'url' => $canonicalProductUrl,
            'priceCurrency' => 'BRL',
            'availability' => $product->isInStockFor($tenant)
                ? 'https://schema.org/InStock'
                : 'https://schema.org/OutOfStock',
        ];

        if (!$sobConsulta) {
            $effectivePrice = $product->effectivePrice();
            if ($effectivePrice !== null) {
                $offer['price'] = number_format($effectivePrice, 2, '.', '');
            }
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => (string) ($product->name ?: 'Produto'),
            'description' => $description,
            'image' => $images,
            'brand' => [
                '@type' => 'Brand',
                'name' => $storeName,
            ],
            'offers' => $offer,
        ];

        $sku = trim((string) ($product->sku ?? ''));
        if ($sku !== '') {
            $schema['sku'] = $sku;
        }

        return $schema;
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildBreadcrumbJsonLd(
        Products $product,
        string $storeName,
        string $canonicalStoreUrl,
        string $canonicalProductUrl,
    ): array {
        $items = [
            [
                '@type' => 'ListItem',
                'position' => 1,
                'name' => $storeName,
                'item' => $canonicalStoreUrl,
            ],
        ];

        $primaryGroup = $product->grupos->first();
        if ($primaryGroup) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => 2,
                'name' => $primaryGroup->nome,
                'item' => $canonicalStoreUrl . '?grupo=' . $primaryGroup->id,
            ];
        }

        $items[] = [
            '@type' => 'ListItem',
            'position' => count($items) + 1,
            'name' => (string) ($product->name ?: 'Produto'),
            'item' => $canonicalProductUrl,
        ];

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }
}
