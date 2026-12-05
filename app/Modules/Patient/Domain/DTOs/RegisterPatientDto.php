<?php

declare(strict_types=1);

namespace App\Modules\Patient\Domain\DTOs;

final readonly class RegisterPatientDto
{
    public function __construct(
        public string $fullName,
        public string $gender,
        public string $registeredByUserId,
        public ?string $userId = null,
        public ?string $motherName = null,
        public ?string $birthPlace = null,
        public ?string $birthDate = null,
        public ?string $nik = null,
        public ?string $motherNik = null,
        public ?string $bpjsNumber = null,
        public ?string $religionCode = null,
        public ?string $maritalStatusCode = null,
        public ?string $educationCode = null,
        public ?string $occupationCode = null,
        public ?string $ethnicity = null,
        public string $languageCode = 'id',
        public string $citizenship = 'WNI',
        public string $countryCode = 'ID',
        public ?string $ktpAddressLine = null,
        public ?string $ktpRt = null,
        public ?string $ktpRw = null,
        public ?string $ktpVillageCode = null,
        public ?string $ktpDistrictCode = null,
        public ?string $ktpCityCode = null,
        public ?string $ktpProvinceCode = null,
        public ?string $ktpPostalCode = null,
        public bool $domicileSameAsKtp = true,
        public ?string $domicileAddressLine = null,
        public ?string $domicileRt = null,
        public ?string $domicileRw = null,
        public ?string $domicileVillageCode = null,
        public ?string $domicileDistrictCode = null,
        public ?string $domicileCityCode = null,
        public ?string $domicileProvinceCode = null,
        public ?string $domicilePostalCode = null,
        public ?string $mobilePhone = null,
        public ?string $homePhone = null,
        public ?string $email = null,
        public bool $isNewborn = false,
        public ?int $multipleBirthOrder = null,
        public bool $isUnknownIdentity = false,
        public ?string $emergencyContactName = null,
        public ?string $emergencyContactRelationship = null,
        public ?string $emergencyContactPhone = null,
    ) {}
}
