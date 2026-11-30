<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CrmContact extends Model
{
    public const STATUSES = ['novo', 'contatado', 'interessado', 'descartado'];
    public const CONFIDENCES = ['Alta', 'Média'];
    public const WEBSITE_FLAGS = ['Não', 'Só Instagram', 'Sim'];
    public const FILTER_KEYS = ['search', 'tag', 'niche', 'owner_confidence', 'has_website', 'status', 'campaign_id'];
    public const VALID_BR_DDDS = [
        '11', '12', '13', '14', '15', '16', '17', '18', '19',
        '21', '22', '24', '27', '28',
        '31', '32', '33', '34', '35', '37', '38',
        '41', '42', '43', '44', '45', '46', '47', '48', '49',
        '51', '53', '54', '55',
        '61', '62', '63', '64', '65', '66', '67', '68', '69',
        '71', '73', '74', '75', '77', '79',
        '81', '82', '83', '84', '85', '86', '87', '88', '89',
        '91', '92', '93', '94', '95', '96', '97', '98', '99',
    ];

    protected $fillable = [
        'company_name',
        'primary_phone',
        'secondary_phone',
        'address',
        'website',
        'source',
        'tag',
        'niche',
        'owner_name',
        'owner_confidence',
        'owner_source',
        'instagram_handle',
        'instagram_active_30d',
        'cnpj',
        'google_rating',
        'google_reviews_count',
        'has_website',
        'google_maps_url',
        'review_customer_name',
        'review_praised_service',
        'campaign_id',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'instagram_active_30d' => 'boolean',
            'google_rating' => 'float',
            'google_reviews_count' => 'integer',
            'campaign_id' => 'integer',
        ];
    }

    public function campaign()
    {
        return $this->belongsTo(ProspectingCampaign::class, 'campaign_id');
    }

    protected static function booted(): void
    {
        static::saving(function (self $contact) {
            $contact->company_name = trim((string) $contact->company_name);
            $contact->company_name_normalized = self::normalizeCompanyName($contact->company_name);

            $canonicalDigits = self::normalizeBrazilianMobileDigits($contact->primary_phone);
            if ($canonicalDigits !== null) {
                $contact->primary_phone_digits = $canonicalDigits;
                $contact->primary_phone = self::formatBrazilianMobile($canonicalDigits);
            } else {
                $contact->primary_phone_digits = preg_replace('/\D/', '', (string) $contact->primary_phone) ?? '';
            }

            $ownerName = trim((string) ($contact->owner_name ?? ''));
            $contact->owner_name = $ownerName !== '' ? $ownerName : null;

            if ($contact->owner_name === null || !in_array($contact->owner_confidence, self::CONFIDENCES, true)) {
                $contact->owner_name = null;
                $contact->owner_confidence = null;
                $contact->owner_source = null;
            }

            $contact->contact_name = self::resolveContactName(
                $contact->owner_name,
                $contact->owner_confidence,
                $contact->company_name
            );

            $contact->source = trim((string) ($contact->source ?? '')) ?: 'Google Maps';
            $contact->tag = trim((string) ($contact->tag ?? '')) ?: 'lista-maps';
            $contact->status = in_array($contact->status, self::STATUSES, true) ? $contact->status : 'novo';
            $contact->has_website = in_array($contact->has_website, self::WEBSITE_FLAGS, true) ? $contact->has_website : 'Não';

            if ($contact->instagram_handle !== null) {
                $handle = ltrim(trim($contact->instagram_handle), '@');
                $contact->instagram_handle = $handle !== '' ? '@' . $handle : null;
            }

            if ($contact->website !== null) {
                $website = trim($contact->website);
                $contact->website = $website !== '' ? $website : null;
            }
        });
    }

    public static function normalizeCompanyName(string $name): string
    {
        $ascii = Str::ascii(trim($name));
        $lower = mb_strtolower($ascii, 'UTF-8');
        $clean = preg_replace('/[^a-z0-9]+/', ' ', $lower) ?? '';

        return trim(preg_replace('/\s+/', ' ', $clean) ?? '');
    }

    /**
     * Normalizes a Brazilian mobile number to 13 canonical digits: 55 + DDD (2) + 9XXXXXXXX (9).
     * Returns null if the number is not a valid Brazilian mobile phone.
     */
    public static function normalizeBrazilianMobileDigits(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        // Remove international 00 prefix or leading carrier 0
        if (str_starts_with($digits, '0055') && strlen($digits) === 15) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 12) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 11) {
            $digits = '55' . $digits;
        }

        if (strlen($digits) !== 13 || !str_starts_with($digits, '55')) {
            return null;
        }

        $ddd = substr($digits, 2, 2);
        $subscriber = substr($digits, 4, 9);

        if (!in_array($ddd, self::VALID_BR_DDDS, true)) {
            return null;
        }

        // Mobile numbers must have 9 digits starting with 9
        if ($subscriber[0] !== '9') {
            return null;
        }

        return $digits;
    }

    public static function formatBrazilianMobile(?string $phone): ?string
    {
        $digits = self::normalizeBrazilianMobileDigits($phone);
        if ($digits === null) {
            return null;
        }

        $ddd = substr($digits, 2, 2);
        $first = substr($digits, 4, 5);
        $last = substr($digits, 9, 4);

        return "+55 {$ddd} {$first}-{$last}";
    }

    public static function resolveContactName(?string $ownerName, ?string $ownerConfidence, string $companyName): string
    {
        $cleanOwner = trim((string) ($ownerName ?? ''));
        if ($cleanOwner !== '' && in_array($ownerConfidence, self::CONFIDENCES, true)) {
            return $cleanOwner;
        }

        return trim($companyName);
    }

    /**
     * Finds duplicate contacts colliding on normalized phone and/or normalized company name.
     *
     * @return array{phone: ?self, company_name: ?self}
     */
    public static function findDuplicates(?string $phone, ?string $companyName, ?int $ignoreId = null): array
    {
        $phoneDigits = self::normalizeBrazilianMobileDigits($phone);
        $normalizedName = $companyName !== null ? self::normalizeCompanyName($companyName) : '';

        $byPhone = null;
        if ($phoneDigits !== null) {
            $byPhone = self::query()
                ->when($ignoreId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
                ->where('primary_phone_digits', $phoneDigits)
                ->first();
        }

        $byName = null;
        if ($normalizedName !== '') {
            $byName = self::query()
                ->when($ignoreId !== null, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
                ->where('company_name_normalized', $normalizedName)
                ->first();
        }

        return [
            'phone' => $byPhone,
            'company_name' => $byName,
        ];
    }

    public static function findDuplicate(?string $phone, ?string $companyName, ?int $ignoreId = null): ?self
    {
        $duplicates = self::findDuplicates($phone, $companyName, $ignoreId);

        return $duplicates['phone'] ?? $duplicates['company_name'];
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $searchDigits = preg_replace('/\D/', '', $search) ?? '';
            $searchNormalized = self::normalizeCompanyName($search);

            $query->where(function (Builder $q) use ($search, $searchDigits, $searchNormalized) {
                $q->where('contact_name', 'LIKE', "%{$search}%")
                    ->orWhere('company_name', 'LIKE', "%{$search}%")
                    ->orWhere('owner_name', 'LIKE', "%{$search}%")
                    ->orWhere('primary_phone', 'LIKE', "%{$search}%")
                    ->orWhere('secondary_phone', 'LIKE', "%{$search}%")
                    ->orWhere('cnpj', 'LIKE', "%{$search}%")
                    ->orWhere('instagram_handle', 'LIKE', "%{$search}%");

                if ($searchNormalized !== '') {
                    $q->orWhere('company_name_normalized', 'LIKE', "%{$searchNormalized}%");
                }

                if ($searchDigits !== '') {
                    $q->orWhere('primary_phone_digits', 'LIKE', "%{$searchDigits}%");

                    if (strlen($searchDigits) === 14) {
                        $formattedCnpj = preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $searchDigits);
                        $q->orWhere('cnpj', 'LIKE', "%{$formattedCnpj}%");
                    }
                }
            });
        }

        $ownerConfidence = trim((string) ($filters['owner_confidence'] ?? ''));
        if ($ownerConfidence === 'none') {
            $query->whereNull('owner_confidence');
        } elseif ($ownerConfidence !== '') {
            $query->where('owner_confidence', $ownerConfidence);
        }

        foreach (['tag', 'niche', 'has_website', 'status', 'campaign_id'] as $field) {
            $value = trim((string) ($filters[$field] ?? ''));
            if ($value !== '') {
                $query->where($field, $value);
            }
        }

        return $query;
    }
}
