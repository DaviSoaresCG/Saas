<?php

namespace App\Services\Prospecting;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class TregGateway
{
    public const TOOL_GOOGLE_MAPS = 'treg.google.serp.maps';
    public const TOOL_GOOGLE_MAPS_REVIEWS = 'treg.google.maps.reviews';
    public const TOOL_INSTAGRAM_PROFILE = 'treg.instagram.user.profile';
    public const TOOL_INSTAGRAM_POSTS = 'treg.instagram.user.posts';
    public const TOOL_WEB_EXTRACT = 'treg.web.extract';
    public const TOOL_WEB_SEARCH = 'treg.web.search';

    public const ENRICHMENT_MAX_COST_USD = 0.005;

    private string $baseUrl;
    private ?string $token;
    private float $defaultMaxCostUsd;

    public function __construct(?string $token = null, ?string $baseUrl = null, ?float $defaultMaxCostUsd = null)
    {
        $this->token = $token ?? config('services.treg.token');
        $this->baseUrl = rtrim((string) ($baseUrl ?? config('services.treg.base_url', 'https://treg.to')), '/');
        $this->defaultMaxCostUsd = $defaultMaxCostUsd ?? (float) config('services.treg.default_max_cost_usd', 0.02);
    }

    public function defaultMaxCostUsd(): float
    {
        return $this->defaultMaxCostUsd;
    }

    public function maxCostMicro(?float $maxCostUsd = null): int
    {
        $usd = $maxCostUsd ?? $this->defaultMaxCostUsd;

        return max(1, (int) round($usd * 1_000_000));
    }

    /**
     * Single HTTP boundary for calling any tool in the Treg catalog.
     *
     * @param array<string, mixed> $payload
     */
    public function call(
        string $toolId,
        array $payload = [],
        ?float $maxCostUsd = null,
        string $method = 'POST',
        array $extraHeaders = [],
    ): TregCallResult {
        if (preg_match('/^[a-zA-Z0-9._-]+$/', $toolId) !== 1) {
            throw new InvalidArgumentException("Identificador de ferramenta Treg inválido: {$toolId}");
        }

        if (empty($this->token)) {
            return new TregCallResult(
                ok: false,
                status: 401,
                body: [],
                costMicro: 0,
                error: 'Token da Treg (TREG_TOKEN) não configurado.'
            );
        }

        $maxCost = $maxCostUsd ?? $this->defaultMaxCostUsd;
        $url = "{$this->baseUrl}/call/{$toolId}";

        $headers = array_merge($extraHeaders, [
            'X-Treg-Token' => $this->token,
            'Accept' => 'application/json',
            'X-Treg-Route-Max-Cost' => number_format($maxCost, 4, '.', ''),
        ]);

        try {
            $request = Http::withHeaders($headers)->connectTimeout(10)->timeout(45);
            $response = strtoupper($method) === 'GET'
                ? $request->get($url, $payload)
                : $request->post($url, $payload);

            $body = $response->json();
            if (!is_array($body)) {
                $body = [];
            }

            $costMicro = $this->extractCostMicro($response->header('X-Treg-Cost-Micro'), $body);
            $servedBy = $response->header('X-Treg-Served-By') ?: ($body['_treg']['served_by'] ?? null);

            if (!$response->successful()) {
                $errorMessage = is_string($body['error'] ?? null)
                    ? $body['error']
                    : (is_string($body['message'] ?? null) ? $body['message'] : "Erro HTTP {$response->status()} na Treg.");

                return new TregCallResult(
                    ok: false,
                    status: $response->status(),
                    body: $body,
                    costMicro: $costMicro,
                    servedBy: is_string($servedBy) ? $servedBy : null,
                    error: $errorMessage,
                );
            }

            return new TregCallResult(
                ok: true,
                status: $response->status(),
                body: $body,
                costMicro: $costMicro,
                servedBy: is_string($servedBy) ? $servedBy : null,
            );
        } catch (Throwable $e) {
            Log::warning('TregGateway call exception', [
                'tool_id' => $toolId,
                'message' => $e->getMessage(),
            ]);

            return new TregCallResult(
                ok: false,
                status: 0,
                body: [],
                costMicro: 0,
                error: $e->getMessage(),
            );
        }
    }

    public function searchGoogleMaps(
        string $query,
        string $country = 'br',
        string $language = 'pt',
        ?float $maxCostUsd = null,
    ): TregCallResult {
        return $this->call(
            toolId: self::TOOL_GOOGLE_MAPS,
            payload: [
                'q' => $query,
                'country' => $country,
                'language' => $language,
            ],
            maxCostUsd: $maxCostUsd,
            method: 'POST',
        );
    }

    public function getGoogleMapsReviews(
        string $placeId,
        int $limit = 5,
        ?float $maxCostUsd = self::ENRICHMENT_MAX_COST_USD,
    ): TregCallResult {
        return $this->call(
            toolId: self::TOOL_GOOGLE_MAPS_REVIEWS,
            payload: [
                'place_id' => $placeId,
                'limit' => $limit,
                'sort' => 'newest',
            ],
            maxCostUsd: $maxCostUsd,
            method: 'POST',
        );
    }

    public function getInstagramProfile(
        string $username,
        ?float $maxCostUsd = self::ENRICHMENT_MAX_COST_USD,
    ): TregCallResult {
        return $this->call(
            toolId: self::TOOL_INSTAGRAM_PROFILE,
            payload: [
                'username' => ltrim(trim($username), '@'),
            ],
            maxCostUsd: $maxCostUsd,
            method: 'POST',
        );
    }

    public function getInstagramPosts(
        string $username,
        ?float $maxCostUsd = self::ENRICHMENT_MAX_COST_USD,
    ): TregCallResult {
        return $this->call(
            toolId: self::TOOL_INSTAGRAM_POSTS,
            payload: [
                'username' => ltrim(trim($username), '@'),
            ],
            maxCostUsd: $maxCostUsd,
            method: 'POST',
        );
    }

    public function extractWebPage(
        string $url,
        ?float $maxCostUsd = self::ENRICHMENT_MAX_COST_USD,
    ): TregCallResult {
        return $this->call(
            toolId: self::TOOL_WEB_EXTRACT,
            payload: [
                'url' => $url,
            ],
            maxCostUsd: $maxCostUsd,
            method: 'POST',
        );
    }

    public function searchWeb(
        string $query,
        int $limit = 5,
        ?float $maxCostUsd = self::ENRICHMENT_MAX_COST_USD,
    ): TregCallResult {
        return $this->call(
            toolId: self::TOOL_WEB_SEARCH,
            payload: [
                'q' => $query,
                'limit' => $limit,
                'contents' => true,
            ],
            maxCostUsd: $maxCostUsd,
            method: 'POST',
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    private function extractCostMicro(?string $headerValue, array $body): int
    {
        if ($headerValue !== null && is_numeric(trim($headerValue))) {
            return max(0, (int) round((float) trim($headerValue)));
        }

        $bodyCost = $body['_treg']['charged_micro'] ?? null;
        if (is_numeric($bodyCost)) {
            return max(0, (int) round((float) $bodyCost));
        }

        return 0;
    }
}
