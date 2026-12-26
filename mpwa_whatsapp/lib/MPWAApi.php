<?php

namespace WHMCS\Module\Addon\MpwaWhatsapp;

use WHMCS\Database\Capsule;

if (!defined("WHMCS")) die("This file cannot be accessed directly");

class MPWAApi
{
    protected $apiKey;
    protected $sender;
    protected $baseUrl;
    protected $adminNumber;
    protected $locale;
    protected $defaultCountryCode;

    public function __construct()
    {
        $settings = $this->getSettings();
        $this->apiKey = $settings['api_key'] ?? '';
        $this->sender = $settings['sender'] ?? '';
        $this->baseUrl = rtrim(trim($settings['base_url'] ?? ''),'/');
        $locale = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($settings['locale'] ?? 'en'));
        $this->locale = $locale !== '' ? $locale : 'en';
        $this->adminNumber = $settings['admin_number'] ?? '';
        $countryCode = preg_replace('/[^0-9]/', '', (string) ($settings['default_country_code'] ?? '91'));
        $this->defaultCountryCode = $countryCode !== '' ? $countryCode : '91';
    }

    protected function getSettings()
    {
        $settings = [];
        $rows = Capsule::table('tbladdonmodules')
            ->where('module', 'mpwa_whatsapp')
            ->get();
        foreach ($rows as $row) {
            $settings[$row->setting] = $row->value;
        }
        return $settings;
    }

    public function getSetting($key)
    {
        $settings = $this->getSettings();
        return $settings[$key] ?? '';
    }

    public function sendText($number, $message)
    {
        if (empty($number) || empty($message)) {
            return ['status' => false, 'msg' => 'Number or message is empty'];
        }
        $number = $this->normalizeNumber($number);
        $url = $this->baseUrl . '/' . $this->locale . '/send-message';
        $params = [
            'api_key' => $this->apiKey,
            'sender' => $this->sender,
            'number' => $number,
            'message' => $message,
        ];
        return $this->callApi($url, $params);
    }

    public function sendMedia($number, $message, $mediaUrl, $mediaType = 'document')
    {
        if (empty($number)) {
            return ['status' => false, 'msg' => 'Number is empty'];
        }
        if (!$this->isSafePublicMediaUrl($mediaUrl)) {
            return ['status' => false, 'msg' => 'Media URL must use HTTPS and must not target a private or local address'];
        }
        $number = $this->normalizeNumber($number);
        $url = $this->baseUrl . '/' . $this->locale . '/send-media';
        $params = [
            'api_key' => $this->apiKey,
            'sender' => $this->sender,
            'number' => $number,
            'url' => $mediaUrl,
            'media_type' => $mediaType,
            'caption' => $message,
        ];
        return $this->callApi($url, $params);
    }

    public function sendWithCC($number, $message, $mediaUrl = null, $mediaType = null)
    {
        if ($mediaUrl && $mediaType) {
            $result = $this->sendMedia($number, $message, $mediaUrl, $mediaType);
        } else {
            $result = $this->sendText($number, $message);
        }
        if (!empty($this->adminNumber)) {
            $ccMsg = "📋 *CC: Msg to {$number}*\n\n" . $message;
            $this->sendText($this->adminNumber, $ccMsg);
        }
        return $result;
    }

    public function getDeviceStatus()
    {
        $url = $this->baseUrl . '/' . $this->locale . '/info-devices';
        $params = ['api_key' => $this->apiKey];
        return $this->callApi($url, $params);
    }

    public function checkNumber($number)
    {
        $number = $this->normalizeNumber($number);
        $url = $this->baseUrl . '/' . $this->locale . '/check-number';
        $params = [
            'api_key' => $this->apiKey,
            'sender' => $this->sender,
            'number' => $number,
        ];
        return $this->callApi($url, $params);
    }

    protected function normalizeNumber($number)
    {
        $number = preg_replace('/[^0-9]/', '', $number);
        if (substr($number, 0, 1) === '0') {
            $number = $this->defaultCountryCode . substr($number, 1);
        }
        return $number;
    }

    protected function callApi($url, $params)
    {
        if (!$this->isSafeGatewayUrl($this->baseUrl)) {
            return ['status' => false, 'msg' => 'Gateway Base URL must use HTTPS and must not target a private or local address'];
        }
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($params, '', '&'),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($error) {
            return ['status' => false, 'msg' => 'cURL Error: ' . $error];
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            return ['status' => false, 'msg' => 'Gateway returned HTTP status ' . $httpCode];
        }
        $data = json_decode($response, true);
        if (!$data) {
            return ['status' => false, 'msg' => 'Invalid API response'];
        }
        return $data;
    }

    protected function isSafeGatewayUrl($baseUrl)
    {
        return $this->isSafePublicUrl($baseUrl);
    }

    protected function isSafePublicMediaUrl($url)
    {
        return $this->isSafePublicUrl($url);
    }

    protected function isSafePublicUrl($url)
    {
        $parts = parse_url(trim((string) $url));
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https') {
            return false;
        }
        if (isset($parts['query']) || isset($parts['fragment'])) {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        if ($host === '' || preg_match('/[\x00-\x20]/', $host)) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return !$this->isPrivateAddress($host);
        }
        $addresses = [];
        foreach ((@gethostbynamel($host) ?: []) as $address) {
            $addresses[] = $address;
        }
        if (function_exists('dns_get_record')) {
            foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
                if (!empty($record['ip'])) {
                    $addresses[] = $record['ip'];
                }
                if (!empty($record['ipv6'])) {
                    $addresses[] = $record['ipv6'];
                }
            }
        }
        if (!$addresses) {
            return false;
        }
        foreach (array_unique($addresses) as $address) {
            if ($this->isPrivateAddress($address)) {
                return false;
            }
        }
        return true;
    }

    protected function isPrivateAddress($address)
    {
        $public = filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
        if ($public === false) {
            return true;
        }
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($address);
            if ($long === false) {
                return true;
            }
            $blocked = [
                ['10.0.0.0', '10.255.255.255'],
                ['127.0.0.0', '127.255.255.255'],
                ['169.254.0.0', '169.254.255.255'],
                ['172.16.0.0', '172.31.255.255'],
                ['192.168.0.0', '192.168.255.255'],
                ['100.64.0.0', '100.127.255.255'],
            ];
            foreach ($blocked as $range) {
                if ($long >= ip2long($range[0]) && $long <= ip2long($range[1])) {
                    return true;
                }
            }
            return false;
        }
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $lower = strtolower($address);
            return $lower === '::1'
                || substr($lower, 0, 2) === 'fc'
                || substr($lower, 0, 2) === 'fd'
                || substr($lower, 0, 5) === 'fe80'
                || substr($lower, 0, 5) === '::ffff';
        }
        return true;
    }

    public static function logMessage($number, $message, $type, $resultStatus, $userId = null, $invoiceId = null)
    {
        Capsule::table('mod_mpwa_whatsapp_logs')->insert([
            'number' => $number,
            'message' => mb_substr($message, 0, 500),
            'type' => $type,
            'status' => $resultStatus ? 'success' : 'failed',
            'user_id' => $userId,
            'invoice_id' => $invoiceId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function getTodayStats()
    {
        $today = date('Y-m-d');
        return [
            'total' => Capsule::table('mod_mpwa_whatsapp_logs')
                ->whereDate('created_at', $today)->count(),
            'success' => Capsule::table('mod_mpwa_whatsapp_logs')
                ->whereDate('created_at', $today)->where('status', 'success')->count(),
            'failed' => Capsule::table('mod_mpwa_whatsapp_logs')
                ->whereDate('created_at', $today)->where('status', 'failed')->count(),
        ];
    }

    public static function getTotalSent()
    {
        return Capsule::table('mod_mpwa_whatsapp_logs')->count();
    }

    public static function getClientCount()
    {
        return Capsule::table('tblclients')->count();
    }

    public static function getClientsWithPhone()
    {
        return Capsule::table('tblclients')
            ->select('id', 'firstname', 'lastname', 'email', 'phonenumber', 'status')
            ->where('status', 'Active')
            ->whereNotNull('phonenumber')
            ->where('phonenumber', '!=', '')
            ->orderBy('firstname')
            ->get();
    }
}
