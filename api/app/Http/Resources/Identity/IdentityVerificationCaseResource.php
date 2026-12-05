<?php

namespace App\Http\Resources\Identity;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class IdentityVerificationCaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'requested_program_id' => $this->requested_program_id,
            'has_national_id' => $this->resource->getRawOriginal('national_id_ciphertext') !== null,
            'has_birth_date' => $this->birth_date !== null,
            'has_mobile' => $this->submitted_mobile !== null,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'submitted_at' => $this->submitted_at?->toISOString(),
            'decided_at' => $this->decided_at?->toISOString(),
        ];
    }
}
