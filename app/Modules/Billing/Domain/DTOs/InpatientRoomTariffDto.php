<?php

declare(strict_types=1);

namespace App\Modules\Billing\Domain\DTOs;

use App\Modules\Billing\Domain\Enums\InpatientCareClass;

final readonly class InpatientRoomTariffDto
{
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        public InpatientCareClass $careClass,
        public float $amount,
        public bool $isActive,
        public ?string $effectiveFrom = null,
        public ?string $effectiveTo = null,
    ) {}

    public function formattedAmount(): string
    {
        return 'Rp '.number_format($this->amount, 0, ',', '.');
    }

    public function displayLabel(): string
    {
        return sprintf(
            '%s — %s (%s / malam)',
            $this->careClass->label(),
            $this->name,
            $this->formattedAmount(),
        );
    }
}
