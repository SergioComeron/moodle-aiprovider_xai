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

use aiprovider_xai\test\testcase_helper_trait;
use GuzzleHttp\Psr7\Response;

/**
 * Tests for the xAI endpoint host allow-list.
 *
 * @package    aiprovider_xai
 * @copyright  2026 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\aiprovider_xai\endpoint_policy::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\aiprovider_xai\abstract_processor::class)]
final class endpoint_policy_test extends \advanced_testcase {
    use testcase_helper_trait;

    /**
     * Documented HTTPS xAI hosts are allowed. Other hosts and HTTP are not.
     *
     * @param string $endpoint Endpoint URL.
     * @param bool $allowed Whether the endpoint is allowed.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('endpoint_provider')]
    public function test_allowed_and_rejected_endpoints(string $endpoint, bool $allowed): void {
        $this->assertSame($allowed, endpoint_policy::is_allowed($endpoint));
    }

    /**
     * Endpoint cases.
     *
     * @return array[]
     */
    public static function endpoint_provider(): array {
        return [
            'api.x.ai' => ['https://api.x.ai/v1/chat/completions', true],
            'api.grok.com' => ['https://api.grok.com/v1/chat/completions', true],
            'us.api.x.ai' => ['https://us.api.x.ai/v1/chat/completions', true],
            'us.api.grok.com' => ['https://us.api.grok.com/v1/images/generations', true],
            'http rejected' => ['http://api.x.ai/v1/chat/completions', false],
            'other host rejected' => ['https://example.com/v1/chat/completions', false],
            'lookalike host rejected' => ['https://api.x.ai.example.com/v1/chat/completions', false],
        ];
    }

    /**
     * The extra host is accepted only when the override is enabled.
     */
    public function test_override_host(): void {
        $endpoint = 'https://proxy.example.com/v1/chat/completions';
        $this->assertFalse(endpoint_policy::is_allowed($endpoint, [
            'allowcustomendpointhost' => 0,
            'customendpointhost' => 'proxy.example.com',
        ]));
        $this->assertTrue(endpoint_policy::is_allowed($endpoint, [
            'allowcustomendpointhost' => 1,
            'customendpointhost' => 'proxy.example.com',
        ]));
        $this->assertFalse(endpoint_policy::is_allowed('http://proxy.example.com/v1/chat/completions', [
            'allowcustomendpointhost' => 1,
            'customendpointhost' => 'proxy.example.com',
        ]));
    }

    /**
     * A saved endpoint outside the allow-list fails before the HTTP call.
     */
    public function test_disallowed_saved_endpoint_returns_clear_error(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $provider = $this->create_provider(
            actionclass: \core_ai\aiactions\generate_text::class,
            actionconfig: [
                'endpoint' => 'https://evil.example/v1/chat/completions',
                'systeminstruction' => 'Write a haiku.',
            ],
        );
        $action = new \core_ai\aiactions\generate_text(
            contextid: 1,
            userid: 1,
            prompttext: 'This is a test prompt',
        );
        ['mock' => $mock] = $this->get_mocked_http_client();
        $mock->append(new Response(200, ['Content-Type' => 'application/json'], '{}'));

        $processor = new process_generate_text($provider, $action);
        $method = new \ReflectionMethod($processor, 'query_ai_api');
        $result = $method->invoke($processor);

        $this->assertFalse($result['success']);
        $this->assertEquals(400, $result['errorcode']);
        $this->assertEquals(get_string('error:endpointnotallowed', 'aiprovider_xai'), $result['errormessage']);
        $this->assertSame(1, $mock->count());
    }

    /**
     * An allowed saved endpoint still reaches the HTTP client.
     */
    public function test_allowed_saved_endpoint_is_sent(): void {
        $this->resetAfterTest();
        $provider = $this->create_provider(
            actionclass: \core_ai\aiactions\generate_text::class,
            actionconfig: [
                'endpoint' => 'https://api.grok.com/v1/chat/completions',
                'systeminstruction' => 'Write a haiku.',
            ],
        );
        $action = new \core_ai\aiactions\generate_text(
            contextid: 1,
            userid: 1,
            prompttext: 'This is a test prompt',
        );
        ['mock' => $mock] = $this->get_mocked_http_client();
        $body = file_get_contents(self::get_fixture_path('aiprovider_xai', 'text_request_success.json'));
        $mock->append(new Response(200, ['Content-Type' => 'application/json'], $body));

        $processor = new process_generate_text($provider, $action);
        $method = new \ReflectionMethod($processor, 'query_ai_api');
        $result = $method->invoke($processor);

        $this->assertTrue($result['success']);
        $this->assertSame(0, $mock->count());
    }
}
