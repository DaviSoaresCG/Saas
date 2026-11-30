<?php

namespace App\Services\Prospecting;

use App\Models\CrmContact;

class ProspectQualifier
{
    public const MIN_REVIEWS = 3;
    public const MAX_REVIEWS = 300;
    public const MIN_RATING = 3.0;

    private const SOCIAL_OR_WHATSAPP_HOSTS = [
        'instagram.com',
        'www.instagram.com',
        'instagr.am',
        'whatsapp.com',
        'wa.me',
        'api.whatsapp.com',
        'chat.whatsapp.com',
        'web.whatsapp.com',
        'linktr.ee',
        'www.linktr.ee',
        'bio.link',
        'beacons.ai',
    ];

    /**
     * Extracts normalized place rows from a Treg Google Maps response payload.
     *
     * @param array<string, mixed> $body
     * @return list<array<string, mixed>>
     */
    public function extractPlaces(array $body, string $niche): array
    {
        $rawPlaces = $body['output']['places']
            ?? $body['places']
            ?? $body['output']['results']
            ?? $body['results']
            ?? [];

        if (!is_array($rawPlaces)) {
            return [];
        }

        $normalized = [];

        foreach ($rawPlaces as $place) {
            if (!is_array($place)) {
                continue;
            }

            $name = trim((string) ($place['title'] ?? $place['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $websiteRaw = isset($place['website']) ? trim((string) $place['website']) : null;
            $classified = $this->classifyWebsite($websiteRaw);

            $ratingRaw = $place['rating'] ?? $place['stars'] ?? null;
            $reviewsRaw = $place['reviews'] ?? $place['reviewsCount'] ?? $place['reviews_count'] ?? $place['reviewCount'] ?? null;

            $placeId = isset($place['place_id']) ? (string) $place['place_id'] : (isset($place['cid']) ? (string) $place['cid'] : null);

            $mapsUrl = trim((string) ($place['url'] ?? $place['link'] ?? $place['maps_url'] ?? $place['google_maps_url'] ?? ''));
            if ($mapsUrl !== '' && !preg_match('/^https?:\/\//i', $mapsUrl)) {
                $mapsUrl = '';
            }
            if ($mapsUrl === '' && !empty($placeId)) {
                $mapsUrl = 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode($placeId);
            }

            $normalized[] = [
                'company_name' => $name,
                'phone' => trim((string) ($place['phone'] ?? $place['phoneNumber'] ?? $place['phone_number'] ?? '')),
                'address' => trim((string) ($place['address'] ?? $place['full_address'] ?? '')),
                'website_raw' => $websiteRaw,
                'website' => $classified['clean_website'],
                'has_website' => $classified['has_website'],
                'instagram_handle' => $classified['instagram_handle'],
                'google_rating' => is_numeric($ratingRaw) ? round((float) $ratingRaw, 1) : null,
                'google_reviews_count' => is_numeric($reviewsRaw) ? (int) $reviewsRaw : null,
                'google_maps_url' => $mapsUrl !== '' ? $mapsUrl : null,
                'place_id' => $placeId,
                'niche' => $niche,
            ];
        }

        return $normalized;
    }

    /**
     * Classifies website field into 'Não', 'Só Instagram' (includes WhatsApp/bio links), or 'Sim'.
     *
     * @return array{has_website: string, clean_website: ?string, instagram_handle: ?string}
     */
    public function classifyWebsite(?string $website): array
    {
        $raw = trim((string) ($website ?? ''));
        if ($raw === '' || preg_match('/^(javascript|tel|mailto|data):/i', $raw)) {
            return [
                'has_website' => 'Não',
                'clean_website' => null,
                'instagram_handle' => null,
            ];
        }

        $urlWithScheme = preg_match('/^https?:\/\//i', $raw) ? $raw : 'https://' . $raw;
        $parts = parse_url($urlWithScheme);
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($host === '') {
            return [
                'has_website' => 'Não',
                'clean_website' => null,
                'instagram_handle' => null,
            ];
        }

        if ($this->isSocialOrWhatsappHost($host)) {
            return [
                'has_website' => 'Só Instagram',
                'clean_website' => null,
                'instagram_handle' => $this->extractInstagramHandleFromUrl($host, (string) ($parts['path'] ?? '')),
            ];
        }

        if (!filter_var($urlWithScheme, FILTER_VALIDATE_URL)) {
            return [
                'has_website' => 'Não',
                'clean_website' => null,
                'instagram_handle' => null,
            ];
        }

        return [
            'has_website' => 'Sim',
            'clean_website' => $urlWithScheme,
            'instagram_handle' => null,
        ];
    }

    public function websitePriority(string $hasWebsite): int
    {
        return match ($hasWebsite) {
            'Não' => 1,
            'Só Instagram' => 2,
            default => 3,
        };
    }

    /**
     * Sorts candidate pool stably by website priority: Não -> Só Instagram -> Sim.
     *
     * @param list<array<string, mixed>> $candidates
     * @return list<array<string, mixed>>
     */
    public function sortByPriority(array $candidates): array
    {
        $indexed = [];
        foreach (array_values($candidates) as $index => $candidate) {
            $indexed[] = ['index' => $index, 'candidate' => $candidate];
        }

        usort($indexed, function (array $a, array $b): int {
            $prioA = $this->websitePriority((string) ($a['candidate']['has_website'] ?? 'Sim'));
            $prioB = $this->websitePriority((string) ($b['candidate']['has_website'] ?? 'Sim'));

            if ($prioA !== $prioB) {
                return $prioA <=> $prioB;
            }

            return $a['index'] <=> $b['index'];
        });

        return array_map(fn (array $item) => $item['candidate'], $indexed);
    }

    /**
     * Returns null when the place passes eligibility filters, or a human-readable discard reason.
     *
     * @param array<string, mixed> $candidate
     */
    public function checkEligibility(array $candidate): ?string
    {
        $name = (string) ($candidate['company_name'] ?? '');
        if (CrmContact::normalizeCompanyName($name) === '') {
            return 'Nome da empresa inválido';
        }

        $reviews = $candidate['google_reviews_count'] ?? null;
        if (!is_int($reviews) || $reviews < self::MIN_REVIEWS || $reviews > self::MAX_REVIEWS) {
            return 'Avaliações fora da faixa (3 a 300)';
        }

        $rating = $candidate['google_rating'] ?? null;
        if (!is_float($rating) && !is_int($rating) || (float) $rating < self::MIN_RATING) {
            return 'Nota abaixo de 3,0';
        }

        return null;
    }

    private function isSocialOrWhatsappHost(string $host): bool
    {
        foreach (self::SOCIAL_OR_WHATSAPP_HOSTS as $socialHost) {
            if ($host === $socialHost || str_ends_with($host, '.' . $socialHost)) {
                return true;
            }
        }

        return false;
    }

    private function extractInstagramHandleFromUrl(string $host, string $path): ?string
    {
        if (!str_contains($host, 'instagram.com') && !str_contains($host, 'instagr.am')) {
            return null;
        }

        $segment = trim(explode('/', trim($path, '/'))[0] ?? '');
        $reserved = ['', 'p', 'reel', 'reels', 'stories', 'explore', 'accounts'];
        if (in_array(strtolower($segment), $reserved, true)) {
            return null;
        }

        return '@' . ltrim($segment, '@');
    }
}
