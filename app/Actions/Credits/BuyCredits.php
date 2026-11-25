<?php

namespace App\Actions\Credits;

use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class BuyCredits
{
    /**
     * @param  numeric-string|string  $amount
     */
    public function handle(User $user, string $amount): User
    {
        $credits = Money::of($amount);

        return DB::transaction(function () use ($user, $credits): User {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $locked->credit($credits);

            return $locked->refresh();
        });
    }
}
