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
 * Encrypt and decrypt the xAI API key stored in provider config.
 *
 * Ciphertext uses Moodle's \core\encryption format. A value without that
 * prefix is treated as a legacy plaintext key.
 *
 * @package    aiprovider_xai
 * @copyright  2026 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class api_key {
    /**
     * Whether a stored value is Moodle encryption output.
     *
     * @param string $stored Stored config value.
     * @return bool
     */
    public static function is_encrypted(string $stored): bool {
        return str_starts_with($stored, 'sodium:');
    }

    /**
     * Encrypt a plaintext key. Already encrypted values are returned unchanged.
     *
     * @param string $key Plaintext or ciphertext.
     * @return string
     */
    public static function encrypt(string $key): string {
        if ($key === '' || self::is_encrypted($key)) {
            return $key;
        }
        return \core\encryption::encrypt($key);
    }

    /**
     * Decrypt a stored key.
     *
     * @param string $stored Stored config value.
     * @return string|null Plaintext key, or null when ciphertext cannot be decrypted.
     */
    public static function decrypt(string $stored): ?string {
        if ($stored === '' || !self::is_encrypted($stored)) {
            return $stored;
        }
        try {
            return \core\encryption::decrypt($stored);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
