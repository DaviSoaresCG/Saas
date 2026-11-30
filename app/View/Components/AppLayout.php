<?php

namespace App\View\Components;

use App\Models\User;
use App\Services\Seo\StoreSeoMetadata;
use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    public function __construct(
        public bool $adminShell = false,
        public ?string $logoUrl = null,
        public ?string $title = null,
        public bool $loadInterFont = true,
        public ?StoreSeoMetadata $seo = null,
    ) {

    }

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        $tenant = app(User::class);
        $theme = $tenant->theme_name ?? 'default';
        $logoUrl = $this->logoUrl ?? $tenant->logo_url ?? null;
        $title = $this->seo?->title
            ?? $this->title
            ?? ($tenant->store_name ? $tenant->store_name . ' - Catálogo Online' : config('app.name', 'ZapCatálogo'));
        $loadInterFont = $this->loadInterFont;
        $seo = $this->seo;

        return view('layouts.app', compact('theme', 'logoUrl', 'title', 'loadInterFont', 'seo'));
    }
}
