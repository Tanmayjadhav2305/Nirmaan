<?php

namespace App\Services\WhatsApp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppCloudClient
{
    public function enabled(): bool
    {
        return (bool) config('whatsapp.enabled')
            && filled(config('whatsapp.token'))
            && filled(config('whatsapp.phone_number_id'));
    }

    public function sendTemplate(string $toWaId, string $templateName, array $bodyParams = [], string $language = 'en'): array
    {
        if (! $this->enabled()) {
            Log::info('WhatsApp dry-run template', compact('toWaId', 'templateName', 'bodyParams'));

            return [
                'dry_run' => true,
                'messages' => [['id' => 'dryrun_'.uniqid()]],
            ];
        }

        $components = [];
        if ($bodyParams) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(
                    fn ($text) => ['type' => 'text', 'text' => (string) $text],
                    $bodyParams,
                ),
            ];
        }

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            config('whatsapp.graph_version'),
            config('whatsapp.phone_number_id'),
        );

        $response = Http::withToken(config('whatsapp.token'))
            ->post($url, [
                'messaging_product' => 'whatsapp',
                'to' => $toWaId,
                'type' => 'template',
                'template' => [
                    'name' => $templateName,
                    'language' => ['code' => $language],
                    'components' => $components,
                ],
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException('WhatsApp send failed: '.$response->body());
        }

        return $response->json();
    }

    public function verifySignature(string $payload, ?string $signatureHeader): bool
    {
        $secret = config('whatsapp.app_secret');
        if (! filled($secret)) {
            // Local/dev: allow when secret not configured
            return app()->environment('local', 'testing');
        }

        if (! $signatureHeader || ! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $payload, $secret);

        return hash_equals($expected, $signatureHeader);
    }
}
