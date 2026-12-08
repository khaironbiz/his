<?php

declare(strict_types=1);

namespace App\Modules\Master\Http\Requests;

use App\Modules\Master\Domain\DTOs\SaveDocumentSequenceDto;
use App\Modules\Master\Models\DocumentSequence;
use App\Shared\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreDocumentSequenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if (is_string($this->input('doc_type'))) {
            $merged['doc_type'] = strtoupper(trim($this->input('doc_type')));
        }

        if ($this->has('prefix')) {
            $rawPrefix = $this->input('prefix');
            $merged['prefix'] = is_string($rawPrefix) ? trim($rawPrefix) : '';
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tenantId = TenantContext::id();
        /** @var DocumentSequence|null $current */
        $current = $this->route('documentSequence');

        $year = is_numeric($this->input('year')) ? (int) $this->input('year') : 0;
        $month = is_numeric($this->input('month')) ? (int) $this->input('month') : 0;

        return [
            'doc_type' => [
                'required',
                'string',
                'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique(DocumentSequence::class, 'doc_type')
                    ->where('tenant_id', $tenantId)
                    ->where('year', $year)
                    ->where('month', $month)
                    ->ignore($current?->id),
            ],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:0', 'max:12'],
            'prefix' => ['nullable', 'string', 'max:24'],
            'last_number' => ['required', 'integer', 'min:0', 'max:999999999'],
            'force_counter_override' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'doc_type.regex' => 'Kode jenis dokumen hanya boleh berisi huruf kapital, angka, garis bawah (_), atau tanda hubung (-).',
            'doc_type.unique' => 'Kombinasi jenis dokumen, tahun, dan bulan tersebut sudah terdaftar pada rumah sakit ini.',
        ];
    }

    public function toDto(): SaveDocumentSequenceDto
    {
        $v = $this->validated();

        return new SaveDocumentSequenceDto(
            docType: strtoupper(trim((string) $v['doc_type'])),
            year: (int) $v['year'],
            month: (int) $v['month'],
            prefix: isset($v['prefix']) ? trim((string) $v['prefix']) : '',
            lastNumber: (int) $v['last_number'],
            forceCounterOverride: (bool) ($v['force_counter_override'] ?? false),
        );
    }
}
