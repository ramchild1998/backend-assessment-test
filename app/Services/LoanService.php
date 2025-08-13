<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\ReceivedRepayment;
use App\Models\ScheduledRepayment;
use App\Models\User;
use Carbon\Carbon;

class LoanService
{
    /**
     * Create a Loan
     *
     * @param  User  $user
     * @param  int  $amount
     * @param  string  $currencyCode
     * @param  int  $terms
     * @param  string  $processedAt
     *
     * @return Loan
     */
    public function createLoan(User $user, int $amount, string $currencyCode, int $terms, string $processedAt): Loan
    {
        // Create the loan
        $loan = Loan::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'terms' => $terms,
            'outstanding_amount' => $amount,
            'currency_code' => $currencyCode,
            'processed_at' => $processedAt,
            'status' => Loan::STATUS_DUE,
        ]);

        // Create scheduled repayments
        $this->createScheduledRepayments($loan, $amount, $currencyCode, $terms, $processedAt);

        return $loan->fresh(['scheduledRepayments']);
    }

    /**
     * Repay Scheduled Repayments for a Loan
     *
     * @param  Loan  $loan
     * @param  int  $amount
     * @param  string  $currencyCode
     * @param  string  $receivedAt
     *
     * @return Loan
     */
    public function repayLoan(Loan $loan, int $amount, string $currencyCode, string $receivedAt): Loan
    {
        // Create received repayment record
        ReceivedRepayment::create([
            'loan_id' => $loan->id,
            'amount' => $amount,
            'currency_code' => $currencyCode,
            'received_at' => $receivedAt,
        ]);

        // Process repayment against scheduled repayments
        $remainingAmount = $amount;
        $scheduledRepayments = $loan->scheduledRepayments()
            ->where('status', '!=', ScheduledRepayment::STATUS_REPAID)
            ->orderBy('due_date')
            ->get();

        foreach ($scheduledRepayments as $scheduledRepayment) {
            if ($remainingAmount <= 0) {
                break;
            }

            $outstandingAmount = $scheduledRepayment->outstanding_amount;
            
            if ($remainingAmount >= $outstandingAmount) {
                // Fully repay this scheduled repayment
                $scheduledRepayment->update([
                    'outstanding_amount' => 0,
                    'status' => ScheduledRepayment::STATUS_REPAID,
                ]);
                $remainingAmount -= $outstandingAmount;
            } else {
                // Partially repay this scheduled repayment
                $scheduledRepayment->update([
                    'outstanding_amount' => $outstandingAmount - $remainingAmount,
                    'status' => ScheduledRepayment::STATUS_PARTIAL,
                ]);
                $remainingAmount = 0;
            }
        }

        // Update loan outstanding amount and status
        $totalOutstanding = $loan->scheduledRepayments()->sum('outstanding_amount');
        $loan->update([
            'outstanding_amount' => $totalOutstanding,
            'status' => $totalOutstanding == 0 ? Loan::STATUS_REPAID : Loan::STATUS_DUE,
        ]);

        return $loan->fresh(['scheduledRepayments']);
    }

    /**
     * Create scheduled repayments for a loan
     *
     * @param  Loan  $loan
     * @param  int  $amount
     * @param  string  $currencyCode
     * @param  int  $terms
     * @param  string  $processedAt
     */
    private function createScheduledRepayments(Loan $loan, int $amount, string $currencyCode, int $terms, string $processedAt): void
    {
        $baseAmount = intval($amount / $terms);
        $remainder = $amount % $terms;
        $processedDate = Carbon::parse($processedAt);

        for ($i = 1; $i <= $terms; $i++) {
            // Add remainder to the last repayment to ensure total equals loan amount
            $repaymentAmount = $baseAmount + ($i === $terms ? $remainder : 0);
            
            ScheduledRepayment::create([
                'loan_id' => $loan->id,
                'amount' => $repaymentAmount,
                'outstanding_amount' => $repaymentAmount,
                'currency_code' => $currencyCode,
                'due_date' => $processedDate->copy()->addMonths($i)->format('Y-m-d'),
                'status' => ScheduledRepayment::STATUS_DUE,
            ]);
        }
    }
}
