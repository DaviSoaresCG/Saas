<?php

namespace App\Console\Commands;

use App\Models\ProspectingCampaign;
use App\Services\Prospecting\CampaignReportBuilder;
use App\Services\Prospecting\ProspectingCampaignRunner;
use Illuminate\Console\Command;

class RunProspectingCampaignCommand extends Command
{
    protected $signature = 'crm:prospect
        {--campaign= : ID de uma campanha existente}
        {--approve : Aprova e continua uma campanha em awaiting_approval}
        {--finish : Encerra uma campanha em awaiting_approval mantendo o lote piloto}
        {--name= : Nome da nova campanha}
        {--niches= : Nichos separados por vírgula}
        {--region=Palmas e entorno, Tocantins : Região de busca}
        {--target=25 : Meta de empresas novas válidas}
        {--pilot=5 : Tamanho do lote piloto}
        {--budget=0.80 : Teto máximo de gasto em US$}';

    protected $description = 'Executa, aprova, encerra ou exibe o relatório de uma campanha de prospecção no Google Maps via Treg.';

    public function handle(ProspectingCampaignRunner $runner, CampaignReportBuilder $reportBuilder): int
    {
        $campaignId = $this->option('campaign');

        if ($this->option('approve') && $this->option('finish')) {
            $this->error('As opções --approve e --finish são mutuamente exclusivas.');
            return self::FAILURE;
        }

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
            } elseif ($this->option('finish')) {
                if (!$runner->finish($campaign)) {
                    $this->error("A campanha #{$campaign->id} não está aguardando aprovação para encerramento (status atual: {$campaign->status}).");
                    return self::FAILURE;
                }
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

        $report = $reportBuilder->build($campaign);

        $this->line(sprintf(
            'Campanha #%d (%s) | Status: %s | Válidas: %d/%d | Descartadas: %d | Gasto: US$ %.4f / US$ %.2f',
            $campaign->id,
            $campaign->name,
            $campaign->status,
            $campaign->valid_created_count,
            $campaign->target_count,
            $report['discards']['total'],
            $report['costs']['spent_usd'],
            $report['costs']['cap_usd'],
        ));

        if (!empty($report['table_rows'])) {
            $this->table(
                ['Empresa', 'Dono', 'Conf.', 'Telefone', 'Telefone 2', 'Nota', 'Aval.', 'Site?', 'Cliente 5★'],
                array_map(fn (array $row) => [
                    $row['empresa'],
                    $row['dono'],
                    $row['confianca'],
                    $row['telefone'],
                    $row['telefone_2'],
                    $row['nota'],
                    $row['avaliacoes'],
                    $row['tem_site'],
                    (string) $row['cliente_avaliacao'],
                ], $report['table_rows'])
            );
        }

        $this->line(sprintf(
            'Donos encontrados: %d (Alta: %d | Média: %d)',
            $report['owners']['total'],
            $report['owners']['alta'],
            $report['owners']['media'],
        ));

        if (!empty($report['discards']['by_reason'])) {
            $this->line('Descartes por motivo:');
            foreach ($report['discards']['by_reason'] as $reason => $count) {
                $this->line("  - {$reason}: {$count}");
            }
        }

        if ($campaign->status === ProspectingCampaign::STATUS_FAILED) {
            $this->error('Campanha falhou: ' . ($campaign->last_error ?: 'erro desconhecido.'));
            return self::FAILURE;
        }

        if ($campaign->status === ProspectingCampaign::STATUS_BUDGET_STOPPED) {
            $this->warn(sprintf(
                'Interrompida pelo teto de orçamento (US$ %.2f). Gasto total: US$ %.4f.',
                $report['costs']['cap_usd'],
                $report['costs']['spent_usd'],
            ));
        }

        if ($campaign->status === ProspectingCampaign::STATUS_AWAITING_APPROVAL) {
            $this->info(sprintf(
                'Projeção para %d empresas: US$ %.4f. Para continuar: php artisan crm:prospect --campaign=%d --approve (ou --finish para encerrar aqui).',
                $campaign->target_count,
                $report['costs']['projected_usd'],
                $campaign->id,
            ));
        }

        return self::SUCCESS;
    }
}
