<?php

use Illuminate\Database\Capsule\Manager as Capsule;
use WHMCS\Module\Addon\MpwaWhatsapp\MPWAApi;

if (!defined("WHMCS")) die("This file cannot be accessed directly");

require_once __DIR__ . '/lib/MPWAApi.php';

function mpwa_generate_csrf_token()
{
    if (function_exists('generate_token')) {
        return generate_token('plain');
    }
    if (class_exists('\\WHMCS\\Token')) {
        $tokenClass = '\\WHMCS\\Token';
        foreach (['getToken', 'generate'] as $method) {
            if (method_exists($tokenClass, $method)) {
                try {
                    return call_user_func([$tokenClass, $method]);
                } catch (\Throwable $e) {
                }
            }
        }
    }
    return '';
}

function mpwa_verify_csrf_token()
{
    $token = $_POST['token'] ?? '';
    if ($token === '') {
        return false;
    }
    if (function_exists('check_token')) {
        try {
            return (bool) check_token('WHMCS.csrf.token');
        } catch (\Throwable $e) {
            return false;
        }
    }
    if (class_exists('\\WHMCS\\Token') && method_exists('\\WHMCS\\Token', 'verify')) {
        try {
            return (bool) call_user_func(['\\WHMCS\\Token', 'verify'], $token);
        } catch (\Throwable $e) {
            return false;
        }
    }
    return false;
}

function mpwa_whatsapp_config()
{
    return [
        'name' => 'MPWA Whatsapp Module for WHMCS',
        'description' => 'WhatsApp notifications for WHMCS via MPWA WA API. Bulk messaging, auto-notifications, logs & stats.',
        'version' => '1.0.0',
        'author' => 'Kartick Biswas',
        'language' => 'english',
        'fields' => [
            'base_url' => [
                'FriendlyName' => 'MPWA Gateway Base URL',
                'Type' => 'text',
                'Size' => '60',
                'Default' => '',
                'Description' =>'Enter your MPWA Gateway base URL, without a trailing slash.',
            ],
            'api_key' => [
                'FriendlyName' => 'API Key',
                'Type' => 'password',
                'Size' => '50',
                'Description' => 'Your MPWA WA API key',
            ],
            'sender' => [
                'FriendlyName' => 'Sender Number',
                'Type' => 'text',
                'Size' => '20',
                'Description' => 'Your connected WhatsApp number (device)',
            ],
            'locale' => [
                'FriendlyName' => 'API Locale',
                'Type' => 'text',
                'Size' => '5',
                'Default' => 'en',
                'Description' => 'API locale (en, id, etc.)',
            ],
            'admin_number' => [
                'FriendlyName' => 'Admin WhatsApp Number',
                'Type' => 'text',
                'Size' => '20',
                'Description' => 'Number to receive CC of all messages (with country code, no +)',
            ],
            'status' => [
                'FriendlyName' => 'Module Status',
                'Type' => 'yesno',
                'Description' => 'Enable/Disable all auto-notifications',
                'Default' => 'on',
            ],
            'default_country_code' => [
                'FriendlyName' => 'Default Country Code',
                'Type' => 'text',
                'Size' => '5',
                'Default' => '91',
                'Description' => 'Country code for numbers starting with 0 (e.g., 91 for India, 1 for US)',
            ],
            'whmcs_url' => [
                'FriendlyName' => 'WHMCS System URL',
                'Type' => 'text',
                'Size' => '50',
                'Default' => 'https://yourdomain.com/whmcs',
                'Description' => 'Full URL to your WHMCS installation (for invoice PDF links)',
            ],
            'delete_db' => [
                'FriendlyName' => 'Delete DB on Deactivate',
                'Type' => 'yesno',
                'Description' => 'Delete all module database tables on deactivation',
            ],
        ],
    ];
}

function mpwa_whatsapp_activate()
{
    try {
        if (!Capsule::schema()->hasTable('mod_mpwa_whatsapp_messages')) {
            Capsule::schema()->create('mod_mpwa_whatsapp_messages', function ($table) {
                $table->increments('id');
                $table->string('event', 50)->unique();
                $table->text('message');
                $table->enum('status', ['on', 'off'])->default('on');
                $table->timestamps();
            });
            Capsule::statement('ALTER TABLE `mod_mpwa_whatsapp_messages` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

            $defaults = [
                'ClientAdd' => [
                    'message' => '*Welcome {$clientname}!*' . "\n\n" . 'Thank you for registering with {$companyname}.' . "\n" . 'Your account is now active.' . "\n\n" . 'Name: {$clientname}' . "\n" . 'Company: {$companyname}' . "\n" . 'Email: {$email}' . "\n" . 'Phone: {$phonenumber}' . "\n\n" . 'Regards,' . "\n" . '{$companyname}',
                    'status' => 'on',
                ],
                'InvoiceCreation' => [
                    'message' => '*New Invoice Created*' . "\n\n" . 'Dear {$clientname},' . "\n\n" . 'Invoice #{$invoice_id} has been generated.' . "\n" . 'Amount: {$invoice_total}' . "\n" . 'Due Date: {$invoice_duedate}' . "\n\n" . 'Please make payment at your earliest convenience.' . "\n\n" . 'Regards,' . "\n" . '{$companyname}',
                    'status' => 'on',
                ],
                'InvoicePaid' => [
                    'message' => '*Payment Received*' . "\n\n" . 'Dear {$clientname},' . "\n\n" . 'Invoice #{$invoice_id} has been paid successfully.' . "\n" . 'Amount Paid: {$invoice_total}' . "\n" . 'Date: {$invoice_datepaid}' . "\n\n" . 'Thank you for your payment!' . "\n\n" . 'Regards,' . "\n" . '{$companyname}',
                    'status' => 'on',
                ],
                'AfterModuleCreate' => [
                    'message' => '*Service Activated*' . "\n\n" . 'Dear {$clientname},' . "\n\n" . 'Your ordered service is now active.' . "\n" . 'Service: {$service_product}' . "\n" . 'Domain: {$service_domain}' . "\n\n" . 'You can login to your client area to manage it.' . "\n\n" . 'Regards,' . "\n" . '{$companyname}',
                    'status' => 'on',
                ],
                'InvoicePaymentReminder' => [
                    'message' => '*Payment Reminder*' . "\n\n" . 'Dear {$clientname},' . "\n\n" . 'Invoice #{$invoice_id} of {$invoice_total} is due on {$invoice_duedate}.' . "\n\n" . 'Please pay promptly to avoid service interruption.' . "\n\n" . 'Regards,' . "\n" . '{$companyname}',
                    'status' => 'on',
                ],
                'AcceptOrder' => [
                    'message' => '*Order Confirmed*' . "\n\n" . 'Dear {$clientname},' . "\n\n" . 'Your order #{$order_id} has been accepted.' . "\n" . 'Order Total: {$order_total}' . "\n\n" . 'We are processing it and will notify you once active.' . "\n\n" . 'Regards,' . "\n" . '{$companyname}',
                    'status' => 'on',
                ],
            ];

            foreach ($defaults as $event => $data) {
                Capsule::table('mod_mpwa_whatsapp_messages')->insert([
                    'event' => $event,
                    'message' => $data['message'],
                    'status' => $data['status'],
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        if (!Capsule::schema()->hasTable('mod_mpwa_whatsapp_logs')) {
            Capsule::schema()->create('mod_mpwa_whatsapp_logs', function ($table) {
                $table->increments('id');
                $table->string('number', 20)->nullable();
                $table->string('message', 500)->nullable();
                $table->string('type', 50)->nullable();
                $table->enum('status', ['success', 'failed'])->default('success');
                $table->integer('user_id')->nullable();
                $table->integer('invoice_id')->nullable();
                $table->text('response')->nullable();
                $table->timestamp('created_at')->useCurrent();
                $table->index('created_at');
                $table->index('status');
            });
            Capsule::statement('ALTER TABLE `mod_mpwa_whatsapp_logs` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }

        try {
            Capsule::statement('ALTER TABLE `mod_mpwa_whatsapp_messages` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (\Exception $e) {}
        try {
            Capsule::statement('ALTER TABLE `mod_mpwa_whatsapp_logs` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        } catch (\Exception $e) {}

        return ['status' => 'success', 'description' => 'MPWA WhatsApp Notifications activated. Configure it under Addons > MPWA WhatsApp Notifications.'];
    } catch (\Exception $e) {
        return ['status' => 'error', 'description' => 'Activation failed: ' . $e->getMessage()];
    }
}

function mpwa_whatsapp_deactivate()
{
    $deleteDb = Capsule::table('tbladdonmodules')
        ->where('module', 'mpwa_whatsapp')
        ->where('setting', 'delete_db')
        ->value('value');

    if ($deleteDb) {
        try {
            Capsule::schema()->dropIfExists('mod_mpwa_whatsapp_messages');
            Capsule::schema()->dropIfExists('mod_mpwa_whatsapp_logs');
        } catch (\Exception $e) {
            return ['status' => 'error', 'description' => 'Failed to drop tables: ' . $e->getMessage()];
        }
    }

    return ['status' => 'success', 'description' => 'MPWA WhatsApp Notifications deactivated.'];
}

function mpwa_whatsapp_output($vars)
{
    $modulelink = $vars['modulelink'];
    $api = new MPWAApi();
    $whmcsUrl = rtrim($api->getSetting('whmcs_url'), '/');

    $action = $_GET['action'] ?? 'dashboard';
    if (!in_array($action, ['dashboard', 'broadcast', 'templates', 'logs'], true)) {
        $action = 'dashboard';
    }

    ?>
    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-info">
                <div class="panel-heading"><h3 class="panel-title">MPWA WhatsApp Notifications</h3></div>
                <div class="panel-body">
                    <ul class="nav nav-tabs" role="tablist">
                        <li role="presentation" class="<?php echo $action === 'dashboard' ? 'active' : ''; ?>"><a href="<?php echo $modulelink; ?>&action=dashboard">Dashboard</a></li>
                        <li role="presentation" class="<?php echo $action === 'broadcast' ? 'active' : ''; ?>"><a href="<?php echo $modulelink; ?>&action=broadcast">Send Message</a></li>
                        <li role="presentation" class="<?php echo $action === 'templates' ? 'active' : ''; ?>"><a href="<?php echo $modulelink; ?>&action=templates">Auto Templates</a></li>
                        <li role="presentation" class="<?php echo $action === 'logs' ? 'active' : ''; ?>"><a href="<?php echo $modulelink; ?>&action=logs">Message Logs</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    <?php

    if ($action === 'dashboard') {
        mpwa_render_dashboard($api, $modulelink, $whmcsUrl);
    } elseif ($action === 'broadcast') {
        mpwa_render_broadcast($api, $modulelink, $whmcsUrl);
    } elseif ($action === 'templates') {
        mpwa_render_templates($api, $modulelink);
    } elseif ($action === 'logs') {
        mpwa_render_logs($api, $modulelink);
    }
}

function mpwa_render_dashboard($api, $modulelink, $whmcsUrl)
{
    $deviceInfo = $api->getDeviceStatus();
    $deviceConnected = false;
    $deviceName = '-';
    if (isset($deviceInfo['status']) && $deviceInfo['status']) {
        $devices = $deviceInfo['info'] ?? [];
        if (is_array($devices) && count($devices) > 0) {
            $deviceConnected = ($devices[0]['status'] ?? '') === 'Connected';
            $deviceName = $devices[0]['body'] ?? $devices[0]['name'] ?? '-';
        } elseif (is_object($devices)) {
            $deviceConnected = ($devices->status ?? '') === 'Connected';
            $deviceName = $devices->body ?? $devices->name ?? '-';
        }
    }

    $clientCount = MPWAApi::getClientCount();
    $clientWithPhone = MPWAApi::getClientsWithPhone()->count();
    $todayStats = MPWAApi::getTodayStats();
    $totalSent = MPWAApi::getTotalSent();
    $apiKey = $api->getSetting('api_key');
    $sender = $api->getSetting('sender');
    $moduleStatus = $api->getSetting('status');
    ?>

    <div class="row">
        <div class="col-md-3">
            <div class="panel panel-default">
                <div class="panel-heading"><h3 class="panel-title">Device Status</h3></div>
                <div class="panel-body text-center">
                    <h2 style="margin:0"><?php echo $deviceConnected ? '<span class="label label-success">Connected</span>' : '<span class="label label-danger">Disconnected</span>'; ?></h2>
                    <p class="text-muted" style="margin-top:5px"><?php echo htmlspecialchars($deviceName); ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="panel panel-default">
                <div class="panel-heading"><h3 class="panel-title">Module</h3></div>
                <div class="panel-body text-center">
                    <h2 style="margin:0"><?php echo $moduleStatus ? '<span class="label label-success">Active</span>' : '<span class="label label-danger">Disabled</span>'; ?></h2>
                    <p class="text-muted" style="margin-top:5px">Sender: <?php echo htmlspecialchars($sender ?: '-'); ?></p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="panel panel-default">
                <div class="panel-heading"><h3 class="panel-title">Total Clients</h3></div>
                <div class="panel-body text-center">
                    <h2 style="margin:0"><?php echo $clientCount; ?></h2>
                    <p class="text-muted" style="margin-top:5px"><?php echo $clientWithPhone; ?> with WhatsApp number</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="panel panel-default">
                <div class="panel-heading"><h3 class="panel-title">Today's Messages</h3></div>
                <div class="panel-body text-center">
                    <h2 style="margin:0"><?php echo $todayStats['total']; ?></h2>
                    <p class="text-muted" style="margin-top:5px">
                        <span class="label label-success"><?php echo $todayStats['success']; ?> sent</span>
                        <span class="label label-danger"><?php echo $todayStats['failed']; ?> failed</span>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="panel panel-default">
                <div class="panel-heading"><h3 class="panel-title">Device Details</h3></div>
                <div class="panel-body">
                    <table class="table table-striped">
                        <tr><td width="180"><strong>API Key</strong></td><td><?php echo $apiKey ? substr($apiKey, 0, 8) . '...' : '<span class="label label-danger">Not set</span>'; ?></td></tr>
                        <tr><td><strong>Sender Number</strong></td><td><?php echo htmlspecialchars($sender ?: '-'); ?></td></tr>
                        <tr><td><strong>Admin CC Number</strong></td><td><?php echo htmlspecialchars($api->getSetting('admin_number') ?: '-'); ?></td></tr>
                        <tr><td><strong>Total Messages Sent</strong></td><td><?php echo $totalSent; ?></td></tr>
                        <tr><td><strong>WHMCS URL</strong></td><td><?php echo htmlspecialchars($whmcsUrl ?: '-'); ?></td></tr>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="panel panel-default">
                <div class="panel-heading"><h3 class="panel-title">Quick Actions</h3></div>
                <div class="panel-body">
                    <div class="row" style="text-align:center">
                        <div class="col-md-6" style="margin-bottom:10px">
                            <a href="<?php echo $modulelink; ?>&action=broadcast" class="btn btn-success btn-block" style="padding:15px;font-size:16px">📨 Send Message</a>
                        </div>
                        <div class="col-md-6" style="margin-bottom:10px">
                            <a href="<?php echo $modulelink; ?>&action=templates" class="btn btn-info btn-block" style="padding:15px;font-size:16px">⚙️ Auto Templates</a>
                        </div>
                        <div class="col-md-6" style="margin-bottom:10px">
                            <a href="<?php echo $modulelink; ?>&action=logs" class="btn btn-warning btn-block" style="padding:15px;font-size:16px">📋 View Logs</a>
                        </div>
                        <div class="col-md-6" style="margin-bottom:10px">
                            <a href="configaddonmods.php?module=mpwa_whatsapp" class="btn btn-default btn-block" style="padding:15px;font-size:16px">⚙️ Settings</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php
    $recentLogs = Capsule::table('mod_mpwa_whatsapp_logs')->orderBy('id', 'desc')->limit(10)->get();
    if ($recentLogs->count() > 0) {
    ?>
    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-heading"><h3 class="panel-title">Recent Messages</h3></div>
                <div class="panel-body">
                    <table class="table table-striped">
                        <thead><tr><th>Time</th><th>Number</th><th>Type</th><th>Message</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentLogs as $log): ?>
                        <tr>
                            <td><?php echo $log->created_at; ?></td>
                            <td><?php echo htmlspecialchars($log->number); ?></td>
                            <td><?php echo htmlspecialchars($log->type); ?></td>
                            <td><?php echo nl2br(htmlspecialchars(mb_substr($log->message, 0, 100))); ?></td>
                            <td><?php echo $log->status === 'success' ? '<span class="label label-success">Success</span>' : '<span class="label label-danger">Failed</span>'; ?></td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <?php
    }
}

function mpwa_render_broadcast($api, $modulelink, $whmcsUrl)
{
    $clients = MPWAApi::getClientsWithPhone();

    if (isset($_POST['send_broadcast'])) {
        if (!mpwa_verify_csrf_token()) {
            echo '<div class="alert alert-danger">Security validation failed. Refresh the page and try again.</div>';
        } else {
        $message = $_POST['message'] ?? '';
        $message = substr(trim($message), 0, 4000);
        $clientIds = $_POST['client_ids'] ?? [];
        if (!is_array($clientIds)) {
            $clientIds = [];
        }
        $clientIds = array_slice(array_values(array_unique(array_map('intval', $clientIds))), 0, 100);
        $attachInvoice = isset($_POST['attach_invoice']) && $_POST['attach_invoice'];
        $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
        $mediaUrl = trim($_POST['media_url'] ?? '');

        if (empty($message)) {
            echo '<div class="alert alert-danger">Message cannot be empty.</div>';
        } elseif (empty($clientIds)) {
            echo '<div class="alert alert-danger">Select at least one client.</div>';
        } else {
            $sent = 0; $failed = 0;
            foreach ($clientIds as $cid) {
                $client = Capsule::table('tblclients')->where('id', $cid)->first();
                if (!$client) continue;
                $phone = $client->phonenumber;
                if (!$phone) { $failed++; continue; }
                $phone = preg_replace('/[^0-9]/', '', $phone);
                if (substr($phone, 0, 1) === '0') {
                    $phone = $api->getSetting('default_country_code') . substr($phone, 1);
                }

                $personalizedMsg = str_replace(
                    ['{$clientname}', '{$client_id}', '{$email}', '{$phonenumber}', '{$companyname}'],
                    [$client->firstname . ' ' . $client->lastname, $client->id, $client->email, $client->phonenumber, Capsule::table('tblconfiguration')->where('setting', 'CompanyName')->value('value')],
                    $message
                );

                $useMedia = null;
                $useMediaType = null;

                if ($attachInvoice && $invoiceId) {
                    $invoiceLink = $whmcsUrl . '/viewinvoice.php?id=' . (int)$invoiceId;
                    $personalizedMsg .= "\n\n📎 *Invoice Link:* " . $invoiceLink;
                } elseif (!empty($mediaUrl)) {
                    $useMedia = $mediaUrl;
                    $useMediaType = 'document';
                }

                try {
                    $result = $api->sendWithCC($phone, $personalizedMsg, $useMedia, $useMediaType);
                    $status = $result && !empty($result['status']);
                    MPWAApi::logMessage($phone, $personalizedMsg, 'Broadcast', $status, $client->id, $invoiceId);
                    if ($status) $sent++; else $failed++;
                } catch (\Exception $e) {
                    $failed++;
                }
            }
            echo '<div class="alert alert-success">Broadcast completed. <strong>' . $sent . '</strong> sent, <strong>' . $failed . '</strong> failed.</div>';
        }
        }
    }
    $csrfToken = mpwa_generate_csrf_token();
    ?>

    <div class="row">
        <div class="col-md-8">
            <form method="post">
                <input type="hidden" name="token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                <div class="panel panel-default">
                    <div class="panel-heading"><h3 class="panel-title">Compose Message</h3></div>
                    <div class="panel-body">
                        <div class="form-group">
                            <label>Message</label>
                            <textarea name="message" rows="6" class="form-control" placeholder="Type your message here... Use {$clientname}, {$client_id}, {$email}, {$phonenumber}, {$companyname} as merge fields"><?php echo isset($_POST['message']) ? htmlspecialchars($_POST['message']) : ''; ?></textarea>
                        </div>

                        <div class="form-group">
                            <label>
                                <input type="checkbox" name="attach_invoice" value="1" id="attachInvoice" <?php echo isset($_POST['attach_invoice']) ? 'checked' : ''; ?>>
                                Include Invoice Link in message
                            </label>
                            <div id="invoiceField" style="margin-top:5px;<?php echo !isset($_POST['attach_invoice']) ? 'display:none' : ''; ?>">
                                <input type="text" name="invoice_id" class="form-control" placeholder="Invoice ID" value="<?php echo htmlspecialchars($_POST['invoice_id'] ?? ''); ?>" style="width:200px;display:inline">
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Or attach a document/media URL (image, PDF, video)</label>
                            <input type="text" name="media_url" class="form-control" placeholder="https://example.com/document.pdf" value="<?php echo htmlspecialchars($_POST['media_url'] ?? ''); ?>">
                            <span class="help-block">Must be a publicly accessible HTTPS URL. The configured gateway downloads and sends it.</span>
                        </div>
                    </div>
                    <div class="panel-footer">
                        <button type="submit" name="send_broadcast" class="btn btn-primary" onclick="return confirm('Send message to selected clients?')">Send Message</button>
                    </div>
                </div>

                <div class="panel panel-default">
                    <div class="panel-heading"><h3 class="panel-title">Select Recipients</h3></div>
                    <div class="panel-body">
                        <div class="form-group">
                            <input type="text" id="clientSearch" class="form-control" placeholder="Search clients by name, email or phone..." onkeyup="filterClients()">
                        </div>
                        <div class="form-group">
                            <label><input type="checkbox" id="selectAll" onchange="toggleAll(this)"> Select All (<?php echo $clients->count(); ?> clients with phone)</label>
                        </div>
                        <div style="max-height:400px;overflow-y:auto;border:1px solid #ddd;padding:10px">
                            <?php foreach ($clients as $c): ?>
                            <label class="client-item" style="display:block;font-weight:normal;padding:3px 0" data-name="<?php echo strtolower(htmlspecialchars($c->firstname . ' ' . $c->lastname)); ?>" data-email="<?php echo strtolower(htmlspecialchars($c->email)); ?>" data-phone="<?php echo htmlspecialchars($c->phonenumber); ?>">
                                <input type="checkbox" name="client_ids[]" value="<?php echo $c->id; ?>" class="client-check">
                                <?php echo htmlspecialchars($c->firstname . ' ' . $c->lastname); ?>
                                <span class="text-muted">(<?php echo htmlspecialchars($c->email); ?> - <?php echo htmlspecialchars($c->phonenumber); ?>)</span>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <div class="col-md-4">
            <div class="panel panel-default">
                <div class="panel-heading"><h3 class="panel-title">Send Test Message</h3></div>
                <div class="panel-body">
                    <form method="post">
                        <input type="hidden" name="token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                        <div class="form-group">
                            <input type="text" name="test_number" class="form-control" placeholder="WhatsApp number" value="<?php echo htmlspecialchars($api->getSetting('admin_number')); ?>">
                        </div>
                        <textarea name="test_message" rows="3" class="form-control" placeholder="Optional custom test message"><?php echo isset($_POST['test_message']) ? htmlspecialchars($_POST['test_message']) : '🧪 Test message from WHMCS'; ?></textarea>
                        <br>
                        <button type="submit" name="send_test" class="btn btn-primary btn-block">Send Test</button>
                    </form>
                    <?php
                    if (isset($_POST['send_test'])) {
                        if (!mpwa_verify_csrf_token()) {
                            echo '<div class="alert alert-danger" style="margin-top:10px">Security validation failed. Refresh the page and try again.</div>';
                        } else {
                        $testNum = $_POST['test_number'] ?? '';
                        $testMsg = substr(trim($_POST['test_message'] ?? '🧪 Test from WHMCS'), 0, 4000);
                        $result = $api->sendText($testNum, $testMsg);
                        MPWAApi::logMessage($testNum, $testMsg, 'Test', !empty($result['status']));
                        if (!empty($result['status'])) {
                            echo '<div class="alert alert-success" style="margin-top:10px">Test sent!</div>';
                        } else {
                            echo '<div class="alert alert-danger" style="margin-top:10px">Failed: ' . htmlspecialchars($result['msg'] ?? '?') . '</div>';
                        }
                        }
                    }
                    ?>
                </div>
            </div>
        </div>
    </div>

    <script>
    function toggleAll(el) {
        document.querySelectorAll('.client-check').forEach(c => c.checked = el.checked);
    }
    function filterClients() {
        var q = document.getElementById('clientSearch').value.toLowerCase();
        document.querySelectorAll('.client-item').forEach(function(item) {
            var match = item.dataset.name.includes(q) || item.dataset.email.includes(q) || item.dataset.phone.includes(q);
            item.style.display = match ? 'block' : 'none';
        });
    }
    document.getElementById('attachInvoice').addEventListener('change', function() {
        document.getElementById('invoiceField').style.display = this.checked ? 'block' : 'none';
    });
    </script>
    <?php
}

function mpwa_render_templates($api, $modulelink)
{
    $messages = Capsule::table('mod_mpwa_whatsapp_messages')->orderBy('id')->get();

    if (isset($_POST['save_messages']) && $_POST['save_messages']) {
        if (!mpwa_verify_csrf_token()) {
            echo '<div class="alert alert-danger">Security validation failed. Refresh the page and try again.</div>';
        } elseif (isset($_POST['message']) && is_array($_POST['message'])) {
            foreach ($_POST['message'] as $id => $msg) {
                $id = (int) $id;
                $msg = substr((string) $msg, 0, 4000);
                $status = isset($_POST['msg_status'][$id]) ? 'on' : 'off';
                Capsule::table('mod_mpwa_whatsapp_messages')
                    ->where('id', $id)
                    ->update([
                        'message' => $msg,
                        'status' => $status,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
            }
            echo '<div class="alert alert-success">Templates updated.</div>';
            $messages = Capsule::table('mod_mpwa_whatsapp_messages')->orderBy('id')->get();
        }
    }
    ?>

    <form method="post">
        <input type="hidden" name="token" value="<?php echo htmlspecialchars(mpwa_generate_csrf_token()); ?>">
        <div class="panel panel-default">
            <div class="panel-heading"><h3 class="panel-title">Auto-Notification Templates</h3></div>
            <div class="panel-body">
                <p class="text-muted">Merge fields: <code>{$clientname}</code> <code>{$client_id}</code> <code>{$email}</code> <code>{$phonenumber}</code> <code>{$companyname}</code> <code>{$whmcs_url}</code> <code>{$client_area_url}</code> <code>{$invoice_url}</code> <code>{$invoice_id}</code> <code>{$invoice_total}</code> <code>{$invoice_duedate}</code> <code>{$invoice_datepaid}</code> <code>{$order_id}</code> <code>{$order_total}</code> <code>{$service_product}</code> <code>{$service_domain}</code></p>
                <table class="table table-striped">
                    <thead>
                        <tr><th width="30">#</th><th width="200">Event</th><th>Message Template</th><th width="80">Enabled</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($messages as $msg): ?>
                        <tr>
                            <td><?php echo $msg->id; ?></td>
                            <td><strong><?php echo htmlspecialchars($msg->event); ?></strong></td>
                            <td><textarea name="message[<?php echo $msg->id; ?>]" rows="4" class="form-control"><?php echo htmlspecialchars($msg->message); ?></textarea></td>
                            <td><input type="checkbox" name="msg_status[<?php echo $msg->id; ?>]" value="1" <?php echo $msg->status == 'on' ? 'checked' : ''; ?>></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="panel-footer">
                <button type="submit" name="save_messages" value="1" class="btn btn-primary">Save Templates</button>
            </div>
        </div>
    </form>
    <?php
}

function mpwa_render_logs($api, $modulelink)
{
    $page = max(1, (int)($_GET['logpage'] ?? 1));
    $perPage = 30;
    $typeFilter = $_GET['log_type'] ?? '';
    $statusFilter = $_GET['log_status'] ?? '';

    $query = Capsule::table('mod_mpwa_whatsapp_logs');
    if ($typeFilter) $query->where('type', $typeFilter);
    if ($statusFilter) $query->where('status', $statusFilter);

    $total = $query->count();
    $logs = $query->orderBy('id', 'desc')->skip(($page - 1) * $perPage)->take($perPage)->get();
    $totalPages = ceil($total / $perPage);

    $types = Capsule::table('mod_mpwa_whatsapp_logs')->distinct()->pluck('type')->toArray();

    $stats = MPWAApi::getTodayStats();
    $totalSent = MPWAApi::getTotalSent();
    ?>

    <div class="row">
        <div class="col-md-3">
            <div class="panel panel-default">
                <div class="panel-body text-center">
                    <h4><?php echo $totalSent; ?></h4>
                    <p class="text-muted">Total Messages</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="panel panel-default">
                <div class="panel-body text-center">
                    <h4><?php echo $stats['total']; ?></h4>
                    <p class="text-muted">Today</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="panel panel-success">
                <div class="panel-body text-center">
                    <h4><?php echo $stats['success']; ?></h4>
                    <p class="text-muted">Success Today</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="panel panel-danger">
                <div class="panel-body text-center">
                    <h4><?php echo $stats['failed']; ?></h4>
                    <p class="text-muted">Failed Today</p>
                </div>
            </div>
        </div>
    </div>

    <div class="panel panel-default">
        <div class="panel-heading"><h3 class="panel-title">Message Logs</h3></div>
        <div class="panel-body">
            <form method="get" class="form-inline" style="margin-bottom:10px">
                <input type="hidden" name="module" value="mpwa_whatsapp">
                <input type="hidden" name="action" value="logs">
                <div class="form-group">
                    <select name="log_type" class="form-control">
                        <option value="">All Types</option>
                        <?php foreach ($types as $t): ?>
                        <option value="<?php echo htmlspecialchars($t); ?>" <?php echo $typeFilter === $t ? 'selected' : ''; ?>><?php echo htmlspecialchars($t); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <select name="log_status" class="form-control">
                        <option value="">All Status</option>
                        <option value="success" <?php echo $statusFilter === 'success' ? 'selected' : ''; ?>>Success</option>
                        <option value="failed" <?php echo $statusFilter === 'failed' ? 'selected' : ''; ?>>Failed</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?php echo $modulelink; ?>&action=logs" class="btn btn-default">Reset</a>
            </form>

            <table class="table table-striped">
                <thead>
                    <tr><th>ID</th><th>Date</th><th>Number</th><th>Type</th><th>Message</th><th>Status</th></tr>
                </thead>
                <tbody>
                    <?php if ($logs->count() === 0): ?>
                    <tr><td colspan="6" class="text-center">No logs found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?php echo $log->id; ?></td>
                        <td><?php echo $log->created_at; ?></td>
                        <td><?php echo htmlspecialchars($log->number); ?></td>
                        <td><?php echo htmlspecialchars($log->type); ?></td>
                        <td><?php echo nl2br(htmlspecialchars(mb_substr($log->message, 0, 120))); ?></td>
                        <td><?php echo $log->status === 'success' ? '<span class="label label-success">Success</span>' : '<span class="label label-danger">Failed</span>'; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?php if ($totalPages > 1): ?>
            <nav>
                <ul class="pagination">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="<?php echo $i === $page ? 'active' : ''; ?>">
                        <a href="<?php echo $modulelink; ?>&action=logs&logpage=<?php echo $i; ?>&log_type=<?php echo urlencode($typeFilter); ?>&log_status=<?php echo urlencode($statusFilter); ?>"><?php echo $i; ?></a>
                    </li>
                    <?php endfor; ?>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function mpwa_whatsapp_sidebar($vars)
{
    $modulelink = $vars['modulelink'];
    return '
    <div class="panel panel-default">
        <div class="panel-heading"><h3 class="panel-title">Quick Links</h3></div>
        <div class="panel-body">
            <a href="' . $modulelink . '&action=dashboard" class="btn btn-success btn-block">Dashboard</a>
            <a href="' . $modulelink . '&action=broadcast" class="btn btn-primary btn-block" style="margin-top:5px">Send Message</a>
            <a href="' . $modulelink . '&action=logs" class="btn btn-warning btn-block" style="margin-top:5px">Message Logs</a>
            <a href="configaddonmods.php?module=mpwa_whatsapp" class="btn btn-default btn-block" style="margin-top:5px">Settings</a>
        </div>
    </div>';
}
