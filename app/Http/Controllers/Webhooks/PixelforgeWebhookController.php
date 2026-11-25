<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\Webhooks\ProcessPixelforgeEvent;
use App\Http\Controllers\Controller;
use App\Services\Pixelforge\WebhookSignatureVerifier;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PixelforgeWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        WebhookSignatureVerifier $verifier,
        ProcessPixelforgeEvent $processor,
    ): Response {
        $payload = $request->getContent();

        if (! $verifier->isValid($payload, $request->header('Pixelforge-Signature'))) {
            abort(400, 'Invalid Pixelforge signature.');
        }

        /** @var array{id?: string, type?: string, data?: array{object?: array<string, mixed>}, created_at?: string}|null $event */
        $event = json_decode($payload, true);

        if (! is_array($event) || ! isset($event['id'], $event['type'])) {
            abort(400, 'Invalid Pixelforge payload.');
        }

        $processor->handle($event);

        return response()->noContent();
    }
}
