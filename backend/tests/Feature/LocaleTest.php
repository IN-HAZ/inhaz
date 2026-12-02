<?php

namespace Tests\Feature;

use App\Models\DeliveryRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** US-1003 — backend locale resolution. */
class LocaleTest extends TestCase
{
    use RefreshDatabase;

    private function lowBid(User $driver, array $headers = [])
    {
        $req = DeliveryRequest::factory()->create(['status' => 'OPEN']);

        return $this->actingAs($driver)->postJson("/api/v1/requests/{$req->id}/offers", ['price' => 5], $headers);
    }

    public function test_header_then_user_locale_then_french(): void
    {
        $driver = User::factory()->approvedDriver()->create();

        $this->lowBid($driver)->assertStatus(422)->assertJsonPath('message', 'Le montant minimum est de 20 MAD');
        $this->lowBid($driver, ['Accept-Language' => 'ar'])->assertJsonPath('message', 'الحد الأدنى للمبلغ هو 20 درهم');

        $this->actingAs($driver)->putJson('/api/v1/me', ['locale' => 'en'])->assertOk()->assertJsonPath('user.locale', 'en');
        // No explicit header → the user's saved locale.
        $this->lowBid($driver->fresh(), ['Accept-Language' => ''])->assertJsonPath('message', 'The minimum amount is 20 MAD');
    }

    public function test_validation_messages_are_translated(): void
    {
        $user = User::factory()->create();
        $res = $this->actingAs($user)->putJson('/api/v1/me', ['locale' => 'de'], ['Accept-Language' => 'fr']);
        $res->assertUnprocessable();
        $this->assertStringNotContainsString('The selected', $res->json('errors.locale.0'));
    }
}
