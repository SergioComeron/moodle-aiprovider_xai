# Security

This note describes the threat model for `aiprovider_xai`. Vulnerability reports go through the process in the root [SECURITY.md](../SECURITY.md). Do not file them as public issues.

## API key storage and exposure

The instance form uses `passwordunmask` for the key. The plugin encrypts the key with `\core\encryption` before Moodle stores provider instance config as JSON in `ai_providers.config`. A legacy plaintext key is encrypted the next time it is read or saved. Anyone with the database and this site's encryption key can recover it. A database restored onto a site with a different encryption key cannot decrypt the stored value: the provider reports that it is not configured, requests fail with a message asking the administrator to enter the key again, and the ciphertext is not shown. The key is sent only as `Authorization: Bearer` on the outbound request. It is not written to plugin tables. Administrators who can edit AI providers can unmask the decrypted field.

## Who can trigger actions

This plugin does not check capabilities. Moodle placements do, before they call the AI manager:

- `aiplacement/editor:generate_text`
- `aiplacement/editor:generate_image`
- `aiplacement/courseassist:summarise_text`
- `aiplacement/courseassist:explain_text`

Site AI policy acceptance, course and activity AI toggles, provider enablement, and action enablement also gate use. Provider settings require Moodle administration access. A caller that invoked `process_action()` without those checks would still reach xAI if the provider is enabled and configured.

## Prompt and user data sent to xAI

Each request sends the prompt text, model id, hashed user id, and action parameters (system instruction, sampling settings, aspect ratio, quality, resolution). Moodle core also stores action results, including prompts, in its AI action tables. The privacy provider declares an external location and states that the plugin stores no personal data of its own. xAI's handling of that data is governed by the xAI account and https://x.ai/legal/privacy-policy.

The English privacy string states that the prompt and the other listed request fields are sent to xAI. Privacy metadata lists the prompt, hashed user id, model, system instruction, sampling settings, image options, response format, and custom extra parameters.

## SSRF and endpoint config

Each action stores an endpoint. The form type is `PARAM_URL`. Defaults are `https://api.x.ai/...`. The plugin accepts HTTPS only, on `api.x.ai`, `api.grok.com`, `us.api.x.ai`, or `us.api.grok.com`. An administrator can enable one extra host on the provider instance, off by default, for a proxy. A saved endpoint outside that list is rejected on the action form and again before the request is sent, with a message that names the allowed hosts and the override. Moodle `\core\http_client` still applies the site cURL blocked-hosts and blocked-ports lists when HTTP security is enabled. Keep HTTP security configured.

## Error messages

Error responses are parsed without assuming `error.message`. xAI string errors, OpenAI-style `error.message` objects, a top-level `message`, and a bare JSON string are accepted. Any other body, including HTML, falls back to the HTTP reason phrase. The configured API key and `Bearer` tokens are stripped from the message returned to the placement. Transport exceptions, including timeouts, follow the same redaction.

## Output rendering and XSS

The plugin returns generated text and a draft image file to Moodle. It does not render HTML. XSS risk sits with the placement and editor that insert the result. Image bytes are base64-decoded and checked with `getimagesizefromstring`. Only JPEG, PNG, WEBP, and GIF payloads are watermarked and stored. Any other payload fails the action without writing a draft file.

## Abuse, cost, and rate limits

Moodle core AI rate limits are per provider component, per user and site-wide, over one hour (`core_ai\rate_limiter`). `process_base::process()` calls `is_request_allowed()` before the HTTP request. This plugin inherits that method and its PHPUnit tests cover both limits. Limits apply only when the instance enables `enableuserratelimit` / `enableglobalratelimit`. If they are off, the plugin does not cap spend. xAI account limits still apply.

## Idempotency, retries, timeouts

Calls are not idempotent. The plugin does not retry. A user retry is a new xAI request. `\core\http_client` uses a 10 second connect timeout and a 120 second response timeout. There is no background job.
