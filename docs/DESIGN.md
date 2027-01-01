# Design

## Architecture

Moodle placements create a core AI action. `core_ai\manager::process_action()` picks an enabled, configured provider instance and calls `process_<action>` in this plugin. Processors extend `abstract_processor`, which extends `core_ai\process_base`.

| Piece | What it does |
| --- | --- |
| `provider` | Lists the four actions, adds `Authorization: Bearer` from the instance API key, reports configured when the key is non-empty. |
| Action forms and hooks | Instance form stores the key. Action forms store model, endpoint, and text system instruction. The AMD model chooser reloads per-model fields. |
| Model classes | Presets: `grok-4.5` (text default), `grok-4.6`, `grok-4.7`, `grok-imagine-image`, `grok-imagine-image-2.0` (image default). |
| Processors | Build the JSON body, POST through Moodle's `\core\http_client`, map the response. |
| Privacy provider | Declares an external location. Empty user data methods: the plugin has no tables. |
| Upgrade / migration | Retired presets `grok-4.3` and `grok-imagine-image-quality` rewrite to the current defaults. Unmodified core or old long system instructions rewrite to the short plugin defaults. |

Text actions POST to the configured chat endpoint (default `https://api.x.ai/v1/chat/completions`) with `model`, a hashed `user` id, optional system message, user prompt, and sampling settings. Summarise and explain reuse `process_generate_text`; the action supplies the instruction, then `system_instruction::normalise()` may replace an unmodified default.

Image generation POSTs to `https://api.x.ai/v1/images/generations` with `n = 1`, mapped `aspect_ratio`, optional `quality`, `response_format = b64_json`, and model settings such as resolution. The processor decodes the image, watermarks it with `core_ai\ai_image`, and stores a user draft file.

`get_model_settings()` copies stored action settings onto the request after dropping model, endpoint, system instruction, provider id, and the raw extra-params field. Custom models may supply extra JSON keys.

## Request flow

```mermaid
sequenceDiagram
    participant Placement
    participant Manager as core_ai manager
    participant Processor as aiprovider_xai processor
    participant Core as core_ai provider
    participant HTTP as Moodle http_client
    participant xAI as xAI API

    Placement->>Manager: process_action
    Manager->>Processor: process
    Processor->>Core: is_request_allowed
    alt rate limited
        Core-->>Placement: 429
    else allowed
        Processor->>HTTP: POST endpoint with Bearer key
        HTTP->>xAI: JSON body
        xAI-->>HTTP: 200 or error
        HTTP-->>Processor: response
        Processor-->>Manager: generated text or draft image
        Manager-->>Placement: action response
    end
```

## Key decisions and tradeoffs

- **Follow the core OpenAI provider shape.** Processors, forms, privacy, and tests stay close to `aiprovider_openai` so Moodle upgrades stay familiar. xAI-specific mapping lives in model classes, image processing, instruction normalisation, and preset migration.
- **Chat completions, not the Responses API.** Text actions use `/v1/chat/completions`, which matches the OpenAI-style request the processors already build.
- **One image.** Moodle stores one draft file, so the request always sends `n = 1`. Extra images would be billed and discarded.
- **Base64 images.** Hosted URLs expire, so the plugin asks for `b64_json`.
- **Hashed user id.** Core `generate_userid()` sends `sha256(siteidentifier + userid)`, not the Moodle user id or name.
- **Synchronous HTTP.** The PHP request waits on xAI. There is no queue or retry. Calls use a 10 second connect timeout and a 120 second response timeout. Failures return to the placement; the user can try again, which is a new billed call.
- **Admin-controlled endpoint.** Defaults point at `api.x.ai`. Endpoints must use HTTPS and a documented xAI host. An administrator can allow one extra host for a proxy. Moodle's cURL blocked-host list still applies.
- **Rate limits are Moodle's.** `process_base::process()` calls `is_request_allowed()` on the core provider. Limits apply only when the instance enables them. The plugin adds no second limiter.
- **Reasoning tokens.** Stored completion tokens add `completion_tokens_details.reasoning_tokens` because xAI bills those as output and omits them from `completion_tokens`.
