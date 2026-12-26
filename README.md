# MPWA WhatsApp Notifications for WHMCS

<div align="center">

[![License](https://img.shields.io/badge/license-Proprietary-red.svg)](#license)
[![WHMCS](https://img.shields.io/badge/WHMCS-Addon-2e7d32.svg)](https://www.whmcs.com/)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4.svg)](https://www.php.net/)
[![Security](https://img.shields.io/badge/Security-Policy-blue.svg)](SECURITY.md)

**Professional WhatsApp automation for WHMCS businesses.**

[Highlights](#highlights) · [How It Works](#how-it-works) · [Installation](#installation) · [Configuration](#configuration) · [Security](#security)

</div>

MPWA WhatsApp Notifications connects WHMCS with an MPWA-compatible WhatsApp Gateway. It adds dashboard statistics, message logs, editable templates, test messaging, broadcast messaging, and automatic customer notifications.

> [!IMPORTANT]
> This module uses a third-party WhatsApp Gateway API. Confirm endpoint compatibility and WhatsApp messaging compliance with your gateway provider and local regulations before use.

## Highlights

- Automatic notifications for client registration, invoice creation, invoice payment, accepted orders, service activation, and payment reminders
- One-to-many bulk broadcasts with a configurable 100-recipient maximum per request
- Editable, event-specific templates with merge fields
- Optional administrator copy for outgoing WhatsApp messages
- Dashboard device status and delivery statistics
- Filterable message history
- HTTPS-only gateway and media connections
- TLS certificate/hostname verification enabled
- WHMCS CSRF protection on all state-changing admin actions
- Private, loopback, link-local, and reserved network address protection

## How It Works

```mermaid
flowchart LR
    A[WHMCS event] --> B[Enabled hook and template]
    B --> C[Resolve merge fields and recipient]
    C --> D[MPWA Gateway API]
    D --> E[WhatsApp sender]
    D --> F[Message result log]
```

Automatic notification hooks check whether the module and relevant template are enabled before sending. Gateway responses are recorded in the module message log.

## Requirements

| Requirement | Details |
|---|---|
| WHMCS | A supported WHMCS installation |
| PHP | PHP 7.4 or newer, matching your WHMCS requirements |
| PHP cURL | cURL with HTTPS and JSON support |
| Network | Outbound HTTPS access to the gateway |
| Gateway | A compatible MPWA API with connected WhatsApp sender |
| Certificate store | Valid and current CA certificates on the WHMCS host |

## Installation

1. Back up WHMCS files and the database.
2. Upload the `mpwa_whatsapp` directory to:

   ```text
   modules/addons/mpwa_whatsapp
   ```

3. Confirm these files exist:

   ```text
   modules/addons/mpwa_whatsapp/mpwa_whatsapp.php
   modules/addons/mpwa_whatsapp/hooks.php
   modules/addons/mpwa_whatsapp/lib/MPWAApi.php
   modules/addons/mpwa_whatsapp/whmcs.json
   ```

4. Open **Setup > Addon Modules** in WHMCS.
5. Activate **MPWA WhatsApp Notifications**.
6. Grant access only to administrator roles that require it.
7. Configure the addon settings and save.
8. Send a test message to a controlled test number.

## Configuration

| Setting | Description |
|---|---|
| MPWA Gateway Base URL | Public HTTPS gateway origin, for example `https://gateway.example.com` |
| API Key | Credential issued by the gateway |
| Sender Number | Connected WhatsApp sender/device number |
| API Locale | Gateway route prefix, commonly `en` |
| Admin WhatsApp Number | Optional copy recipient; include country code |
| Module Status | Enables automatic notification hooks |
| Default Country Code | Used when a stored number begins with `0` |
| WHMCS System URL | Full WHMCS HTTPS URL |
| Delete DB on Deactivate | Remove module tables during deactivation; leave disabled unless intentional |

### Gateway URL

Enter only the public gateway origin:

```text
https://gateway.example.com
```

Do not enter credentials, query parameters, an endpoint path, or a trailing slash.

The addon sends POST requests to these paths:

```text
/{locale}/send-message
/{locale}/send-media
/{locale}/info-devices
/{locale}/check-number
```

Verify these endpoints and the POST parameters with the gateway provider. Gateway implementations can differ.

### Security requirements

- Use HTTPS with a publicly trusted certificate.
- Do not disable TLS verification.
- Do not expose the API key in a public URL or commit it to source control.
- Restrict gateway access to the WHMCS server where possible.
- Keep addon administration limited to trusted WHMCS roles.
- Store the public media URL only for public HTTPS resources.

## Notification Templates

Open **Addons > MPWA WhatsApp Notifications > Auto Templates** to edit and enable notifications.

| Merge field | Available event data |
|---|---|
| `{$clientname}` | Client name |
| `{$client_id}` | WHMCS client ID |
| `{$email}` | Client email |
| `{$phonenumber}` | Client phone number |
| `{$companyname}` | WHMCS company name |
| `{$whmcs_url}` | Configured WHMCS System URL |
| `{$client_area_url}` | Client area URL |
| `{$invoice_id}` | Invoice ID |
| `{$invoice_total}` | Invoice total |
| `{$invoice_duedate}` | Invoice due date |
| `{$invoice_datepaid}` | Invoice payment date |
| `{$invoice_url}` | Invoice view URL |
| `{$order_id}` | Order ID |
| `{$order_total}` | Order total |
| `{$service_product}` | Product name |
| `{$service_domain}` | Service domain |

Templates are limited to 4,000 characters by the admin interface.

## Supported Hooks

- `ClientAdd`
- `InvoiceCreation`
- `InvoicePaid`
- `AcceptOrder`
- `AfterModuleCreate`
- `InvoicePaymentReminder`

## Upgrading

1. Disable module notifications and take a database backup.
2. Replace the addon directory while preserving database tables.
3. Activate the module and verify configuration.
4. Run staged test messages for each enabled event.
5. Re-enable notifications.

## Troubleshooting

| Problem | Check |
|---|---|
| Module missing | Directory and filenames, addon activation, administrator permissions |
| TLS or certificate error | WHMCS server CA certificates, hostname, and outbound HTTPS access |
| Invalid gateway URL | HTTPS origin only, no credentials or private address |
| Gateway authentication failed | API key, sender number, locale, and gateway endpoint compatibility |
| No automatic message | Module status, template status, hook payload, recipient number |
| Number not normalized | Stored number format and default country code |
| Media rejected | Public HTTPS URL and content accessibility |
| CSRF validation failed | Refresh the admin page and resubmit; confirm session and PHP cookies |

## Privacy and Retention

The module stores phone numbers and message previews. Log access should be restricted through WHMCS administrator roles. Establish a retention policy, secure database backups, and appropriate access controls before using this module with customer data.

## Security

Please report vulnerabilities privately using the process in [SECURITY.md](SECURITY.md). Do not publish secrets or customer data in issues or pull requests.

## Contributing

Contributions are welcome. Before submitting a pull request:

1. Remove API keys and customer data from fixtures.
2. Run PHP syntax validation on every changed PHP file.
3. Describe compatibility and configuration changes.
4. Include focused test coverage or a documented manual verification.

## License

This source is distributed as **proprietary software**. GitHub publication does not grant permission to copy, modify, sublicense, or redistribute it. All rights are reserved by the owner unless a separate written agreement states otherwise.

Third-party names and trademarks belong to their respective owners. This project is independent and is not an official WHMCS or MPWA Gateway product.
