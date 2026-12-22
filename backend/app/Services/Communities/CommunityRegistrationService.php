<?php

namespace App\Services\Communities;

use App\Models\Community;
use App\Models\CommunityEnrollment;
use App\Models\CommunityPeriod;
use App\Models\PriceCategory;
use App\Models\Registration;
use App\Services\Campaign\RegistrationCampaignService;
use App\Services\RegistrationService;
use App\Support\IndonesianPhone;
use App\Support\RegistrationIdentity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CommunityRegistrationService
{
    /** @param array<string, mixed> $validated */
    public function register(array $validated): Registration
    {
        if (! config('communities.enabled')) {
            throw new InvalidArgumentException('Pendaftaran komunitas belum dibuka.');
        }

        app(RegistrationCampaignService::class)->assertOpen();

        $edition = (string) ($validated['edition'] ?? 'reguler');

        if (! in_array($edition, ['reguler', 'kampung', 'vip'], true) || ($validated['institution_type'] ?? null) !== 'KOMUNITAS') {
            throw new InvalidArgumentException('Pendaftaran komunitas tidak tersedia untuk edisi atau kategori ini.');
        }

        if ($edition === RegistrationService::KAMPUNG_EDITION && ! ($validated['kampung_eligibility_confirmed'] ?? false)) {
            throw new InvalidArgumentException('Pernyataan warga non-pelajar dan domisili wajib disetujui.');
        }

        foreach (['community_id', 'period_id'] as $requiredField) {
            if (empty($validated[$requiredField])) {
                throw new InvalidArgumentException("Field {$requiredField} wajib diisi.");
            }
        }

        $hashes = RegistrationIdentity::hashesFor(
            $validated['nik'] ?? null,
            $validated['name'] ?? null,
            $validated['phone_number'] ?? null,
        );

        return RegistrationIdentity::guard($hashes, function () use ($validated, $edition): Registration {
            return DB::transaction(function () use ($validated, $edition): Registration {
                $period = CommunityPeriod::query()->lockForUpdate()->find($validated['period_id']);
                $community = Community::query()->where('is_active', true)->find($validated['community_id']);
                $price = PriceCategory::query()->where('slug', $edition)->active()->first();

                if ($period === null || $period->status !== 'open') {
                    throw new InvalidArgumentException('Periode komunitas tidak sedang dibuka.');
                }

                if ($community === null || $price === null) {
                    throw new InvalidArgumentException('Komunitas tidak valid atau tidak aktif.');
                }

                $phone = IndonesianPhone::normalizeWhatsAppTarget((string) $validated['phone_number']);
                if ($phone === '' || strlen($phone) < 11) {
                    throw new InvalidArgumentException('Nomor WhatsApp tidak valid.');
                }

                $registration = Registration::create([
                    'batch_id' => null,
                    'district_id' => $validated['district_id'],
                    'education_level' => $validated['education_level'],
                    'institution_type' => 'KOMUNITAS',
                    'name' => $validated['name'],
                    'phone_number' => $phone,
                    'email' => $validated['email'] ?? null,
                    'nik' => $validated['nik'] ?? null,
                    'address' => $validated['address'] ?? null,
                    'school_name' => $community->name,
                    'registration_code' => null,
                    'payment_order_id' => strtoupper((string) config('services.hub.program')).'-COM-'.Str::upper(Str::random(24)),
                    'payment_expires_at' => now()->addHours(24),
                    'page_number' => null,
                    'edition' => $edition,
                    'base_price' => $price->amount,
                    'total_payment' => $price->amount,
                    'payment_status' => 'pending',
                    'kampung_eligibility_confirmed_at' => $edition === RegistrationService::KAMPUNG_EDITION ? now() : null,
                    'kampung_declaration_version' => $edition === RegistrationService::KAMPUNG_EDITION ? RegistrationService::KAMPUNG_DECLARATION_VERSION : null,
                ]);

                CommunityEnrollment::create([
                    'registration_id' => $registration->id,
                    'community_id' => $community->id,
                    'period_id' => $period->id,
                ]);

                return $registration->load('communityEnrollment.community');
            });
        });
    }
}
