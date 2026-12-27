<?php

namespace Tests\Feature\Modules\Users;

use App\Modules\Users\Models\CustomerAddress;
use App\Modules\Users\Models\User;
use App\Modules\Users\Services\CustomerAddressService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_customer_address(): void
    {
        $user = User::factory()->create();

        $address = $user->addresses()->create([
            'label' => 'Home',
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'state' => 'Hama Governorate',
            'street' => 'Tahrir Street',
            'building' => '12A',
            'apartment' => '3',
            'postal_code' => '11511',
            'latitude' => 30.0444196,
            'longitude' => 31.2357116,
            'is_default' => false,
        ]);

        $this->assertInstanceOf(CustomerAddress::class, $address);

        $this->assertEquals($user->id, $address->user_id);

        $this->assertTrue(
            $user->addresses()->whereKey($address->id)->exists()
        );

        $this->assertTrue($address->user->is($user));
    }

    public function test_user_can_have_multiple_addresses(): void
    {
        $user = User::factory()->create();

        $firstAddress = $user->addresses()->create([
            'label' => 'Home',
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'state' => 'Hama Governorate',
            'street' => 'Tahrir Street',
            'building' => '12A',
            'apartment' => '3',
            'postal_code' => '11511',
            'latitude' => 30.0444196,
            'longitude' => 31.2357116,
            'is_default' => false,
        ]);

        $secondAddress = $user->addresses()->create([
            'label' => 'Work',
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201111111111',
            'country' => 'SY',
            'city' => 'Damascus',
            'state' => 'Damascus Governorate',
            'street' => 'Baghdad Street',
            'building' => '5B',
            'apartment' => '10',
            'postal_code' => '21500',
            'latitude' => 33.5136743,
            'longitude' => 36.2764523,
            'is_default' => false,
        ]);

        $this->assertEquals(2, $user->addresses()->count());

        $this->assertTrue(
            $user->addresses()->whereKey($firstAddress->id)->exists()
        );

        $this->assertTrue(
            $user->addresses()->whereKey($secondAddress->id)->exists()
        );

        $this->assertTrue($firstAddress->user->is($user));
        $this->assertTrue($secondAddress->user->is($user));
    }

    public function test_user_can_retrieve_default_address(): void
    {
        $user = User::factory()->create();

        $defaultAddress = $user->addresses()->create([
            'label' => 'Home',
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'state' => 'Hama Governorate',
            'street' => 'Tahrir Street',
            'building' => '12A',
            'apartment' => '3',
            'postal_code' => '11511',
            'latitude' => 30.0444196,
            'longitude' => 31.2357116,
            'is_default' => true,
        ]);

        $otherAddress = $user->addresses()->create([
            'label' => 'Work',
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201111111111',
            'country' => 'SY',
            'city' => 'Damascus',
            'state' => 'Damascus Governorate',
            'street' => 'Baghdad Street',
            'building' => '5B',
            'apartment' => '10',
            'postal_code' => '21500',
            'latitude' => 33.5136743,
            'longitude' => 36.2764523,
            'is_default' => false,
        ]);

        $retrievedDefault = $user->defaultAddress()->first();

        $this->assertInstanceOf(CustomerAddress::class, $retrievedDefault);

        $this->assertEquals($defaultAddress->id, $retrievedDefault->id);

        $this->assertNotEquals($otherAddress->id, $retrievedDefault->id);

        $this->assertTrue($retrievedDefault->is_default);

        $this->assertTrue($retrievedDefault->user->is($user));

        $this->assertEquals(1, $user->defaultAddress()->count());
    }

    public function test_user_cannot_have_multiple_default_addresses(): void
    {
        $user = User::factory()->create();

        $firstDefault = $user->addresses()->create([
            'label' => 'Home',
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'state' => 'Hama Governorate',
            'street' => 'Tahrir Street',
            'is_default' => true,
        ]);

        try {
            $user->addresses()->create([
                'label' => 'Work',
                'recipient_name' => 'Ali Alhamwi',
                'phone' => '+201111111111',
                'country' => 'SY',
                'city' => 'Damascus',
                'state' => 'Damascus Governorate',
                'street' => 'Baghdad Street',
                'is_default' => true,
            ]);

            $this->fail('Expected QueryException was not thrown.');
        } catch (QueryException) {
            // Expected database constraint violation.
        }

        $this->assertSame(
            1,
            $user->addresses()->where('is_default', true)->count()
        );

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $firstDefault->id,
            'is_default' => true,
        ]);

        $this->assertDatabaseMissing('customer_addresses', [
            'label' => 'Work',
        ]);
    }

    public function test_deleting_default_address_promotes_oldest_remaining_address(): void
    {
        $user = User::factory()->create();

        $oldestAddress = $user->addresses()->create([
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'First Street',
            'is_default' => false,
            'created_at' => '2026-12-01 10:00:00',
        ]);

        $defaultAddress = $user->addresses()->create([
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Damascus',
            'street' => 'Second Street',
            'is_default' => true,
            'created_at' => '2026-12-02 10:00:00',
        ]);

        $newestAddress = $user->addresses()->create([
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Aleppo',
            'street' => 'Third Street',
            'is_default' => false,
            'created_at' => '2026-12-03 10:00:00',
        ]);

        app(CustomerAddressService::class)->delete($defaultAddress);

        $this->assertDatabaseMissing('customer_addresses', [
            'id' => $defaultAddress->id,
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $oldestAddress->id,
            'is_default' => true,
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $newestAddress->id,
            'is_default' => false,
        ]);

        $this->assertSame(
            $oldestAddress->id,
            $user->fresh()->defaultAddress()->first()?->id
        );

        $this->assertSame(
            1,
            $user->addresses()->where('is_default', true)->count()
        );
    }

    public function test_deleting_non_default_address_does_not_change_default_address(): void
    {
        $user = User::factory()->create();

        $defaultAddress = $user->addresses()->create([
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Default Street',
            'is_default' => true,
        ]);

        $otherAddress = $user->addresses()->create([
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Damascus',
            'street' => 'Other Street',
            'is_default' => false,
        ]);

        app(CustomerAddressService::class)->delete($otherAddress);

        $this->assertDatabaseMissing('customer_addresses', [
            'id' => $otherAddress->id,
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $defaultAddress->id,
            'is_default' => true,
        ]);

        $this->assertSame(
            $defaultAddress->id,
            $user->fresh()->defaultAddress()->first()?->id
        );
    }

    public function test_first_created_address_becomes_default_automatically(): void
    {
        $user = User::factory()->create();

        $address = app(CustomerAddressService::class)->create($user, [
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Tahrir Street',
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $address->id,
            'user_id' => $user->id,
            'is_default' => true,
        ]);
    }

    public function test_new_address_is_not_default_when_customer_already_has_default_address(): void
    {
        $user = User::factory()->create();

        $existingDefault = $user->addresses()->create([
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Old Street',
            'is_default' => true,
        ]);

        $newAddress = app(CustomerAddressService::class)->create($user, [
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Damascus',
            'street' => 'New Street',
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $existingDefault->id,
            'is_default' => true,
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $newAddress->id,
            'is_default' => false,
        ]);
    }

    public function test_creating_new_default_address_replaces_existing_default(): void
    {
        $user = User::factory()->create();

        $existingDefault = $user->addresses()->create([
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Old Street',
            'is_default' => true,
        ]);

        $newDefault = app(CustomerAddressService::class)->create($user, [
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Damascus',
            'street' => 'New Street',
            'is_default' => true,
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $existingDefault->id,
            'is_default' => false,
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $newDefault->id,
            'is_default' => true,
        ]);

        $this->assertSame(
            1,
            $user->addresses()->where('is_default', true)->count()
        );
    }

    public function test_creating_non_default_address_preserves_existing_default(): void
    {
        $user = User::factory()->create();

        $existingDefault = $user->addresses()->create([
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Old Street',
            'is_default' => true,
        ]);

        $newAddress = app(CustomerAddressService::class)->create($user, [
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Damascus',
            'street' => 'New Street',
            'is_default' => false,
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $existingDefault->id,
            'is_default' => true,
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $newAddress->id,
            'is_default' => false,
        ]);
    }

    public function test_customer_cannot_create_address_for_another_user(): void
    {
        $user = User::factory()->create();
        $anotherUser = User::factory()->create();

        $address = app(CustomerAddressService::class)->create($user, [
            'recipient_name' => 'Ali Alhamwi',
            'phone' => '+201234567890',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Tahrir Street',
            'user_id' => $anotherUser->id,
        ]);

        $this->assertSame($user->id, $address->user_id);
    }

    public function test_user_can_change_default_address(): void
    {
        $user = User::factory()->create();

        $firstAddress = $user->addresses()->create([
            'recipient_name' => 'First Address',
            'phone' => '123456789',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'First Street',
            'is_default' => true,
        ]);

        $secondAddress = $user->addresses()->create([
            'recipient_name' => 'Second Address',
            'phone' => '123456789',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Second Street',
            'is_default' => false,
        ]);

        $service = new CustomerAddressService;

        $service->setDefault($user, $secondAddress);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $firstAddress->id,
            'is_default' => false,
        ]);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $secondAddress->id,
            'is_default' => true,
        ]);
    }

    public function test_setting_current_default_address_does_not_change_anything(): void
    {
        $user = User::factory()->create();

        $address = $user->addresses()->create([
            'recipient_name' => 'Home',
            'phone' => '123456789',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Main Street',
            'is_default' => true,
        ]);

        $service = new CustomerAddressService;

        $service->setDefault($user, $address);

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $address->id,
            'is_default' => true,
        ]);

        $this->assertSame(
            1,
            $user->addresses()->where('is_default', true)->count()
        );
    }

    public function test_user_cannot_set_another_users_address_as_default(): void
    {
        $user = User::factory()->create();
        $anotherUser = User::factory()->create();

        $address = $anotherUser->addresses()->create([
            'recipient_name' => 'Another User',
            'phone' => '123456789',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Main Street',
            'is_default' => false,
        ]);

        $service = new CustomerAddressService;

        $this->expectException(
            ModelNotFoundException::class
        );

        $service->setDefault($user, $address);
    }

    public function test_user_can_update_address_details(): void
    {
        $user = User::factory()->create();

        $address = $user->addresses()->create([
            'recipient_name' => 'Old Name',
            'phone' => '111111111',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Old Street',
            'is_default' => false,
        ]);

        $service = new CustomerAddressService;

        $updatedAddress = $service->update($user, $address, [
            'recipient_name' => 'New Name',
            'phone' => '222222222',
            'city' => 'Damascus',
            'street' => 'New Street',
        ]);

        $this->assertSame('New Name', $updatedAddress->recipient_name);
        $this->assertSame('222222222', $updatedAddress->phone);
        $this->assertSame('Damascus', $updatedAddress->city);
        $this->assertSame('New Street', $updatedAddress->street);
    }

    public function test_updating_default_address_preserves_default_status(): void
    {
        $user = User::factory()->create();

        $address = $user->addresses()->create([
            'recipient_name' => 'Home',
            'phone' => '111111111',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Old Street',
            'is_default' => true,
        ]);

        $service = new CustomerAddressService;

        $updatedAddress = $service->update($user, $address, [
            'street' => 'New Street',
        ]);

        $this->assertTrue($updatedAddress->is_default);
    }

    public function test_updating_non_default_address_preserves_non_default_status(): void
    {
        $user = User::factory()->create();

        $address = $user->addresses()->create([
            'recipient_name' => 'Work',
            'phone' => '111111111',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Old Street',
            'is_default' => false,
        ]);

        $service = new CustomerAddressService;

        $updatedAddress = $service->update($user, $address, [
            'street' => 'New Street',
        ]);

        $this->assertFalse($updatedAddress->is_default);
    }

    public function test_user_cannot_update_another_users_address(): void
    {
        $user = User::factory()->create();
        $anotherUser = User::factory()->create();

        $address = $anotherUser->addresses()->create([
            'recipient_name' => 'Another User',
            'phone' => '111111111',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Old Street',
            'is_default' => false,
        ]);

        $service = new CustomerAddressService;

        $this->expectException(
            ModelNotFoundException::class
        );

        $service->update($user, $address, [
            'street' => 'New Street',
        ]);
    }

    public function test_updating_address_cannot_change_its_owner(): void
    {
        $user = User::factory()->create();
        $anotherUser = User::factory()->create();

        $address = $user->addresses()->create([
            'recipient_name' => 'Home',
            'phone' => '111111111',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Old Street',
            'is_default' => false,
        ]);

        $service = new CustomerAddressService;

        $updatedAddress = $service->update($user, $address, [
            'street' => 'New Street',
            'user_id' => $anotherUser->id,
        ]);

        $this->assertSame($user->id, $updatedAddress->user_id);
    }

    public function test_updating_address_cannot_change_default_status(): void
    {
        $user = User::factory()->create();

        $address = $user->addresses()->create([
            'recipient_name' => 'Home',
            'phone' => '111111111',
            'country' => 'SY',
            'city' => 'Hama',
            'street' => 'Old Street',
            'is_default' => false,
        ]);

        $service = new CustomerAddressService;

        $updatedAddress = $service->update($user, $address, [
            'street' => 'New Street',
            'is_default' => true,
        ]);

        $this->assertFalse($updatedAddress->is_default);
    }
}
