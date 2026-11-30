<?php

namespace App\View\Components;

use App\Models\Catalogo;
use App\Models\User;
use App\Services\Seo\StoreSeoMetadata;
use Illuminate\View\Component;
use Illuminate\View\View;

class StoreLayout extends Component
{
    public string $storeName;
    public ?string $catalogoName = null;
    public ?string $logoUrl = null;
    public string $tabTitle;
    public bool $mostrarNome = true;

    public function __construct(
        public ?string $pageTitle = null,
        public ?string $catalogoHash = null,
        public ?StoreSeoMetadata $seo = null,
    ) {
        $tenantUser = app(User::class);
        $this->storeName = $tenantUser->store_name ?? 'Loja';
        $this->logoUrl = $tenantUser->logo_url ?? null;

        // Identifica se há um catálogo variante ativo (via prop, rota ou sessão)
        $hash = $this->catalogoHash ?? request()->route('hash') ?? session('catalog_hash');

        if ($hash) {
            $this->catalogoName = session('catalog_nome');
            $this->mostrarNome = session()->has('catalog_mostrar_nome')
                ? (bool) session('catalog_mostrar_nome')
                : true;

            if (empty($this->catalogoName)) {
                $catalogo = Catalogo::where('hash', $hash)->first();
                $this->catalogoName = $catalogo?->nome;
                $this->mostrarNome = (bool) ($catalogo?->mostrar_nome ?? true);
            }
        }

        // Título dinâmico para a guia do navegador
        if ($this->seo !== null) {
            $this->tabTitle = $this->seo->title;
        } else {
            if (!empty($this->catalogoName) && $this->mostrarNome) {
                $this->tabTitle = "{$this->catalogoName} - {$this->storeName}";
            } elseif (!empty($this->pageTitle)) {
                $this->tabTitle = "{$this->pageTitle} - {$this->storeName}";
            } else {
                $this->tabTitle = "{$this->storeName} - Catálogo Online";
            }

            if (request()->routeIs('cart.*', 'variant.cart.*', 'order.finished', 'variant.order.finished')) {
                $this->seo = StoreSeoMetadata::forOperational($this->tabTitle);
            }
        }
    }

    public function render(): View
    {
        $tenantUser = app(User::class);
        $theme = $tenantUser->theme_name;
        $modalCarrinho = (bool) ($tenantUser->modal_carrinho ?? false);
        $isDirectClient = ($tenantUser->tipo_cliente ?? 'direct') === 'direct';
        $storeLogo = $this->logoUrl;
        $tabTitle = $this->tabTitle;
        $seo = $this->seo;

        $cart = session()->get('cart', []);
        $cartCount = 0;
        if (is_array($cart)) {
            $cartCount = (int) array_sum(array_column($cart, 'quantity'));
        }

        return view('components.store-layout', compact('theme', 'modalCarrinho', 'isDirectClient', 'storeLogo', 'tabTitle', 'cartCount', 'seo'));
    }
}
