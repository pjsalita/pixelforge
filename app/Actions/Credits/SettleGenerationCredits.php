<?php

namespace App\Actions\Credits;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class SettleGenerationCredits
{
    /**
     * Release the hold and apply the final charge (or refund on failure).
     * Idempotent: generations with a null hold have already been settled.
     */
    public function handle(Generation $generation, GenerationStatus $status, string $customerCost, string $providerCost): void
    {
        if ($generation->held_credits_usd === null) {
            return;
        }

        if (! $status->isTerminal()) {
            return;
        }

        DB::transaction(function () use ($generation, $status, $customerCost, $providerCost): void {
            /** @var Generation $locked */
            $locked = Generation::query()->whereKey($generation->id)->lockForUpdate()->firstOrFail();

            if ($locked->held_credits_usd === null) {
                return;
            }

            /** @var User $user */
            $user = User::query()->whereKey($locked->user_id)->lockForUpdate()->firstOrFail();

            $held = Money::of($locked->held_credits_usd);
            $user->credit($held);

            if ($status === GenerationStatus::Succeeded) {
                $charge = Money::of($customerCost);
                $user->debit($charge);

                $locked->update([
                    'held_credits_usd' => null,
                    'actual_cost_usd' => $charge,
                    'provider_cost_usd' => Money::of($providerCost),
                ]);

                return;
            }

            $locked->update([
                'held_credits_usd' => null,
                'actual_cost_usd' => Money::zero(),
                'provider_cost_usd' => Money::zero(),
            ]);
        });
    }
}
