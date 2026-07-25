<?php

namespace Verifence;

/**
 * Verifence API client.
 *
 * Call check() immediately before you hand a message to your SMS provider. A
 * deny is a message you never pay for. Report a real code entry with confirm()
 * so the network-reputation layer can learn.
 *
 * The API key is a SECRET — server-to-server only. Never ship it in browser or
 * mobile code. Read it from an environment variable.
 *
 *   $vf = new \Verifence\Client(getenv('VERIFENCE_KEY'));
 *   $verdict = $vf->check('+14155552671', $endUserIp, userId: 'u_123');
 *   if (! $verdict['allow']) { return; }  // do not send
 */
final class Client
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl = 'https://api.verifence.dev',
        private readonly int $timeoutMs = 4000,
    ) {
    }

    /**
     * Pre-send decision.
     *
     * @param  string  $phone      E.164, e.g. "+14155552671".
     * @param  string  $clientIp   The END USER's IP, forwarded from your inbound request — not your server's.
     * @param  ?string $userId     Your id for the end user (the counter that survives account rotation).
     * @param  bool    $requireMobile  Reject numbers classified as landline.
     * @return array{allow: bool, reason: ?string, detail: string, degraded: bool, e164?: string, country?: string, network?: string, counts?: array}
     */
    public function check(string $phone, string $clientIp, ?string $userId = null, bool $requireMobile = false): array
    {
        $payload = ['phone' => $phone, 'client_ip' => $clientIp];
        if ($userId !== null) {
            $payload['user_id'] = $userId;
        }
        if ($requireMobile) {
            $payload['require_mobile'] = true;
        }

        return $this->request('POST', '/v1/check', $payload);
    }

    /**
     * Report that a code sent to this end user was actually entered correctly.
     *
     * @param  string  $clientIp  The same end-user IP you sent to check().
     * @return array{recorded: bool}
     */
    public function confirm(string $clientIp): array
    {
        return $this->request('POST', '/v1/confirm', ['client_ip' => $clientIp]);
    }

    /** Account totals: allowed, blocked, block rate, estimated saving. */
    public function stats(): array
    {
        return $this->request('GET', '/v1/stats', null);
    }

    private function request(string $method, string $path, ?array $body): array
    {
        $ch = curl_init($this->baseUrl.$path);
        $headers = ['Authorization: Bearer '.$this->apiKey, 'Accept: application/json'];

        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT_MS, $this->timeoutMs);

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $raw = curl_exec($ch);
        if ($raw === false) {
            throw new VerifenceException('Verifence request failed: '.curl_error($ch));
        }

        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        $data = json_decode($raw, true);
        if (! is_array($data)) {
            throw new VerifenceException("Unexpected response (HTTP {$status})", $status);
        }

        if ($status >= 400) {
            $message = $data['detail'] ?? $data['error'] ?? "HTTP {$status}";
            $code = $data['error'] ?? null;
            if ($status === 429) {
                throw new QuotaExceededException($message, $status, $code, $data);
            }
            throw new VerifenceException($message, $status, $code, $data);
        }

        return $data;
    }
}
