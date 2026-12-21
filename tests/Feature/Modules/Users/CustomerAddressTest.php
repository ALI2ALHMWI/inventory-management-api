<?php

namespace Tests\Feature\Modules\Users;

use App\Modules\Users\Models\CustomerAddress;
use App\Modules\Users\Models\User;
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
}
