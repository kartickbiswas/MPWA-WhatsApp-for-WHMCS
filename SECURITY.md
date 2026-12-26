# Security Policy

## Supported Releases

Only the latest source release is supported. Use a staging WHMCS installation before upgrading production.

## Reporting a Vulnerability

Do not open a public GitHub issue for a vulnerability.

Include:

- A description and reproduction steps
- Affected file and line information
- Potential impact
- Suggested remediation, if available
- Non-production proof of concept details

Add private reporting contact details for the maintainers before publishing this repository.

## Security Expectations

- The gateway URL must use HTTPS.
- Gateway and media hostnames must resolve only to public addresses.
- TLS certificates and hostnames must be verified.
- Redirects are not followed by the API client.
- API credentials are submitted in the POST body and are not placed in URLs.
- Broadcast and template actions require WHMCS CSRF validation.
- Administrator actions should be limited by WHMCS addon role permissions.
- Database backups, logs, and exported message data must be protected.

If a leak is suspected, rotate the gateway API key immediately, review gateway logs, and audit WHMCS administrator activity.
