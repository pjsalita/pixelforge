<?php

namespace App\Http\Controllers;

use App\Actions\Credits\BuyCredits;
use App\Http\Requests\BuyCreditsRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CreditController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('credits/Buy', [
            'packages' => BuyCreditsRequest::PACKAGES,
            'balance' => (string) request()->user()->credit_balance,
        ]);
    }

    public function store(BuyCreditsRequest $request, BuyCredits $buyCredits): RedirectResponse
    {
        $buyCredits->handle($request->user(), $request->amount());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => '$'.$request->amount().' credits added to your balance.',
        ]);

        return back();
    }
}
