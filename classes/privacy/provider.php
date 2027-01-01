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

namespace aiprovider_xai\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;

/**
 * Privacy provider implementation for the xAI provider.
 *
 * The plugin stores no personal data. Request fields sent to xAI are declared as external location metadata.
 *
 * @package    aiprovider_xai
 * @copyright  2024 Matt Porritt <matt.porritt@moodle.com>
 * @copyright  2026 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link('aiprovider_xai', [
            'prompttext' => 'privacy:metadata:aiprovider_xai:prompttext',
            'userid' => 'privacy:metadata:aiprovider_xai:userid',
            'model' => 'privacy:metadata:aiprovider_xai:model',
            'systeminstruction' => 'privacy:metadata:aiprovider_xai:systeminstruction',
            'temperature' => 'privacy:metadata:aiprovider_xai:temperature',
            'topp' => 'privacy:metadata:aiprovider_xai:topp',
            'maxcompletiontokens' => 'privacy:metadata:aiprovider_xai:maxcompletiontokens',
            'numberimages' => 'privacy:metadata:aiprovider_xai:numberimages',
            'aspectratio' => 'privacy:metadata:aiprovider_xai:aspectratio',
            'quality' => 'privacy:metadata:aiprovider_xai:quality',
            'resolution' => 'privacy:metadata:aiprovider_xai:resolution',
            'responseformat' => 'privacy:metadata:aiprovider_xai:responseformat',
            'extraparams' => 'privacy:metadata:aiprovider_xai:extraparams',
        ], 'privacy:metadata:aiprovider_xai:externalpurpose');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        return new contextlist();
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
    }
}
