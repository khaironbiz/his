<?php

declare(strict_types=1);

namespace App\Modules\Clinical\Http\Requests;

use App\Modules\Clinical\Domain\DTOs\CreateSoapNoteDto;
use App\Modules\Clinical\Models\Encounter;
use Illuminate\Foundation\Http\FormRequest;

final class StoreSoapNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(['dokter', 'perawat', 'admin']) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subjective' => ['required', 'string', 'max:4000'],
            'objective' => ['nullable', 'string', 'max:4000'],
            'assessment' => ['required', 'string', 'max:4000'],
            'plan' => ['required', 'string', 'max:4000'],
        ];
    }

    public function toDto(Encounter $encounter): CreateSoapNoteDto
    {
        return new CreateSoapNoteDto(
            encounterId: $encounter->id,
            authorId: (string) $this->user()->id,
            subjective: $this->validated('subjective'),
            objective: $this->validated('objective'),
            assessment: $this->validated('assessment'),
            plan: $this->validated('plan'),
            verifyAsDpjp: $this->user()?->hasRole('dokter') ?? false,
        );
    }
}
