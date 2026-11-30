<?php

namespace App\Services\Prospecting;

use App\Models\CrmContact;
use App\Models\ProspectingCampaign;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class ProspectEnricher
{
    private const SOURCE_PRIORITY_MOBILE = [
        'instagram' => 1,
        'cnpj' => 2,
        'site' => 3,
        'google' => 4,
    ];

    private const SOURCE_PRIORITY_OWNER = [
        'CNPJ' => 1,
        'Instagram' => 2,
        'Resposta Google Maps' => 3,
        'Site' => 4,
    ];

    public function __construct(
        private readonly TregGateway $treg,
    ) {
    }

    /**
     * Enriches a qualified candidate across Google Maps reviews, official website, CNPJ/web search, and Instagram.
     * Always enforces the campaign's hard budget cap BEFORE every paid Treg call.
     *
     * @param array<string, mixed> $candidate
     */
    public function enrich(ProspectingCampaign $campaign, array $candidate): EnrichmentResult
    {
        $costMicro = 0;
        $budgetStopped = false;

        /** @var array<string, list<string>> $mobilesBySource */
        $mobilesBySource = ['instagram' => [], 'cnpj' => [], 'site' => [], 'google' => []];
        /** @var list<string> $landlines */
        $landlines = [];
        /** @var array<string, string> $ownersBySource */
        $ownersBySource = [];

        $instagramHandle = !empty($candidate['instagram_handle'])
            ? '@' . ltrim((string) $candidate['instagram_handle'], '@')
            : null;
        $instagramActive30d = null;
        $cnpj = null;
        $reviewCustomerName = null;
        $reviewPraisedService = null;

        // Seed phones from Google Maps listing
        $mapsPhone = (string) ($candidate['phone'] ?? '');
        $this->collectPhonesFromText($mapsPhone, 'google', $mobilesBySource, $landlines);

        // Also check WhatsApp link if website_raw was a wa.me link
        $rawWebsite = (string) ($candidate['website_raw'] ?? '');
        if ($rawWebsite !== '' && preg_match('/(?:wa\.me|whatsapp\.com)/i', $rawWebsite)) {
            $this->collectPhonesFromText($rawWebsite, 'instagram', $mobilesBySource, $landlines);
        }

        $enrichCallMicro = $this->treg->maxCostMicro(TregGateway::ENRICHMENT_MAX_COST_USD);

        // 1. Google Maps Reviews (5-star icebreaker + owner replies)
        $placeId = trim((string) ($candidate['place_id'] ?? ''));
        if ($placeId !== '') {
            $reviewsCall = $this->runBudgetedCall(
                $campaign,
                $enrichCallMicro,
                $costMicro,
                $budgetStopped,
                fn () => $this->treg->getGoogleMapsReviews($placeId, 5)
            );

            if ($reviewsCall !== null && $reviewsCall->ok) {
                $reviews = $this->extractReviewsArray($reviewsCall->body);
                [$reviewCustomerName, $reviewPraisedService] = $this->extractFiveStarHook($reviews);

                $replyOwner = $this->extractOwnerFromGoogleReplies($reviews);
                if ($replyOwner !== null) {
                    $ownersBySource['Resposta Google Maps'] = $replyOwner;
                }
            }
        }

        // 2. Official Website or Bio Aggregator (linktr.ee / bio.link / beacons.ai)
        $website = trim((string) ($candidate['website'] ?? ''));
        $isBioAggregator = $website === '' && $rawWebsite !== '' && preg_match('/(?:linktr\.ee|bio\.link|beacons\.ai)/i', $rawWebsite);
        $extractUrl = $website !== '' ? $website : ($isBioAggregator ? (preg_match('/^https?:\/\//i', $rawWebsite) ? $rawWebsite : 'https://' . $rawWebsite) : '');

        if (!$budgetStopped && $extractUrl !== '' && preg_match('/^https?:\/\//i', $extractUrl)) {
            $siteCall = $this->runBudgetedCall(
                $campaign,
                $enrichCallMicro,
                $costMicro,
                $budgetStopped,
                fn () => $this->treg->extractWebPage($extractUrl)
            );

            if ($siteCall !== null && $siteCall->ok) {
                $siteText = $this->extractPageText($siteCall->body);
                if ($siteText !== '') {
                    $phoneSource = $isBioAggregator ? 'instagram' : 'site';
                    $this->collectPhonesFromText($siteText, $phoneSource, $mobilesBySource, $landlines);
                    $cnpj ??= $this->extractValidCnpj($siteText);
                    $instagramHandle ??= $this->extractInstagramHandleFromText($siteText);

                    if (!$isBioAggregator) {
                        $siteOwner = $this->extractOwnerFromFreeText($siteText, allowBioByPrefix: false);
                        if ($siteOwner !== null) {
                            $ownersBySource['Site'] = $siteOwner;
                        }
                    }
                }
            }
        }

        // 3. Web Search for CNPJ / QSA (sócio-administrador) / Instagram discovery / Phone fallback
        $companyName = trim((string) ($candidate['company_name'] ?? ''));
        if (!$budgetStopped && $companyName !== '') {
            $cityHint = trim(explode(',', (string) ($campaign->region ?: 'Palmas'))[0] ?? 'Palmas');
            $searchQuery = "\"{$companyName}\" {$cityHint} CNPJ OR sócio OR instagram";

            $searchCall = $this->runBudgetedCall(
                $campaign,
                $enrichCallMicro,
                $costMicro,
                $budgetStopped,
                fn () => $this->treg->searchWeb($searchQuery, 5)
            );

            if ($searchCall !== null && $searchCall->ok) {
                $searchText = $this->extractSearchResultsText($searchCall->body);
                if ($searchText !== '') {
                    $cnpj ??= $this->extractValidCnpj($searchText);
                    $instagramHandle ??= $this->extractInstagramHandleFromText($searchText);
                    $this->collectPhonesFromText($searchText, 'cnpj', $mobilesBySource, $landlines);

                    $cnpjOwner = $this->extractOwnerFromCnpjText($searchText);
                    if ($cnpjOwner !== null) {
                        $ownersBySource['CNPJ'] = $cnpjOwner;
                    }
                }
            }
        }

        // 3b. Free BrasilAPI CNPJ lookup for official QSA (Sócio-Administrador) and registered phones (US$ 0.00)
        if ($cnpj !== null) {
            $brasilApiData = $this->lookupBrasilApiCnpj($cnpj);
            if ($brasilApiData !== null) {
                $qsaOwner = $this->extractOwnerFromBrasilApi($brasilApiData);
                if ($qsaOwner !== null) {
                    $ownersBySource['CNPJ'] = $qsaOwner;
                }

                foreach (['ddd_telefone_1', 'ddd_telefone_2'] as $phoneField) {
                    $rawCnpjPhone = $this->normalizeReceitaFederalPhone((string) ($brasilApiData[$phoneField] ?? ''));
                    if ($rawCnpjPhone !== '') {
                        $this->collectPhonesFromText($rawCnpjPhone, 'cnpj', $mobilesBySource, $landlines);
                    }
                }
            }
        }

        // 4. Instagram Profile & Recent Posts (30-day activity, bio owner, WhatsApp link)
        if (!$budgetStopped && $instagramHandle !== null) {
            $username = ltrim($instagramHandle, '@');

            $profileCall = $this->runBudgetedCall(
                $campaign,
                $enrichCallMicro,
                $costMicro,
                $budgetStopped,
                fn () => $this->treg->getInstagramProfile($username)
            );

            if ($profileCall !== null && $profileCall->ok) {
                $profileData = $profileCall->body['output'] ?? $profileCall->body;
                if (is_array($profileData)) {
                    $bioText = trim(implode("\n", array_filter([
                        $this->stringifyField($profileData['biography'] ?? $profileData['bio'] ?? null),
                        $this->stringifyField($profileData['external_url'] ?? null, ['url', 'link', 'value']),
                        $this->stringifyField($profileData['business_phone_number'] ?? $profileData['public_phone_number'] ?? null),
                        is_array($profileData['bio_links'] ?? null) ? json_encode($profileData['bio_links'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '',
                    ])));

                    if ($bioText !== '') {
                        $this->collectPhonesFromText($bioText, 'instagram', $mobilesBySource, $landlines);

                        $igOwner = $this->extractOwnerFromFreeText($bioText, allowBioByPrefix: true);
                        if ($igOwner !== null) {
                            $ownersBySource['Instagram'] = $igOwner;
                        }
                    }
                }
            }

            if (!$budgetStopped) {
                $postsCall = $this->runBudgetedCall(
                    $campaign,
                    $enrichCallMicro,
                    $costMicro,
                    $budgetStopped,
                    fn () => $this->treg->getInstagramPosts($username)
                );

                if ($postsCall !== null && $postsCall->ok) {
                    $posts = $this->extractPostsArray($postsCall->body);
                    $instagramActive30d = $this->hasPostWithinLast30Days($posts);

                    if (!isset($ownersBySource['Instagram'])) {
                        $postOwner = $this->extractOwnerFromInstagramPosts($posts);
                        if ($postOwner !== null) {
                            $ownersBySource['Instagram'] = $postOwner;
                        }
                    }
                }
            }
        }

        [$primaryPhone, $secondaryPhone] = $this->selectPhones($mobilesBySource, $landlines);
        [$ownerName, $ownerConfidence, $ownerSource] = $this->resolveOwner($ownersBySource);

        return new EnrichmentResult(
            primaryPhone: $primaryPhone,
            secondaryPhone: $secondaryPhone,
            ownerName: $ownerName,
            ownerConfidence: $ownerConfidence,
            ownerSource: $ownerSource,
            instagramHandle: $instagramHandle,
            instagramActive30d: $instagramActive30d,
            cnpj: $cnpj,
            reviewCustomerName: $reviewCustomerName,
            reviewPraisedService: $reviewPraisedService,
            costMicro: $costMicro,
            budgetStopped: $budgetStopped,
        );
    }

    /**
     * Checks remaining budget before dispatching a paid Treg call and accounts its real cost.
     *
     * @param callable(): TregCallResult $callback
     */
    private function runBudgetedCall(
        ProspectingCampaign $campaign,
        int $estimatedMicro,
        int &$candidateCostMicro,
        bool &$budgetStopped,
        callable $callback,
    ): ?TregCallResult {
        if (!$campaign->canAfford($estimatedMicro)) {
            $budgetStopped = true;
            return null;
        }

        $result = $callback();
        $campaign->spent_micro += $result->costMicro;
        $candidateCostMicro += $result->costMicro;
        $campaign->save();

        if ($campaign->spent_micro > $campaign->budget_cap_micro) {
            $budgetStopped = true;
        }

        return $result;
    }

    /**
     * @param array<string, list<string>> $mobilesBySource
     * @param list<string> $landlines
     */
    private function collectPhonesFromText(string $text, string $source, array &$mobilesBySource, array &$landlines): void
    {
        if (trim($text) === '') {
            return;
        }

        // 1. WhatsApp links: wa.me/5563999998888 or api.whatsapp.com/send/?phone=5563999998888
        if (preg_match_all('/(?:wa\.me\/|whatsapp\.com\/send\/?\?[^"\'\s]*?phone=)(\+?\d{10,15})(?!\d)/i', $text, $waMatches)) {
            foreach ($waMatches[1] as $rawDigits) {
                $canonical = CrmContact::normalizeBrazilianMobileDigits($rawDigits);
                if ($canonical !== null) {
                    $mobilesBySource[$source][] = $canonical;
                }
            }
        }

        // 2. General Brazilian mobile patterns with digit boundaries to avoid matching inside CNPJs/IDs
        if (preg_match_all('/(?<!\d)(?:\+?55[ \t]*)?(?:\(?\d{2}\)?[ \t]*)?9\d{4}[-\s.]?\d{4}(?!\d)/', $text, $mobMatches)) {
            foreach ($mobMatches[0] as $raw) {
                $canonical = CrmContact::normalizeBrazilianMobileDigits($raw);
                if ($canonical !== null) {
                    $mobilesBySource[$source][] = $canonical;
                }
            }
        }

        // 3. Brazilian landline patterns with digit boundaries and valid ANATEL DDD check
        if (preg_match_all('/(?<!\d)(?:\+?55[ \t]*)?\(?(\d{2})\)?[ \t]*([2-5]\d{3})[- .]?(\d{4})(?!\d)/', $text, $landMatches, PREG_SET_ORDER)) {
            foreach ($landMatches as $match) {
                if (!in_array($match[1], CrmContact::VALID_BR_DDDS, true)) {
                    continue;
                }
                $formatted = "({$match[1]}) {$match[2]}-{$match[3]}";
                if (!in_array($formatted, $landlines, true)) {
                    $landlines[] = $formatted;
                }
            }
        }
    }

    /**
     * Selects the highest-priority mobile as primary phone (+55 DDD 9XXXX-XXXX) and best distinct fallback as secondary.
     *
     * @param array<string, list<string>> $mobilesBySource
     * @param list<string> $landlines
     * @return array{0: ?string, 1: ?string}
     */
    private function selectPhones(array $mobilesBySource, array $landlines): array
    {
        $orderedSources = self::SOURCE_PRIORITY_MOBILE;
        asort($orderedSources);

        $orderedUniqueMobiles = [];
        foreach (array_keys($orderedSources) as $source) {
            foreach ($mobilesBySource[$source] ?? [] as $canonicalDigits) {
                if (!in_array($canonicalDigits, $orderedUniqueMobiles, true)) {
                    $orderedUniqueMobiles[] = $canonicalDigits;
                }
            }
        }

        if (empty($orderedUniqueMobiles)) {
            return [null, null];
        }

        $primary = CrmContact::formatBrazilianMobile($orderedUniqueMobiles[0]);

        $secondary = null;
        if (isset($orderedUniqueMobiles[1])) {
            $secondary = CrmContact::formatBrazilianMobile($orderedUniqueMobiles[1]);
        } elseif (!empty($landlines)) {
            $secondary = $landlines[0];
        }

        return [$primary, $secondary];
    }

    /**
     * Cross-checks owner candidates across independent sources to assign Alta (>= 2 concordant), Média (1), or null.
     *
     * @param array<string, string> $ownersBySource
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    public function resolveOwner(array $ownersBySource): array
    {
        if (empty($ownersBySource)) {
            return [null, null, null];
        }

        // Order sources by reliability
        uksort($ownersBySource, function (string $a, string $b): int {
            return (self::SOURCE_PRIORITY_OWNER[$a] ?? 99) <=> (self::SOURCE_PRIORITY_OWNER[$b] ?? 99);
        });

        /** @var list<array{canonical: string, display: string, sources: list<string>}> $clusters */
        $clusters = [];

        foreach ($ownersBySource as $source => $rawName) {
            $cleanName = $this->cleanPersonName($rawName);
            if ($cleanName === null) {
                continue;
            }

            $normalized = $this->normalizePersonName($cleanName);
            $matchedIndex = null;

            foreach ($clusters as $idx => $cluster) {
                if ($this->namesMatch($cluster['canonical'], $normalized)) {
                    $matchedIndex = $idx;
                    break;
                }
            }

            if ($matchedIndex !== null) {
                if (!in_array($source, $clusters[$matchedIndex]['sources'], true)) {
                    $clusters[$matchedIndex]['sources'][] = $source;
                }
                // Prefer the longer/fuller display name (on tie, prefer accented UTF-8 spelling)
                $cleanLen = mb_strlen($cleanName, 'UTF-8');
                $currentLen = mb_strlen($clusters[$matchedIndex]['display'], 'UTF-8');
                if ($cleanLen > $currentLen || ($cleanLen === $currentLen && strlen($cleanName) > strlen($clusters[$matchedIndex]['display']))) {
                    $clusters[$matchedIndex]['display'] = $cleanName;
                    $clusters[$matchedIndex]['canonical'] = $normalized;
                }
            } else {
                $clusters[] = [
                    'canonical' => $normalized,
                    'display' => $cleanName,
                    'sources' => [$source],
                ];
            }
        }

        if (empty($clusters)) {
            return [null, null, null];
        }

        // Pick cluster with most agreeing sources (ties broken by highest-priority source)
        usort($clusters, function (array $a, array $b): int {
            $countCmp = count($b['sources']) <=> count($a['sources']);
            if ($countCmp !== 0) {
                return $countCmp;
            }

            $prioA = self::SOURCE_PRIORITY_OWNER[$a['sources'][0]] ?? 99;
            $prioB = self::SOURCE_PRIORITY_OWNER[$b['sources'][0]] ?? 99;

            return $prioA <=> $prioB;
        });

        $winner = $clusters[0];
        $confidence = count($winner['sources']) >= 2 ? 'Alta' : 'Média';

        return [
            $winner['display'],
            $confidence,
            implode(' + ', $winner['sources']),
        ];
    }

    private function namesMatch(string $a, string $b): bool
    {
        $connectors = ['da', 'de', 'do', 'das', 'dos', 'e'];
        $tokensA = array_values(array_filter(explode(' ', $a), fn ($t) => strlen($t) > 1 && !in_array($t, $connectors, true)));
        $tokensB = array_values(array_filter(explode(' ', $b), fn ($t) => strlen($t) > 1 && !in_array($t, $connectors, true)));

        if (empty($tokensA) || empty($tokensB)) {
            return false;
        }

        // Never consider two isolated first names (e.g. "Carlos" vs "Carlos") as Alta confidence
        if (count($tokensA) === 1 && count($tokensB) === 1) {
            return false;
        }

        if ($tokensA === $tokensB) {
            return true;
        }

        // Both multi-word: match if first token matches and at least one real surname token matches
        if (count($tokensA) >= 2 && count($tokensB) >= 2) {
            if ($tokensA[0] !== $tokensB[0]) {
                return false;
            }

            $shared = array_intersect(array_slice($tokensA, 1), array_slice($tokensB, 1));
            return count($shared) >= 1;
        }

        // One single first name (e.g. Google reply "Att, Mariana") vs full name ("Mariana Costa")
        return $tokensA[0] === $tokensB[0];
    }

    private function normalizePersonName(string $name): string
    {
        $ascii = Str::ascii(mb_strtolower(trim($name), 'UTF-8'));
        $clean = preg_replace('/[^a-z\s]/', ' ', $ascii) ?? '';

        return trim(preg_replace('/\s+/', ' ', $clean) ?? '');
    }

    private function cleanPersonName(string $raw): ?string
    {
        $clean = trim(preg_replace('/[\r\n\t]+/', ' ', $raw) ?? '');
        $clean = trim($clean, " .,;:-–—|!?'\"");
        if ($clean === '' || strlen($clean) < 2 || strlen($clean) > 80) {
            return null;
        }

        // Reject names containing digits or obvious non-person business suffixes
        if (preg_match('/\d/', $clean) || preg_match('/\b(ltda|eireli|me|epp|s\/a|sa|cnpj|equipe|time|atendimento|loja|comercio)\b/i', $clean)) {
            return null;
        }

        // Convert ALL CAPS (common in Receita Federal QSA) to Title Case
        if (mb_strtoupper($clean, 'UTF-8') === $clean) {
            $clean = mb_convert_case(mb_strtolower($clean, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
            $clean = preg_replace_callback('/\b(Da|De|Do|Das|Dos|E)\b/u', fn ($m) => mb_strtolower($m[0], 'UTF-8'), $clean) ?? $clean;
        }

        return $clean;
    }

    /**
     * @param array<string, mixed> $body
     * @return list<array<string, mixed>>
     */
    private function extractReviewsArray(array $body): array
    {
        $reviews = $body['output']['reviews'] ?? $body['reviews'] ?? [];

        return is_array($reviews) ? array_values(array_filter($reviews, 'is_array')) : [];
    }

    /**
     * @param list<array<string, mixed>> $reviews
     * @return array{0: ?string, 1: ?string}
     */
    private function extractFiveStarHook(array $reviews): array
    {
        $candidates = [];

        foreach ($reviews as $idx => $review) {
            $rating = $review['rating'] ?? $review['stars'] ?? null;
            if (!is_numeric($rating) || (float) $rating < 5.0) {
                continue;
            }

            $author = $this->stringifyField(
                $review['author_name'] ?? $review['author'] ?? $review['reviewer_name'] ?? ($review['user'] ?? null),
                ['name', 'author_name', 'full_name', 'display_name', 'title']
            );
            $text = $this->stringifyField(
                $review['text'] ?? $review['snippet'] ?? $review['comment'] ?? $review['content'] ?? null,
                ['text', 'snippet', 'original', 'translated', 'value']
            );

            if ($author === '' || str_contains(Str::ascii(mb_strtolower($author, 'UTF-8')), 'usuario do google')) {
                continue;
            }

            $timestamp = 0;
            $rawDate = $review['date'] ?? $review['timestamp'] ?? $review['published_at'] ?? null;
            if (is_array($rawDate)) {
                $rawDate = $this->stringifyField($rawDate, ['iso', 'date', 'timestamp', 'value']);
            }
            if ($rawDate !== null && $rawDate !== '') {
                try {
                    if (is_numeric($rawDate)) {
                        $ts = (int) $rawDate;
                        $timestamp = $ts > 9_999_999_999 ? intdiv($ts, 1000) : $ts;
                    } else {
                        $timestamp = Carbon::parse((string) $rawDate)->getTimestamp();
                    }
                } catch (Throwable) {
                    $timestamp = 0;
                }
            }

            $candidates[] = [
                'author' => $author,
                'text' => $text,
                'has_text' => $text !== '' ? 1 : 0,
                'timestamp' => $timestamp,
                'idx' => $idx,
            ];
        }

        if (empty($candidates)) {
            return [null, null];
        }

        // Prefer reviews with text, then most recent timestamp, then original order
        usort($candidates, function (array $a, array $b): int {
            if ($a['has_text'] !== $b['has_text']) {
                return $b['has_text'] <=> $a['has_text'];
            }
            if ($a['timestamp'] !== $b['timestamp']) {
                return $b['timestamp'] <=> $a['timestamp'];
            }

            return $a['idx'] <=> $b['idx'];
        });

        $best = $candidates[0];
        $firstName = trim(explode(' ', $best['author'])[0] ?? '');
        $firstName = $firstName !== '' ? mb_convert_case(mb_strtolower($firstName, 'UTF-8'), MB_CASE_TITLE, 'UTF-8') : null;

        $praised = $this->extractPraisedService($best['text']);

        return [$firstName, $praised];
    }

    private function extractPraisedService(string $text): ?string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($clean === '') {
            return null;
        }

        if (preg_match('/(?:amei|adorei|excelente|ótimo|otimo|melhor|destaque para|parabéns pel[oa]|recomendo)\s+(?:o\s+|a\s+|os\s+|as\s+)?([^.!?\n]{4,90})/iu', $clean, $m)) {
            return trim($m[1], " .,;:-!");
        }

        return Str::limit($clean, 90, '...');
    }

    /**
     * @param list<array<string, mixed>> $reviews
     */
    private function extractOwnerFromGoogleReplies(array $reviews): ?string
    {
        foreach ($reviews as $review) {
            $reply = $this->stringifyField(
                $review['owner_response']
                ?? $review['owner_answer']
                ?? $review['response_from_owner_text']
                ?? $review['response']
                ?? null,
                ['text', 'snippet', 'body', 'content', 'original', 'value']
            );

            if ($reply === '') {
                continue;
            }

            // Explicit self-signatures only (never "Obrigado, <Cliente>!" or generic hyphen suffixes)
            if (preg_match('/(?i:\batt\.?|\batenciosamente|\babra[çc]os?|\babs\.?|—)[ \t]*,?[ \t]*([A-ZÀ-Ý][a-zà-ÿ]+(?:[ \t]+[A-ZÀ-Ý][a-zà-ÿ]+){0,2})[ \t]*[.!]?$/u', $reply, $m)) {
                $name = $this->cleanPersonName($m[1]);
                if ($name !== null) {
                    return $name;
                }
            }

            $fromFree = $this->extractOwnerFromFreeText($reply, allowBioByPrefix: false);
            if ($fromFree !== null) {
                return $fromFree;
            }
        }

        return null;
    }

    private function extractOwnerFromCnpjText(string $text): ?string
    {
        $pattern = '/(?i:s[óo]cio[ \t-]*administrador|administrador|titular|propriet[áa]ri[oa]|s[óo]cio)[ \t]*[:\-–][ \t]*((?:[A-ZÀ-Ý][A-ZÀ-Ýa-zà-ÿ]+)(?:[ \t]+(?:da|de|do|das|dos|e|DA|DE|DO|DAS|DOS|E|[A-ZÀ-Ý][A-ZÀ-Ýa-zà-ÿ]+)){1,4})/u';

        if (preg_match($pattern, $text, $m)) {
            return $this->cleanPersonName($m[1]);
        }

        return null;
    }

    private function extractOwnerFromFreeText(string $text, bool $allowBioByPrefix = false): ?string
    {
        $patterns = [
            '/(?i:\b(?:fundad[oa][ \t]+por|criad[oa][ \t]+por|propriet[áa]ri[oa]|don[oa]|s[óo]ci[oa]|ceo))[ \t]*[:\-–]?[ \t]*([A-ZÀ-Ý][a-zà-ÿ]+(?:[ \t]+(?:da|de|do|das|dos|e|[A-ZÀ-Ý][a-zà-ÿ]+)){1,3})/u',
            '/(?i:sou[ \t]+[oa][ \t]+|aqui[ \t]+[ée][ \t]+[oa][ \t]+)([A-ZÀ-Ý][a-zà-ÿ]+(?:[ \t]+(?:da|de|do|das|dos|e|[A-ZÀ-Ý][a-zà-ÿ]+)){0,3})[ \t]*,?[ \t]*(?i:don[oa]|propriet[áa]ri[oa]|fundador[a]?|s[óo]ci[oa])/u',
        ];

        if ($allowBioByPrefix) {
            $patterns[] = '/(?i:(?:^|\n)[ \t]*(?:por|by))[ \t]*[:\-–]?[ \t]*([A-ZÀ-Ý][a-zà-ÿ]+(?:[ \t]+(?:da|de|do|das|dos|e|[A-ZÀ-Ý][a-zà-ÿ]+)){1,3})/u';
        }

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $name = $this->cleanPersonName($m[1]);
                if ($name !== null) {
                    return $name;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $body
     * @return list<array<string, mixed>>
     */
    private function extractPostsArray(array $body): array
    {
        $posts = $body['output']['posts']
            ?? $body['output']['items']
            ?? $body['posts']
            ?? $body['items']
            ?? [];

        return is_array($posts) ? array_values(array_filter($posts, 'is_array')) : [];
    }

    /**
     * @param list<array<string, mixed>> $posts
     */
    private function hasPostWithinLast30Days(array $posts): ?bool
    {
        if (empty($posts)) {
            return null;
        }

        $cutoff = Carbon::now()->subDays(30);
        $parsedAny = false;

        foreach ($posts as $post) {
            $rawDate = $post['timestamp'] ?? $post['taken_at'] ?? $post['created_at'] ?? $post['date'] ?? null;
            if ($rawDate === null || $rawDate === '') {
                continue;
            }

            try {
                if (is_numeric($rawDate)) {
                    $ts = (int) $rawDate;
                    if ($ts > 9_999_999_999) {
                        $ts = intdiv($ts, 1000);
                    }
                    $date = Carbon::createFromTimestamp($ts);
                } else {
                    $date = Carbon::parse((string) $rawDate);
                }

                $parsedAny = true;
                if ($date->greaterThanOrEqualTo($cutoff)) {
                    return true;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return $parsedAny ? false : null;
    }

    /**
     * @param list<array<string, mixed>> $posts
     */
    private function extractOwnerFromInstagramPosts(array $posts): ?string
    {
        foreach ($posts as $post) {
            $caption = $this->stringifyField($post['caption'] ?? $post['text'] ?? null, ['text', 'caption', 'value']);
            if ($caption === '') {
                continue;
            }

            $name = $this->extractOwnerFromFreeText($caption);
            if ($name !== null) {
                return $name;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function extractPageText(array $body): string
    {
        $out = $body['output'] ?? $body;
        if (is_string($out)) {
            return $out;
        }
        if (!is_array($out)) {
            return '';
        }

        return $this->stringifyField($out['content'] ?? $out['markdown'] ?? $out['text'] ?? null, ['markdown', 'text', 'content', 'html', 'value']);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function extractSearchResultsText(array $body): string
    {
        $results = $body['output']['results'] ?? $body['results'] ?? [];
        if (!is_array($results)) {
            return '';
        }

        $chunks = [];
        foreach ($results as $row) {
            if (!is_array($row)) {
                continue;
            }
            $chunks[] = trim(implode(' ', array_filter([
                $this->stringifyField($row['title'] ?? null),
                $this->stringifyField($row['snippet'] ?? $row['description'] ?? null),
                $this->stringifyField($row['content'] ?? null),
                $this->stringifyField($row['url'] ?? $row['link'] ?? null),
            ])));
        }

        return implode("\n", array_filter($chunks));
    }

    /**
     * Safely converts scalar or nested provider field arrays (e.g. author: ['name' => '...']) to a trimmed string.
     *
     * @param list<string> $nestedKeys
     */
    private function stringifyField(mixed $value, array $nestedKeys = ['name', 'text', 'snippet', 'title', 'value']): string
    {
        if (is_string($value) || is_int($value) || is_float($value)) {
            return trim((string) $value);
        }

        if (is_array($value)) {
            foreach ($nestedKeys as $key) {
                if (isset($value[$key]) && (is_string($value[$key]) || is_int($value[$key]) || is_float($value[$key]))) {
                    $clean = trim((string) $value[$key]);
                    if ($clean !== '') {
                        return $clean;
                    }
                }
            }
        }

        return '';
    }

    private function extractInstagramHandleFromText(string $text): ?string
    {
        if (!preg_match_all('/(?:https?:\/\/)?(?:www\.)?(?:instagram\.com|instagr\.am)\/([a-zA-Z0-9._]{2,30})\/?/i', $text, $matches)) {
            return null;
        }

        $reserved = ['p', 'reel', 'reels', 'stories', 'explore', 'accounts', 'about'];
        foreach ($matches[1] as $rawHandle) {
            if (!in_array(strtolower($rawHandle), $reserved, true)) {
                return '@' . $rawHandle;
            }
        }

        return null;
    }

    private function extractValidCnpj(string $text): ?string
    {
        if (!preg_match_all('/\b(\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2})\b/', $text, $matches)) {
            return null;
        }

        foreach ($matches[1] as $raw) {
            $digits = preg_replace('/\D/', '', $raw) ?? '';
            if ($this->isValidCnpj($digits)) {
                return preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $digits);
            }
        }

        return null;
    }

    private function isValidCnpj(string $digits): bool
    {
        if (strlen($digits) !== 14 || preg_match('/^(\d)\1{13}$/', $digits)) {
            return false;
        }

        $weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $sum1 = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum1 += ((int) $digits[$i]) * $weights1[$i];
        }
        $rem1 = $sum1 % 11;
        $d1 = $rem1 < 2 ? 0 : 11 - $rem1;
        if ((int) $digits[12] !== $d1) {
            return false;
        }

        $weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $sum2 = 0;
        for ($i = 0; $i < 13; $i++) {
            $sum2 += ((int) $digits[$i]) * $weights2[$i];
        }
        $rem2 = $sum2 % 11;
        $d2 = $rem2 < 2 ? 0 : 11 - $rem2;

        return (int) $digits[13] === $d2;
    }

    /**
     * Queries the free public BrasilAPI CNPJ endpoint to obtain official QSA and registered phones (US$ 0.00).
     *
     * @return ?array<string, mixed>
     */
    public function lookupBrasilApiCnpj(string $cnpj): ?array
    {
        $digits = preg_replace('/\D/', '', $cnpj) ?? '';
        if (!$this->isValidCnpj($digits)) {
            return null;
        }

        $baseUrl = rtrim((string) config('services.brasilapi.base_url', 'https://brasilapi.com.br'), '/');

        try {
            $response = Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->get("{$baseUrl}/api/cnpj/v1/{$digits}");

            if (!$response->successful()) {
                return null;
            }

            $data = $response->json();

            return is_array($data) ? $data : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Extracts the primary individual owner (Sócio-Administrador / MEI individual) from BrasilAPI CNPJ data.
     *
     * @param array<string, mixed> $data
     */
    public function extractOwnerFromBrasilApi(array $data): ?string
    {
        $qsa = $data['qsa'] ?? [];
        if (is_array($qsa) && !empty($qsa)) {
            $fallback = null;

            foreach ($qsa as $member) {
                if (!is_array($member)) {
                    continue;
                }

                // Skip legal entities (identificador_de_socio === 1 is PJ; 2 is PF)
                if (isset($member['identificador_de_socio']) && (int) $member['identificador_de_socio'] === 1) {
                    continue;
                }

                $name = $this->cleanPersonName((string) ($member['nome_socio'] ?? ''));
                if ($name === null) {
                    continue;
                }

                $qualificacao = Str::ascii(mb_strtolower((string) ($member['qualificacao_socio'] ?? ''), 'UTF-8'));
                if (str_contains($qualificacao, 'administrador') || str_contains($qualificacao, 'titular') || str_contains($qualificacao, 'presidente')) {
                    return $name;
                }

                $fallback ??= $name;
            }

            if ($fallback !== null) {
                return $fallback;
            }
        }

        // Fallback for MEI / Empresário Individual where QSA is empty and razao_social carries the owner's full name
        $natureza = Str::ascii(mb_strtolower((string) ($data['natureza_juridica'] ?? ''), 'UTF-8'));
        if (str_contains($natureza, 'empresario') && str_contains($natureza, 'individual')) {
            $razao = trim((string) ($data['razao_social'] ?? ''));
            // Strip leading/trailing CNPJ/CPF numeric fragments common in MEI razao_social
            $stripped = trim(preg_replace('/\b[\d.\-\/]+\b/', ' ', $razao) ?? '');
            $stripped = trim(preg_replace('/\s+/', ' ', $stripped) ?? '');

            return $this->cleanPersonName($stripped);
        }

        return null;
    }

    /**
     * Receita Federal often stores Brazilian mobile numbers with 10 digits (DDD + 8 digits starting with 6-9).
     * Inserts the 9th digit when applicable so it is recognized as a valid Brazilian mobile number.
     */
    public function normalizeReceitaFederalPhone(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if (strlen($digits) === 10) {
            $ddd = substr($digits, 0, 2);
            $subscriber = substr($digits, 2, 8);
            if (in_array($ddd, CrmContact::VALID_BR_DDDS, true) && in_array($subscriber[0], ['6', '7', '8', '9'], true)) {
                return "({$ddd}) 9{$subscriber}";
            }

            return "({$ddd}) {$subscriber}";
        }

        return $raw;
    }
}
