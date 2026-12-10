<?php

declare(strict_types=1);
/**
 * Blokbay API client and webhook signature check for the HostBill payment module.
 * No HostBill functions here, so it can be unit tested on its own.
 *
 * @author  Blokbay <mail@blokbay.com>
 * @license MIT
 */
if (!class_exists('Blokbay_HostbillClient', false)) {
    class Blokbay_HostbillClient
    {
        public const DEFAULT_BASE = 'https://blokbay.com';
        public const TOLERANCE = 300;
        public const VERSION = '1.0.0';

        /** Currencies accepted by the Blokbay API and their decimals (JPY has none). */
        public const CURRENCIES = ['USD' => 2, 'EUR' => 2, 'GBP' => 2, 'CHF' => 2, 'JPY' => 0, 'CAD' => 2, 'AUD' => 2, 'SGD' => 2, 'HKD' => 2, 'AED' => 2];

        private string $secretKey;
        private string $base;
        /** @var callable|null function(string $method, string $url, array $headers, ?string $body): array{code:int, body:string} */
        private $transport;

        public function __construct(string $secretKey, string $base = '', ?callable $transport = null)
        {
            $this->secretKey = trim($secretKey);
            $base = trim($base);
            $this->base = rtrim($base !== '' ? $base : self::DEFAULT_BASE, '/');
            $this->transport = $transport;
        }

        public static function supported(string $currency): bool
        {
            return isset(self::CURRENCIES[strtoupper($currency)]);
        }

        /** Amount as a string with the decimals of the currency ("249.90", JPY "25000"). */
        public static function amount(float|int|string $value, string $currency = 'USD'): string
        {
            $dec = self::CURRENCIES[strtoupper($currency)] ?? 2;

            return number_format(round((float) $value, $dec), $dec, '.', '');
        }

        /** Same amount in the same currency, compared in minor units. */
        public static function sameAmount(string $a, string $b, string $currency): bool
        {
            $dec = self::CURRENCIES[strtoupper($currency)] ?? 2;

            return (int) round((float) $a * 10 ** $dec) === (int) round((float) $b * 10 ** $dec);
        }

        public static function isPaymentId(string $id): bool
        {
            return (bool) preg_match('/^gp_[a-z0-9]{6,40}$/', $id);
        }

        public function createPayment(array $data, string $idempotencyKey = ''): array
        {
            return $this->request('POST', '/api/v1/payments', $data, $idempotencyKey);
        }

        public function getPayment(string $id): array
        {
            if (!self::isPaymentId($id)) {
                return ['error' => 'bad_id', '_code' => 0];
            }

            return $this->request('GET', '/api/v1/payments/' . $id);
        }

        private function request(string $method, string $path, ?array $data = null, string $idempotencyKey = ''): array
        {
            $headers = [
                'Authorization' => 'Bearer ' . $this->secretKey,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
                'User-Agent' => 'Blokbay-HostBill/' . self::VERSION,
            ];
            if ($idempotencyKey !== '') {
                $headers['Idempotency-Key'] = substr($idempotencyKey, 0, 100);
            }
            $body = $data === null ? null : (string) json_encode($data, JSON_UNESCAPED_SLASHES);
            $res = $this->transport ? ($this->transport)($method, $this->base . $path, $headers, $body) : self::curl($method, $this->base . $path, $headers, $body);
            $json = json_decode((string) ($res['body'] ?? ''), true);
            if (!is_array($json)) {
                return ['error' => 'bad_response', '_code' => (int) ($res['code'] ?? 0)];
            }
            $json['_code'] = (int) ($res['code'] ?? 0);

            return $json;
        }

        private static function curl(string $method, string $url, array $headers, ?string $body): array
        {
            $h = [];
            foreach ($headers as $k => $v) {
                $h[] = $k . ': ' . $v;
            }
            $c = curl_init($url);
            if ($c === false) {
                return ['code' => 0, 'body' => ''];
            }
            curl_setopt_array($c, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $h,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_FOLLOWLOCATION => false,
            ]);
            if ($body !== null) {
                curl_setopt($c, CURLOPT_POSTFIELDS, $body);
            }
            $out = curl_exec($c);
            $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);

            return ['code' => $code, 'body' => is_string($out) ? $out : ''];
        }

        /**
         * Checks the Blokbay-Signature header: t=<unix>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the signing secret>.
         * Signatures more than 5 minutes old or in the future are refused (replay protection).
         */
        public static function verifySignature(string $rawBody, string $header, string $secret, ?int $now = null): bool
        {
            if ($secret === '' || $header === '') {
                return false;
            }
            $parts = [];
            foreach (explode(',', $header) as $kv) {
                $p = explode('=', trim($kv), 2);
                if (count($p) === 2) {
                    $parts[$p[0]] = $p[1];
                }
            }
            if (empty($parts['t']) || empty($parts['v1']) || !ctype_digit($parts['t'])) {
                return false;
            }
            $now ??= time();
            if (abs($now - (int) $parts['t']) > self::TOLERANCE) {
                return false;
            }
            $expected = hash_hmac('sha256', $parts['t'] . '.' . $rawBody, $secret);

            return hash_equals($expected, $parts['v1']);
        }
    }
}
