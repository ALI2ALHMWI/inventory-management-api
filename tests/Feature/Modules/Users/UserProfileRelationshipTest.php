<?php

namespace Tests\Feature\Modules\Users;

use App\Modules\Users\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserProfileRelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_has_one_profile(): void
    {
        $user = User::factory()->create();

        $profile = $user->profile()->create([
            'phone' => '0991234567',
            'avatar_path' => 'avatars/user.png',
        ]);

        $this->assertEquals($user->id, $profile->user_id);

        $this->assertTrue($user->profile->is($profile));

        $this->assertTrue($profile->user->is($user));
    }

    public function test_soft_deleting_user_does_not_delete_profile(): void
    {
        $user = User::factory()->create();

        $profile = $user->profile()->create([
            'phone' => '0991234567',
            'avatar_path' => 'avatars/user.png',
        ]);

        $user->delete();

        $this->assertSoftDeleted('users', [
            'id' => $user->id,
        ]);

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'phone' => '0991234567',
        ]);

        $this->assertTrue($user->profile()->exists());
    }
}
