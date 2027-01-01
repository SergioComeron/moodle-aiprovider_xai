# Product

## What it is

`aiprovider_xai` is an unofficial Moodle AI provider. It connects Moodle's AI subsystem to the xAI API (Grok) so existing Moodle placements can generate text, summarise text, explain text, and generate images. The plugin does not add its own buttons. Placements call core AI actions; this provider handles those actions when it is enabled, configured, and ordered for them.

It is not affiliated with, endorsed by, or supported by xAI or by Moodle.

## Who it is for

Site administrators who already run Moodle 5.1, 5.2, or 5.3 and want Grok as an AI provider. Teachers and students use it only through Moodle placements, after an administrator has configured a provider instance and the site AI policy.

## Scope

- Provider instance setting: xAI API key.
- Actions: generate text, summarise text, explain text, generate image.
- Per-action settings: model preset or custom model id, endpoint, and for text actions a system instruction.
- Text sampling settings on preset models: temperature, top_p, max_completion_tokens.
- Image settings: aspect ratio and quality mapped from Moodle's action inputs; resolution `1k` or `2k` on the default image model.
- Privacy API declaration that the prompt, hashed user id, model, system instruction, sampling settings, image options, and custom extra parameters are sent to xAI.
- Moodle core per-user and site-wide hourly rate limits on the provider instance.

## Non-goals

- Chat history, vision input, image editing, or a plugin-owned UI.
- Shipping translations. English strings live in `lang/en`. Other languages go through AMOS.
- Bundling an API key, a free tier, or a proxy in front of xAI.
- Supporting Moodle versions outside `$plugin->supported` (`501`–`503`).
- Guaranteeing a particular Grok model id. Presets follow models the plugin currently lists; administrators can type a custom id.

## xAI API key

xAI is a paid external service. Each site needs its own API key. Usage is billed to the xAI account that owns the key.

To get a key:

1. Sign in at the [xAI console](https://console.x.ai/).
2. Create an API key.
3. In Moodle, open Site administration → General → AI → AI providers, create an instance of this provider, and paste the key.

Keep the key secret. Requests send it as `Authorization: Bearer <key>`. With no key, the provider reports that it is not configured and placements do not send requests.

xAI privacy policy: https://x.ai/legal/privacy-policy
