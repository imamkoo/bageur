<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Auth\WhatsAppReverseOtpService;
use App\Services\WhatsApp\MetaCloudApiSender;
use App\Support\AfterResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Webhook WhatsApp Cloud API resmi Meta untuk Reverse OTP.
 *
 * GET  : verifikasi langganan webhook (hub.mode/hub.verify_token/hub.challenge).
 * POST : pesan masuk dari pengguna; tanda tangan X-Hub-Signature-256 wajib valid.
 */
class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request): Response
    {
        $mode = (string) $request->query('hub_mode', $request->query('hub.mode', ''));
        $token = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $challenge = (string) $request->query('hub_challenge', $request->query('hub.challenge', ''));
        $expected = (string) config('whatsapp.meta.verify_token');

        if ($mode !== 'subscribe' || $expected === '' || ! hash_equals($expected, $token)) {
            abort(403);
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function receive(
        Request $request,
        WhatsAppReverseOtpService $service,
        MetaCloudApiSender $meta,
    ): JsonResponse {
        $secret = (string) config('whatsapp.meta.app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256', '');

        if ($secret === '' || ! $this->validSignature($request->getContent(), $signature, $secret)) {
            abort(403);
        }

        $payload = $request->json()->all();

        foreach (($payload['entry'] ?? []) as $entry) {
            foreach (($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? [];

                foreach (($value['messages'] ?? []) as $message) {
                    $from = (string) ($message['from'] ?? '');
                    $text = $this->extractText($message);

                    if ($from === '' || $text === '') {
                        continue;
                    }

                    $confirmed = $service->confirmFromInbound($from, $text);

                    if ($confirmed === null) {
                        continue;
                    }

                    AfterResponse::run(function () use ($meta, $confirmed): void {
                        if (! config('whatsapp.meta.confirm_reply_enabled')) {
                            return;
                        }

                        if (! $meta->isConfigured()) {
                            return;
                        }

                        try {
                            $meta->sendText(
                                $confirmed['phone_number'],
                                'Login berhasil. Silakan kembali ke aplikasi.'
                            );
                        } catch (\Throwable $e) {
                            logger()->warning('Gagal mengirim balasan konfirmasi Reverse OTP WhatsApp.', [
                                'error' => $e->getMessage(),
                            ]);
                        }
                    });
                }
            }
        }

        return response()->json(['status' => 'ok']);
    }

    private function validSignature(string $body, string $header, string $secret): bool
    {
        if (! str_starts_with($header, 'sha256=')) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $body, $secret);

        return hash_equals($expected, $header);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function extractText(array $message): string
    {
        $text = $message['text']['body']
            ?? $message['button']['text']
            ?? $message['interactive']['button_reply']['title']
            ?? $message['interactive']['list_reply']['title']
            ?? '';

        return is_string($text) ? trim($text) : '';
    }
}
