<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace aiprovider_xai;

use core\http_client;
use core_ai\process_base;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;

/**
 * Shared processor for xAI API requests.
 *
 * @package    aiprovider_xai
 * @copyright  2024 Matt Porritt <matt.porritt@moodle.com>
 * @copyright  2026 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class abstract_processor extends process_base {
    /** @var int Seconds to wait for the TCP connection to xAI. */
    protected const HTTP_CONNECT_TIMEOUT = 10;

    /** @var int Seconds to wait for the full xAI response. */
    protected const HTTP_TIMEOUT = 120;

    /**
     * Get the endpoint URI.
     *
     * @return UriInterface
     */
    protected function get_endpoint(): UriInterface {
        return new Uri($this->provider->actionconfig[$this->action::class]['settings']['endpoint']);
    }

    /**
     * Get the name of the model to use.
     *
     * @return string
     */
    protected function get_model(): string {
        $model = $this->provider->actionconfig[$this->action::class]['settings']['model'] ?? '';
        return model_migration::migrate($this->action::get_basename(), $model);
    }

    /**
     * Request fields that extra JSON and stored settings must not replace.
     *
     * The processor sets the model, hashed user id, and prompt or messages
     * itself. A custom extra-parameter object must not change those values.
     *
     * @return string[]
     */
    protected function get_protected_request_fields(): array {
        return ['model', 'prompt', 'messages', 'user'];
    }

    /**
     * Whether a request field is reserved for the processor.
     *
     * @param string $field Field name.
     * @return bool
     */
    protected function is_protected_request_field(string $field): bool {
        return in_array($field, $this->get_protected_request_fields(), true);
    }

    /**
     * Get the model settings.
     *
     * @return array
     */
    protected function get_model_settings(): array {
        $settings = $this->provider->actionconfig[$this->action::class]['settings'];
        if (!empty($settings['modelextraparams'])) {
            // Custom model settings.
            $params = json_decode($settings['modelextraparams'], true);
            if (is_array($params)) {
                foreach ($params as $key => $param) {
                    if ($this->is_protected_request_field((string) $key)) {
                        continue;
                    }
                    $settings[$key] = $param;
                }
            }
        }

        // Unset unnecessary settings.
        unset(
            $settings['model'],
            $settings['endpoint'],
            $settings['systeminstruction'],
            $settings['providerid'],
            $settings['modelextraparams'],
        );
        foreach (array_keys($settings) as $key) {
            if ($this->is_protected_request_field((string) $key)) {
                unset($settings[$key]);
            }
        }
        return $settings;
    }

    /**
     * Get the system instructions.
     *
     * @return string
     */
    protected function get_system_instruction(): string {
        return $this->action::get_system_instruction();
    }

    /**
     * Create the request object to send to the xAI API.
     *
     * This object contains all the required parameters for the request.
     *
     * @param string $userid The user id.
     * @return RequestInterface The request object to send to the xAI API.
     */
    abstract protected function create_request_object(
        string $userid,
    ): RequestInterface;

    /**
     * Handle a successful response from the external AI api.
     *
     * @param ResponseInterface $response The response object.
     * @return array The response.
     */
    abstract protected function handle_api_success(ResponseInterface $response): array;

    #[\Override]
    protected function query_ai_api(): array {
        if ($this->provider instanceof provider && $this->provider->api_key_unreadable()) {
            return \core_ai\error\factory::create(
                401,
                get_string('error:apikeyunreadable', 'aiprovider_xai'),
            )->get_error_details();
        }

        $endpoint = (string) $this->get_endpoint();
        if (!endpoint_policy::is_allowed($endpoint, $this->provider->config)) {
            return \core_ai\error\factory::create(
                400,
                get_string('error:endpointnotallowed', 'aiprovider_xai'),
            )->get_error_details();
        }

        $request = $this->create_request_object(
            userid: $this->provider->generate_userid($this->action->get_configuration('userid')),
        );
        $request = $this->provider->add_authentication_headers($request);

        $client = \core\di::get(http_client::class);
        try {
            // Call the external AI service.
            $response = $client->send($request, [
                'base_uri' => $this->get_endpoint(),
                RequestOptions::HTTP_ERRORS => false,
                RequestOptions::CONNECT_TIMEOUT => self::HTTP_CONNECT_TIMEOUT,
                RequestOptions::TIMEOUT => self::HTTP_TIMEOUT,
            ]);
        } catch (GuzzleException $e) {
            // Handle transport failures, including timeouts. Do not leak the API key.
            // Guzzle uses code 0 for connection errors; the AI error factory rejects that.
            $code = (int) $e->getCode();
            if ($code <= 0) {
                $code = 503;
            }
            $message = $this->redact_secrets($e->getMessage());
            return \core_ai\error\factory::create($code, $message)->get_error_details();
        }

        // Double-check the response codes, in case of a non 200 that didn't throw an error.
        $status = $response->getStatusCode();
        if ($status === 200) {
            return $this->handle_api_success($response);
        } else {
            return $this->handle_api_error($response);
        }
    }

    /**
     * Handle an error from the external AI api.
     *
     * @param ResponseInterface $response The response object.
     * @return array The error response.
     */
    protected function handle_api_error(ResponseInterface $response): array {
        $status = $response->getStatusCode();
        $errormessage = $this->extract_api_error_message($response);

        return \core_ai\error\factory::create($status, $errormessage)->get_error_details();
    }

    /**
     * Read a safe error message from an xAI or OpenAI-style error response.
     *
     * xAI often returns {"error": "..."}. OpenAI-style bodies use
     * {"error": {"message": "..."}}. Other shapes, including HTML, fall back
     * to the HTTP reason phrase. The API key is stripped from the result.
     *
     * @param ResponseInterface $response The error response.
     * @return string
     */
    protected function extract_api_error_message(ResponseInterface $response): string {
        $fallback = trim($response->getReasonPhrase());
        if ($fallback === '') {
            $fallback = 'The xAI API request failed.';
        }

        $body = (string) $response->getBody();
        $decoded = json_decode($body);
        $message = null;
        if (is_string($decoded) && $decoded !== '') {
            $message = $decoded;
        } else if (is_object($decoded)) {
            if (isset($decoded->error) && is_string($decoded->error) && $decoded->error !== '') {
                $message = $decoded->error;
            } else if (
                isset($decoded->error) && is_object($decoded->error)
                    && isset($decoded->error->message) && is_string($decoded->error->message)
                    && $decoded->error->message !== ''
            ) {
                $message = $decoded->error->message;
            } else if (isset($decoded->message) && is_string($decoded->message) && $decoded->message !== '') {
                $message = $decoded->message;
            }
        }

        if ($message === null) {
            $message = $fallback;
        }

        return $this->redact_secrets($message);
    }

    /**
     * Remove the configured API key and bearer tokens from a message.
     *
     * @param string $message Raw error text.
     * @return string
     */
    protected function redact_secrets(string $message): string {
        $apikey = $this->provider instanceof provider ? $this->provider->get_api_key() : '';
        if ($apikey !== '') {
            $message = str_replace($apikey, '[redacted]', $message);
        }
        $redacted = preg_replace('/Bearer\s+\S+/i', 'Bearer [redacted]', $message);
        return is_string($redacted) ? $redacted : $message;
    }
}
