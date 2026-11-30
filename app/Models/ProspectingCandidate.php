<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProspectingCandidate extends Model
{
    public const STATUS_CREATED = 'created';
    public const STATUS_DISCARDED = 'discarded';
    public const STATUS_DUPLICATE = 'duplicate';
    public const STATUS_NO_CONTACT = 'no_contact';

    protected $fillable = [
        'campaign_id',
        'company_name',
        'company_name_normalized',
        'google_maps_url',
        'niche',
        'has_website',
        'status',
        'discard_reason',
        'contact_id',
        'cost_micro',
    ];

    protected function casts(): array
    {
        return [
            'campaign_id' => 'integer',
            'contact_id' => 'integer',
            'cost_micro' => 'integer',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(ProspectingCampaign::class, 'campaign_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(CrmContact::class, 'contact_id');
    }
}
