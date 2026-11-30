<?php

namespace App\Http\Controllers;

use App\Models\ProspectingCampaign;
use App\Services\Prospecting\CampaignReportBuilder;
use App\Services\Prospecting\ProspectingCampaignRunner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SuperAdminProspectingCampaignController extends Controller
{
    public function index(): View
    {
        $campaigns = ProspectingCampaign::query()
            ->latest('id')
            ->paginate(12);

        return view('superadmin.crm.campaigns.index', [
            'campaigns' => $campaigns,
            'defaultNiches' => implode(', ', ProspectingCampaign::DEFAULT_NICHES),
            'defaultRegion' => ProspectingCampaign::DEFAULT_REGION,
        ]);
    }

    public function store(Request $request, ProspectingCampaignRunner $runner): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'niches' => ['nullable', 'string', 'max:1000'],
            'region' => ['required', 'string', 'max:255'],
            'target_count' => ['required', 'integer', 'min:1', 'max:100'],
            'pilot_count' => ['required', 'integer', 'min:1', 'lte:target_count'],
            'budget_cap_usd' => ['required', 'numeric', 'min:0.05', 'max:10'],
        ], [
            'name.required' => 'Informe um nome para a campanha.',
            'pilot_count.lte' => 'O lote piloto não pode ser maior que a meta total.',
        ]);

        $nichesInput = trim((string) ($validated['niches'] ?? ''));
        $niches = $nichesInput !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $nichesInput)), fn (string $n) => $n !== ''))
            : ProspectingCampaign::DEFAULT_NICHES;

        $campaign = ProspectingCampaign::create([
            'name' => $validated['name'],
            'niches' => $niches,
            'region' => $validated['region'],
            'target_count' => (int) $validated['target_count'],
            'pilot_count' => (int) $validated['pilot_count'],
            'budget_cap_micro' => (int) round(((float) $validated['budget_cap_usd']) * 1_000_000),
            'status' => ProspectingCampaign::STATUS_PENDING,
        ]);

        $campaign = $runner->runPilot($campaign);

        if ($campaign->status === ProspectingCampaign::STATUS_FAILED) {
            return redirect()
                ->route('superadmin.crm.campaigns.show', $campaign)
                ->with('error', 'A campanha falhou ao consultar a Treg: ' . ($campaign->last_error ?: 'erro desconhecido.'));
        }

        $message = match ($campaign->status) {
            ProspectingCampaign::STATUS_AWAITING_APPROVAL => sprintf(
                'Lote piloto concluído: %d empresas válidas cadastradas (US$ %.4f gasto; projeção de US$ %.4f para %d). Aprove para continuar.',
                $campaign->valid_created_count,
                $campaign->spentUsd(),
                $campaign->projectedTotalUsd(),
                $campaign->target_count
            ),
            ProspectingCampaign::STATUS_BUDGET_STOPPED => sprintf(
                'Campanha pausada no teto de orçamento (US$ %.4f gastos). %d empresas válidas preservadas.',
                $campaign->spentUsd(),
                $campaign->valid_created_count
            ),
            default => sprintf(
                'Campanha finalizada com %d empresas válidas cadastradas (US$ %.4f gastos).',
                $campaign->valid_created_count,
                $campaign->spentUsd()
            ),
        };

        return redirect()
            ->route('superadmin.crm.campaigns.show', $campaign)
            ->with('success', $message);
    }

    public function show(ProspectingCampaign $campaign, CampaignReportBuilder $reportBuilder): View
    {
        $report = $reportBuilder->build($campaign);

        return view('superadmin.crm.campaigns.show', [
            'campaign' => $campaign,
            'report' => $report,
        ]);
    }

    public function finish(ProspectingCampaign $campaign, ProspectingCampaignRunner $runner): RedirectResponse
    {
        if (!$runner->finish($campaign)) {
            return redirect()
                ->route('superadmin.crm.campaigns.show', $campaign)
                ->with('error', 'Apenas campanhas pausadas no piloto podem ser encerradas manualmente.');
        }

        return redirect()
            ->route('superadmin.crm.campaigns.show', $campaign)
            ->with('success', "Campanha encerrada com {$campaign->valid_created_count} contatos válidos do lote piloto.");
    }

    public function approve(ProspectingCampaign $campaign, ProspectingCampaignRunner $runner): RedirectResponse
    {
        if ($campaign->status !== ProspectingCampaign::STATUS_AWAITING_APPROVAL) {
            return redirect()
                ->route('superadmin.crm.campaigns.show', $campaign)
                ->with('error', 'Esta campanha não está aguardando aprovação.');
        }

        $campaign = $runner->approveAndContinue($campaign);

        if ($campaign->status === ProspectingCampaign::STATUS_FAILED) {
            return redirect()
                ->route('superadmin.crm.campaigns.show', $campaign)
                ->with('error', 'A continuação da campanha falhou: ' . ($campaign->last_error ?: 'erro desconhecido.'));
        }

        if ($campaign->status === ProspectingCampaign::STATUS_RUNNING_FULL) {
            return redirect()
                ->route('superadmin.crm.campaigns.show', $campaign)
                ->with('error', 'Esta campanha já está em execução no momento.');
        }

        $message = $campaign->status === ProspectingCampaign::STATUS_BUDGET_STOPPED
            ? sprintf(
                'Execução interrompida antes de ultrapassar o teto de US$ %.2f (gasto real: US$ %.4f). Total cadastrado: %d.',
                $campaign->budgetCapUsd(),
                $campaign->spentUsd(),
                $campaign->valid_created_count
            )
            : sprintf(
                'Campanha concluída! %d empresas válidas cadastradas (gasto total: US$ %.4f).',
                $campaign->valid_created_count,
                $campaign->spentUsd()
            );

        return redirect()
            ->route('superadmin.crm.campaigns.show', $campaign)
            ->with('success', $message);
    }
}
