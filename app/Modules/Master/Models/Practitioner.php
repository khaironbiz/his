<?php

declare(strict_types=1);

namespace App\Modules\Master\Models;

use App\Modules\IAM\Models\User;
use App\Modules\Master\Domain\Enums\PractitionerCredentialStatus;
use App\Modules\Master\Domain\Enums\PractitionerEmploymentType;
use App\Shared\Models\BaseTenantModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Practitioner extends BaseTenantModel
{
    protected $table = 'master.practitioners';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'profession_id',
        'full_name',
        'prefix_title',
        'suffix_title',
        'nik_encrypted',
        'nik_hash',
        'gender',
        'birth_date',
        'phone',
        'email',
        'str_number',
        'str_issued_at',
        'str_valid_until',
        'str_is_lifetime',
        'sip_number',
        'sip_issued_at',
        'sip_valid_until',
        'ihs_practitioner_id',
        'bpjs_dpjp_code',
        'specialty',
        'specialty_code',
        'employment_type',
        'is_active',
        'fhir_id',
        'fhir_payload',
    ];

    protected $hidden = [
        'nik_encrypted',
        'nik_hash',
    ];

    protected function casts(): array
    {
        return [
            'nik_encrypted' => 'encrypted',
            'birth_date' => 'date',
            'str_issued_at' => 'date',
            'str_valid_until' => 'date',
            'str_is_lifetime' => 'boolean',
            'sip_issued_at' => 'date',
            'sip_valid_until' => 'date',
            'employment_type' => PractitionerEmploymentType::class,
            'is_active' => 'boolean',
            'fhir_payload' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Profession, $this>
     */
    public function profession(): BelongsTo
    {
        return $this->belongsTo(Profession::class, 'profession_id');
    }

    /**
     * @return HasMany<PractitionerRole, $this>
     */
    public function practitionerRoles(): HasMany
    {
        return $this->hasMany(PractitionerRole::class, 'practitioner_id');
    }

    /**
     * @return HasOne<PractitionerRole, $this>
     */
    public function primaryRole(): HasOne
    {
        return $this->hasOne(PractitionerRole::class, 'practitioner_id')
            ->where('is_primary', true)
            ->where('is_active', true);
    }

    /**
     * @param  Builder<Practitioner>  $query
     * @return Builder<Practitioner>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Returns formatted display name combining prefix title, full name, and suffix title.
     */
    public function formattedName(): string
    {
        $name = trim($this->full_name);

        if ($this->prefix_title !== null && trim($this->prefix_title) !== '') {
            $name = trim($this->prefix_title).' '.$name;
        }

        if ($this->suffix_title !== null && trim($this->suffix_title) !== '') {
            $name .= ', '.trim($this->suffix_title);
        }

        return $name;
    }

    /**
     * Returns masked NIK (e.g. 3201••••••••0004) for safe UI display without exposing full PII.
     */
    public function maskedNik(): ?string
    {
        $nik = $this->nik_encrypted;
        if (! is_string($nik) || strlen($nik) < 8) {
            return null;
        }

        return substr($nik, 0, 4).str_repeat('•', max(4, strlen($nik) - 8)).substr($nik, -4);
    }

    /**
     * Computes STR/SIP credential compliance status for clinical alerting & KPI cards.
     */
    public function credentialStatus(?Carbon $today = null): PractitionerCredentialStatus
    {
        $today ??= Carbon::today();
        $soonThreshold = $today->copy()->addDays(90);

        $strExpired = ! $this->str_is_lifetime
            && $this->str_valid_until !== null
            && $this->str_valid_until->lt($today);

        $sipExpired = $this->sip_valid_until !== null
            && $this->sip_valid_until->lt($today);

        if ($strExpired || $sipExpired) {
            return PractitionerCredentialStatus::EXPIRED;
        }

        $strExpiringSoon = ! $this->str_is_lifetime
            && $this->str_valid_until !== null
            && $this->str_valid_until->lte($soonThreshold);

        $sipExpiringSoon = $this->sip_valid_until !== null
            && $this->sip_valid_until->lte($soonThreshold);

        if ($strExpiringSoon || $sipExpiringSoon) {
            return PractitionerCredentialStatus::EXPIRING_SOON;
        }

        $isClinical = $this->relationLoaded('profession')
            ? (bool) ($this->profession?->is_clinical ?? true)
            : true;

        if ($isClinical && (blank($this->str_number) || blank($this->sip_number))) {
            return PractitionerCredentialStatus::INCOMPLETE;
        }

        return PractitionerCredentialStatus::VALID;
    }
}
