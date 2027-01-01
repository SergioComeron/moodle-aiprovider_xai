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

use core_ai\form\action_settings_form;
use Psr\Http\Message\RequestInterface;

/**
 * Class provider.
 *
 * @package    aiprovider_xai
 * @copyright  2024 Matt Porritt <matt.porritt@moodle.com>
 * @copyright  2026 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider extends \core_ai\provider {
    /**
     * Get the list of actions that this provider supports.
     *
     * explain_text uses the same chat completion call as generate_text.
     *
     * @return array An array of action class names.
     */
    public static function get_action_list(): array {
        return [
            \core_ai\aiactions\generate_text::class,
            \core_ai\aiactions\generate_image::class,
            \core_ai\aiactions\summarise_text::class,
            \core_ai\aiactions\explain_text::class,
        ];
    }

    #[\Override]
    public function add_authentication_headers(RequestInterface $request): RequestInterface {
        return $request->withAddedHeader('Authorization', 'Bearer ' . $this->get_api_key());
    }

    /**
     * Return the plaintext API key, migrating a legacy plaintext value.
     *
     * @return string Plaintext key, or an empty string when it cannot be read.
     */
    public function get_api_key(): string {
        $stored = (string) ($this->config['apikey'] ?? '');
        $plain = api_key::decrypt($stored);
        if ($plain === null) {
            return '';
        }
        if ($plain !== '' && !api_key::is_encrypted($stored)) {
            $this->migrate_plaintext_key($plain);
        }
        return $plain;
    }

    /**
     * Whether the stored key is present but cannot be decrypted on this site.
     *
     * @return bool
     */
    public function api_key_unreadable(): bool {
        $stored = (string) ($this->config['apikey'] ?? '');
        return $stored !== '' && api_key::decrypt($stored) === null;
    }

    /**
     * Rewrite a legacy plaintext key as ciphertext. Safe to call more than once.
     *
     * @param string $plain Plaintext key.
     */
    private function migrate_plaintext_key(string $plain): void {
        if (empty($this->id)) {
            return;
        }
        global $DB;
        $record = $DB->get_record('ai_providers', ['id' => $this->id], 'id, config', IGNORE_MISSING);
        if (!$record) {
            return;
        }
        $config = json_decode($record->config, true);
        if (!is_array($config)) {
            return;
        }
        $stored = (string) ($config['apikey'] ?? '');
        if ($stored === '' || api_key::is_encrypted($stored)) {
            return;
        }
        $config['apikey'] = api_key::encrypt($plain);
        $DB->set_field('ai_providers', 'config', json_encode($config), ['id' => $this->id]);
    }

    #[\Override]
    public function to_record(): \stdClass {
        $record = parent::to_record();
        $config = json_decode($record->config, true);
        if (is_array($config) && isset($config['apikey'])) {
            $config['apikey'] = api_key::encrypt((string) $config['apikey']);
            $record->config = json_encode($config);
        }
        return $record;
    }

    #[\Override]
    public static function get_action_settings(
        string $action,
        array $customdata = [],
    ): action_settings_form|bool {
        $actionname = substr($action, (strrpos($action, '\\') + 1));
        $customdata['actionname'] = $actionname;
        $customdata['action'] = $action;
        if ($actionname === 'generate_text' || $actionname === 'summarise_text' || $actionname === 'explain_text') {
            return new form\action_generate_text_form(customdata: $customdata);
        } else if ($actionname === 'generate_image') {
            return new form\action_generate_image_form(customdata: $customdata);
        }

        return false;
    }

    #[\Override]
    public static function get_action_setting_defaults(string $action): array {
        $actionname = substr($action, (strrpos($action, '\\') + 1));
        $customdata = [
            'actionname' => $actionname,
            'action' => $action,
            'providername' => 'aiprovider_xai',
        ];
        if ($actionname === 'generate_text' || $actionname === 'summarise_text' || $actionname === 'explain_text') {
            $mform = new form\action_generate_text_form(customdata: $customdata);
            return $mform->get_defaults();
        } else if ($actionname === 'generate_image') {
            $mform = new form\action_generate_image_form(customdata: $customdata);
            return $mform->get_defaults();
        }

        return [];
    }

    /**
     * Check this provider has the minimal configuration to work.
     *
     * @return bool Return true if configured.
     */
    public function is_provider_configured(): bool {
        return $this->get_api_key() !== '';
    }
}
