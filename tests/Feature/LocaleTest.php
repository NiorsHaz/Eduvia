<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_their_locale(): void
    {
        $user = User::factory()->create(['status' => 'active', 'locale' => 'fr']);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/auth/locale', ['locale' => 'en'])->assertNoContent();

        $this->assertSame('en', $user->fresh()->locale);
    }

    public function test_unknown_locale_is_rejected(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/auth/locale', ['locale' => 'de'])
            ->assertStatus(422);
    }
}
