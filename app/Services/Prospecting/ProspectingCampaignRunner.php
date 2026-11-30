<?php

namespace App\Services\Prospecting;

use App\Models\CrmContact;
use App\Models\ProspectingCampaign;
use App\Models\ProspectingCandidate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

class ProspectingCampaignRunner
{
    public function __construct(
        private readonly TregGateway $treg,
        private readonly ProspectQualifier $qualifier,
        private readonly ProspectEnricher $enricher,
    ) {
    }

    public function runPilot(ProspectingCampaign $campaign): ProspectingCampaign
    {
        $updated = ProspectingCampaign::where('id', $campaign->id)
            ->where('status', ProspectingCampaign::STATUS_PENDING)
            ->update([
                'status' => ProspectingCampaign::STATUS_RUNNING_PILOT,
                'last_error' => null,
            ]);

        if ($updated === 0) {
            return $campaign->fresh();
        }

        $campaign->refresh();
        $stageGoal = min($campaign->pilot_count, $campaign->target_count);

        return $this->runLocked($campaign, $stageGoal, isPilot: true);
    }

    public function approveAndContinue(ProspectingCampaign $campaign): ProspectingCampaign
    {
        $updated = ProspectingCampaign::where('id', $campaign->id)
            ->where('status', ProspectingCampaign::STATUS_AWAITING_APPROVAL)
            ->update([
                'status' => ProspectingCampaign::STATUS_RUNNING_FULL,
                'approved_at' => now(),
                'last_error' => null,
            ]);

        if ($updated === 0) {
            return $campaign->fresh();
        }

        $campaign->refresh();

        return $this->runLocked($campaign, $campaign->target_count, isPilot: false);
    }

    public function finish(ProspectingCampaign $campaign): bool
    {
        $updated = ProspectingCampaign::where('id', $campaign->id)
            ->where('status', ProspectingCampaign::STATUS_AWAITING_APPROVAL)
            ->update([
                'status' => ProspectingCampaign::STATUS_COMPLETED,
                'finished_at' => now(),
            ]);

        $campaign->refresh();

        return $updated > 0;
    }

    private function runLocked(ProspectingCampaign $campaign, int $stageGoal, bool $isPilot): ProspectingCampaign
    {
        $lock = Cache::lock("prospecting-campaign:{$campaign->id}", 120);

        if (!$lock->get()) {
            return $campaign->fresh();
        }

        try {
            return $this->executeUntilGoal($campaign, $stageGoal, $isPilot);
        } finally {
            $lock->release();
        }
    }

    private function executeUntilGoal(ProspectingCampaign $campaign, int $stageGoal, bool $isPilot): ProspectingCampaign
    {
        $pool = is_array($campaign->candidate_pool) ? $campaign->candidate_pool : [];
        $executedQueries = is_array($campaign->executed_queries) ? $campaign->executed_queries : [];
        $allQueries = $campaign->searchQueries();
        $discardSummary = is_array($campaign->discard_reasons_summary) ? $campaign->discard_reasons_summary : [];

        $evaluatedNames = ProspectingCandidate::where('campaign_id', $campaign->id)
            ->pluck('company_name_normalized')
            ->flip()
            ->all();

        $budgetStopped = false;
        $fatalFailure = false;
        $successfulDiscoveryCalls = 0;
        $failedDiscoveryCalls = 0;
        $maxCallMicro = $this->treg->maxCostMicro();

        while ($campaign->valid_created_count < $stageGoal) {
            // 1. Discover more candidates when pool is empty OR when only lower-priority ('Sim') items remain
            //    and we still have unexecuted queries that might yield higher-priority ('Não' / 'Só Instagram') leads.
            $nextQuery = $this->findNextUnexecutedQuery($allQueries, $executedQueries);
            $onlyOwnWebsiteLeft = !empty($pool) && (($pool[0]['has_website'] ?? 'Sim') === 'Sim');

            if (empty($pool) || ($onlyOwnWebsiteLeft && $nextQuery !== null)) {
                if ($nextQuery === null) {
                    if (empty($pool)) {
                        break;
                    }
                } elseif (!$campaign->canAfford($maxCallMicro)) {
                    if (empty($pool)) {
                        $budgetStopped = true;
                        break;
                    }
                } else {
                    $result = $this->treg->searchGoogleMaps(
                        query: $nextQuery['query'],
                        country: 'br',
                        language: 'pt',
                    );

                    $executedQueries[] = $nextQuery['query'];
                    $campaign->spent_micro += $result->costMicro;

                    if ($campaign->spent_micro > $campaign->budget_cap_micro) {
                        $budgetStopped = true;
                        $this->persistProgress($campaign, $pool, $executedQueries, $discardSummary);
                        break;
                    }

                    if (!$result->ok) {
                        $failedDiscoveryCalls++;
                        $campaign->last_error = $result->error;
                        $this->persistProgress($campaign, $pool, $executedQueries, $discardSummary);

                        // Auth/permission failures will fail every subsequent call — stop immediately
                        if (in_array($result->status, [401, 403], true)) {
                            $fatalFailure = true;
                            break;
                        }

                        continue;
                    }

                    $successfulDiscoveryCalls++;
                    $discovered = $this->qualifier->extractPlaces($result->body, $nextQuery['niche']);
                    foreach ($discovered as $place) {
                        $normName = CrmContact::normalizeCompanyName((string) ($place['company_name'] ?? ''));
                        if ($normName === '' || isset($evaluatedNames[$normName])) {
                            continue;
                        }
                        $pool[] = $place;
                    }

                    $pool = $this->qualifier->sortByPriority($pool);
                    $this->persistProgress($campaign, $pool, $executedQueries, $discardSummary);

                    if (empty($pool)) {
                        continue;
                    }
                }
            }

            // 2. Process prioritized candidates from the pool (pausing if top drops to 'Sim' while unexecuted affordable queries remain)
            while (!empty($pool) && $campaign->valid_created_count < $stageGoal) {
                $hasMoreAffordableQueries = $this->findNextUnexecutedQuery($allQueries, $executedQueries) !== null
                    && $campaign->canAfford($maxCallMicro);

                if (($pool[0]['has_website'] ?? 'Sim') === 'Sim' && $hasMoreAffordableQueries) {
                    break;
                }

                $candidate = array_shift($pool);
                $companyName = (string) ($candidate['company_name'] ?? '');
                $normalizedName = CrmContact::normalizeCompanyName($companyName);

                if ($normalizedName === '' || isset($evaluatedNames[$normalizedName])) {
                    continue;
                }

                $evaluatedNames[$normalizedName] = true;

                // 2a. Check CRM duplicates first (phone or normalized company name)
                $duplicate = CrmContact::findDuplicate($candidate['phone'] ?? null, $companyName);
                if ($duplicate !== null) {
                    $this->recordCandidate(
                        $campaign,
                        $candidate,
                        $normalizedName,
                        ProspectingCandidate::STATUS_DUPLICATE,
                        'Duplicada no CRM',
                        null,
                        $discardSummary
                    );
                    continue;
                }

                // 2b. Eligibility filters (3-300 reviews, rating >= 3.0)
                $ineligibleReason = $this->qualifier->checkEligibility($candidate);
                if ($ineligibleReason !== null) {
                    $this->recordCandidate(
                        $campaign,
                        $candidate,
                        $normalizedName,
                        ProspectingCandidate::STATUS_DISCARDED,
                        $ineligibleReason,
                        null,
                        $discardSummary
                    );
                    continue;
                }

                // 2c. Multi-source enrichment (reviews, website, CNPJ/web search, Instagram, fallback mobile & owner)
                $enrichment = $this->enricher->enrich($campaign, $candidate);
                $formattedPhone = $enrichment->primaryPhone;

                if ($formattedPhone === null) {
                    if ($enrichment->budgetStopped) {
                        // Budget cap hit before fallback discovery could finish -> return candidate to pool
                        array_unshift($pool, $candidate);
                        unset($evaluatedNames[$normalizedName]);
                        $budgetStopped = true;
                        break;
                    }

                    $this->recordCandidate(
                        $campaign,
                        $candidate,
                        $normalizedName,
                        ProspectingCandidate::STATUS_NO_CONTACT,
                        'Sem contato',
                        null,
                        $discardSummary,
                        $enrichment->costMicro
                    );
                    continue;
                }

                // 2d. Re-check CRM deduplication using the enriched primary phone
                $enrichedDuplicate = CrmContact::findDuplicate($formattedPhone, $companyName);
                if ($enrichedDuplicate !== null) {
                    $this->recordCandidate(
                        $campaign,
                        $candidate,
                        $normalizedName,
                        ProspectingCandidate::STATUS_DUPLICATE,
                        'Duplicada no CRM',
                        null,
                        $discardSummary,
                        $enrichment->costMicro
                    );

                    if ($enrichment->budgetStopped) {
                        $budgetStopped = true;
                        break;
                    }
                    continue;
                }

                // 2e. Create enriched valid CRM contact
                try {
                    $contact = CrmContact::create([
                        'company_name' => $companyName,
                        'primary_phone' => $formattedPhone,
                        'secondary_phone' => $enrichment->secondaryPhone,
                        'address' => $candidate['address'] ?: null,
                        'website' => $candidate['website'] ?? null,
                        'source' => 'Google Maps',
                        'tag' => 'lista-maps',
                        'niche' => $candidate['niche'] ?? null,
                        'owner_name' => $enrichment->ownerName,
                        'owner_confidence' => $enrichment->ownerConfidence,
                        'owner_source' => $enrichment->ownerSource,
                        'instagram_handle' => $enrichment->instagramHandle ?? ($candidate['instagram_handle'] ?? null),
                        'instagram_active_30d' => $enrichment->instagramActive30d,
                        'cnpj' => $enrichment->cnpj,
                        'google_rating' => $candidate['google_rating'] ?? null,
                        'google_reviews_count' => $candidate['google_reviews_count'] ?? null,
                        'has_website' => $candidate['has_website'] ?? 'Não',
                        'google_maps_url' => $candidate['google_maps_url'] ?? null,
                        'review_customer_name' => $enrichment->reviewCustomerName,
                        'review_praised_service' => $enrichment->reviewPraisedService,
                        'campaign_id' => $campaign->id,
                        'status' => 'novo',
                    ]);
                } catch (QueryException $e) {
                    if (!$this->isUniqueConstraintViolation($e)) {
                        throw $e;
                    }

                    $this->recordCandidate(
                        $campaign,
                        $candidate,
                        $normalizedName,
                        ProspectingCandidate::STATUS_DUPLICATE,
                        'Duplicada no CRM',
                        null,
                        $discardSummary,
                        $enrichment->costMicro
                    );

                    if ($enrichment->budgetStopped) {
                        $budgetStopped = true;
                        break;
                    }
                    continue;
                }

                ProspectingCandidate::create([
                    'campaign_id' => $campaign->id,
                    'company_name' => $companyName,
                    'company_name_normalized' => $normalizedName,
                    'google_maps_url' => $candidate['google_maps_url'] ?? null,
                    'niche' => $candidate['niche'] ?? null,
                    'has_website' => $candidate['has_website'] ?? 'Não',
                    'status' => ProspectingCandidate::STATUS_CREATED,
                    'contact_id' => $contact->id,
                    'cost_micro' => $enrichment->costMicro,
                ]);

                $campaign->valid_created_count++;

                if ($enrichment->budgetStopped) {
                    $budgetStopped = true;
                    break;
                }
            }

            $this->persistProgress($campaign, $pool, $executedQueries, $discardSummary);

            if ($budgetStopped) {
                break;
            }
        }

        // Determine final stage status
        if ($fatalFailure || ($failedDiscoveryCalls > 0 && $successfulDiscoveryCalls === 0 && $campaign->valid_created_count === 0)) {
            $campaign->status = ProspectingCampaign::STATUS_FAILED;
            $campaign->finished_at = now();
        } elseif ($campaign->valid_created_count >= $campaign->target_count) {
            $campaign->status = ProspectingCampaign::STATUS_COMPLETED;
            $campaign->finished_at = now();
        } elseif ($budgetStopped) {
            $campaign->status = ProspectingCampaign::STATUS_BUDGET_STOPPED;
            $campaign->finished_at = now();
        } elseif ($isPilot && $campaign->valid_created_count >= $stageGoal) {
            $campaign->status = ProspectingCampaign::STATUS_AWAITING_APPROVAL;
        } else {
            $campaign->status = ProspectingCampaign::STATUS_COMPLETED;
            $campaign->finished_at = now();
        }

        $this->persistProgress($campaign, $pool, $executedQueries, $discardSummary);

        return $campaign->fresh();
    }

    /**
     * @param list<array<string, mixed>> $pool
     * @param list<string> $executedQueries
     * @param array<string, int> $discardSummary
     */
    private function persistProgress(
        ProspectingCampaign $campaign,
        array $pool,
        array $executedQueries,
        array $discardSummary,
    ): void {
        $campaign->candidate_pool = array_values($pool);
        $campaign->executed_queries = array_values(array_unique($executedQueries));
        $campaign->discard_reasons_summary = $discardSummary;
        $campaign->save();
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        if (in_array($sqlState, ['23000', '23505'], true)) {
            return true;
        }

        return stripos($e->getMessage(), 'UNIQUE') !== false
            || stripos($e->getMessage(), 'Duplicate entry') !== false;
    }

    /**
     * @param list<array{niche: string, query: string}> $allQueries
     * @param list<string> $executedQueries
     * @return ?array{niche: string, query: string}
     */
    private function findNextUnexecutedQuery(array $allQueries, array $executedQueries): ?array
    {
        $executedSet = array_flip($executedQueries);
        foreach ($allQueries as $entry) {
            if (!isset($executedSet[$entry['query']])) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $candidate
     * @param array<string, int> $discardSummary
     */
    private function recordCandidate(
        ProspectingCampaign $campaign,
        array $candidate,
        string $normalizedName,
        string $status,
        string $reason,
        ?int $contactId,
        array &$discardSummary,
        int $costMicro = 0,
    ): void {
        ProspectingCandidate::create([
            'campaign_id' => $campaign->id,
            'company_name' => (string) ($candidate['company_name'] ?? ''),
            'company_name_normalized' => $normalizedName,
            'google_maps_url' => $candidate['google_maps_url'] ?? null,
            'niche' => $candidate['niche'] ?? null,
            'has_website' => $candidate['has_website'] ?? null,
            'status' => $status,
            'discard_reason' => $reason,
            'contact_id' => $contactId,
            'cost_micro' => $costMicro,
        ]);

        $campaign->discarded_count++;
        $discardSummary[$reason] = ($discardSummary[$reason] ?? 0) + 1;
    }
}
