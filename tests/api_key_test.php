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

/**
 * Tests for encrypted xAI API key storage.
 *
 * @package    aiprovider_xai
 * @copyright  2026 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\aiprovider_xai\api_key::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\aiprovider_xai\provider::class)]
final class api_key_test extends \advanced_testcase {
    use testcase_helper_trait;

    /**
     * Saving a provider stores ciphertext, and reading returns the original key.
     */
    public function test_save_encrypts_and_read_decrypts(): void {
        $this->resetAfterTest();
        global $DB;

        $manager = \core\di::get(\core_ai\manager::class);
        $provider = $manager->create_provider_instance(
            classname: provider::class,
            name: 'encrypted',
            config: ['apikey' => 'secret-key-value'],
        );

        $record = $DB->get_record('ai_providers', ['id' => $provider->id], '*', MUST_EXIST);
        $stored = json_decode($record->config)->apikey;
        $this->assertTrue(api_key::is_encrypted($stored));
        $this->assertStringNotContainsString('secret-key-value', $record->config);

        $instances = $manager->get_provider_instances(['id' => $provider->id]);
        $loaded = reset($instances);
        $this->assertSame('secret-key-value', $loaded->get_api_key());
        $this->assertTrue($loaded->is_provider_configured());
    }

    /**
     * A legacy plaintext key is encrypted on read, and a second read leaves it encrypted.
     */
    public function test_plaintext_key_is_migrated_idempotently(): void {
        $this->resetAfterTest();
        global $DB;

        $manager = \core\di::get(\core_ai\manager::class);
        $provider = $manager->create_provider_instance(
            classname: provider::class,
            name: 'legacy',
            config: ['apikey' => 'legacy-key'],
        );
        $DB->set_field('ai_providers', 'config', json_encode(['apikey' => 'legacy-key']), ['id' => $provider->id]);

        $instances = $manager->get_provider_instances(['id' => $provider->id]);
        $loaded = reset($instances);
        $this->assertSame('legacy-key', $loaded->get_api_key());

        $afterfirst = $DB->get_field('ai_providers', 'config', ['id' => $provider->id]);
        $this->assertTrue(api_key::is_encrypted(json_decode($afterfirst)->apikey));
        $this->assertStringNotContainsString('legacy-key', $afterfirst);

        $againinstances = $manager->get_provider_instances(['id' => $provider->id]);
        $again = reset($againinstances);
        $this->assertSame('legacy-key', $again->get_api_key());
        $aftersecond = $DB->get_field('ai_providers', 'config', ['id' => $provider->id]);
        $this->assertSame($afterfirst, $aftersecond);
    }

    /**
     * Ciphertext from another site fails closed with a clear message.
     */
    public function test_undecryptable_key_fails_closed(): void {
        $this->resetAfterTest();
        global $DB;

        $manager = \core\di::get(\core_ai\manager::class);
        $provider = $manager->create_provider_instance(
            classname: provider::class,
            name: 'broken',
            config: ['apikey' => 'will-be-replaced'],
        );
        $DB->set_field(
            'ai_providers',
            'config',
            json_encode(['apikey' => 'sodium:not-valid-ciphertext']),
            ['id' => $provider->id],
        );

        $instances = $manager->get_provider_instances(['id' => $provider->id]);
        $loaded = reset($instances);
        $this->assertTrue($loaded->api_key_unreadable());
        $this->assertSame('', $loaded->get_api_key());
        $this->assertFalse($loaded->is_provider_configured());

        $action = new \core_ai\aiactions\generate_text(
            contextid: 1,
            userid: 1,
            prompttext: 'This is a test prompt',
        );
        $loaded = $manager->update_provider_instance(
            provider: $loaded,
            actionconfig: [
                \core_ai\aiactions\generate_text::class => [
                    'enabled' => true,
                    'settings' => [
                        'model' => 'grok-4.5',
                        'endpoint' => 'https://api.x.ai/v1/chat/completions',
                        'systeminstruction' => 'Write a haiku.',
                    ],
                ],
            ],
        );
        $processor = new process_generate_text($loaded, $action);
        $method = new \ReflectionMethod($processor, 'query_ai_api');
        $result = $method->invoke($processor);

        $this->assertFalse($result['success']);
        $this->assertEquals(get_string('error:apikeyunreadable', 'aiprovider_xai'), $result['errormessage']);
        $this->assertStringNotContainsString('sodium:', $result['errormessage']);
        $this->assertStringNotContainsString('not-valid-ciphertext', $result['errormessage']);
    }

    /**
     * Encrypting an already encrypted value does not wrap it again.
     */
    public function test_encrypt_is_idempotent(): void {
        $this->resetAfterTest();
        $once = api_key::encrypt('repeat-key');
        $twice = api_key::encrypt($once);
        $this->assertSame($once, $twice);
        $this->assertSame('repeat-key', api_key::decrypt($twice));
    }
}
