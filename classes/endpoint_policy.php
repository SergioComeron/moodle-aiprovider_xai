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

/**
 * Allow-list for xAI action endpoints.
 *
 * Requests must use HTTPS and a documented xAI host, unless an administrator
 * has enabled one extra host for a proxy. Moodle's cURL blocked-host list
 * still applies when the HTTP client sends the request.
 *
 * @package    aiprovider_xai
 * @copyright  2026 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class endpoint_policy {
    /** @var string[] Documented xAI API hosts. */
    public const ALLOWED_HOSTS = [
        'api.x.ai',
        'api.grok.com',
        'us.api.x.ai',
        'us.api.grok.com',
    ];

    /**
     * Whether the endpoint may be called with the provider configuration.
     *
     * @param string $endpoint Endpoint URL.
     * @param array $providerconfig Provider instance config.
     * @return bool
     */
    public static function is_allowed(string $endpoint, array $providerconfig = []): bool {
        $parts = parse_url($endpoint);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }
        if (strtolower($parts['scheme']) !== 'https') {
            return false;
        }
        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return false;
        }
        if (!empty($parts['user']) || !empty($parts['pass'])) {
            return false;
        }

        $host = strtolower($parts['host']);
        if (in_array($host, self::ALLOWED_HOSTS, true)) {
            return true;
        }

        $override = self::override_host($providerconfig);
        return $override !== '' && $host === $override;
    }

    /**
     * Extra host allowed by the administrator override, or an empty string.
     *
     * @param array $providerconfig Provider instance config.
     * @return string
     */
    public static function override_host(array $providerconfig): string {
        if (empty($providerconfig['allowcustomendpointhost'])) {
            return '';
        }
        $host = strtolower(trim((string) ($providerconfig['customendpointhost'] ?? '')));
        if ($host === '' || !preg_match('/^[a-z0-9.-]+$/', $host)) {
            return '';
        }
        return $host;
    }

    /**
     * Load the provider config for an action settings form.
     *
     * @param int $providerid Provider instance id.
     * @return array
     */
    public static function provider_config_for_id(int $providerid): array {
        if ($providerid <= 0) {
            return [];
        }
        $manager = \core\di::get(\core_ai\manager::class);
        $instances = $manager->get_provider_instances(['id' => $providerid]);
        $provider = reset($instances);
        if (!$provider) {
            return [];
        }
        return $provider->config;
    }
}
