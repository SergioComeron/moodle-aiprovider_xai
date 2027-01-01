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
 * Tests for the xAI privacy provider metadata.
 *
 * @package    aiprovider_xai
 * @copyright  2026 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\aiprovider_xai\privacy\provider::class)]
final class privacy_provider_test extends \advanced_testcase {
    /**
     * Metadata lists every request field sent to xAI, and each field has a string.
     */
    public function test_metadata_matches_request_fields(): void {
        $collection = new \core_privacy\local\metadata\collection('aiprovider_xai');
        $collection = \aiprovider_xai\privacy\provider::get_metadata($collection);
        $items = $collection->get_collection();

        $this->assertCount(1, $items);
        $link = $items[0];
        $fields = $link->get_privacy_fields();

        $expected = [
            'prompttext',
            'userid',
            'model',
            'systeminstruction',
            'temperature',
            'topp',
            'maxcompletiontokens',
            'numberimages',
            'aspectratio',
            'quality',
            'resolution',
            'responseformat',
            'extraparams',
        ];
        $this->assertEqualsCanonicalizing($expected, array_keys($fields));

        foreach ($fields as $identifier) {
            $this->assertTrue(get_string_manager()->string_exists($identifier, 'aiprovider_xai'));
            $this->assertNotSame('', get_string($identifier, 'aiprovider_xai'));
        }

        $purpose = $link->get_summary();
        $this->assertTrue(get_string_manager()->string_exists($purpose, 'aiprovider_xai'));
        $purposestring = get_string($purpose, 'aiprovider_xai');
        $this->assertStringContainsString('sent to the xAI API', $purposestring);
        $this->assertStringNotContainsString('No user data is explicitly sent', $purposestring);
        $this->assertStringContainsString('https://x.ai/legal/privacy-policy', $purposestring);
    }
}
