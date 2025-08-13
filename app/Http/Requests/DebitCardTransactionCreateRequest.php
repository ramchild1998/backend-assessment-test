<?php

namespace App\Http\Requests;

use App\Models\DebitCard;
use App\Models\DebitCardTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DebitCardTransactionCreateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        // If debit_card_id is missing, let validation handle it first
        if (!$this->input('debit_card_id')) {
            return true; // Let validation fail first
        }

        $debitCard = DebitCard::find($this->input('debit_card_id'));
        
        // If debit card doesn't exist, let validation handle it (exists rule will fail)
        if (!$debitCard) {
            return true; // Let validation fail first
        }

        return $this->user()->can('create', [DebitCardTransaction::class, $debitCard]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return [
            'debit_card_id' => 'required|integer|exists:debit_cards,id',
            'amount' => 'required|integer',
            'currency_code' => [
                'required',
                Rule::in(DebitCardTransaction::CURRENCIES),
            ],
        ];
    }
}
