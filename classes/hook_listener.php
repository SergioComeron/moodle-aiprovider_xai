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

use core_ai\hook\after_ai_action_settings_form_hook;
use core_ai\hook\after_ai_provider_form_hook;

/**
 * Hook listener for the xAI provider.
 *
 * @package    aiprovider_xai
 * @copyright  2024 Matt Porritt <matt.porritt@moodle.com>
 * @copyright  2026 Sergio Comerón <sergiocomeron@icloud.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_listener {
    /**
     * Hook listener for the xAI instance setup form.
     *
     * @param after_ai_provider_form_hook $hook The hook to add to the AI instance setup.
     */
    public static function set_form_definition_for_aiprovider_xai(after_ai_provider_form_hook $hook): void {
        if ($hook->plugin !== 'aiprovider_xai') {
            return;
        }

        $mform = $hook->mform;

        // Required setting to store the xAI API key.
        $mform->addElement(
            'passwordunmask',
            'apikey',
            get_string('apikey', 'aiprovider_xai'),
            ['size' => 75],
        );
        $mform->addHelpButton('apikey', 'apikey', 'aiprovider_xai');
        $mform->addRule('apikey', get_string('required'), 'required', null, 'client');

        // The admin form loads the raw config JSON. Show the plaintext key, never the ciphertext.
        $id = optional_param('id', 0, PARAM_INT);
        if ($id > 0) {
            $manager = \core\di::get(\core_ai\manager::class);
            $record = $manager->get_provider_record(['id' => $id], IGNORE_MISSING);
            if ($record && $record->provider === provider::class) {
                $config = json_decode($record->config, true);
                $stored = is_array($config) ? (string) ($config['apikey'] ?? '') : '';
                $plain = api_key::decrypt($stored);
                if ($plain === null) {
                    $mform->setDefault('apikey', '');
                    $mform->addElement(
                        'static',
                        'apikeyunreadable',
                        '',
                        get_string('error:apikeyunreadable', 'aiprovider_xai'),
                    );
                } else if ($plain !== '') {
                    $mform->setDefault('apikey', $plain);
                }
            }
        }

        // Optional extra host, off unless an administrator enables it.
        $mform->addElement(
            'checkbox',
            'allowcustomendpointhost',
            get_string('allowcustomendpointhost', 'aiprovider_xai'),
        );
        $mform->addHelpButton('allowcustomendpointhost', 'allowcustomendpointhost', 'aiprovider_xai');
        $mform->setDefault('allowcustomendpointhost', 0);

        $mform->addElement(
            'text',
            'customendpointhost',
            get_string('customendpointhost', 'aiprovider_xai'),
            ['size' => 40],
        );
        $mform->setType('customendpointhost', PARAM_TEXT);
        $mform->addHelpButton('customendpointhost', 'customendpointhost', 'aiprovider_xai');
        $mform->hideIf('customendpointhost', 'allowcustomendpointhost', 'notchecked');
    }

    /**
     * Hook listener for the xAI action settings form.
     *
     * @param after_ai_action_settings_form_hook $hook The hook to add to config action settings.
     */
    public static function set_model_form_definition_for_aiprovider_xai(after_ai_action_settings_form_hook $hook): void {
        if ($hook->plugin !== 'aiprovider_xai') {
            return;
        }

        $mform = $hook->mform;
        if (isset($mform->_elementIndex['modeltemplate'])) {
            $model = $mform->getElementValue('modeltemplate');
            if (is_array($model)) {
                $model = $model[0];
            }

            if ($model == 'custom') {
                $mform->addElement('header', 'modelsettingsheader', get_string('settings', 'aiprovider_xai'));
                $settingshelp = \html_writer::tag('p', get_string('settings_help', 'aiprovider_xai'));
                $mform->addElement('html', $settingshelp);
                $mform->addElement(
                    'textarea',
                    'modelextraparams',
                    get_string('extraparams', 'aiprovider_xai'),
                    ['rows' => 5, 'cols' => 20],
                );
                $mform->setType('modelextraparams', PARAM_TEXT);
                $mform->addElement('static', 'modelextraparams_help', null, get_string('extraparams_help', 'aiprovider_xai'));
            } else {
                $targetmodel = helper::get_model_class($model);
                if ($targetmodel) {
                    if ($targetmodel->has_model_settings()) {
                        $mform->addElement('header', 'modelsettingsheader', get_string('settings', 'aiprovider_xai'));
                        $settingshelp = \html_writer::tag('p', get_string('settings_help', 'aiprovider_xai'));
                        $mform->addElement('html', $settingshelp);
                        $targetmodel->add_model_settings($mform);
                    }
                }
            }
        }
    }
}
