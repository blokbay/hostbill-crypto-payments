<?php
/**
 * Blokbay Crypto Payment Gateway for HostBill (payment module).
 *
 * Clients pay invoices in USDC, USDT, ETH, BTC or SOL on the Blokbay payment page. The funds go straight to the
 * merchant's own wallet (non-custodial, 1% fixed per payment). Flow:
 *  1. drawForm() shows a "Pay with crypto" button on the invoice. The button points to the module callback URL with a
 *     token signed with the secret key (invoice, amount, currency, day), so no API call is made just because someone
 *     opens an invoice.
 *  2. callback() with ?blokbay=pay creates the payment with POST /api/v1/payments (amount and currency of the invoice,
 *     reference hostbill:<site>:<invoice id>:<seal>, Idempotency-Key) and redirects the client to the Blokbay page.
 *     The seal is an HMAC of site, invoice, amount and currency made with the webhook signing secret.
 *  3. Blokbay sends a signed payment.paid webhook to the same callback URL. The module checks the HMAC-SHA256
 *     signature, reads the payment again from the API, checks reference, seal, currency and amount against the invoice
 *     and adds one transaction with the Blokbay payment id as transaction id (never twice).
 *  4. The client comes back with ?blokbay=return&blokbay_payment=<id>: the same checks run, then the client lands on
 *     the invoice.
 *
 * HostBill's module API is not publicly documented in full. This module only uses what public HostBill modules use
 * (class extending PaymentModule, $configuration, drawForm(), callback(), $this->invoice_id, $this->amount,
 * $this->client, $this->callback_url, addTransaction(), _transactionExists(), logActivity()) and reads the invoice with
 * the internal API wrapper when it exists (getInvoiceDetails, getCurrencies, documented at api2.hostbillapp.com).
 * See README.md, section "Tested with".
 *
 * @author  Blokbay <mail@blokbay.com>
 * @license MIT
 * @link    https://blokbay.com/docs/api
 */

require_once __DIR__ . '/lib/BlokbayClient.php';
require_once __DIR__ . '/lib/BlokbayConnect.php';

class Blokbay extends PaymentModule
{
    const NAME = 'Blokbay';
    const VER = '1.0.0';

    protected $modname = 'Blokbay Crypto Payments (USDC, USDT, BTC, ETH, SOL)';
    protected $description = 'Crypto payments in USDC, USDT, BTC, ETH and SOL straight to your own wallet (non-custodial, 1% per payment).';
    protected $version = '1.0.0';
    protected $filename = 'class.blokbay.php';
    protected $supportedCurrencies = ['USD', 'EUR', 'GBP', 'CHF', 'JPY', 'CAD', 'AUD', 'SGD', 'HKD', 'AED'];

    protected $configuration = [
        'secret_key' => [
            'value' => '',
            'type' => 'input',
            'description' => 'sk_live_... from your Blokbay dashboard, section "Payments from your site".',
        ],
        'webhook_secret' => [
            'value' => '',
            'type' => 'input',
            'description' => 'whsec_... In the same section set the webhook URL to the Callback URL of this module (shown by HostBill on this page).',
        ],
        'public_key' => [
            'value' => '',
            'type' => 'input',
            'description' => 'Optional, pk_live_... When set, webhooks from another Blokbay account are refused.',
        ],
        'callback_url' => [
            'value' => '',
            'type' => 'input',
            'description' => 'Optional. Leave empty: the Callback URL of this module is used. Paste it here only if "Connect with Blokbay" asks for it.',
        ],
        'api_url' => [
            'value' => '',
            'type' => 'input',
            'description' => 'Leave empty (https://blokbay.com). Only used to test against another server.',
        ],
    ];

    // Labels of the settings (key = module NAME + option name).
    protected $lang = [
        'english' => [
            'Blokbaysecret_key' => 'Secret key',
            'Blokbaywebhook_secret' => 'Webhook signing secret',
            'Blokbaypublic_key' => 'Public key (optional)',
            'Blokbaycallback_url' => 'Callback URL (optional)',
            'Blokbayapi_url' => 'API address',
        ],
    ];

    /** Parameters of this module on the callback URL (removed when the URL is rebuilt). */
    const OWN_PARAMS = ['blokbay', 'invoice', 'amount', 'currency', 'day', 't', 'blokbay_payment'];

    public function __construct()
    {
        parent::__construct();
        // Settings page: "Connect with Blokbay" box above the secret key (HTML; hidden by its own script when Blokbay is off).
        if (!self::isCallbackRequest()) {
            try {
                $this->configuration['secret_key']['description'] = $this->connectBox() . $this->configuration['secret_key']['description'];
            } catch (\Throwable $e) {
                // Never break the settings page: the manual keys still work.
            }
        }
    }

    // ------------------------------------------------------------------ settings

    protected function cfg($key)
    {
        return trim((string) ($this->configuration[$key]['value'] ?? ''));
    }

    protected function client()
    {
        return new Blokbay_HostbillClient($this->cfg('secret_key'), $this->cfg('api_url'));
    }

    protected static function isCallbackRequest()
    {
        return isset($_GET['blokbay']) || isset($_GET['blokbay_payment']) || !empty($_SERVER['HTTP_BLOKBAY_SIGNATURE']);
    }

    /**
     * "Connect with Blokbay" box (Blokbay_HostbillConnect::browserBox): PKCE in the administrator's browser on this settings
     * page, keys written into the fields of this module and saved by HostBill's own form (session and CSRF token of HostBill).
     * The webhook URL is the Callback URL of this module: $this->callback_url when HostBill sets it, otherwise the script below
     * looks for HostBill's own "Callback URL" on the page (same origin, "cmd=callback"), otherwise the optional field.
     */
    protected function connectBox()
    {
        $lang = '';
        if (!empty($_SERVER['HTTP_ACCEPT_LANGUAGE']) && is_string($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            $lang = substr($_SERVER['HTTP_ACCEPT_LANGUAGE'], 0, 2);
        }
        $core = new Blokbay_HostbillConnect($this->cfg('api_url'), $lang);
        $known = $this->callbackUrl(false);
        $finder = '<input type="hidden" id="blokbay-hb-callback" value="' . Blokbay_HostbillConnect::e($known) . '">'
            . '<script>(function f(){if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",f);return;}'
            . 'var h=document.getElementById("blokbay-hb-callback");if(!h||h.value){return;}'
            . 'var o=location.origin,re=/https?:\/\/[^\s"\'<>]*[?&]cmd=callback[^\s"\'<>]*/,all=document.querySelectorAll("input,textarea,a,code,span,td,div,p"),i,v,m;'
            . 'for(i=0;i<all.length;i++){if(all[i].id==="blokbay-hb-callback"){continue;}v=all[i].value||all[i].getAttribute("href")||(all[i].children.length?"":all[i].textContent)||"";m=re.exec(v);'
            . 'if(m){try{if(new URL(m[0]).origin===o){h.value=m[0].replace(/&amp;/g,"&");return;}}catch(e){}}}'
            . 'var c=document.querySelector("input[name=\'callback_url\'],input[name$=\'[callback_url]\']");if(c&&c.value){h.value=c.value.trim();}})();</script>';

        return $finder . $core->browserBox([
            'platform' => 'hostbill',
            'fields' => ['secret_key' => 'secret_key', 'webhook_secret' => 'webhook_secret', 'public_key' => 'public_key', 'api_url' => 'api_url'],
            'site' => '',
            'webhook_selector' => '#blokbay-hb-callback',
            'connected' => $this->cfg('secret_key') !== '' ? true : null,
        ]);
    }

    // ------------------------------------------------------------------ addresses and references

    /** Address of this HostBill installation (InstallURL), or the scheme and host of the request. */
    protected function siteUrl()
    {
        $url = '';
        try {
            if (class_exists('Engine') && method_exists('Engine', 'singleton')) {
                $url = (string) Engine::singleton()->getConfig('InstallURL');
            }
        } catch (\Throwable $e) {
            $url = '';
        }
        if ($url === '' && !empty($_SERVER['HTTP_HOST'])) {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            $url = ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . '/';
        }

        return rtrim($url, '/') . '/';
    }

    /**
     * Callback URL of this module: the one HostBill gives the module, the optional setting, or (inside callback() only) the
     * address of the current request without the parameters of this module.
     */
    protected function callbackUrl($fromRequest = true)
    {
        $url = is_string($this->callback_url ?? null) ? trim($this->callback_url) : '';
        if ($url === '') {
            $url = $this->cfg('callback_url');
        }
        if ($url === '' && $fromRequest && !empty($_SERVER['REQUEST_URI'])) {
            $url = rtrim($this->siteUrl(), '/') . (string) $_SERVER['REQUEST_URI'];
        }
        if ($url === '') {
            return '';
        }
        $parts = parse_url($url);
        $query = [];
        parse_str((string) ($parts['query'] ?? ''), $query);
        foreach (self::OWN_PARAMS as $p) {
            unset($query[$p]);
        }
        $base = strtok($url, '?#');

        return $base . ($query ? '?' . http_build_query($query) : '');
    }

    /** Callback URL with more parameters. */
    protected function withParams($url, array $params)
    {
        return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($params);
    }

    protected function invoiceUrl($invoiceId)
    {
        return $this->siteUrl() . '?cmd=clientarea&action=invoice&id=' . (int) $invoiceId;
    }

    /** Short tag of this HostBill installation, so payments of another site on the same Blokbay account are never applied here. */
    protected function siteTag()
    {
        return substr(hash('sha256', rtrim(strtolower($this->siteUrl()), '/')), 0, 8);
    }

    /** Seal of the reference: invoice, amount and currency signed with the webhook signing secret (it stays the same on "Connect again"). */
    protected function seal($invoiceId, $amount, $currency)
    {
        return substr(hash_hmac('sha256', 'ref|' . $this->siteTag() . '|' . (int) $invoiceId . '|' . $amount . '|' . strtoupper($currency), 'blokbay-hostbill:' . $this->cfg('webhook_secret')), 0, 16);
    }

    protected function reference($invoiceId, $amount, $currency)
    {
        return 'hostbill:' . $this->siteTag() . ':' . (int) $invoiceId . ':' . $this->seal($invoiceId, $amount, $currency);
    }

    /** [invoice id, seal] from a reference of this site, or null. */
    protected function parseReference($reference)
    {
        if (preg_match('/^hostbill:([a-f0-9]{8}):([1-9]\d{0,18}):([a-f0-9]{16})$/', (string) $reference, $m) && hash_equals($this->siteTag(), $m[1])) {
            return [(int) $m[2], $m[3]];
        }

        return null;
    }

    /** Token of the "Pay with crypto" button. */
    protected function payToken($invoiceId, $amount, $currency, $day)
    {
        return substr(hash_hmac('sha256', 'pay|' . (int) $invoiceId . '|' . $amount . '|' . strtoupper($currency) . '|' . $day, 'blokbay-hostbill:' . $this->cfg('secret_key')), 0, 32);
    }

    // ------------------------------------------------------------------ invoices (internal API, when available)

    /** Internal HostBill API call through ApiWrapper (as in the HostBill module samples); null when not available. */
    protected function api($call, array $params = [])
    {
        if (!class_exists('ApiWrapper')) {
            return null;
        }
        try {
            $api = new ApiWrapper();
            $res = $api->$call($params);
        } catch (\Throwable $e) {
            return null;
        }

        return is_array($res) ? $res : null;
    }

    /** Currency code of a HostBill currency id (getCurrencies: "main" has id 0). */
    protected function currencyCode($currencyId)
    {
        $list = $this->api('getCurrencies');
        if ($list === null) {
            return '';
        }
        $id = (string) (int) $currencyId;
        if (isset($list['main']) && is_array($list['main']) && (string) (int) ($list['main']['id'] ?? 0) === $id) {
            return strtoupper((string) ($list['main']['iso'] ?? $list['main']['code'] ?? ''));
        }
        foreach ((array) ($list['currencies'] ?? []) as $c) {
            if (is_array($c) && (string) (int) ($c['id'] ?? -1) === $id) {
                return strtoupper((string) ($c['iso'] ?? $c['code'] ?? ''));
            }
        }

        return '';
    }

    /**
     * Invoice as the module needs it: status, client, currency code, amount still due and transaction ids; null when the internal
     * API is not available, false when the invoice cannot be read.
     */
    protected function invoice($invoiceId)
    {
        if (!class_exists('ApiWrapper')) {
            return null;
        }
        $res = $this->api('getInvoiceDetails', ['id' => (int) $invoiceId]);
        $inv = is_array($res['invoice'] ?? null) ? $res['invoice'] : null;
        if ($inv === null || (int) ($inv['id'] ?? 0) !== (int) $invoiceId) {
            return false;
        }
        $paid = 0.0;
        $ids = [];
        foreach ((array) ($res['transactions'] ?? []) as $t) {
            if (!is_array($t)) {
                continue;
            }
            $paid += (float) ($t['in'] ?? 0) - (float) ($t['out'] ?? 0);
            if (!empty($t['trans_id'])) {
                $ids[] = (string) $t['trans_id'];
            }
        }
        $code = $this->currencyCode($inv['currency_id'] ?? 0);

        return [
            'id' => (int) $invoiceId,
            'status' => (string) ($inv['status'] ?? ''),
            'client_id' => (int) ($inv['client_id'] ?? 0),
            'currency' => $code,
            'total' => (float) ($inv['total'] ?? 0),
            'due' => round((float) ($inv['total'] ?? 0) - $paid, 2),
            'transactions' => $ids,
            'email' => (string) ($inv['client']['email'] ?? ''),
            'language' => (string) ($inv['client']['language'] ?? ''),
        ];
    }

    /** Currency of the amount HostBill asks this module to collect. */
    protected function currencyOfAmount()
    {
        foreach (['currency', 'currency_code'] as $prop) {
            $v = $this->$prop ?? null;
            if (is_array($v)) {
                $v = $v['iso'] ?? $v['code'] ?? null;
            }
            if (is_string($v) && preg_match('/^[A-Za-z]{3}$/', trim($v))) {
                return strtoupper(trim($v));
            }
        }
        $inv = $this->invoice((int) $this->invoice_id);
        if (is_array($inv) && $inv['currency'] !== '') {
            return $inv['currency'];
        }
        $list = $this->api('getCurrencies');

        return is_array($list['main'] ?? null) ? strtoupper((string) ($list['main']['iso'] ?? $list['main']['code'] ?? '')) : '';
    }

    // ------------------------------------------------------------------ texts

    protected static function langCode($name)
    {
        $map = [
            'english' => 'en', 'italian' => 'it', 'french' => 'fr', 'german' => 'de', 'spanish' => 'es',
            'portuguese' => 'pt', 'portuguese-br' => 'pt', 'brazilian' => 'pt', 'russian' => 'ru', 'chinese' => 'zh',
            'japanese' => 'ja', 'hindi' => 'hi', 'korean' => 'ko', 'turkish' => 'tr', 'indonesian' => 'id', 'arabic' => 'ar',
            'vietnamese' => 'vi', 'polish' => 'pl',
        ];
        $name = strtolower(trim((string) $name));
        $code = $map[$name] ?? (preg_match('/^[a-z]{2}/', $name) ? substr($name, 0, 2) : 'en');

        return is_file(__DIR__ . '/lang/' . $code . '.php') ? $code : 'en';
    }

    /** Client text in the client's language, English when missing. */
    protected static function t($key, $language = '', ...$args)
    {
        static $cache = [];
        $code = self::langCode($language);
        foreach (array_unique([$code, 'en']) as $c) {
            if (!isset($cache[$c])) {
                $cache[$c] = (array) include __DIR__ . '/lang/' . $c . '.php';
            }
        }
        $text = $cache[$code][$key] ?? $cache['en'][$key] ?? $key;

        return $args ? vsprintf($text, $args) : $text;
    }

    protected static function h($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    protected function clientLanguage()
    {
        return is_array($this->client ?? null) ? (string) ($this->client['language'] ?? '') : '';
    }

    // ------------------------------------------------------------------ invoice page

    /**
     * Invoice page: "Pay with crypto" button (a link: the callback URL already has a query string), or a message.
     */
    public function drawForm($autosubmit = false)
    {
        $lang = $this->clientLanguage();
        $message = static function ($text) {
            return '<p class="blokbay-message">' . self::h($text) . '</p>';
        };
        $callback = $this->callbackUrl(false);
        if ($this->cfg('secret_key') === '' || $this->cfg('webhook_secret') === '' || $callback === '') {
            return $message(self::t('failed', $lang));
        }
        $currency = $this->currencyOfAmount();
        if (!Blokbay_HostbillClient::supported($currency)) {
            return $message(self::t('unsupported', $lang, $currency !== '' ? $currency : '?', implode(', ', array_keys(Blokbay_HostbillClient::CURRENCIES))));
        }
        $invoiceId = (int) $this->invoice_id;
        $amount = Blokbay_HostbillClient::amount($this->amount ?? 0, $currency);
        $day = gmdate('Ymd');
        $href = $this->withParams($callback, [
            'blokbay' => 'pay',
            'invoice' => $invoiceId,
            'amount' => $amount,
            'currency' => $currency,
            'day' => $day,
            't' => $this->payToken($invoiceId, $amount, $currency, $day),
        ]);
        $html = '<div class="blokbay-pay"><a class="btn btn-success" id="blokbay-pay-button" href="' . self::h($href) . '">' . self::h(self::t('pay', $lang)) . '</a>'
            . '<p class="small text-muted">' . self::h(self::t('intro', $lang)) . '</p></div>';
        if ($autosubmit) {
            $html .= '<script>setTimeout(function () { var a = document.getElementById("blokbay-pay-button"); if (a) { location.href = a.href; } }, 3000);</script>';
        }

        return $html;
    }

    // ------------------------------------------------------------------ callback

    protected function end($code, $text)
    {
        if (!headers_sent()) {
            http_response_code((int) $code);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo $text;
        exit;
    }

    protected function redirect($url)
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store');
            header('Location: ' . $url, true, 302);
        }
        exit;
    }

    protected function log($output, $result)
    {
        $names = ['success' => 'PAYMENT_SUCCESS', 'failure' => 'PAYMENT_FAILURE', 'pending' => 'PAYMENT_PENDING'];
        $const = 'PaymentModule::' . ($names[$result] ?? 'PAYMENT_FAILURE');
        try {
            $this->logActivity(['output' => $output, 'result' => defined($const) ? constant($const) : ucfirst($result)]);
        } catch (\Throwable $e) {
            // Logging must never stop a payment.
        }
    }

    /** One request at a time per payment (the webhook and the client's return can arrive together). */
    protected function lock($paymentId)
    {
        $file = rtrim(sys_get_temp_dir(), '/\\') . '/blokbay-hostbill-' . substr(hash('sha256', $this->siteTag() . $paymentId), 0, 32) . '.lock';
        $fh = @fopen($file, 'c');
        if ($fh === false) {
            return true;
        }
        $end = microtime(true) + 10;
        while (!flock($fh, LOCK_EX | LOCK_NB)) {
            if (microtime(true) > $end) {
                fclose($fh);

                return false;
            }
            usleep(100000);
        }

        return $fh;
    }

    protected function unlock($fh)
    {
        if (is_resource($fh)) {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    protected function alreadyRecorded($paymentId, $invoice)
    {
        if (is_array($invoice) && in_array($paymentId, $invoice['transactions'], true)) {
            return true;
        }
        if (method_exists($this, '_transactionExists')) {
            try {
                return (bool) $this->_transactionExists($paymentId);
            } catch (\Throwable $e) {
                return false;
            }
        }

        return false;
    }

    /**
     * Applies a Blokbay payment (already read again from the API) to its invoice. Returns [result, invoice id, HTTP status]:
     * 200 = done or not retryable (logged), 503 = try again later.
     */
    protected function apply(array $payment, $source)
    {
        $paymentId = (string) ($payment['id'] ?? '');
        $log = [
            'payment' => $paymentId,
            'reference' => $payment['reference'] ?? null,
            'amount' => $payment['amount'] ?? null,
            'currency' => $payment['currency'] ?? null,
            'coin' => $payment['coin'] ?? null,
            'network' => $payment['network'] ?? null,
            'tx' => $payment['tx'] ?? null,
            'source' => $source,
        ];
        $ref = $this->parseReference($payment['reference'] ?? '');
        if ($ref === null) {
            $this->log($log + ['message' => 'Ignored: not an invoice of this site'], 'failure');

            return ['ignored', 0, 200];
        }
        [$invoiceId, $seal] = $ref;
        $log['invoice'] = $invoiceId;
        if (($payment['status'] ?? '') !== 'paid') {
            $this->log($log + ['status' => $payment['status'] ?? null], 'pending');

            return ['pending', $invoiceId, 200];
        }
        $currency = strtoupper((string) ($payment['currency'] ?? ''));
        if (!Blokbay_HostbillClient::supported($currency) || !preg_match('/^\d+(\.\d+)?$/', (string) ($payment['amount'] ?? ''))) {
            $this->log($log + ['message' => 'Refused: amount or currency not valid'], 'failure');

            return ['refused', $invoiceId, 200];
        }
        $amount = Blokbay_HostbillClient::amount($payment['amount'], $currency);
        // The seal proves that this module created the payment for this invoice, this amount and this currency.
        if (!hash_equals($this->seal($invoiceId, $amount, $currency), $seal)) {
            $this->log($log + ['message' => 'Refused: amount or currency differ from the ones of the invoice when the payment was created'], 'failure');

            return ['amount_mismatch', $invoiceId, 200];
        }

        $fh = $this->lock($paymentId);
        if ($fh === false) {
            return ['busy', $invoiceId, 503];
        }
        try {
            $invoice = $this->invoice($invoiceId);
            if ($invoice === false) {
                $this->log($log + ['message' => 'Error: invoice not readable'], 'failure');

                return ['error', $invoiceId, 503];
            }
            if ($this->alreadyRecorded($paymentId, $invoice)) {
                return ['duplicate', $invoiceId, 200];
            }
            if (is_array($invoice)) {
                $status = strtolower($invoice['status']);
                if ($status === 'paid') {
                    $this->log($log + ['message' => 'Invoice already paid: Blokbay payment not applied, add it as credit if needed'], 'failure');

                    return ['already_paid', $invoiceId, 200];
                }
                if ($status !== 'unpaid') {
                    $this->log($log + ['invoice_status' => $invoice['status'], 'message' => 'Refused: invoice is not unpaid, apply the payment manually'], 'failure');

                    return ['refused', $invoiceId, 200];
                }
                if ($invoice['currency'] !== '' && $invoice['currency'] !== $currency) {
                    $this->log($log + ['invoice_currency' => $invoice['currency'], 'message' => 'Refused: currency does not match the invoice, apply the payment manually'], 'failure');

                    return ['currency_mismatch', $invoiceId, 200];
                }
                if ($invoice['currency'] === $currency && !Blokbay_HostbillClient::sameAmount($amount, Blokbay_HostbillClient::amount($invoice['due'], $currency), $currency)) {
                    $this->log($log + ['invoice_due' => $invoice['due'], 'message' => 'Refused: amount does not match the amount due on the invoice, apply the payment manually'], 'failure');

                    return ['amount_mismatch', $invoiceId, 200];
                }
            }
            $tx = [
                'invoice_id' => $invoiceId,
                'description' => (!empty($payment['test']) ? 'Blokbay TEST payment (simulated, no money moved)' : 'Blokbay ' . trim(($payment['coin'] ?? '') . ' ' . ($payment['network'] ?? '')) . ' ' . ($payment['tx'] ?? '')),
                'in' => $amount,
                'fee' => 0,
                'transaction_id' => $paymentId,
            ];
            if (is_array($invoice) && $invoice['client_id'] > 0) {
                $tx['client_id'] = $invoice['client_id'];
            }
            $this->addTransaction($tx);
            $this->log($log + ['message' => is_array($invoice) ? 'Paid' : 'Paid (amount checked against the invoice amount when the payment was created)'], 'success');

            return ['paid', $invoiceId, 200];
        } finally {
            $this->unlock($fh);
        }
    }

    public function callback()
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $client = $this->client();
        $callback = $this->callbackUrl(true);

        // ------------------------------------------------------------ 1. Signed webhook
        if ($method === 'POST') {
            $raw = (string) file_get_contents('php://input');
            $signature = (string) ($_SERVER['HTTP_BLOKBAY_SIGNATURE'] ?? '');
            if (!Blokbay_HostbillClient::verifySignature($raw, $signature, $this->cfg('webhook_secret'))) {
                $this->log(['event' => $_SERVER['HTTP_BLOKBAY_EVENT_ID'] ?? null, 'signature' => $signature !== '' ? 'present' : 'missing', 'message' => 'Error: invalid webhook signature'], 'failure');
                $this->end(401, 'invalid signature');
            }
            $event = json_decode($raw, true);
            if (!is_array($event) || !isset($event['type'])) {
                $this->end(400, 'bad payload');
            }
            $pk = $this->cfg('public_key');
            if ($pk !== '' && ($event['account'] ?? null) !== $pk) {
                $this->log(['event' => $event['id'] ?? null, 'account' => $event['account'] ?? null, 'message' => 'Error: webhook from another Blokbay account'], 'failure');
                $this->end(400, 'wrong account');
            }
            if ($event['type'] !== 'payment.paid') {
                $this->end(200, 'ok: nothing to do for ' . substr((string) $event['type'], 0, 40));
            }
            $paymentId = (string) ($event['data']['id'] ?? '');
            if (!Blokbay_HostbillClient::isPaymentId($paymentId)) {
                $this->end(400, 'payment id missing');
            }
            // Never trust the request body: read the payment again with the secret key.
            $payment = $client->getPayment($paymentId);
            if (($payment['id'] ?? null) !== $paymentId || !isset($payment['status'])) {
                $this->end(503, 'payment not readable, retry later');
            }
            $result = $this->apply($payment, 'webhook');
            $this->end($result[2], ($result[2] === 200 ? 'ok: ' : 'retry: ') . $result[0]);
        }

        $action = (string) ($_GET['blokbay'] ?? '');

        // ------------------------------------------------------------ 2. "Pay with crypto"
        if ($action === 'pay') {
            $invoiceId = (int) ($_GET['invoice'] ?? 0);
            $amount = (string) ($_GET['amount'] ?? '');
            $currency = strtoupper((string) ($_GET['currency'] ?? ''));
            $day = (string) ($_GET['day'] ?? '');
            $token = (string) ($_GET['t'] ?? '');
            $back = $this->invoiceUrl($invoiceId);
            $fresh = in_array($day, [gmdate('Ymd'), gmdate('Ymd', time() - 86400)], true);
            if ($invoiceId < 1 || !$fresh || $this->cfg('secret_key') === '' || !hash_equals($this->payToken($invoiceId, $amount, $currency, $day), $token)
                || !Blokbay_HostbillClient::supported($currency) || $this->cfg('webhook_secret') === '') {
                $this->redirect($back);
            }
            $invoice = $this->invoice($invoiceId);
            if ($invoice === false || (is_array($invoice) && strcasecmp($invoice['status'], 'Unpaid') !== 0)) {
                $this->redirect($back);
            }
            $lang = is_array($invoice) ? $invoice['language'] : '';
            $amount = Blokbay_HostbillClient::amount($amount, $currency);
            $data = [
                'amount' => $amount,
                'currency' => $currency,
                'reference' => $this->reference($invoiceId, $amount, $currency),
                'description' => mb_substr(self::t('invoice', $lang, '#' . $invoiceId), 0, 200),
                'url_success' => $this->withParams($callback, ['blokbay' => 'return', 'invoice' => $invoiceId]),
                'url_cancel' => $back,
            ];
            if (is_array($invoice) && filter_var($invoice['email'], FILTER_VALIDATE_EMAIL)) {
                $data['customer_email'] = $invoice['email'];
            }
            // Same key for the same invoice, amount, currency and day: a double click or a reload reuses the payment.
            $key = 'hostbill-' . $this->siteTag() . '-' . $invoiceId . '-' . $amount . '-' . $currency . '-' . gmdate('Ymd');
            $res = $client->createPayment($data, $key);
            $url = is_string($res['url'] ?? null) ? $res['url'] : '';
            if (empty($res['id']) || !preg_match('#^https?://#i', $url)) {
                $this->log(['invoice' => $invoiceId, 'error' => $res['error'] ?? 'error', 'message' => $res['message'] ?? null, 'http' => $res['_code'] ?? 0], 'failure');
                $this->end(502, self::t('failed', $lang));
            }
            $this->redirect($url);
        }

        // ------------------------------------------------------------ 3. Client back from the payment page
        if ($action === 'return') {
            $invoiceId = (int) ($_GET['invoice'] ?? 0);
            $paymentId = (string) ($_GET['blokbay_payment'] ?? '');
            $back = $invoiceId > 0 ? $this->invoiceUrl($invoiceId) : $this->siteUrl() . '?cmd=clientarea';
            if ($invoiceId > 0 && Blokbay_HostbillClient::isPaymentId($paymentId)) {
                $payment = $client->getPayment($paymentId);
                $ref = ($payment['id'] ?? null) === $paymentId ? $this->parseReference($payment['reference'] ?? '') : null;
                if ($ref !== null && $ref[0] === $invoiceId && ($payment['status'] ?? '') === 'paid') {
                    $this->apply($payment, 'return');
                }
            }
            $this->redirect($back);
        }

        $this->end(400, 'unknown request');
    }
}
