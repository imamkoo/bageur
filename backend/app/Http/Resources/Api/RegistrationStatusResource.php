<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RegistrationStatusResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $allocationState = 'allocated';
        if ($this->registration_code === null) {
            if ($this->payment_status === 'pending') {
                $allocationState = 'awaiting_payment';
            } elseif ($this->payment_status === 'success') {
                $allocationState = 'awaiting_allocation';
            } elseif ($this->payment_status === 'payment_exception_needs_review') {
                $allocationState = 'payment_review';
            } elseif ($this->payment_status === 'canceled' || $this->payment_status === 'failed') {
                $allocationState = 'canceled';
            } else {
                $allocationState = 'awaiting_payment';
            }
        }

        $communityName = $this->relationLoaded('communityEnrollment')
            ? ($this->communityEnrollment?->relationLoaded('community') ? $this->communityEnrollment?->community?->name : null)
            : null;

        return [
            'id' => $this->id,
            'registration_code' => $this->registration_code,
            'payment_reference' => $this->payment_order_id,
            'payment_expires_at' => $this->payment_expires_at?->toDateTimeString(),
            'allocation_state' => $allocationState,
            'community_name' => $communityName,
            'name' => $this->name,
            'school_name' => $this->school_name,
            'edition' => $this->edition,
            'education_level' => $this->education_level,
            'page_number' => $this->page_number,
            'status' => $this->payment_status,
            'total_payment' => $this->total_payment,
            'district' => $this->whenLoaded('district', fn () => $this->district?->name),
            'batch' => $this->whenLoaded('batch', fn () => $this->batch?->name),
            'created_at' => $this->created_at?->toDateTimeString(),
            'updated_at' => $this->updated_at?->toDateTimeString(),
        ];
    }
}
