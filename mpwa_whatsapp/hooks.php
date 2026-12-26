<?php

use Illuminate\Database\Capsule\Manager as Capsule;
use WHMCS\Module\Addon\MpwaWhatsapp\MPWAApi;

if (!defined("WHMCS")) die("This file cannot be accessed directly");

require_once __DIR__ . '/lib/MPWAApi.php';

function mpwa_getModuleSetting($key, $default = '')
{
    return Capsule::table('tbladdonmodules')
        ->where('module', 'mpwa_whatsapp')
        ->where('setting', $key)
        ->value('value') ?: $default;
}

function mpwa_isModuleEnabled()
{
    $status = mpwa_getModuleSetting('status');
    return $status === 'on';
}

function mpwa_getEventMessage($event, $mergeFields)
{
    $row = Capsule::table('mod_mpwa_whatsapp_messages')
        ->where('event', $event)
        ->where('status', 'on')
        ->first();
    if (!$row) return null;
    $message = $row->message;
    foreach ($mergeFields as $key => $value) {
        $message = str_replace('{$' . $key . '}', $value, $message);
    }
    $configs = Capsule::table('tblconfiguration')
        ->whereIn('setting', ['CompanyName', 'SystemURL'])
        ->pluck('value', 'setting');
    $message = str_replace('{$companyname}', $configs['CompanyName'] ?? '', $message);
    $whmcsUrl = rtrim($configs['SystemURL'] ?? '', '/');
    $message = str_replace('{$whmcs_url}', $whmcsUrl, $message);
    $message = str_replace('{$client_area_url}', $whmcsUrl . '/clientarea.php', $message);
    return $message;
}

function mpwa_getClientPhone($userId)
{
    $phone = Capsule::table('tblclients')
        ->where('id', $userId)
        ->value('phonenumber');
    if (!$phone) return null;
    $phone = preg_replace('/[^0-9]/', '', $phone);
    if (substr($phone, 0, 1) === '0') {
        $countryCode = mpwa_getModuleSetting('default_country_code', '91');
        $phone = $countryCode . substr($phone, 1);
    }
    return $phone;
}

function mpwa_getClientName($userId)
{
    $client = Capsule::table('tblclients')
        ->where('id', $userId)
        ->first(['firstname', 'lastname']);
    if (!$client) return '';
    return $client->firstname . ' ' . $client->lastname;
}

function mpwa_getInvoiceUrl($invoiceId)
{
    $whmcsUrl = rtrim(Capsule::table('tblconfiguration')->where('setting', 'SystemURL')->value('value') ?: '', '/');
    return $whmcsUrl . '/viewinvoice.php?id=' . $invoiceId;
}

function mpwa_sendAndLog($api, $phone, $message, $type, $userId = null, $invoiceId = null)
{
    $result = $api->sendWithCC($phone, $message);
    $status = $result && !empty($result['status']);
    MPWAApi::logMessage($phone, $message, $type, $status, $userId, $invoiceId);
    return $result;
}

add_hook('ClientAdd', 1, function ($vars) {
    if (!mpwa_isModuleEnabled()) return;
    $userId = $vars['userid'] ?? $vars['client_id'] ?? 0;
    $message = mpwa_getEventMessage('ClientAdd', [
        'clientname' => $vars['firstname'] . ' ' . $vars['lastname'],
        'client_id' => $userId,
        'email' => $vars['email'],
        'phonenumber' => $vars['phonenumber'],
    ]);
    if (!$message) return;
    $phone = mpwa_getClientPhone($userId);
    if (!$phone) {
        $phone = preg_replace('/[^0-9]/', '', $vars['phonenumber']);
    }
    if ($phone) {
        $api = new MPWAApi();
        mpwa_sendAndLog($api, $phone, $message, 'ClientAdd', $userId);
    }
});

add_hook('InvoiceCreation', 1, function ($vars) {
    if (!mpwa_isModuleEnabled()) return;
    $invoiceId = $vars['invoiceid'];
    $invoice = Capsule::table('tblinvoices')->where('id', $invoiceId)->first();
    if (!$invoice) return;
    $userId = $invoice->userid;
    $message = mpwa_getEventMessage('InvoiceCreation', [
        'clientname' => mpwa_getClientName($userId),
        'client_id' => $userId,
        'invoice_id' => $invoiceId,
        'invoice_total' => $invoice->total,
        'invoice_duedate' => $invoice->duedate,
        'invoice_url' => mpwa_getInvoiceUrl($invoiceId),
    ]);
    if (!$message) return;
    $phone = mpwa_getClientPhone($userId);
    if ($phone) {
        $api = new MPWAApi();
        mpwa_sendAndLog($api, $phone, $message, 'InvoiceCreation', $userId, $invoiceId);
    }
});

add_hook('InvoicePaid', 1, function ($vars) {
    if (!mpwa_isModuleEnabled()) return;
    $invoiceId = $vars['invoiceid'];
    $invoice = Capsule::table('tblinvoices')->where('id', $invoiceId)->first();
    if (!$invoice) return;
    $userId = $invoice->userid;
    $mF = [
        'clientname' => mpwa_getClientName($userId),
        'client_id' => $userId,
        'invoice_id' => $invoiceId,
        'invoice_total' => $invoice->total,
        'invoice_datepaid' => $invoice->datepaid,
        'invoice_url' => mpwa_getInvoiceUrl($invoiceId),
    ];
    $message = mpwa_getEventMessage('InvoicePaid', $mF);
    if (!$message) return;
    $phone = mpwa_getClientPhone($userId);
    if ($phone) {
        $api = new MPWAApi();
        mpwa_sendAndLog($api, $phone, $message, 'InvoicePaid', $userId, $invoiceId);
    }
});

add_hook('AcceptOrder', 1, function ($vars) {
    if (!mpwa_isModuleEnabled()) return;
    $orderId = $vars['orderid'];
    $order = Capsule::table('tblorders')->where('id', $orderId)->first();
    if (!$order) return;
    $userId = $order->userid;
    $message = mpwa_getEventMessage('AcceptOrder', [
        'clientname' => mpwa_getClientName($userId),
        'client_id' => $userId,
        'order_id' => $orderId,
        'order_total' => $order->amount,
    ]);
    if (!$message) return;
    $phone = mpwa_getClientPhone($userId);
    if ($phone) {
        $api = new MPWAApi();
        mpwa_sendAndLog($api, $phone, $message, 'AcceptOrder', $userId);
    }
});

add_hook('AfterModuleCreate', 1, function ($vars) {
    if (!mpwa_isModuleEnabled()) return;
    $params = $vars['params'] ?? $vars;
    $userId = $params['userid'] ?? 0;
    if (!$userId) return;
    $productName = 'Service';
    if (isset($params['model']) && method_exists($params['model'], 'product')) {
        $productName = $params['model']->product->name ?? $productName;
    }
    $message = mpwa_getEventMessage('AfterModuleCreate', [
        'clientname' => mpwa_getClientName($userId),
        'client_id' => $userId,
        'service_product' => $productName,
        'service_domain' => $params['domain'] ?? 'N/A',
    ]);
    if (!$message) return;
    $phone = mpwa_getClientPhone($userId);
    if ($phone) {
        $api = new MPWAApi();
        mpwa_sendAndLog($api, $phone, $message, 'AfterModuleCreate', $userId);
    }
});

add_hook('InvoicePaymentReminder', 1, function ($vars) {
    if (!mpwa_isModuleEnabled()) return;
    $invoiceId = $vars['invoiceid'];
    $reminderType = $vars['type'] ?? '';
    if (!in_array($reminderType, ['first', 'second', 'third'])) return;
    $invoice = Capsule::table('tblinvoices')->where('id', $invoiceId)->first();
    if (!$invoice) return;
    $userId = $invoice->userid;
    $message = mpwa_getEventMessage('InvoicePaymentReminder', [
        'clientname' => mpwa_getClientName($userId),
        'client_id' => $userId,
        'invoice_id' => $invoiceId,
        'invoice_total' => $invoice->total,
        'invoice_duedate' => $invoice->duedate,
        'invoice_url' => mpwa_getInvoiceUrl($invoiceId),
    ]);
    if (!$message) return;
    $phone = mpwa_getClientPhone($userId);
    if ($phone) {
        $api = new MPWAApi();
        mpwa_sendAndLog($api, $phone, $message, 'InvoicePaymentReminder', $userId, $invoiceId);
    }
});
