<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhookJob;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController extends Controller
{
    /** Meta's one-time verification when the webhook URL is saved in the app dashboard. */
    public function verify(Request $request): Response
    {
        $token = config('whatsapp.webhook_verify_token');
        if ($request->query('hub_mode') === 'subscribe' && $token && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request): Response
    {
        $secret = (string) config('whatsapp.app_secret');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        if ($secret === '' || ! hash_equals($expected, (string) $request->header('X-Hub-Signature-256'))) {
            return response('Invalid signature', 401);
        }

        // Answer Meta fast; do the work on the queue.
        ProcessWebhookJob::dispatch($request->json()->all());

        return response('OK', 200);
    }
}
