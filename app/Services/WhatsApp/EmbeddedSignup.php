<?php

namespace App\Services\WhatsApp;

use App\Models\Workspace;
use Illuminate\Support\Facades\Http;

/**
 * Finishes Meta Embedded Signup for a workspace: exchanges the code from the
 * browser for a business token, subscribes our app to the customer's WABA
 * webhooks and registers the phone number for Cloud API.
 */
class EmbeddedSignup
{
    public function complete(Workspace $workspace, string $code, string $wabaId, string $phoneNumberId): Workspace
    {
        $base = CloudApiClient::baseUrl();

        $token = Http::get("{$base}/oauth/access_token", [
            'client_id' => config('whatsapp.app_id'),
            'client_secret' => config('whatsapp.app_secret'),
            'code' => $code,
        ]);
        if ($token->failed() || ! $token->json('access_token')) {
            throw new WhatsAppException('Meta rejected the signup code: '.$token->json('error.message', 'unknown error'));
        }

        $workspace->fill([
            'waba_id' => $wabaId,
            'phone_number_id' => $phoneNumberId,
            'access_token' => $token->json('access_token'),
        ])->save();

        $http = Http::withToken($workspace->access_token)->baseUrl($base);

        $subscribe = $http->post("{$wabaId}/subscribed_apps");
        if ($subscribe->failed()) {
            throw new WhatsAppException('Could not subscribe to WhatsApp account webhooks: '.$subscribe->json('error.message'));
        }

        // Registering an already-registered number returns an error we can ignore.
        $http->post("{$phoneNumberId}/register", [
            'messaging_product' => 'whatsapp',
            'pin' => config('whatsapp.registration_pin'),
        ]);

        $info = CloudApiClient::for($workspace)->phoneNumberInfo();
        $workspace->update([
            'display_phone_number' => $info['display_phone_number'] ?? null,
            'quality_rating' => $info['quality_rating'] ?? null,
            'messaging_limit_tier' => $info['messaging_limit_tier'] ?? null,
            'whatsapp_connected_at' => now(),
        ]);

        return $workspace;
    }
}
