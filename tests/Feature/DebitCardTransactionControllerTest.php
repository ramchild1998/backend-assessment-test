<?php

namespace Tests\Feature;

use App\Models\DebitCard;
use App\Models\DebitCardTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class DebitCardTransactionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected User $otherUser;
    protected DebitCard $debitCard;
    protected DebitCard $otherUserDebitCard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->otherUser = User::factory()->create();
        $this->debitCard = DebitCard::factory()->create([
            'user_id' => $this->user->id
        ]);
        $this->otherUserDebitCard = DebitCard::factory()->create([
            'user_id' => $this->otherUser->id
        ]);
        Passport::actingAs($this->user);
    }

    public function testCustomerCanSeeAListOfDebitCardTransactions()
    {
        // Create transactions for the authenticated user's debit card
        $transaction1 = DebitCardTransaction::factory()->create([
            'debit_card_id' => $this->debitCard->id
        ]);
        $transaction2 = DebitCardTransaction::factory()->create([
            'debit_card_id' => $this->debitCard->id
        ]);

        $response = $this->getJson('/api/debit-card-transactions?debit_card_id=' . $this->debitCard->id);

        $response->assertStatus(200)
            ->assertJsonCount(2)
            ->assertJsonFragment([
                'id' => $transaction1->id,
                'amount' => $transaction1->amount,
                'currency_code' => $transaction1->currency_code
            ])
            ->assertJsonFragment([
                'id' => $transaction2->id,
                'amount' => $transaction2->amount,
                'currency_code' => $transaction2->currency_code
            ]);

        // Verify transactions exist in database
        $this->assertDatabaseHas('debit_card_transactions', [
            'id' => $transaction1->id,
            'debit_card_id' => $this->debitCard->id
        ]);
        $this->assertDatabaseHas('debit_card_transactions', [
            'id' => $transaction2->id,
            'debit_card_id' => $this->debitCard->id
        ]);
    }

    public function testCustomerCannotSeeAListOfDebitCardTransactionsOfOtherCustomerDebitCard()
    {
        // Create transactions for other user's debit card
        $otherUserTransaction = DebitCardTransaction::factory()->create([
            'debit_card_id' => $this->otherUserDebitCard->id
        ]);

        $response = $this->getJson('/api/debit-card-transactions?debit_card_id=' . $this->otherUserDebitCard->id);

        $response->assertStatus(403);

        // Verify the transaction exists but user cannot access it
        $this->assertDatabaseHas('debit_card_transactions', [
            'id' => $otherUserTransaction->id,
            'debit_card_id' => $this->otherUserDebitCard->id
        ]);
    }

    public function testCustomerCanCreateADebitCardTransaction()
    {
        $transactionData = [
            'debit_card_id' => $this->debitCard->id,
            'amount' => 1000,
            'currency_code' => 'IDR'
        ];

        $response = $this->postJson('/api/debit-card-transactions', $transactionData);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'amount',
                    'currency_code',
                    'debit_card_id'
                ]
            ])
            ->assertJsonFragment([
                'amount' => 1000,
                'currency_code' => 'IDR',
                'debit_card_id' => $this->debitCard->id
            ]);

        // Verify the transaction was created in database
        $this->assertDatabaseHas('debit_card_transactions', [
            'debit_card_id' => $this->debitCard->id,
            'amount' => 1000,
            'currency_code' => 'IDR'
        ]);
    }

    public function testCustomerCannotCreateADebitCardTransactionToOtherCustomerDebitCard()
    {
        $transactionData = [
            'debit_card_id' => $this->otherUserDebitCard->id,
            'amount' => 1000,
            'currency_code' => 'IDR'
        ];

        $response = $this->postJson('/api/debit-card-transactions', $transactionData);

        $response->assertStatus(403);

        // Verify no transaction was created
        $this->assertDatabaseMissing('debit_card_transactions', [
            'debit_card_id' => $this->otherUserDebitCard->id,
            'amount' => 1000,
            'currency_code' => 'IDR'
        ]);
    }

    public function testCustomerCanSeeADebitCardTransaction()
    {
        $transaction = DebitCardTransaction::factory()->create([
            'debit_card_id' => $this->debitCard->id
        ]);

        $response = $this->getJson("/api/debit-card-transactions/{$transaction->id}");

        $response->assertStatus(200)
            ->assertJsonFragment([
                'id' => $transaction->id,
                'amount' => $transaction->amount,
                'currency_code' => $transaction->currency_code,
                'debit_card_id' => $transaction->debit_card_id
            ]);
    }

    public function testCustomerCannotSeeADebitCardTransactionAttachedToOtherCustomerDebitCard()
    {
        $otherUserTransaction = DebitCardTransaction::factory()->create([
            'debit_card_id' => $this->otherUserDebitCard->id
        ]);

        $response = $this->getJson("/api/debit-card-transactions/{$otherUserTransaction->id}");

        $response->assertStatus(403);
    }

    public function testCustomerCannotCreateTransactionWithoutRequiredFields()
    {
        $response = $this->postJson('/api/debit-card-transactions', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['debit_card_id', 'amount', 'currency_code']);

        // Verify no transaction was created
        $this->assertDatabaseMissing('debit_card_transactions', [
            'debit_card_id' => $this->debitCard->id
        ]);
    }

    public function testCustomerCannotCreateTransactionWithInvalidCurrency()
    {
        $transactionData = [
            'debit_card_id' => $this->debitCard->id,
            'amount' => 1000,
            'currency_code' => 'INVALID'
        ];

        $response = $this->postJson('/api/debit-card-transactions', $transactionData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['currency_code']);

        // Verify no transaction was created
        $this->assertDatabaseMissing('debit_card_transactions', [
            'debit_card_id' => $this->debitCard->id,
            'amount' => 1000,
            'currency_code' => 'INVALID'
        ]);
    }

    public function testCustomerCannotCreateTransactionWithInvalidAmount()
    {
        $transactionData = [
            'debit_card_id' => $this->debitCard->id,
            'amount' => 'invalid_amount',
            'currency_code' => 'IDR'
        ];

        $response = $this->postJson('/api/debit-card-transactions', $transactionData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);

        // Verify no transaction was created
        $this->assertDatabaseMissing('debit_card_transactions', [
            'debit_card_id' => $this->debitCard->id,
            'currency_code' => 'IDR'
        ]);
    }

    public function testCustomerCannotCreateTransactionWithNonExistentDebitCard()
    {
        $nonExistentId = 99999;
        $transactionData = [
            'debit_card_id' => $nonExistentId,
            'amount' => 1000,
            'currency_code' => 'IDR'
        ];

        $response = $this->postJson('/api/debit-card-transactions', $transactionData);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['debit_card_id']);

        // Verify no transaction was created
        $this->assertDatabaseMissing('debit_card_transactions', [
            'debit_card_id' => $nonExistentId
        ]);
    }

    public function testCustomerCanCreateTransactionWithValidCurrencies()
    {
        $validCurrencies = ['IDR', 'SGD', 'THB', 'VND'];
        
        foreach ($validCurrencies as $currency) {
            $transactionData = [
                'debit_card_id' => $this->debitCard->id,
                'amount' => 1000,
                'currency_code' => $currency
            ];

            $response = $this->postJson('/api/debit-card-transactions', $transactionData);

            $response->assertStatus(201)
                ->assertJsonFragment([
                    'currency_code' => $currency
                ]);

            // Verify the transaction was created
            $this->assertDatabaseHas('debit_card_transactions', [
                'debit_card_id' => $this->debitCard->id,
                'amount' => 1000,
                'currency_code' => $currency
            ]);
        }
    }

    public function testCustomerCannotAccessTransactionListWithoutDebitCardId()
    {
        $response = $this->getJson('/api/debit-card-transactions');

        $response->assertStatus(422);
    }
}
