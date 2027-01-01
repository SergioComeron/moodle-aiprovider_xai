# Security

This note describes the threat model for `aiprovider_xai`. Vulnerability reports go through the process in the root [SECURITY.md](../SECURITY.md). Do not file them as public issues.

## API key storage and exposure

The instance form uses `passwordunmask` for the key. Moodle core stores provider instance config as JSON in `ai_providers.config` (`core_ai\provider::to_record()`). This plugin does not encrypt the key. Anyone with database or backup access can read it. The key is sent only as `Authorization: Bearer` on the outbound request. It is not written to plugin tables. Administrators who can edit AI providers can unmask the field.

## Who can trigger actions

This plugin does not check capabilities. Moodle placements do, before they call the AI manager:

- `aiplacement/editor:generate_text`
- `aiplacement/editor:generate_image`
- `aiplacement/courseassist:summarise_text`
- `aiplacement/courseassist:explain_text`

Site AI policy acceptance, course and activity AI toggles, provider enablement, and action enablement also gate use. Provider settings require Moodle administration access. A caller that invoked `process_action()` without those checks would still reach xAI if the provider is enabled and configured.

## Prompt and user data sent to xAI

Each request sends the prompt text, model id, hashed user id, and action parameters (system instruction, sampling settings, aspect ratio, quality, resolution). Moodle core also stores action results, including prompts, in its AI action tables. The privacy provider declares an external location and states that the plugin stores no personal data of its own. xAI's handling of that data is governed by the xAI account and https://x.ai/legal/privacy-policy.

The English privacy string currently says no user data is explicitly sent to xAI. That wording does not match the request body, which includes the prompt.

Privacy metadata lists prompt text, model, number of images, and response format. Requests also send the hashed user id, system instruction, aspect ratio, quality, and resolution.

## SSRF and endpoint config

Each action stores an endpoint. The form type is `PARAM_URL`. Defaults are `https://api.x.ai/...`. The plugin does not restrict the host to xAI. Moodle `\core\http_client` applies the site cURL blocked-hosts and blocked-ports lists when HTTP security is enabled. If that list is empty, a changed endpoint can send the Bearer key and the prompt to another server. Treat endpoint edits as an administrator trust decision, and keep HTTP security configured.

## Error messages

Error responses are parsed without assuming `error.message`. xAI string errors, OpenAI-style `error.message` objects, a top-level `message`, and a bare JSON string are accepted. Any other body, including HTML, falls back to the HTTP reason phrase. The configured API key and `Bearer` tokens are stripped from the message returned to the placement. Transport exceptions, including timeouts, follow the same redaction.

## Output rendering and XSS

The plugin returns generated text and a draft image file to Moodle. It does not render HTML. XSS risk sits with the placement and editor that insert the result. Image bytes are base64-decoded and written to a temp file named from a hash of the payload; the plugin does not verify that the bytes are a valid image before watermarking.

## Abuse, cost, and rate limits

Moodle core AI rate limits are per provider component, per user and site-wide, over one hour (`core_ai\rate_limiter`). `process_base::process()` calls `is_request_allowed()` before the HTTP request. This plugin inherits that method and its PHPUnit tests cover both limits. Limits apply only when the instance enables `enableuserratelimit` / `enableglobalratelimit`. If they are off, the plugin does not cap spend. xAI account limits still apply.

## Idempotency, retries, timeouts

Calls are not idempotent. The plugin does not retry. A user retry is a new xAI request. `\core\http_client` uses a 10 second connect timeout and a 120 second response timeout. There is no background job.
