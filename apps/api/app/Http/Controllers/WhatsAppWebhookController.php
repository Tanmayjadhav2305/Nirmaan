<?php

namespace App\Http\Controllers;

use App\Services\WhatsApp\InboundWhatsAppHandler;
use App\Services\WhatsApp\WhatsAppCloudClient;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $mode = $request->query('hub_mode');
        $token = $request->query('hub_verify_token');
        $challenge = $request->query('hub_challenge');

        if ($mode === 'subscribe' && $token === config('whatsapp.verify_token')) {
            return response((string) $challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request, WhatsAppCloudClient $client, InboundWhatsAppHandler $handler): Response
    {
        $raw = $request->getContent();
        if (! $client->verifySignature($raw, $request->header('X-Hub-Signature-256'))) {
            return response('Invalid signature', 403);
        }

        $handler->handlePayload($request->all());

        return response('EVENT_RECEIVED', 200);
    }
}
