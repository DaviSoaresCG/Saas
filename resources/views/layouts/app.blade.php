<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $theme }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ !empty($title) ? $title : config('app.name', 'ZapCatálogo') }}</title>

    @if (!empty($seo))
        @if (!empty($seo->description))
            <meta name="description" content="{{ $seo->description }}">
        @endif
        <meta name="robots" content="{{ $seo->robots }}">
        @if (!empty($seo->canonicalUrl))
            <link rel="canonical" href="{{ $seo->canonicalUrl }}">
        @endif

        @if (!empty($seo->ogType))
            <meta property="og:type" content="{{ $seo->ogType }}">
            <meta property="og:title" content="{{ $seo->title }}">
            @if (!empty($seo->description))
                <meta property="og:description" content="{{ $seo->description }}">
            @endif
            @if (!empty($seo->ogUrl))
                <meta property="og:url" content="{{ $seo->ogUrl }}">
            @endif
            @if (!empty($seo->ogSiteName))
                <meta property="og:site_name" content="{{ $seo->ogSiteName }}">
            @endif
            <meta property="og:locale" content="{{ $seo->ogLocale }}">
            @if (!empty($seo->ogImage))
                <meta property="og:image" content="{{ $seo->ogImage }}">
            @endif
        @endif

        @if (!empty($seo->twitterCard))
            <meta name="twitter:card" content="{{ $seo->twitterCard }}">
            <meta name="twitter:title" content="{{ $seo->title }}">
            @if (!empty($seo->description))
                <meta name="twitter:description" content="{{ $seo->description }}">
            @endif
            @if (!empty($seo->ogImage))
                <meta name="twitter:image" content="{{ $seo->ogImage }}">
            @endif
        @endif

        @foreach ($seo->jsonLd as $schemaBlock)
            <script type="application/ld+json">{!! json_encode($schemaBlock, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        @endforeach
    @endif

    <!-- Favicon / Ícone da Aba -->
    @if (!empty($logoUrl))
        <link rel="icon" href="{{ $logoUrl }}">
        <link rel="apple-touch-icon" href="{{ $logoUrl }}">
    @else
        <link rel="icon" href="{{ asset('favicon.ico') }}">
    @endif

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    @stack('styles')
    @if ($adminShell ?? false)
        <style>
            [x-cloak] {
                display: none !important;
            }
        </style>
    @endif

</head>
@if ($loadInterFont ?? true)
    @push('styles')
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @endpush
@endif

@push('scripts')
    <script src="https://unpkg.com/lucide@latest"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof lucide !== 'undefined') lucide.createIcons();
        });
    </script>
@endpush


<body class="font-sans antialiased bg-[var(--bg-page)]">
    @if ($adminShell ?? false)
        <div class="min-h-screen bg-slate-950 text-slate-100" x-data="{ adminMenuOpen: false }"
            @keydown.escape.window="adminMenuOpen = false"
            @resize.window="if (window.innerWidth >= 1024) adminMenuOpen = false">
            @include('layouts.partials.admin-topbar')
            <main>
                {{ $slot }}
            </main>
        </div>
    @else
        <div class="min-h-screen">
            {{ $slot }}
        </div>
    @endif
    <script src="https://cdn.jsdelivr.net/npm/flowbite@3.1.2/dist/flowbite.min.js"></script>
    @stack('scripts')

</body>

</html>
