<?php

namespace App\Modules\Users\Services;

use App\Modules\Users\Models\CustomerAddress;
use App\Modules\Users\Models\User;
use Illuminate\Support\Facades\DB;

class CustomerAddressService
{
    public function delete(CustomerAddress $address): void
    {
        DB::transaction(function () use ($address) {
            $lockedUser = User::query()
                ->whereKey($address->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            $address = $lockedUser->addresses()
                ->whereKey($address->id)
                ->firstOrFail();

            $wasDefault = $address->is_default;

            $address->delete();

            if (! $wasDefault) {
                return;
            }

            $oldestAddress = $lockedUser->addresses()
                ->orderBy('created_at')
                ->orderBy('id')
                ->first();

            if ($oldestAddress) {
                $oldestAddress->update([
                    'is_default' => true,
                ]);
            }
        });
    }

    public function create(User $user, array $data): CustomerAddress
    {
        return DB::transaction(function () use ($user, $data) {
            $lockedUser = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasDefault = $lockedUser->defaultAddress()->exists();

            $isDefault = ! $hasDefault || ($data['is_default'] ?? false);

            if ($isDefault && $hasDefault) {
                $lockedUser->addresses()
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $allowedFields = [
                'label',
                'recipient_name',
                'phone',
                'country',
                'city',
                'state',
                'street',
                'building',
                'apartment',
                'postal_code',
                'latitude',
                'longitude',
                'is_default',
            ];

            $attributes = array_intersect_key(
                $data,
                array_flip($allowedFields)
            );

            $attributes['is_default'] = $isDefault;

            return $lockedUser->addresses()->create($attributes);
        });
    }

    public function setDefault(
        User $user,
        CustomerAddress $address
    ): CustomerAddress {
        return DB::transaction(function () use ($user, $address) {

            $lockedUser = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $targetAddress = $lockedUser->addresses()
                ->whereKey($address->id)
                ->firstOrFail();

            if ($targetAddress->is_default) {
                return $targetAddress;
            }

            $lockedUser->addresses()
                ->where('is_default', true)
                ->update([
                    'is_default' => false,
                ]);

            $targetAddress->update([
                'is_default' => true,
            ]);

            return $targetAddress->refresh();
        });
    }

    public function update(
        User $user,
        CustomerAddress $address,
        array $data
    ): CustomerAddress {
        return DB::transaction(function () use ($user, $address, $data) {

            $lockedUser = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $targetAddress = $lockedUser->addresses()
                ->whereKey($address->id)
                ->firstOrFail();

            $allowedFields = [
                'label',
                'recipient_name',
                'phone',
                'country',
                'city',
                'state',
                'street',
                'building',
                'apartment',
                'postal_code',
                'latitude',
                'longitude',
            ];

            $attributes = array_intersect_key(
                $data,
                array_flip($allowedFields)
            );

            $targetAddress->update($attributes);

            return $targetAddress->refresh();
        });
    }
}
