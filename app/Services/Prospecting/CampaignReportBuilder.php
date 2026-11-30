<?php

namespace App\Services\Prospecting;

use App\Models\CrmContact;
use App\Models\ProspectingCampaign;
use App\Models\ProspectingCandidate;
use Illuminate\Support\Collection;

class CampaignReportBuilder
{
    /**
     * Builds the unified management report consumed by both the Super Admin view and Artisan CLI.
     *
     * @return array{
     *   contacts: Collection<int, CrmContact>,
     *   table_rows: list<array<string, string|int|null>>,
     *   owners: array{total: int, alta: int, media: int},
     *   discards: array{total: int, by_reason: array<string, int>, items: Collection<int, ProspectingCandidate>},
     *   costs: array{spent_usd: float, cap_usd: float, projected_usd: float}
     * }
     */
    public function build(ProspectingCampaign $campaign): array
    {
        $contacts = $campaign->contacts()->orderBy('id')->get();
        $discardedItems = $campaign->candidates()
            ->where('status', '!=', ProspectingCandidate::STATUS_CREATED)
            ->orderBy('id')
            ->get();

        $ownersAlta = $contacts->where('owner_confidence', 'Alta')->count();
        $ownersMedia = $contacts->where('owner_confidence', 'Média')->count();
        $ownersTotal = $ownersAlta + $ownersMedia;

        $byReason = [];
        foreach ($discardedItems as $item) {
            $reason = $item->discard_reason ?: $item->status;
            $byReason[$reason] = ($byReason[$reason] ?? 0) + 1;
        }
        if (empty($byReason) && is_array($campaign->discard_reasons_summary)) {
            $byReason = $campaign->discard_reasons_summary;
        }
        arsort($byReason);

        $discardsTotal = $discardedItems->isNotEmpty()
            ? $discardedItems->count()
            : $campaign->discarded_count;

        $tableRows = [];
        foreach ($contacts as $contact) {
            $reviewCell = match (true) {
                $contact->review_customer_name && $contact->review_praised_service => "{$contact->review_customer_name} ({$contact->review_praised_service})",
                (bool) $contact->review_customer_name => $contact->review_customer_name,
                (bool) $contact->review_praised_service => $contact->review_praised_service,
                default => '—',
            };

            $tableRows[] = [
                'contact_id' => $contact->id,
                'empresa' => $contact->company_name,
                'dono' => $contact->owner_name ?: '—',
                'confianca' => $contact->owner_confidence ?: '—',
                'telefone' => $contact->primary_phone,
                'telefone_2' => $contact->secondary_phone ?: '—',
                'nota' => $contact->google_rating !== null ? number_format($contact->google_rating, 1, ',', '') : '—',
                'avaliacoes' => $contact->google_reviews_count !== null ? (string) $contact->google_reviews_count : '—',
                'tem_site' => $contact->has_website,
                'cliente_avaliacao' => $reviewCell,
                'cliente_nome' => $contact->review_customer_name,
                'servico_elogiado' => $contact->review_praised_service,
            ];
        }

        return [
            'contacts' => $contacts,
            'table_rows' => $tableRows,
            'owners' => [
                'total' => $ownersTotal,
                'alta' => $ownersAlta,
                'media' => $ownersMedia,
            ],
            'discards' => [
                'total' => $discardsTotal,
                'by_reason' => $byReason,
                'items' => $discardedItems,
            ],
            'costs' => [
                'spent_usd' => $campaign->spentUsd(),
                'cap_usd' => $campaign->budgetCapUsd(),
                'projected_usd' => $campaign->projectedTotalUsd(),
            ],
        ];
    }
}
