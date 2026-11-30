<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProspectingCampaign extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_RUNNING_PILOT = 'running_pilot';
    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';
    public const STATUS_RUNNING_FULL = 'running_full';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_BUDGET_STOPPED = 'budget_stopped';
    public const STATUS_FAILED = 'failed';

    public const DEFAULT_REGION = 'Palmas e entorno, Tocantins';
    public const DEFAULT_TARGET_COUNT = 25;
    public const DEFAULT_PILOT_COUNT = 5;
    public const DEFAULT_BUDGET_CAP_MICRO = 800000; // US$ 0.80

    public const DEFAULT_NICHES = [
        'Roupas/Moda',
        'Joalheria',
        'Calçados',
        'Cosméticos/Maquiagem',
        'Locação de equipamentos',
    ];

    /**
     * Related search terms in Portuguese for each default niche.
     *
     * @var array<string, list<string>>
     */
    public const DEFAULT_NICHE_TERMS = [
        'Roupas/Moda' => ['loja de roupas', 'boutique moda feminina', 'moda masculina'],
        'Joalheria' => ['joalheria', 'loja de semijoias', 'relojoaria joias'],
        'Calçados' => ['loja de calçados', 'sapataria'],
        'Cosméticos/Maquiagem' => ['loja de cosméticos', 'loja de maquiagem', 'perfumaria'],
        'Locação de equipamentos' => ['locação de equipamentos', 'aluguel de equipamentos construção'],
    ];

    protected $fillable = [
        'name',
        'niches',
        'region',
        'target_count',
        'pilot_count',
        'budget_cap_micro',
        'status',
        'spent_micro',
        'valid_created_count',
        'discarded_count',
        'discard_reasons_summary',
        'candidate_pool',
        'executed_queries',
        'last_error',
        'approved_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'niches' => 'array',
            'target_count' => 'integer',
            'pilot_count' => 'integer',
            'budget_cap_micro' => 'integer',
            'spent_micro' => 'integer',
            'valid_created_count' => 'integer',
            'discarded_count' => 'integer',
            'discard_reasons_summary' => 'array',
            'candidate_pool' => 'array',
            'executed_queries' => 'array',
            'approved_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CrmContact::class, 'campaign_id');
    }

    public function candidates(): HasMany
    {
        return $this->hasMany(ProspectingCandidate::class, 'campaign_id');
    }

    public function spentUsd(): float
    {
        return $this->spent_micro / 1_000_000;
    }

    public function budgetCapUsd(): float
    {
        return $this->budget_cap_micro / 1_000_000;
    }

    public function remainingBudgetMicro(): int
    {
        return max(0, $this->budget_cap_micro - $this->spent_micro);
    }

    public function canAfford(int $estimatedMicro): bool
    {
        return ($this->spent_micro + $estimatedMicro) <= $this->budget_cap_micro;
    }

    public function projectedTotalMicro(): int
    {
        if ($this->valid_created_count <= 0) {
            return 0;
        }

        return (int) round(($this->spent_micro / $this->valid_created_count) * $this->target_count);
    }

    public function projectedTotalUsd(): float
    {
        return $this->projectedTotalMicro() / 1_000_000;
    }

    /**
     * Expands configured niches into (niche, query) pairs for Google Maps discovery.
     *
     * @return list<array{niche: string, query: string}>
     */
    public function searchQueries(): array
    {
        $niches = $this->niches ?: self::DEFAULT_NICHES;
        $region = trim((string) ($this->region ?: self::DEFAULT_REGION));
        $queries = [];

        foreach ($niches as $niche) {
            $cleanNiche = trim((string) $niche);
            if ($cleanNiche === '') {
                continue;
            }

            $terms = self::DEFAULT_NICHE_TERMS[$cleanNiche] ?? [$cleanNiche];
            foreach ($terms as $term) {
                $queries[] = [
                    'niche' => $cleanNiche,
                    'query' => "{$term} {$region}",
                ];
            }
        }

        return $queries;
    }
}
