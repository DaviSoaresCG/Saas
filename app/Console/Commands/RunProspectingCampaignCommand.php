<?php

namespace App\Console\Commands;

use App\Models\ProspectingCampaign;
use App\Services\Prospecting\ProspectingCampaignRunner;
use Illuminate\Console\Command;

class RunProspectingCampaignCommand extends Command
{
    protected $signature = 'crm:prospect
        {--campaign= : ID de uma campanha existente}
        {--approve : Aprova e continua uma campanha em awaiting_approval}
        {--name= : Nome da nova campanha}
        {--niches= : Nichos separados por vírgula}
        {--region=Palmas e entorno, Tocantins : Região de busca}
        {--target=25 : Meta de empresas novas válidas}
        {--pilot=5 : Tamanho do lote piloto}
        {--budget=0.80 : Teto máximo de gasto em US$}';

    protected $description = 'Executa ou aprova uma campanha de prospecção no Google Maps via Treg com lote piloto e teto rígido de orçamento.';

    public function handle(ProspectingCampaignRunner $runner): int
    {
        $campaignId = $this->option('campaign');

        if ($campaignId !== null && $campaignId !== '') {
            $campaign = ProspectingCampaign::find($campaignId);
            if (!$campaign) {
                $this->error("Campanha #{$campaignId} não encontrada.");
                return self::FAILURE;
            }

            if ($this->option('approve')) {
                if ($campaign->status !== ProspectingCampaign::STATUS_AWAITING_APPROVAL) {
                    $this->error("A campanha #{$campaign->id} não está aguardando aprovação (status atual: {$campaign->status}).");
                    return self::FAILURE;
                }

                $campaign = $runner->approveAndContinue($campaign);
            } else {
                $this->info("Campanha #{$campaign->id} — status atual: {$campaign->status}");
            }
        } else {
            $nichesOption = trim((string) ($this->option('niches') ?? ''));
            $niches = $nichesOption !== ''
                ? array_values(array_filter(array_map('trim', explode(',', $nichesOption)), fn (string $n) => $n !== ''))
                : ProspectingCampaign::DEFAULT_NICHES;

            $target = max(1, min(100, (int) $this->option('target')));
            $pilot = max(1, min($target, (int) $this->option('pilot')));
            $budgetUsd = max(0.05, min(10.0, (float) $this->option('budget')));
            $budgetMicro = (int) round($budgetUsd * 1_000_000);

            $campaign = ProspectingCampaign::create([
                'name' => trim((string) ($this->option('name') ?: ('Prospecção ' . now()->format('d/m H:i')))),
                'niches' => $niches,
                'region' => trim((string) ($this->option('region') ?: ProspectingCampaign::DEFAULT_REGION)),
                'target_count' => $target,
                'pilot_count' => $pilot,
                'budget_cap_micro' => $budgetMicro,
                'status' => ProspectingCampaign::STATUS_PENDING,
            ]);

            $campaign = $runner->runPilot($campaign);
        }

        $this->line(sprintf(
            'Campanha #%d (%s) | Status: %s | Válidas: %d/%d | Descartadas: %d | Gasto: US$ %.4f / US$ %.2f',
            $campaign->id,
            $campaign->name,
            $campaign->status,
            $campaign->valid_created_count,
            $campaign->target_count,
            $campaign->discarded_count,
            $campaign->spentUsd(),
            $campaign->budgetCapUsd(),
        ));

        if ($campaign->status === ProspectingCampaign::STATUS_FAILED) {
            $this->error('Campanha falhou: ' . ($campaign->last_error ?: 'erro desconhecido.'));
            return self::FAILURE;
        }

        if ($campaign->status === ProspectingCampaign::STATUS_AWAITING_APPROVAL) {
            $this->info(sprintf(
                'Projeção para %d empresas: US$ %.4f. Para continuar, execute: php artisan crm:prospect --campaign=%d --approve',
                $campaign->target_count,
                $campaign->projectedTotalUsd(),
                $campaign->id,
            ));
        }

        return self::SUCCESS;
    }
}
