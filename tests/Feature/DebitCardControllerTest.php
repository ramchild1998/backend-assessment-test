<?php

namespace Tests\Feature;

use App\Models\DebitCard;
use App\Models\DebitCardTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class DebitCardControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected User $otherUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->otherUser = User::factory()->create();
        Passport::actingAs($this->user);
    }

    public function testCustomerCanSeeAListOfDebitCards()
    {
        // Create debit cards for the authenticated user
        $debitCard1 = DebitCard::factory()->active()->create(['user_id' => $this->user->id]);
        $debitCard2 = DebitCard::factory()->active()->create(['user_id' => $this->user->id]);
        
        // Create a disabled debit card (should not appear in active list)
        $debitCard3 = DebitCard::factory()->expired()->create(['user_id' => $this->user->id]);

        $response = $this->getJson('/api/debit-cards');

        $response->assertStatus(200)
            ->assertJsonCount(2)
            ->assertJsonFragment([
                'id' => $debitCard1->id,
                'type' => $debitCard1->type,
                'number' => $debitCard1->number,
                'is_active' => true
            ])
            ->assertJsonFragment([
                'id' => $debitCard2->id,
                'type' => $debitCard2->type,
                'number' => $debitCard2->number,
                'is_active' => true
            ]);

        // Verify only active cards are returned
        $this->assertDatabaseHas('debit_cards', ['id' => $debitCard1->id, 'disabled_at' => null]);
        $this->assertDatabaseHas('debit_cards', ['id' => $debitCard2->id, 'disabled_at' => null]);
        $this->assertDatabaseHas('debit_cards', ['id' => $debitCard3->id, 'disabled_at' => $debitCard3->disabled_at]);
    }

    public function testCustomerCannotSeeAListOfDebitCardsOfOtherCustomers()
    {
        // Create debit cards for other user
        $otherUserDebitCard = DebitCard::factory()->active()->create(['user_id' => $this->otherUser->id]);

        $response = $this->getJson('/api/debit-cards');

        $response->assertStatus(200)
            ->assertJsonMissing([
                'id' => $otherUserDebitCard->id,
                'type' => $otherUserDebitCard->type,
                'number' => $otherUserDebitCard->number
            ]);

        // Verify the other user's card exists but is not returned
        $this->assertDatabaseHas('debit_cards', ['id' => $otherUserDebitCard->id]);
    }

    public function testCustomerCanCreateADebitCard()
    {
        $debitCardData = [
            'type' => 'Visa'
        ];

        $response = $this->postJson('/api/debit-cards', $debitCardData);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'type',
                    'number',
                    'expiration_date',
                    'is_active'
                ]
            ])
            ->assertJsonFragment([
                'type' => 'Visa',
                'is_active' => true
            ]);

        // Verify the debit card was created in database
        $this->assertDatabaseHas('debit_cards', [
            'user_id' => $this->user->id,
            'type' => 'Visa',
            'disabled_at' => null
        ]);

        // Verify the debit card belongs to the authenticated user
        $debitCard = DebitCard::where('user_id', $this->user->id)->first();
        $this->assertNotNull($debitCard);
        $this->assertEquals($this->user->id, $debitCard->user_id);
    }

    public function testCustomerCanSeeASingleDebitCardDetails()
    {
        $debitCard = DebitCard::factory()->create(['user_id' => $this->user->id]);

        $response = $this->getJson("/api/debit-cards/{$debitCard->id}");

        $response->assertStatus(200)
            ->assertJsonFragment([
                'id' => $debitCard->id,
                'type' => $debitCard->type,
                'number' => $debitCard->number,
                'expiration_date' => $debitCard->expiration_date->format('Y-m-d H:i:s'),
                'is_active' => $debitCard->is_active
            ]);
    }

    public function testCustomerCannotSeeASingleDebitCardDetails()
    {
        $otherUserDebitCard = DebitCard::factory()->create(['user_id' => $this->otherUser->id]);

        $response = $this->getJson("/api/debit-cards/{$otherUserDebitCard->id}");

        $response->assertStatus(403);
    }

    public function testCustomerCanActivateADebitCard()
    {
        $debitCard = DebitCard::factory()->expired()->create(['user_id' => $this->user->id]);

        $response = $this->putJson("/api/debit-cards/{$debitCard->id}", [
            'is_active' => true
        ]);

        $response->assertStatus(200)
            ->assertJsonFragment([
                'is_active' => true
            ]);

        // Verify the debit card was activated in database
        $this->assertDatabaseHas('debit_cards', [
            'id' => $debitCard->id,
            'disabled_at' => null
        ]);
    }

    public function testCustomerCanDeactivateADebitCard()
    {
        $debitCard = DebitCard::factory()->active()->create(['user_id' => $this->user->id]);

        $response = $this->putJson("/api/debit-cards/{$debitCard->id}", [
            'is_active' => false
        ]);

        $response->assertStatus(200)
            ->assertJsonFragment([
                'is_active' => false
            ]);

        // Verify the debit card was deactivated in database
        $this->assertDatabaseMissing('debit_cards', [
            'id' => $debitCard->id,
            'disabled_at' => null
        ]);
    }

    public function testCustomerCannotUpdateADebitCardWithWrongValidation()
    {
        $debitCard = DebitCard::factory()->create(['user_id' => $this->user->id]);

        $response = $this->putJson("/api/debit-cards/{$debitCard->id}", [
            'is_active' => 'invalid_value'
        ]);

        $response->assertStatus(422);
    }

    public function testCustomerCanDeleteADebitCard()
    {
        $debitCard = DebitCard::factory()->create(['user_id' => $this->user->id]);

        $response = $this->deleteJson("/api/debit-cards/{$debitCard->id}");

        $response->assertStatus(204);

        // Verify the debit card was soft deleted
        $this->assertSoftDeleted('debit_cards', ['id' => $debitCard->id]);
    }

    public function testCustomerCannotDeleteADebitCardWithTransaction()
    {
        $debitCard = DebitCard::factory()->create(['user_id' => $this->user->id]);
        
        // Create a transaction for this debit card
        DebitCardTransaction::factory()->create(['debit_card_id' => $debitCard->id]);

        $response = $this->deleteJson("/api/debit-cards/{$debitCard->id}");

        $response->assertStatus(403);

        // Verify the debit card was not deleted
        $this->assertDatabaseHas('debit_cards', ['id' => $debitCard->id]);
    }

    public function testCustomerCannotDeleteOtherCustomerDebitCard()
    {
        $otherUserDebitCard = DebitCard::factory()->create(['user_id' => $this->otherUser->id]);

        $response = $this->deleteJson("/api/debit-cards/{$otherUserDebitCard->id}");

        $response->assertStatus(403);

        // Verify the debit card was not deleted
        $this->assertDatabaseHas('debit_cards', ['id' => $otherUserDebitCard->id]);
    }

    public function testCustomerCannotUpdateOtherCustomerDebitCard()
    {
        $otherUserDebitCard = DebitCard::factory()->create(['user_id' => $this->otherUser->id]);

        $response = $this->putJson("/api/debit-cards/{$otherUserDebitCard->id}", [
            'is_active' => false
        ]);

        $response->assertStatus(403);

        // Verify the debit card was not updated
        $this->assertDatabaseHas('debit_cards', [
            'id' => $otherUserDebitCard->id,
            'disabled_at' => $otherUserDebitCard->disabled_at
        ]);
    }

    public function testCustomerCannotCreateDebitCardWithoutType()
    {
        $response = $this->postJson('/api/debit-cards', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['type']);

        // Verify no debit card was created
        $this->assertDatabaseMissing('debit_cards', ['user_id' => $this->user->id]);
    }

    public function testCustomerCannotCreateDebitCardWithEmptyType()
    {
        $response = $this->postJson('/api/debit-cards', ['type' => '']);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['type']);

        // Verify no debit card was created
        $this->assertDatabaseMissing('debit_cards', ['user_id' => $this->user->id]);
    }
}
